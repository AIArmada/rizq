<?php

declare(strict_types=1);

namespace App\Services;

use AIArmada\AffiliateNetwork\Enums\ApplicationStatus;
use AIArmada\AffiliateNetwork\Enums\OfferStatus;
use AIArmada\AffiliateNetwork\Enums\OfferVisibility;
use AIArmada\AffiliateNetwork\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Services\OfferLinkService;
use AIArmada\AffiliateNetwork\Services\OfferManagementService;
use Illuminate\Support\Collection;

final class AffiliateMarketplaceService
{
    public function __construct(
        private readonly OfferManagementService $offers,
        private readonly OfferLinkService $links,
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
            ->with(['site', 'category'])
            ->withCount('applications')
            ->orderByDesc('is_featured')
            ->orderByDesc('rate_base_bp')
            ->get();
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

        return $this->offers->applyForOffer($offer, $affiliateId, $reason);
    }

    public function createOfferLink(string $affiliateId, string $offerId, ?string $subId = null): AffiliateOfferLink
    {
        $offer = $this->resolveOffer($offerId);
        $application = AffiliateOfferApplication::query()
            ->where('affiliate_id', $affiliateId)
            ->where('offer_id', $offer->getKey())
            ->where('status', ApplicationStatus::Approved)
            ->first();

        abort_unless($application instanceof AffiliateOfferApplication, 403, 'Apply and get approved before creating a link.');

        return $this->links->createLink($offer, $affiliateId, [
            'sub_id' => $subId,
            'metadata' => ['created_from' => 'rizq_dashboard'],
        ]);
    }

    public function offerTrackingUrl(AffiliateOfferLink $link): string
    {
        return $this->links->generateTrackingUrl($link);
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
