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
    public function render(): mixed
    {
        $offers = app(AffiliateMarketplaceService::class)->publicOfferQuery();
        $offerIds = (clone $offers)->select('id');

        return view('livewire.landing-page', [
            'featuredOffers' => (clone $offers)->with(['site' => fn ($query) => $query->withoutOwnerScope()])->orderByDesc('is_featured')->orderByDesc('rate_base_bp')->orderBy('id')->limit(4)->get(),
            'earnerCount' => AffiliateOfferLink::query()->withoutOwnerScope()->whereIn('offer_id', $offerIds)->distinct()->count('affiliate_id'),
            'earningsMinor' => (int) NetworkConversionLeg::query()->withoutOwnerScope()->whereIn('offer_id', $offerIds)
                ->where('status', LegStatus::Posted)->where('commission_currency', 'MYR')->sum('payout_minor'),
            'offerCount' => $offers->count(),
        ])->layout('layouts.marketing');
    }

}
