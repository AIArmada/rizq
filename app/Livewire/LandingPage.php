<?php

declare(strict_types=1);

namespace App\Livewire;

use AIArmada\AffiliateNetwork\Data\LegStatus;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\NetworkConversionLeg;
use App\Services\AffiliateMarketplaceService;
use Livewire\Component;

final class LandingPage extends Component
{
    public int $monthlyReferrals = 25;

    public int $averageOrderValue = 180;

    public function render(): mixed
    {
        $offers = app(AffiliateMarketplaceService::class)->publicOfferQuery();
        $offerIds = (clone $offers)->select('id');

        return view('livewire.landing-page', [
            'estimatedEarnings' => $this->estimatedEarnings(),
            'featuredOffers' => (clone $offers)->with(['site', 'category', 'creatives'])->orderByDesc('is_featured')->orderByDesc('rate_base_bp')->limit(4)->get(),
            'earnerCount' => AffiliateOfferLink::query()->whereIn('offer_id', $offerIds)->distinct()->count('affiliate_id'),
            'earningsMinor' => (int) NetworkConversionLeg::query()->whereIn('offer_id', $offerIds)
                ->where('status', LegStatus::Posted)->where('commission_currency', 'MYR')->sum('payout_minor'),
            'offerCount' => $offers->count(),
        ])->layout('layouts.marketing');
    }

    public function estimatedEarnings(): string
    {
        $minor = $this->monthlyReferrals * $this->averageOrderValue * 100 * 0.1;

        return 'RM '.number_format($minor / 100, 0);
    }
}
