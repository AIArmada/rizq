<?php

declare(strict_types=1);

namespace App\Services;

use AIArmada\AffiliateNetwork\Contracts\AffiliateIdentityResolver;
use AIArmada\AffiliateNetwork\Data\NetworkAffiliate;
use AIArmada\AffiliateNetwork\Data\ApplicationStatus;
use AIArmada\AffiliateNetwork\Data\OfferStatus;
use AIArmada\AffiliateNetwork\Data\OfferVisibility;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\AffiliateNetwork\Features\Attribution\Actions\CreateOfferLink;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\ApplyToOffer;
use AIArmada\AffiliateNetwork\Data\SiteStatus;
use AIArmada\CommerceSupport\Support\LikeSearch;
use Illuminate\Database\Eloquent\Builder;
use AIArmada\CommerceSupport\Support\PublicHandle;
use AIArmada\CommerceSupport\Support\OwnerContext;
use AIArmada\Contacting\Features\ContactMethods\Models\ContactMethod;
use AIArmada\Contacting\Features\SocialProfiles\Models\SocialProfile;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOfferCreative;
use AIArmada\AffiliateNetwork\Features\Attribution\Actions\CreateCreativeLink;
use AIArmada\AffiliateNetwork\Features\Attribution\Queries\CreativePayloadQuery;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class AffiliateMarketplaceService
{
    public function __construct(
        private readonly ApplyToOffer $applyToOffer,
        private readonly CreateOfferLink $links,
    ) {}

    /**
     * @return Collection<int, AffiliateOffer>
     */
    public function publicOffers(?string $search = null): Collection
    {
        return $this->publicOfferQuery($search)->with(['site', 'category', 'creatives.media'])->withCount('applications')->orderByDesc('is_featured')->orderByDesc('rate_base_bp')->get();
    }

    public function publicOfferQuery(?string $search = null): Builder
    {
        return AffiliateOffer::query()
            ->withoutOwnerScope()
            ->where('status', OfferStatus::Published)
            ->where('visibility', OfferVisibility::Public)
            ->whereSiteVerified()
            ->when($search, fn ($query, string $value) => $query->where(function ($inner) use ($value): void {
                $pattern = LikeSearch::contains($value);
                LikeSearch::whereLike($inner, 'name', $pattern);
                LikeSearch::orWhereLike($inner, 'description', $pattern);
            }));
    }

    /**
     * @return Collection<int, AffiliateSite>
     */
    public function publicSites(?string $search = null): Collection
    {
        return AffiliateSite::query()
            ->withoutOwnerScope()
            ->where('status', SiteStatus::Verified)
            ->whereNotNull('verified_at')
            ->when($search, fn ($query, string $value) => $query->where(function ($inner) use ($value): void {
                $pattern = LikeSearch::contains($value);
                LikeSearch::whereLike($inner, 'name', $pattern);
                LikeSearch::orWhereLike($inner, 'description', $pattern);
                LikeSearch::orWhereLike($inner, 'domain', $pattern);
            }))
            ->withCount(['offers' => fn ($query) => $query
                ->where('status', OfferStatus::Published)
                ->where('visibility', OfferVisibility::Public)])
            ->orderBy('name')
            ->get();
    }

    public function publicSite(string $siteId): AffiliateSite
    {
        return AffiliateSite::query()
            ->withoutOwnerScope()
            ->whereKey($siteId)
            ->where('status', SiteStatus::Verified)
            ->whereNotNull('verified_at')
            ->firstOrFail();
    }

    public function publicContactMethods(AffiliateSite $site): Collection
    {
        abort_unless($site->isVerified(), 404);

        return ContactMethod::query()->withoutOwnerScope()
            ->whereMorphedTo('contactable', $site)->public()->orderBy('sort_order')->get();
    }

    public function publicSocialProfiles(AffiliateSite $site): Collection
    {
        abort_unless($site->isVerified(), 404);

        return SocialProfile::query()->withoutOwnerScope()
            ->whereMorphedTo('socialable', $site)->public()->orderBy('sort_order')->get();
    }

    /**
     * @return Collection<int, AffiliateOffer>
     */
    public function publicOffersForSite(AffiliateSite $site): Collection
    {
        return $this->publicOfferQuery()
            ->where('site_id', $site->getKey())
            ->with(['site', 'category', 'creatives.media'])
            ->withCount('applications')
            ->orderByDesc('is_featured')
            ->orderByDesc('rate_base_bp')
            ->get();
    }

    public function publicOffer(string $offerId): AffiliateOffer
    {
        return AffiliateOffer::query()
            ->withoutOwnerScope()
            ->whereKey($offerId)
            ->where('status', OfferStatus::Published)
            ->where('visibility', OfferVisibility::Public)
            ->whereSiteVerified()
            ->with(['site', 'category', 'creatives.media'])
            ->firstOrFail();
    }

    /**
     * @param  iterable<string>  $offerIds
     * @return array<string, ApplicationStatus> Application status keyed by offer id.
     */
    public function applicationStatuses(string $affiliateId, iterable $offerIds): array
    {
        $ids = $offerIds instanceof Collection ? $offerIds->all() : [...$offerIds];

        if ($ids === []) {
            return [];
        }

        return AffiliateOfferApplication::query()
            ->where('affiliate_id', $affiliateId)
            ->whereIn('offer_id', $ids)
            ->get(['offer_id', 'status'])
            ->mapWithKeys(fn (AffiliateOfferApplication $application): array => [$application->offer_id => $application->status])
            ->all();
    }

    public function applyToOffer(string $affiliateId, string $offerId, ?string $reason = null): AffiliateOfferApplication
    {
        $offer = $this->resolveOffer($offerId);

        return $this->applyToOffer->execute((string) $offer->getKey(), $affiliateId, $reason);
    }

    public function ensureDefaultLink(string $affiliateId, string $offerId): AffiliateOfferLink
    {
        $offer = $this->resolveOffer($offerId);

        return OwnerContext::withOwner($offer->site()->withoutOwnerScope()->firstOrFail()->owner, function () use ($affiliateId, $offerId): AffiliateOfferLink {
            return (new User)->getConnection()->transaction(function () use ($affiliateId, $offerId): AffiliateOfferLink {
                User::query()->whereKey($affiliateId)->lockForUpdate()->firstOrFail();

                $existing = AffiliateOfferLink::query()->withoutOwnerScope()
                    ->where('affiliate_id', $affiliateId)
                    ->where('offer_id', $offerId)
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->first();

                return $existing ?? $this->links->execute($offerId, $affiliateId, [
                    'metadata' => ['created_from' => 'auto_default'],
                ]);
            });
        });
    }

    /**
     * @param  iterable<string>  $offerIds
     * @return array<string, string> Tracking URL keyed by offer id.
     */
    public function defaultLinkUrls(string $affiliateId, iterable $offerIds): array
    {
        $ids = $offerIds instanceof \Traversable ? iterator_to_array($offerIds) : array_values((array) $offerIds);

        if ($ids === []) {
            return [];
        }

        $urls = [];

        foreach (AffiliateOfferLink::query()->where('affiliate_id', $affiliateId)->whereIn('offer_id', $ids)->with('link')->orderBy('created_at')->orderBy('id')->get()->unique('offer_id') as $link) {
            $urls[(string) $link->offer_id] = $this->offerTrackingUrl($link);
        }

        return $urls;
    }

    public function generateUniqueHandle(string $name): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $handle = PublicHandle::generate($name);

            if (! User::query()->where('handle', $handle)->exists()) {
                return $handle;
            }
        }

        return 'creator-'.Str::lower(Str::random(24));
    }

    public function affiliateHandle(string $affiliateId): string
    {
        $affiliate = app(AffiliateIdentityResolver::class)->findAccessible($affiliateId);

        abort_unless($affiliate instanceof NetworkAffiliate, 404, 'Affiliate not found.');

        return $affiliate->handle;
    }

    public function createOfferLink(string $affiliateId, string $offerId, ?string $subId = null, ?string $customParameters = null, ?string $linkStyle = null, ?string $linkLabel = null): AffiliateOfferLink
    {
        $offer = $this->resolveOffer($offerId);
        $application = AffiliateOfferApplication::query()
            ->where('affiliate_id', $affiliateId)
            ->where('offer_id', $offer->getKey())
            ->where('status', ApplicationStatus::Approved)
            ->first();

        abort_unless($application instanceof AffiliateOfferApplication, 403, 'Apply and get approved before creating a link.');

        $options = [
            'sub_id' => $subId,
            'custom_parameters' => $customParameters,
            'link_label' => $linkLabel,
            'metadata' => ['created_from' => 'rizq_dashboard'],
        ];

        if (in_array($linkStyle, ['short', 'branded'], true)) {
            $options['link_style'] = $linkStyle;
        }

        return $this->links->execute((string) $offer->getKey(), $affiliateId, $options);
    }

    /**
     * @param  array<string, string>  $utms
     */
    public function buildUtmParameters(array $utms): ?string
    {
        $allowed = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

        $filtered = [];

        foreach ($allowed as $key) {
            $value = mb_trim((string) ($utms[$key] ?? ''));

            if ($value !== '') {
                $filtered[$key] = $value;
            }
        }

        return $filtered === [] ? null : http_build_query($filtered);
    }

    public function creativePayload(string $affiliateId, string $offerId, string $creativeId): array
    {
        $offer = $this->resolveOffer($offerId);

        abort_unless(AffiliateOfferCreative::query()->withoutOwnerScope()->whereKey($creativeId)->where('offer_id', $offer->getKey())->where('is_active', true)->exists(), 404);
        abort_unless(AffiliateOfferApplication::query()->withoutOwnerScope()->where('affiliate_id', $affiliateId)->where('offer_id', $offer->getKey())->where('status', ApplicationStatus::Approved)->exists(), 403);

        $link = app(CreateCreativeLink::class)->execute($creativeId, $affiliateId);

        return app(CreativePayloadQuery::class)->execute($creativeId, (string) $link->getKey());
    }

    public function offerTrackingUrl(AffiliateOfferLink $link): string
    {
        return $link->link->cloakedUrl();
    }

    private function resolveOffer(string $offerId): AffiliateOffer
    {
        return AffiliateOffer::query()
            ->withoutOwnerScope()
            ->whereKey($offerId)
            ->where('status', OfferStatus::Published)
            ->where('visibility', OfferVisibility::Public)
            ->whereSiteVerified()
            ->firstOrFail();
    }
}
