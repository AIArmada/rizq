<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Services\AffiliateDashboardService;
use App\Services\AffiliateMarketplaceService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\Attributes\Locked;

final class MarketplaceOfferPage extends Component
{
    #[Locked]
    public string $offerId = '';

    public string $linkCampaign = '';

    public string $linkStyle = 'short';

    public string $linkLabel = '';

    public string $utm_source = '';

    public string $utm_medium = '';

    public string $utm_campaign = '';

    public string $utm_term = '';

    public string $utm_content = '';

    public ?string $message = null;

    public ?string $error = null;

    public ?string $createdLink = null;

    #[Locked]
    public array $creativeEmbeds = [];

    public function mount(string $offer, AffiliateMarketplaceService $marketplace): void
    {
        $this->offerId = (string) $marketplace->publicOffer($offer)->getKey();
    }

    public function applyToOffer(string $offerId, AffiliateMarketplaceService $marketplace): void
    {
        $this->resetFeedback();

        try {
            $application = $marketplace->applyToOffer($this->affiliateId(), $offerId, 'I want to promote this offer.');
            $this->message = $application->isApproved() ? 'Offer approved. It is ready for a deep link.' : 'Application sent for review.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = $exception->getMessage();
        }
    }

    public function createOfferLink(string $offerId, AffiliateMarketplaceService $marketplace): void
    {
        $this->resetFeedback();

        try {
            $link = $marketplace->createOfferLink(
                $this->affiliateId(),
                $offerId,
                $this->linkCampaign ?: null,
                $marketplace->buildUtmParameters([
                    'utm_source' => $this->utm_source,
                    'utm_medium' => $this->utm_medium,
                    'utm_campaign' => $this->utm_campaign,
                    'utm_term' => $this->utm_term,
                    'utm_content' => $this->utm_content,
                ]),
                $this->linkStyle === 'branded' ? 'branded' : null,
                $this->linkStyle === 'branded' && $this->linkLabel !== '' ? mb_substr($this->linkLabel, 0, 60) : null
            );
            $this->createdLink = $marketplace->offerTrackingUrl($link);
            $this->message = 'Deep link created. Copy it into your next post.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = $exception->getMessage();
        }
    }

    public function createCreativeLink(string $creativeId, AffiliateMarketplaceService $marketplace): void
    {
        $this->resetFeedback();

        try {
            if (array_key_exists($creativeId, $this->creativeEmbeds)) {
                return;
            }

            $payload = $marketplace->creativePayload($this->affiliateId(), $this->offerId, $creativeId);
            $this->creativeEmbeds[$creativeId] = $payload['embed_code'];
        } catch (\Throwable $exception) {
            $this->error = $exception->getMessage();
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
        $offer = $marketplace->publicOffer($this->offerId);

        return view('livewire.marketplace-offer-page', [
            'offer' => $offer,
            'handle' => $marketplace->affiliateHandle($affiliateId),
            'applicationStatus' => $marketplace->applicationStatuses($affiliateId, [$offer->getKey()])[$offer->getKey()] ?? null,
            'links' => app(AffiliateDashboardService::class)->linksForOffer($affiliateId, (string) $offer->getKey()),
        ])->layout('layouts.app');
    }

    private function affiliateId(): string
    {
        return (string) Auth::user()->getKey();
    }
}
