<?php

declare(strict_types=1);

namespace App\Services;

use AIArmada\AffiliateNetwork\Contracts\AffiliateIdentityResolver;
use AIArmada\AffiliateNetwork\Data\ApplicationStatus;
use AIArmada\AffiliateNetwork\Data\CreativeType;
use AIArmada\AffiliateNetwork\Data\NetworkAffiliate;
use AIArmada\AffiliateNetwork\Data\OfferDiscoveryFilter;
use AIArmada\AffiliateNetwork\Data\OfferPerformanceMetrics;
use AIArmada\AffiliateNetwork\Data\OfferStatus;
use AIArmada\AffiliateNetwork\Data\OfferVisibility;
use AIArmada\AffiliateNetwork\Data\SiteStatus;
use AIArmada\AffiliateNetwork\Features\Attribution\Actions\CreateOfferLink;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferCoupon;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Api\OfferRecord;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOfferCategory;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOfferCreative;
use AIArmada\AffiliateNetwork\Features\Catalog\Queries\EvaluateActivePromotion;
use AIArmada\AffiliateNetwork\Features\Catalog\Queries\OfferDiscoveryQuery;
use AIArmada\AffiliateNetwork\Features\Catalog\Queries\OfferMetricsQuery;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\AcceptOfferInvitation;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\ApplyToOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferDeal;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferInvitation;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\CommerceSupport\Support\PublicHandle;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;

final class AffiliateMarketplaceService
{
    public function __construct(
        private readonly ApplyToOffer $applyToOffer,
        private readonly CreateOfferLink $createOfferLink,
        private readonly AcceptOfferInvitation $acceptOfferInvitation,
        private readonly OfferDiscoveryQuery $discovery,
        private readonly OfferMetricsQuery $metrics,
        private readonly EvaluateActivePromotion $promotions,
    ) {}

    /**
     * @return Collection<int, AffiliateOffer>
     */
    public function publicOffers(?string $search = null): Collection
    {
        return AffiliateOffer::query()
            ->withoutOwnerScope()
            ->where('status', OfferStatus::Published)
            ->where('visibility', OfferVisibility::Public)
            ->whereSiteVerified()
            ->when($search, fn ($query, string $value) => $query->where(function ($inner) use ($value): void {
                $inner->where('name', 'like', '%'.$value.'%')
                    ->orWhere('description', 'like', '%'.$value.'%');
            }))
            ->with(['site', 'category', 'creatives'])
            ->withCount('applications')
            ->orderByDesc('is_featured')
            ->orderByDesc('rate_base_bp')
            ->get();
    }

    /**
     * @return Collection<int, AffiliateOffer>
     */
    public function discoverOffers(OfferDiscoveryFilter $filter): Collection
    {
        $records = $this->discovery->execute($filter);

        if ($records === []) {
            return new EloquentCollection;
        }

        $ids = array_map(static fn (OfferRecord $record): string => $record->id, $records);

        $offers = AffiliateOffer::query()
            ->withoutOwnerScope()
            ->whereIn('id', $ids)
            ->with(['site', 'category', 'creatives'])
            ->withCount('applications')
            ->get()
            ->keyBy(static fn (AffiliateOffer $offer): string => (string) $offer->getKey());

        return new EloquentCollection(collect($records)
            ->map(static fn (OfferRecord $record): ?AffiliateOffer => $offers->get($record->id))
            ->filter(static fn (?AffiliateOffer $offer): bool => $offer instanceof AffiliateOffer)
            ->values()
            ->all());
    }

    /**
     * @return Collection<int, AffiliateOfferCategory>
     */
    public function categories(): Collection
    {
        return AffiliateOfferCategory::query()
            ->withoutOwnerScope()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return list<string>
     */
    public function currencies(): array
    {
        return AffiliateOffer::query()
            ->withoutOwnerScope()
            ->where('status', OfferStatus::Published)
            ->where('visibility', OfferVisibility::Public)
            ->whereSiteVerified()
            ->whereNotNull('currency')
            ->where('currency', '!=', '')
            ->distinct()
            ->orderBy('currency')
            ->pluck('currency')
            ->map(static fn (mixed $currency): string => (string) $currency)
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, AffiliateOffer>  $offers
     * @return array<string, OfferPerformanceMetrics>
     */
    public function offerMetrics(Collection $offers, int $windowDays = 30): array
    {
        $records = $offers
            ->map(static fn (AffiliateOffer $offer): OfferRecord => $offer->toRecord())
            ->values()
            ->all();

        return $this->metrics->batch($records, $windowDays);
    }

    public function offerMetric(AffiliateOffer $offer, int $windowDays = 30): OfferPerformanceMetrics
    {
        return $this->metrics->forOffer($offer->toRecord(), $windowDays);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function activePromotion(AffiliateOffer $offer): ?array
    {
        return $this->promotions->evaluate($offer->toRecord(), CarbonImmutable::now());
    }

    /**
     * @return Collection<int, AffiliateOfferCoupon>
     */
    public function couponsForOffer(string $affiliateId, string $offerId): Collection
    {
        $now = CarbonImmutable::now();

        return AffiliateOfferCoupon::query()
            ->withoutOwnerScope()
            ->where('affiliate_id', $affiliateId)
            ->where('offer_id', $offerId)
            ->where('is_active', true)
            ->where(function ($query) use ($now): void {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            })
            ->with('offer')
            ->latest()
            ->get();
    }

    public function dealForOffer(string $affiliateId, string $offerId): ?AffiliateOfferDeal
    {
        $now = CarbonImmutable::now();

        return AffiliateOfferDeal::query()
            ->withoutOwnerScope()
            ->where('affiliate_id', $affiliateId)
            ->where('offer_id', $offerId)
            ->where('is_active', true)
            ->where(function ($query) use ($now): void {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            })
            ->with('offer')
            ->latest()
            ->first();
    }

    public function findActiveInvitation(string $token, string $affiliateId): ?AffiliateOfferInvitation
    {
        if ($token === '') {
            return null;
        }

        $invitation = AffiliateOfferInvitation::query()
            ->withoutOwnerScope()
            ->where('token', $token)
            ->with('offer.site')
            ->first();

        if (! $invitation instanceof AffiliateOfferInvitation || ! $invitation->isActive()) {
            return null;
        }

        if ($invitation->affiliate_id !== null && (string) $invitation->affiliate_id !== $affiliateId) {
            return null;
        }

        return $invitation;
    }

    public function acceptInvitation(string $token, string $affiliateId): AffiliateOfferApplication
    {
        if (! $this->findActiveInvitation($token, $affiliateId) instanceof AffiliateOfferInvitation) {
            $existing = AffiliateOfferInvitation::query()
                ->withoutOwnerScope()
                ->where('token', $token)
                ->first();

            abort_if(
                $existing instanceof AffiliateOfferInvitation && $existing->isActive(),
                403,
                'This invitation belongs to another creator.',
            );

            abort(404, 'Invitation is no longer valid.');
        }

        return $this->acceptOfferInvitation->execute($token, $affiliateId);
    }

    public function accessibleOffer(string $offerId, string $affiliateId, ?string $invitationToken = null): AffiliateOffer
    {
        $offer = AffiliateOffer::query()
            ->withoutOwnerScope()
            ->whereKey($offerId)
            ->where('status', OfferStatus::Published)
            ->whereSiteVerified()
            ->with(['site', 'category', 'creatives'])
            ->first();

        abort_unless($offer instanceof AffiliateOffer, 404);

        if ($offer->visibility === OfferVisibility::Public) {
            return $offer;
        }

        $hasApplication = AffiliateOfferApplication::query()
            ->where('offer_id', $offer->getKey())
            ->where('affiliate_id', $affiliateId)
            ->exists();

        if ($hasApplication) {
            return $offer;
        }

        $invitation = $this->findActiveInvitation((string) $invitationToken, $affiliateId);

        if ($invitation instanceof AffiliateOfferInvitation && (string) $invitation->offer_id === (string) $offer->getKey()) {
            return $offer;
        }

        abort(404);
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
                $inner->where('name', 'like', '%'.$value.'%')
                    ->orWhere('description', 'like', '%'.$value.'%')
                    ->orWhere('domain', 'like', '%'.$value.'%');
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

    /**
     * @return Collection<int, AffiliateOffer>
     */
    public function publicOffersForSite(AffiliateSite $site): Collection
    {
        return $this->publicOffers()->where('site_id', $site->getKey())->values();
    }

    public function publicOffer(string $offerId): AffiliateOffer
    {
        return AffiliateOffer::query()
            ->withoutOwnerScope()
            ->whereKey($offerId)
            ->where('status', OfferStatus::Published)
            ->where('visibility', OfferVisibility::Public)
            ->whereSiteVerified()
            ->with(['site', 'category', 'creatives'])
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

    public function applyToOffer(string $affiliateId, string $offerId, ?string $reason = null, ?string $invitationToken = null): AffiliateOfferApplication
    {
        $offer = $this->accessibleOffer($offerId, $affiliateId, $invitationToken);

        return $this->applyToOffer->execute((string) $offer->getKey(), $affiliateId, $reason, $invitationToken);
    }

    public function ensureDefaultLink(string $affiliateId, string $offerId): AffiliateOfferLink
    {
        $existing = AffiliateOfferLink::query()
            ->where('affiliate_id', $affiliateId)
            ->where('offer_id', $offerId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->first();

        if ($existing instanceof AffiliateOfferLink) {
            return $existing;
        }

        return $this->createOfferLink->execute((string) $this->accessibleOffer($offerId, $affiliateId)->getKey(), $affiliateId, [
            'metadata' => ['created_from' => 'auto_default'],
        ]);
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

    public function createOfferLink(string $affiliateId, string $offerId, ?string $subId = null, ?string $customParameters = null, ?string $linkStyle = null, ?string $linkLabel = null, ?string $subId2 = null, ?string $subId3 = null): AffiliateOfferLink
    {
        $offer = $this->accessibleOffer($offerId, $affiliateId);
        $application = AffiliateOfferApplication::query()
            ->where('affiliate_id', $affiliateId)
            ->where('offer_id', $offer->getKey())
            ->where('status', ApplicationStatus::Approved)
            ->first();

        abort_unless($application instanceof AffiliateOfferApplication, 403, 'Apply and get approved before creating a link.');

        $options = [
            'sub_id' => $subId,
            'sub_id_2' => $subId2,
            'sub_id_3' => $subId3,
            'custom_parameters' => $customParameters,
            'link_label' => $linkLabel,
            'metadata' => ['created_from' => 'rizq_dashboard'],
        ];

        if (in_array($linkStyle, ['short', 'branded'], true)) {
            $options['link_style'] = $linkStyle;
        }

        return $this->createOfferLink->execute((string) $offer->getKey(), $affiliateId, $options);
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

    public function offerTrackingUrl(AffiliateOfferLink $link): string
    {
        $tracked = $link->link ?? $link->link()->withoutOwnerScope()->first();

        if ($tracked === null) {
            throw new RuntimeException('Offer link has no tracked link.');
        }

        return $tracked->cloakedUrl();
    }

    public function creativeEmbedCode(AffiliateOfferCreative $creative, string $trackingUrl): ?string
    {
        $url = htmlspecialchars($trackingUrl, ENT_QUOTES, 'UTF-8');
        $name = htmlspecialchars((string) $creative->name, ENT_QUOTES, 'UTF-8');

        return match ($creative->type) {
            CreativeType::Banner, CreativeType::Image => $creative->getAssetUrl() === null
                ? $this->anchorEmbed($url, $name)
                : sprintf(
                    '<a href="%s" rel="sponsored"><img src="%s" alt="%s"></a>',
                    $url,
                    htmlspecialchars((string) $creative->getAssetUrl(), ENT_QUOTES, 'UTF-8'),
                    $name,
                ),
            CreativeType::Html, CreativeType::Email => $this->htmlEmbed($creative->html_code, $url),
            default => $this->anchorEmbed($url, $name),
        };
    }

    private function htmlEmbed(?string $html, string $trackingUrl): ?string
    {
        if ($html === null || mb_trim($html) === '') {
            return null;
        }

        return str_replace('{{tracking_url}}', $trackingUrl, $html);
    }

    private function anchorEmbed(string $trackingUrl, string $label): string
    {
        return sprintf('<a href="%s" rel="sponsored">%s</a>', $trackingUrl, $label);
    }
}
