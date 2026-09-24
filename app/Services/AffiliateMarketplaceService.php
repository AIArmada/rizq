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
use AIArmada\Affiliates\Models\Affiliate;
use AIArmada\Affiliates\Models\AffiliateProgram;
use AIArmada\Affiliates\Models\AffiliateProgramMembership;
use AIArmada\Affiliates\Services\ProgramService;
use Illuminate\Support\Collection;

final class AffiliateMarketplaceService
{
    public function __construct(
        private readonly ProgramService $programs,
        private readonly OfferManagementService $offers,
        private readonly OfferLinkService $links,
    ) {}

    /**
     * @return Collection<int, AffiliateProgram>
     */
    public function publicPrograms(?string $search = null): Collection
    {
        return AffiliateProgram::query()
            ->active()
            ->public()
            ->when($search, fn ($query, string $value) => $query->where(function ($inner) use ($value): void {
                $inner->where('name', 'like', '%'.$value.'%')
                    ->orWhere('description', 'like', '%'.$value.'%');
            }))
            ->withCount(['affiliates', 'memberships'])
            ->with('tiers')
            ->orderByDesc('default_commission_rate_basis_points')
            ->get();
    }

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

    public function joinProgram(Affiliate $affiliate, string $programId): AffiliateProgramMembership
    {
        $program = AffiliateProgram::query()->whereKey($programId)->firstOrFail();

        return $this->programs->joinProgram($affiliate, $program);
    }

    public function membership(Affiliate $affiliate, string $programId): ?AffiliateProgramMembership
    {
        return AffiliateProgramMembership::query()
            ->where('affiliate_id', $affiliate->getKey())
            ->where('program_id', $programId)
            ->first();
    }

    /**
     * @param  iterable<string>  $programIds
     * @return array<string, true> Joined program ids.
     */
    public function joinedProgramIds(Affiliate $affiliate, iterable $programIds): array
    {
        $ids = $programIds instanceof Collection ? $programIds->all() : [...$programIds];

        if ($ids === []) {
            return [];
        }

        return AffiliateProgramMembership::query()
            ->where('affiliate_id', $affiliate->getKey())
            ->whereIn('program_id', $ids)
            ->pluck('program_id')
            ->mapWithKeys(fn (string $id): array => [$id => true])
            ->all();
    }

    /**
     * @param  iterable<string>  $offerIds
     * @return array<string, ApplicationStatus> Application status keyed by offer id.
     */
    public function applicationStatuses(Affiliate $affiliate, iterable $offerIds): array
    {
        $ids = $offerIds instanceof Collection ? $offerIds->all() : [...$offerIds];

        if ($ids === []) {
            return [];
        }

        return AffiliateOfferApplication::query()
            ->where('affiliate_id', $affiliate->getKey())
            ->whereIn('offer_id', $ids)
            ->get(['offer_id', 'status'])
            ->mapWithKeys(fn (AffiliateOfferApplication $application): array => [$application->offer_id => $application->status])
            ->all();
    }

    public function applyToOffer(Affiliate $affiliate, string $offerId, ?string $reason = null): AffiliateOfferApplication
    {
        $offer = $this->resolveOffer($offerId);

        return $this->offers->applyForOffer($offer, (string) $affiliate->getKey(), $reason);
    }

    public function createOfferLink(Affiliate $affiliate, string $offerId, ?string $subId = null): AffiliateOfferLink
    {
        $offer = $this->resolveOffer($offerId);
        $application = AffiliateOfferApplication::query()
            ->where('affiliate_id', $affiliate->getKey())
            ->where('offer_id', $offer->getKey())
            ->where('status', ApplicationStatus::Approved)
            ->first();

        abort_unless($application instanceof AffiliateOfferApplication, 403, 'Apply and get approved before creating a link.');

        return $this->links->createLink($offer, (string) $affiliate->getKey(), [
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
