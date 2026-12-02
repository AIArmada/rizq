<?php

declare(strict_types=1);

namespace App\Services;

use AIArmada\AffiliateNetwork\Features\Sites\Actions\RegisterSite;
use AIArmada\AffiliateNetwork\Features\Sites\Actions\UpdateSite;
use AIArmada\AffiliateNetwork\Features\Catalog\Actions\SubmitOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Actions\UpdateOffer;
use AIArmada\AffiliateNetwork\Data\ApplicationStatus;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\ApproveApplication;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\RejectApplication;
use AIArmada\CommerceSupport\Support\OwnerScopeConfigFactory;
use AIArmada\CommerceSupport\Support\OwnerContext;
use App\Models\User;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Merchant self-service portal backend.
 *
 * Every read and write is scoped to sites owned by the given user, and
 * every marketplace-visible transition re-checks site verification: an
 * unverified merchant can register and watch their status, nothing more.
 */
final class AffiliateMerchantService
{
    public function __construct(
        private readonly RegisterSite $registerSite,
        private readonly UpdateSite $updateSite,
        private readonly SubmitOffer $submitOffer,
        private readonly UpdateOffer $updateOffer,
        private readonly ApproveApplication $approveApplication,
        private readonly RejectApplication $rejectApplication,
    ) {}

    /**
     * @return Collection<int, AffiliateSite>
     */
    public function sitesFor(User $user): Collection
    {
        $config = OwnerScopeConfigFactory::forModelClass(AffiliateSite::class);

        return $this->asMerchant($user, fn (): Collection => AffiliateSite::query()
            ->where($config->ownerTypeColumn, $user->getMorphClass())
            ->where($config->ownerIdColumn, $user->getKey())
            ->orderByDesc('created_at')
            ->get());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function registerSite(User $user, array $data): AffiliateSite
    {
        return $this->registerSite->execute($user, $data);
    }

    public function siteFor(User $user, string $siteId): AffiliateSite
    {
        return $this->asMerchant($user, function () use ($user, $siteId): AffiliateSite {
            $site = AffiliateSite::query()->whereKey($siteId)->first();

            abort_unless($site instanceof AffiliateSite, 404);
            abort_unless($this->owns($user, $site), 403, 'This site belongs to another merchant.');

            return $site;
        });
    }

    /**
     * @return Collection<int, AffiliateOffer>
     */
    public function offersForSite(User $user, AffiliateSite $site): Collection
    {
        abort_unless($this->owns($user, $site), 403);

        return $this->asMerchant($user, fn (): Collection => AffiliateOffer::query()
            ->where('site_id', $site->getKey())
            ->withCount(['applications', 'links'])
            ->orderByDesc('created_at')
            ->get());
    }

    public function offerFor(User $user, string $offerId): AffiliateOffer
    {
        return $this->asMerchant($user, function () use ($user, $offerId): AffiliateOffer {
            $offer = AffiliateOffer::query()->whereKey($offerId)->first();

            abort_unless($offer instanceof AffiliateOffer, 404);

            $site = $this->siteFor($user, (string) $offer->site_id);
            $offer->setRelation('site', $site);

            return $offer;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submitOffer(User $user, string $siteId, array $data): AffiliateOffer
    {
        return $this->asMerchant($user, fn (): AffiliateOffer => $this->submitOffer->execute(
            $this->siteFor($user, $siteId)->toRecord(),
            $data
        ));
    }

    /**
     * Merchants may always flip their own approval mode; every other edit is
     * limited to drafts so live terms cannot change after affiliates join.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateOffer(User $user, string $offerId, array $data): AffiliateOffer
    {
        return $this->asMerchant($user, function () use ($user, $offerId, $data): AffiliateOffer {
            $offer = $this->offerFor($user, $offerId);

            $allowed = ['requires_approval'];

            if ($offer->isDraft()) {
                $allowed = array_merge($allowed, [
                    'name', 'description', 'terms', 'landing_url', 'rate_base_bp',
                    'rate_fixed_minor', 'currency', 'cookie_days', 'visibility',
                ]);
            }

            return $this->updateOffer->execute($offer, Arr::only($data, $allowed));
        });
    }

    /**
     * @return Collection<int, AffiliateOfferApplication>
     */
    public function pendingApplicationsForOffer(User $user, string $offerId): Collection
    {
        return $this->asMerchant($user, function () use ($user, $offerId): Collection {
            $offer = $this->offerFor($user, $offerId);

            return AffiliateOfferApplication::query()
                ->where('offer_id', $offer->getKey())
                ->where('status', ApplicationStatus::Pending)
                ->orderBy('created_at')
                ->get();
        });
    }

    public function reviewApplication(User $user, string $applicationId, bool $approve, ?string $reason = null): AffiliateOfferApplication
    {
        return $this->asMerchant($user, function () use ($user, $applicationId, $approve, $reason): AffiliateOfferApplication {
            $application = AffiliateOfferApplication::query()->whereKey($applicationId)->first();

            abort_unless($application instanceof AffiliateOfferApplication, 404);

            $this->offerFor($user, (string) $application->offer_id);

            $reviewedBy = $user->name ?? $user->email;

            if (! $approve && ($reason === null || mb_trim($reason) === '')) {
                abort(422, 'A rejection reason is required.');
            }

            return $approve
                ? $this->approveApplication->execute($application, $reviewedBy)
                : $this->rejectApplication->execute($application, mb_trim((string) $reason), $reviewedBy);
        });
    }

    /**
     * @return array{clicks: int, conversions: int, revenue_minor: int, links: int, applications: int, pending_applications: int}
     */
    public function offerStats(User $user, AffiliateOffer $offer): array
    {
        return $this->asMerchant($user, function () use ($user, $offer): array {
            $this->offerFor($user, (string) $offer->getKey());

            $totals = AffiliateOfferLink::query()
                ->where('offer_id', $offer->getKey())
                ->selectRaw('coalesce(sum(clicks), 0) as clicks, coalesce(sum(conversions), 0) as conversions, coalesce(sum(revenue), 0) as revenue_minor, count(*) as links')
                ->first();

            $applications = AffiliateOfferApplication::query()->where('offer_id', $offer->getKey())
                ->selectRaw('count(*) as total, sum(case when status = ? then 1 else 0 end) as pending', [ApplicationStatus::Pending->value])
                ->first();

            return [
                'clicks' => (int) ($totals->clicks ?? 0),
                'conversions' => (int) ($totals->conversions ?? 0),
                'revenue_minor' => (int) ($totals->revenue_minor ?? 0),
                'links' => (int) ($totals->links ?? 0),
                'applications' => (int) ($applications->total ?? 0),
                'pending_applications' => (int) ($applications->pending ?? 0),
            ];
        });
    }

    /**
     * @return array{postback_url: string, site_identifier: string, token_set: bool, catalog_url: ?string}
     */
    public function integrationFor(AffiliateSite $site): array
    {
        $prefix = mb_trim((string) config('affiliate-network.postbacks.prefix', 'api/affiliate-network'), '/');

        return [
            'postback_url' => rtrim((string) config('app.url'), '/').'/'.$prefix.'/conversions',
            'site_identifier' => $site->domain,
            'token_set' => ! empty($site->catalog_token_encrypted),
            'catalog_url' => $site->catalog_url,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateIntegration(User $user, string $siteId, array $data): AffiliateSite
    {
        return $this->asMerchant($user, function () use ($user, $siteId, $data): AffiliateSite {
            $site = $this->siteFor($user, $siteId);

            $catalogUrl = isset($data['catalog_url']) && is_string($data['catalog_url']) && mb_trim($data['catalog_url']) !== ''
                ? mb_trim($data['catalog_url'])
                : null;

            if ($catalogUrl !== null && filter_var($catalogUrl, FILTER_VALIDATE_URL) === false) {
                abort(422, 'The catalog URL must be a valid URL.');
            }

            $input = ['name' => $site->name, 'domain' => $site->domain, 'catalog_url' => $catalogUrl];

            if (isset($data['catalog_token']) && is_string($data['catalog_token']) && mb_trim($data['catalog_token']) !== '') {
                $input['catalog_token'] = mb_trim($data['catalog_token']);
            }

            return $this->updateSite->execute($site, $input);
        });
    }

    private function owns(User $user, AffiliateSite $site): bool
    {
        $config = OwnerScopeConfigFactory::forModelClass(AffiliateSite::class);

        return $site->getAttribute($config->ownerTypeColumn) === $user->getMorphClass()
            && (string) $site->getAttribute($config->ownerIdColumn) === (string) $user->getKey();
    }

    private function asMerchant(User $user, Closure $callback): mixed
    {
        return OwnerContext::withOwner($user, $callback);
    }
}
