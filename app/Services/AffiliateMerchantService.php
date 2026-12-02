<?php

declare(strict_types=1);

namespace App\Services;

use AIArmada\AffiliateNetwork\Contracts\AffiliateIdentityResolver;
use AIArmada\AffiliateNetwork\Data\ApplicationStatus;
use AIArmada\AffiliateNetwork\Data\OfferPerformanceMetrics;
use AIArmada\AffiliateNetwork\Features\Attribution\Actions\AssignOfferCoupon;
use AIArmada\AffiliateNetwork\Features\Attribution\Actions\RevokeOfferCoupon;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferCoupon;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Actions\SubmitOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Actions\UpdateOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Queries\OfferMetricsQuery;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\ApproveApplication;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\InviteAffiliateToOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\RejectApplication;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\RevokeOfferDeal;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\RevokeOfferInvitation;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\UpsertOfferDeal;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferDeal;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferInvitation;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\MerchantStatement;
use AIArmada\AffiliateNetwork\Features\Sites\Actions\RegisterSite;
use AIArmada\AffiliateNetwork\Features\Sites\Actions\RotateCatalogToken;
use AIArmada\AffiliateNetwork\Features\Sites\Actions\UpdateSite;
use AIArmada\AffiliateNetwork\Features\Sites\Actions\VerifySiteByStrategy;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\CommerceSupport\Support\OwnerContext;
use App\Models\User;
use Carbon\CarbonImmutable;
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
    /**
     * Offer fields merchants can change on a published offer.
     *
     * @var list<string>
     */
    private const array LIVE_OFFER_FIELDS = [
        'requires_approval',
        'allow_deep_linking',
        'fallback_url',
        'daily_conversion_cap',
        'monthly_conversion_cap',
        'total_conversion_cap',
        'per_affiliate_conversion_cap',
        'monthly_payout_cap_minor',
        'total_payout_cap_minor',
    ];

    /**
     * Extra offer fields merchants can change while the offer is still a draft.
     *
     * @var list<string>
     */
    private const array DRAFT_OFFER_FIELDS = [
        'name',
        'description',
        'terms',
        'landing_url',
        'rate_base_bp',
        'rate_fixed_minor',
        'currency',
        'cookie_days',
        'visibility',
        'locking_days',
        'restrictions',
        'active_promotions',
        'event_rates',
    ];

    public function __construct(
        private readonly RegisterSite $registerSite,
        private readonly UpdateSite $updateSite,
        private readonly SubmitOffer $submitOffer,
        private readonly UpdateOffer $updateOffer,
        private readonly ApproveApplication $approveApplication,
        private readonly RejectApplication $rejectApplication,
        private readonly VerifySiteByStrategy $verifySiteByStrategy,
        private readonly RotateCatalogToken $rotateCatalogToken,
        private readonly OfferMetricsQuery $offerMetrics,
        private readonly InviteAffiliateToOffer $inviteAffiliateToOffer,
        private readonly RevokeOfferInvitation $revokeOfferInvitation,
        private readonly UpsertOfferDeal $upsertOfferDeal,
        private readonly RevokeOfferDeal $revokeOfferDeal,
        private readonly AssignOfferCoupon $assignOfferCoupon,
        private readonly RevokeOfferCoupon $revokeOfferCoupon,
        private readonly AffiliateIdentityResolver $identities,
    ) {}

    /**
     * @return Collection<int, AffiliateSite>
     */
    public function sitesFor(User $user): Collection
    {
        return $this->asMerchant($user, fn (): Collection => AffiliateSite::query()
            ->where('owner_type', $user->getMorphClass())
            ->where('owner_id', $user->getKey())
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
     * @return array<string, mixed>
     */
    public function verificationInstructions(User $user, string $siteId, string $method): array
    {
        return $this->asMerchant($user, fn (): array => $this->verifySiteByStrategy->getInstructions(
            $this->siteFor($user, $siteId),
            $method,
        ));
    }

    public function verifySite(User $user, string $siteId, string $method): AffiliateSite
    {
        return $this->asMerchant($user, fn (): AffiliateSite => $this->verifySiteByStrategy->execute(
            $this->siteFor($user, $siteId),
            $method,
        ));
    }

    /**
     * @return Collection<int, AffiliateOffer>
     */
    public function offersForSite(User $user, AffiliateSite $site): Collection
    {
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

            $this->siteFor($user, (string) $offer->site_id);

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
     * Merchants may always adjust the operational controls that protect their
     * budget; every term that defines the deal is limited to drafts so live
     * terms cannot change after affiliates join.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateOffer(User $user, string $offerId, array $data): AffiliateOffer
    {
        return $this->asMerchant($user, function () use ($user, $offerId, $data): AffiliateOffer {
            $offer = $this->offerFor($user, $offerId);

            $allowed = self::LIVE_OFFER_FIELDS;

            if ($offer->isDraft()) {
                $allowed = array_merge($allowed, self::DRAFT_OFFER_FIELDS);
            }

            return $this->updateOffer->execute($offer, Arr::only($data, $allowed));
        });
    }

    public function offerMetric(User $user, AffiliateOffer $offer, int $windowDays = 30): OfferPerformanceMetrics
    {
        return $this->asMerchant($user, fn (): OfferPerformanceMetrics => $this->offerMetrics->forOffer(
            $this->offerFor($user, (string) $offer->getKey())->toRecord(),
            $windowDays,
        ));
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
        return $this->asMerchant($user, function () use ($offer): array {
            $totals = AffiliateOfferLink::query()
                ->where('offer_id', $offer->getKey())
                ->selectRaw('coalesce(sum(clicks), 0) as clicks, coalesce(sum(conversions), 0) as conversions, coalesce(sum(revenue), 0) as revenue_minor, count(*) as links')
                ->first();

            $applications = AffiliateOfferApplication::query()->where('offer_id', $offer->getKey());

            return [
                'clicks' => (int) ($totals->clicks ?? 0),
                'conversions' => (int) ($totals->conversions ?? 0),
                'revenue_minor' => (int) ($totals->revenue_minor ?? 0),
                'links' => (int) ($totals->links ?? 0),
                'applications' => (clone $applications)->count(),
                'pending_applications' => (clone $applications)->where('status', ApplicationStatus::Pending)->count(),
            ];
        });
    }

    /**
     * @return array{postback_url: string, void_url: string, adjust_url: string, site_identifier: string, token_set: bool, catalog_url: ?string}
     */
    public function integrationFor(AffiliateSite $site): array
    {
        $prefix = mb_trim((string) config('affiliate-network.postbacks.prefix', 'api/affiliate-network'), '/');
        $base = rtrim((string) config('app.url'), '/').'/'.$prefix;

        return [
            'postback_url' => $base.'/conversions',
            'void_url' => $base.'/conversions/void',
            'adjust_url' => $base.'/conversions/adjust',
            'site_identifier' => $site->domain,
            'token_set' => ! empty($site->catalog_token_encrypted),
            'catalog_url' => $site->catalog_url,
        ];
    }

    public function rotateCatalogToken(User $user, string $siteId): string
    {
        return $this->asMerchant($user, fn (): string => $this->rotateCatalogToken->execute(
            $this->siteFor($user, $siteId),
        ));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateIntegration(User $user, string $siteId, array $data): AffiliateSite
    {
        return $this->asMerchant($user, function () use ($user, $siteId, $data): AffiliateSite {
            $site = $this->siteFor($user, $siteId);

            $payload = [
                'name' => $site->name,
                'domain' => $site->domain,
                'description' => $site->description,
                'status' => $site->status,
                'catalog_url' => isset($data['catalog_url']) && is_string($data['catalog_url']) && mb_trim($data['catalog_url']) !== ''
                    ? mb_trim($data['catalog_url'])
                    : null,
            ];

            if (isset($data['catalog_token']) && is_string($data['catalog_token']) && mb_trim($data['catalog_token']) !== '') {
                $payload['catalog_token'] = mb_trim($data['catalog_token']);
            }

            return $this->updateSite->execute($site, $payload);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSettlementSettings(User $user, string $siteId, array $data): AffiliateSite
    {
        return $this->asMerchant($user, function () use ($user, $siteId, $data): AffiliateSite {
            $site = $this->siteFor($user, $siteId);

            $payload = [
                'name' => $site->name,
                'domain' => $site->domain,
                'description' => $site->description,
                'status' => $site->status,
                'catalog_url' => $site->catalog_url,
                'default_locking_days' => max(0, (int) ($data['default_locking_days'] ?? $site->default_locking_days)),
                'require_settled_for_payout' => (bool) ($data['require_settled_for_payout'] ?? $site->require_settled_for_payout),
                'monthly_spend_cap_minor' => $this->nullableMinor($data['monthly_spend_cap_minor'] ?? $site->monthly_spend_cap_minor),
                'budget_currency' => $this->nullableCurrency($data['budget_currency'] ?? $site->budget_currency),
            ];

            return $this->updateSite->execute($site, $payload);
        });
    }

    /**
     * @return Collection<int, MerchantStatement>
     */
    public function statementsForSite(User $user, AffiliateSite $site): Collection
    {
        return $this->asMerchant($user, function () use ($user, $site): Collection {
            $owned = $this->siteFor($user, (string) $site->getKey());

            return MerchantStatement::query()
                ->where('site_id', $owned->getKey())
                ->orderByDesc('period_end')
                ->orderByDesc('created_at')
                ->get();
        });
    }

    /**
     * @return Collection<int, AffiliateOfferInvitation>
     */
    public function invitationsForOffer(User $user, string $offerId): Collection
    {
        return $this->asMerchant($user, function () use ($user, $offerId): Collection {
            $offer = $this->offerFor($user, $offerId);

            return AffiliateOfferInvitation::query()
                ->where('offer_id', $offer->getKey())
                ->orderByDesc('created_at')
                ->get();
        });
    }

    public function inviteToOffer(
        User $user,
        string $offerId,
        ?string $affiliateEmail = null,
        bool $autoApprove = true,
        ?CarbonImmutable $expiresAt = null,
    ): AffiliateOfferInvitation {
        return $this->asMerchant($user, function () use ($user, $offerId, $affiliateEmail, $autoApprove, $expiresAt): AffiliateOfferInvitation {
            $offer = $this->offerFor($user, $offerId);

            $affiliateId = null;
            $email = $affiliateEmail !== null ? mb_strtolower(mb_trim($affiliateEmail)) : '';

            if ($email !== '') {
                $affiliateId = $this->identities->findIdForVerifiedEmail($email);

                abort_if($affiliateId === null, 422, 'Affiliate email not found.');
            }

            return $this->inviteAffiliateToOffer->execute(
                offerId: (string) $offer->getKey(),
                affiliateId: $affiliateId,
                invitedBy: (string) $user->getKey(),
                expiresAt: $expiresAt,
                autoApprove: $autoApprove,
            );
        });
    }

    public function revokeInvitation(User $user, string $offerId, string $invitationId): AffiliateOfferInvitation
    {
        return $this->asMerchant($user, function () use ($user, $offerId, $invitationId): AffiliateOfferInvitation {
            $offer = $this->offerFor($user, $offerId);

            $invitation = AffiliateOfferInvitation::query()
                ->where('offer_id', $offer->getKey())
                ->whereKey($invitationId)
                ->first();

            abort_unless($invitation instanceof AffiliateOfferInvitation, 404);

            return $this->revokeOfferInvitation->execute($invitation);
        });
    }

    /**
     * @return Collection<int, AffiliateOfferDeal>
     */
    public function dealsForOffer(User $user, string $offerId): Collection
    {
        return $this->asMerchant($user, function () use ($user, $offerId): Collection {
            $offer = $this->offerFor($user, $offerId);

            return AffiliateOfferDeal::query()
                ->where('offer_id', $offer->getKey())
                ->orderByDesc('created_at')
                ->get();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function upsertDeal(User $user, string $offerId, string $affiliateEmail, array $data): AffiliateOfferDeal
    {
        return $this->asMerchant($user, function () use ($user, $offerId, $affiliateEmail, $data): AffiliateOfferDeal {
            $offer = $this->offerFor($user, $offerId);

            $affiliateId = $this->identities->findIdForVerifiedEmail(mb_strtolower(mb_trim($affiliateEmail)));

            abort_if($affiliateId === null, 422, 'Affiliate email not found.');

            return $this->upsertOfferDeal->execute(
                (string) $offer->getKey(),
                $affiliateId,
                $data,
            );
        });
    }

    public function revokeDeal(User $user, string $offerId, string $dealId): AffiliateOfferDeal
    {
        return $this->asMerchant($user, function () use ($user, $offerId, $dealId): AffiliateOfferDeal {
            $offer = $this->offerFor($user, $offerId);

            $deal = AffiliateOfferDeal::query()
                ->where('offer_id', $offer->getKey())
                ->whereKey($dealId)
                ->first();

            abort_unless($deal instanceof AffiliateOfferDeal, 404);

            return $this->revokeOfferDeal->execute($deal);
        });
    }

    /**
     * @return Collection<int, AffiliateOfferCoupon>
     */
    public function couponsForOffer(User $user, string $offerId): Collection
    {
        return $this->asMerchant($user, function () use ($user, $offerId): Collection {
            $offer = $this->offerFor($user, $offerId);

            return AffiliateOfferCoupon::query()
                ->where('offer_id', $offer->getKey())
                ->orderByDesc('created_at')
                ->get();
        });
    }

    public function assignCoupon(
        User $user,
        string $offerId,
        string $affiliateEmail,
        string $code,
        ?CarbonImmutable $endsAt = null,
    ): AffiliateOfferCoupon {
        return $this->asMerchant($user, function () use ($user, $offerId, $affiliateEmail, $code, $endsAt): AffiliateOfferCoupon {
            $offer = $this->offerFor($user, $offerId);

            $affiliateId = $this->identities->findIdForVerifiedEmail(mb_strtolower(mb_trim($affiliateEmail)));

            abort_if($affiliateId === null, 422, 'Affiliate email not found.');

            return $this->assignOfferCoupon->execute(
                (string) $offer->getKey(),
                $affiliateId,
                $code,
                null,
                $endsAt,
            );
        });
    }

    public function revokeCoupon(User $user, string $offerId, string $couponId): void
    {
        $this->asMerchant($user, function () use ($user, $offerId, $couponId): bool {
            $offer = $this->offerFor($user, $offerId);

            $coupon = AffiliateOfferCoupon::query()
                ->where('offer_id', $offer->getKey())
                ->whereKey($couponId)
                ->first();

            abort_unless($coupon instanceof AffiliateOfferCoupon, 404);

            $this->revokeOfferCoupon->execute((string) $coupon->getKey());

            return true;
        });
    }

    private function owns(User $user, AffiliateSite $site): bool
    {
        return $site->owner_type === $user->getMorphClass()
            && (string) $site->owner_id === (string) $user->getKey();
    }

    private function nullableMinor(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? max(0, (int) $value) : null;
    }

    private function nullableCurrency(mixed $value): ?string
    {
        if (! is_string($value) || mb_trim($value) === '') {
            return null;
        }

        return mb_strtoupper(mb_trim($value));
    }

    /**
     * Public display records for the affiliate ids referenced by offer
     * invitations, deals, and coupons. The network stores affiliates as
     * opaque ids; this app resolves them against its user directory.
     *
     * @param  iterable<string|null>  $affiliateIds
     * @return array<string, User>
     */
    public function affiliateDirectory(iterable $affiliateIds): array
    {
        $ids = collect($affiliateIds)
            ->filter(fn (mixed $id): bool => is_string($id) && $id !== '')
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return [];
        }

        return User::query()
            ->whereIn((new User)->getKeyName(), $ids)
            ->get()
            ->keyBy(fn (User $affiliate): string => (string) $affiliate->getKey())
            ->all();
    }

    private function asMerchant(User $user, Closure $callback): mixed
    {
        return OwnerContext::withOwner($user, $callback);
    }
}
