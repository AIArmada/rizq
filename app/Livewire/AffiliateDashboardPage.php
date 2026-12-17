<?php

declare(strict_types=1);

namespace App\Livewire;

use AIArmada\Affiliates\Features\Identity\Models\Affiliate;
use AIArmada\CommerceSupport\Support\PublicHandle;
use App\Services\AffiliateDashboardService;
use App\Services\AffiliateMarketplaceService;
use App\Services\CreatorIdentity;
use App\Support\ActionFailure;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

final class AffiliateDashboardPage extends Component
{
    use WithPagination;

    public string $offerSearch = '';

    public string $linkCampaign = '';

    public int $trendDays = 7;

    public string $handle = '';

    public ?string $createdLink = null;

    public ?string $message = null;

    public ?string $error = null;

    public function mount(): void
    {
        $this->handle = app(AffiliateMarketplaceService::class)->affiliateHandle($this->affiliateId());
    }

    public function saveHandle(): void
    {
        $this->handle = PublicHandle::normalize($this->handle);

        $this->validate([
            'handle' => [...PublicHandle::rules(), Rule::unique((new Affiliate)->getTable(), 'handle')->ignore($this->affiliateId())],
        ]);

        Affiliate::query()->whereKey($this->affiliateId())->firstOrFail()->update(['handle' => $this->handle]);

        $this->message = "Handle saved. New branded links will use @{$this->handle}.";
        $this->error = null;
    }

    public function applyToOffer(string $offerId, AffiliateMarketplaceService $marketplace): void
    {
        $this->resetFeedback();

        try {
            $application = $marketplace->applyToOffer($this->affiliateId(), $offerId, 'I want to share this with my audience.');
            $this->message = $application->isApproved()
                ? 'Approved. You can generate your offer link now.'
                : 'Application sent. We will notify you when the merchant reviews it.';
        } catch (Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function acceptAgreement(string $agreementId): void
    {
        $this->resetFeedback();

        try {
            $marketplace = app(AffiliateMarketplaceService::class);
            $agreement = $marketplace->acceptTargetedAgreement($this->affiliateId(), $agreementId);
            $this->message = $marketplace->agreementAcceptanceMessage($agreement);
            $this->error = null;
        } catch (Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function rejectAgreement(string $agreementId): void
    {
        $this->resetFeedback();

        try {
            app(AffiliateMarketplaceService::class)->rejectTargetedAgreement($this->affiliateId(), $agreementId);
            $this->message = 'Proposed terms declined. Your current terms for this offer are unchanged.';
            $this->error = null;
        } catch (Throwable $exception) {
            $this->error = ActionFailure::message($exception);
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
            $this->error = ActionFailure::message($exception);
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
            'currentHandle' => $marketplace->affiliateHandle($affiliateId),
            'summary' => $dashboard->summary($affiliateId),
            'trend' => $dashboard->clicksTrend($affiliateId, $trendDays),
            'trendDays' => $trendDays,
            'links' => $dashboard->links($affiliateId),
            'offers' => $offers = $marketplace->publicOffers($this->offerSearch, 3),
            'applicationStatuses' => $marketplace->applicationStatuses($affiliateId, $offers->modelKeys()),
            'defaultLinks' => $marketplace->defaultLinkUrls($affiliateId, $offers->modelKeys()),
            'conversions' => $dashboard->conversions($affiliateId),
            'coupons' => $dashboard->paginateCoupons($affiliateId),
            'agreements' => $dashboard->paginateAgreements($affiliateId),
        ])->layout('layouts.app');
    }

    private function affiliateId(): string
    {
        return app(CreatorIdentity::class)->current();
    }

    private function resetFeedback(): void
    {
        $this->message = null;
        $this->error = null;
        $this->createdLink = null;
    }
}
