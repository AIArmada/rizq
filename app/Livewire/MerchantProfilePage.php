<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Services\AffiliateMarketplaceService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

final class MerchantProfilePage extends Component
{
    use WithPagination;

    #[Locked]
    public string $siteId = '';

    public ?string $message = null;

    public ?string $error = null;

    public ?string $createdLink = null;

    public function mount(string $site, AffiliateMarketplaceService $marketplace): void
    {
        $this->siteId = (string) $marketplace->publicSite($site)->getKey();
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
            $link = $marketplace->createOfferLink($this->affiliateId(), $offerId);
            $this->createdLink = $marketplace->offerTrackingUrl($link);
            $this->message = 'Deep link created. Copy it into your next post.';
            $this->error = null;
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
        $site = $marketplace->publicSite($this->siteId);
        $offers = $marketplace->paginatePublicOffersForSite($site);

        return view('livewire.merchant-profile-page', [
            'site' => $site,
            'publicContactMethods' => $marketplace->publicContactMethods($site),
            'publicSocialProfiles' => $marketplace->publicSocialProfiles($site),
            'affiliateId' => $affiliateId,
            'offers' => $offers,
            'applicationStatuses' => $marketplace->applicationStatuses($affiliateId, $offers->getCollection()->modelKeys()),
            'defaultLinks' => $marketplace->defaultLinkUrls($affiliateId, $offers->getCollection()->modelKeys()),
        ])->layout('layouts.app');
    }

    private function affiliateId(): string
    {
        return (string) Auth::user()->getKey();
    }
}
