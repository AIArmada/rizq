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
        $offers = app(AffiliateMarketplaceService::class)->publicOffers();

        return view('livewire.landing-page', [
            'estimatedEarnings' => $this->estimatedEarnings(),
            'featuredOffers' => $offers->take(4),
            'earnerCount' => AffiliateOfferLink::query()->whereIn('offer_id', $offers->modelKeys())->distinct()->count('affiliate_id'),
            'earningsMinor' => (int) NetworkConversionLeg::query()->whereIn('offer_id', $offers->modelKeys())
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
