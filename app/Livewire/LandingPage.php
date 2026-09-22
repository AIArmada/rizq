<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Services\AffiliateMarketplaceService;
use Livewire\Component;

final class LandingPage extends Component
{
    public int $monthlyReferrals = 25;

    public int $averageOrderValue = 180;

    public function render(): mixed
    {
        $marketplace = app(AffiliateMarketplaceService::class);

        return view('livewire.landing-page', [
            'programs' => $marketplace->publicPrograms()->take(3),
            'estimatedEarnings' => $this->estimatedEarnings(),
        ])->layout('layouts.marketing');
    }

    public function estimatedEarnings(): string
    {
        $minor = $this->monthlyReferrals * $this->averageOrderValue * 100 * 0.1;

        return 'RM '.number_format($minor / 100, 0);
    }
}
