<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Services\AffiliateDashboardService;
use App\Services\AffiliateMarketplaceService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Throwable;

final class AffiliateDashboardPage extends Component
{
    public string $offerSearch = '';

    public string $linkCampaign = '';

    public int $trendDays = 7;

    public ?string $createdLink = null;

    public ?string $message = null;

    public ?string $error = null;

    public function applyToOffer(string $offerId, AffiliateMarketplaceService $marketplace): void
    {
        $this->resetFeedback();

        try {
            $application = $marketplace->applyToOffer($this->affiliateId(), $offerId, 'I want to share this with my audience.');
            $this->message = $application->isApproved()
                ? 'Approved. You can generate your offer link now.'
                : 'Application sent. We will notify you when the merchant reviews it.';
        } catch (Throwable $exception) {
            $this->error = $exception->getMessage();
        }
    }

    public function createOfferLink(string $offerId, AffiliateMarketplaceService $marketplace): void
    {
        $this->resetFeedback();

        try {
            $link = $marketplace->createOfferLink($this->affiliateId(), $offerId, $this->linkCampaign ?: null);
            $this->createdLink = $marketplace->offerTrackingUrl($link);
            $this->message = 'Deep link created. Copy it into your next post.';
        } catch (Throwable $exception) {
            $this->error = $exception->getMessage();
        }
    }

    public function render(): mixed
    {
        $dashboard = app(AffiliateDashboardService::class);
        $marketplace = app(AffiliateMarketplaceService::class);
        $affiliateId = $this->affiliateId();

        $trendDays = in_array($this->trendDays, [7, 30], true) ? $this->trendDays : 7;

        return view('livewire.affiliate-dashboard-page', [
            'affiliateId' => $affiliateId,
            'summary' => $dashboard->summary($affiliateId),
            'trend' => $dashboard->clicksTrend($affiliateId, $trendDays),
            'trendDays' => $trendDays,
            'links' => $dashboard->links($affiliateId),
            'offers' => $marketplace->publicOffers($this->offerSearch),
        ])->layout('layouts.app');
    }

    private function affiliateId(): string
    {
        return (string) Auth::user()->getKey();
    }

    private function resetFeedback(): void
    {
        $this->message = null;
        $this->error = null;
        $this->createdLink = null;
    }
}
