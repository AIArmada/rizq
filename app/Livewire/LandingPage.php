<?php

declare(strict_types=1);

namespace App\Livewire;

use AIArmada\Affiliates\Models\Affiliate;
use AIArmada\Affiliates\Models\AffiliateConversion;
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
            'earnerCount' => Affiliate::query()->count(),
            'earningsMinor' => (int) AffiliateConversion::query()->sum('commission_minor'),
            'offerCount' => $offers->count(),
        ])->layout('layouts.marketing');
    }

    public function estimatedEarnings(): string
    {
        $minor = $this->monthlyReferrals * $this->averageOrderValue * 100 * 0.1;

        return 'RM '.number_format($minor / 100, 0);
    }
}
