<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Support\ActionFailure;
use AIArmada\AffiliateNetwork\Data\OfferDiscoveryFilter;
use App\Services\AffiliateMarketplaceService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;

final class MarketplacePage extends Component
{
    #[Url(as: 'search', except: '')]
    public string $search = '';

    #[Url(as: 'category', except: '')]
    public string $categoryId = '';

    #[Url(as: 'currency', except: '')]
    public string $currency = '';

    #[Url(as: 'approval', except: '')]
    public string $approval = '';

    #[Url(as: 'min_rate', except: '')]
    public string $minRatePercent = '';

    #[Url(as: 'sort', except: 'featured')]
    public string $sort = 'featured';

    public ?string $message = null;

    public ?string $error = null;

    public ?string $createdLink = null;

    public function applyToOffer(string $offerId, AffiliateMarketplaceService $marketplace): void
    {
        $this->resetFeedback();

        try {
            $application = $marketplace->applyToOffer($this->affiliateId(), $offerId, 'I want to promote this offer.');
            $this->message = $application->isApproved() ? 'Offer approved. It is ready for a deep link.' : 'Application sent for review.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function createOfferLink(string $offerId, AffiliateMarketplaceService $marketplace): void
    {
        $this->resetFeedback();

        try {
            $link = $marketplace->createOfferLink($this->affiliateId(), $offerId);
            $this->createdLink = $marketplace->offerTrackingUrl($link);
            $this->message = 'Deep link created. Copy it into your next post.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    private function resetFeedback(): void
    {
        $this->message = null;
        $this->error = null;
        $this->createdLink = null;
    }

    public function render(): mixed
    {
        $marketplace = app(AffiliateMarketplaceService::class);
        $affiliateId = $this->affiliateId();

        $sort = in_array($this->sort, ['featured', 'highest_rate', 'newest', 'epc', 'conversion_rate'], true)
            ? $this->sort
            : 'featured';

        $minRateBp = $this->minRatePercent !== '' && is_numeric($this->minRatePercent)
            ? (int) round(((float) $this->minRatePercent) * 100)
            : null;

        $filter = new OfferDiscoveryFilter(
            categoryId: $this->categoryId !== '' ? $this->categoryId : null,
            search: $this->search !== '' ? $this->search : null,
            currency: $this->currency !== '' ? $this->currency : null,
            minRateBp: $minRateBp,
            requiresApproval: match ($this->approval) {
                'instant' => false,
                'manual' => true,
                default => null,
            },
            sort: $sort,
        );

        $offers = $marketplace->discoverOffers($filter);
        $metrics = $marketplace->offerMetrics($offers);
        $promotions = $offers
            ->mapWithKeys(fn ($offer): array => [(string) $offer->getKey() => $marketplace->activePromotion($offer)])
            ->all();

        return view('livewire.marketplace-page', [
            'affiliateId' => $affiliateId,
            'offers' => $offers,
            'applicationStatuses' => $marketplace->applicationStatuses($affiliateId, $offers->modelKeys()),
            'defaultLinks' => $marketplace->defaultLinkUrls($affiliateId, $offers->modelKeys()),
            'metrics' => $metrics,
            'promotions' => $promotions,
            'categories' => $marketplace->categories(),
            'currencies' => $marketplace->currencies(),
        ])->layout('layouts.app');
    }

    private function affiliateId(): string
    {
        return (string) Auth::user()->getKey();
    }
}
