<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Services\AffiliateAccountService;
use App\Services\AffiliateMarketplaceService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;

final class MarketplacePage extends Component
{
    #[Url(as: 'search', except: '')]
    public string $search = '';

    #[Url(as: 'kind', except: 'all')]
    public string $kind = 'all';

    public ?string $message = null;

    public ?string $error = null;

    public ?string $createdLink = null;

    public function mount(AffiliateAccountService $accounts): void
    {
        $accounts->ensureForUser(Auth::user());
    }

    public function joinProgram(string $programId, AffiliateMarketplaceService $marketplace): void
    {
        $this->resetFeedback();

        try {
            $marketplace->joinProgram(Auth::user()->affiliate, $programId);
            $this->message = 'Program joined. Build a link and start sharing.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = $exception->getMessage();
        }
    }

    public function applyToOffer(string $offerId, AffiliateMarketplaceService $marketplace): void
    {
        $this->resetFeedback();

        try {
            $application = $marketplace->applyToOffer(Auth::user()->affiliate, $offerId, 'I want to promote this offer.');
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
            $link = $marketplace->createOfferLink(Auth::user()->affiliate, $offerId);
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
        $accounts = app(AffiliateAccountService::class);
        $marketplace = app(AffiliateMarketplaceService::class);

        $affiliate = $accounts->forUser(Auth::user());

        $programs = $this->kind === 'offers' ? new EloquentCollection : $marketplace->publicPrograms($this->search);
        $offers = $this->kind === 'programs' ? new EloquentCollection : $marketplace->publicOffers($this->search);

        return view('livewire.marketplace-page', [
            'affiliate' => $affiliate,
            'programs' => $programs,
            'offers' => $offers,
            'joinedProgramIds' => $affiliate ? $marketplace->joinedProgramIds($affiliate, $programs->modelKeys()) : [],
            'applicationStatuses' => $affiliate ? $marketplace->applicationStatuses($affiliate, $offers->modelKeys()) : [],
        ])->layout('layouts.app');
    }
}
