<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Services\AffiliateAccountService;
use App\Services\AffiliateDashboardService;
use App\Services\AffiliateLinkService;
use App\Services\AffiliateMarketplaceService;
use App\Services\AffiliatePayoutService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Throwable;

final class AffiliateDashboardPage extends Component
{
    public string $activeSection = 'overview';

    public string $programSearch = '';

    public string $offerSearch = '';

    public string $linkDestination = 'https://example.com/';

    public string $linkCampaign = 'my-first-campaign';

    public string $linkProgramId = '';

    public ?string $createdLink = null;

    public ?string $message = null;

    public ?string $error = null;

    public function mount(AffiliateAccountService $accounts): void
    {
        $accounts->ensureForUser(Auth::user());
    }

    public function joinProgram(string $programId, AffiliateMarketplaceService $marketplace): void
    {
        $this->resetFeedback();

        try {
            $marketplace->joinProgram(Auth::user()->affiliate, $programId);
            $this->message = 'You are in. Your program access is ready.';
        } catch (Throwable $exception) {
            $this->error = $exception->getMessage();
        }
    }

    public function applyToOffer(string $offerId, AffiliateMarketplaceService $marketplace): void
    {
        $this->resetFeedback();

        try {
            $application = $marketplace->applyToOffer(Auth::user()->affiliate, $offerId, 'I want to share this with my audience.');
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
            $link = $marketplace->createOfferLink(Auth::user()->affiliate, $offerId, $this->linkCampaign ?: null);
            $this->createdLink = $marketplace->offerTrackingUrl($link);
            $this->message = 'Deep link created. Copy it into your next post.';
        } catch (Throwable $exception) {
            $this->error = $exception->getMessage();
        }
    }

    public function createProgramLink(AffiliateLinkService $links): void
    {
        $this->resetFeedback();

        $validated = $this->validate([
            'linkDestination' => ['required', 'url', 'max:2048'],
            'linkCampaign' => ['nullable', 'string', 'max:120'],
            'linkProgramId' => ['nullable', 'uuid'],
        ]);

        try {
            $link = $links->create(
                Auth::user()->affiliate,
                $validated['linkDestination'],
                $validated['linkProgramId'] ?: null,
                $validated['linkCampaign'] ?: null,
            );
            $this->createdLink = $link->tracking_url;
            $this->message = 'Referral link created and signed for tracking.';
        } catch (Throwable $exception) {
            $this->error = $exception->getMessage();
        }
    }

    public function requestPayout(AffiliatePayoutService $payouts): void
    {
        $this->resetFeedback();

        try {
            $payouts->request(Auth::user()->affiliate);
            $this->message = 'Payout request submitted for operator review.';
        } catch (Throwable $exception) {
            $this->error = $exception->getMessage();
        }
    }

    public function logout(): void
    {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        $this->redirect(route('home'), navigate: true);
    }

    public function render(): mixed
    {
        $accounts = app(AffiliateAccountService::class);
        $dashboard = app(AffiliateDashboardService::class);
        $marketplace = app(AffiliateMarketplaceService::class);

        $affiliate = $accounts->forUser(Auth::user());

        abort_unless($affiliate !== null, 500, 'Affiliate account is not available.');

        return view('livewire.affiliate-dashboard-page', [
            'affiliate' => $affiliate,
            'summary' => $dashboard->summary($affiliate),
            'trend' => $dashboard->earningsTrend($affiliate),
            'recentConversions' => $dashboard->recentConversions($affiliate),
            'links' => $dashboard->links($affiliate),
            'programs' => $marketplace->publicPrograms($this->programSearch),
            'offers' => $marketplace->publicOffers($this->offerSearch),
        ])->layout('layouts.app');
    }

    private function resetFeedback(): void
    {
        $this->message = null;
        $this->error = null;
        $this->createdLink = null;
    }
}
