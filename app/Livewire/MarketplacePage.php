<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Services\AffiliateAccountService;
use App\Services\AffiliateMarketplaceService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

final class MarketplacePage extends Component
{
    public string $search = '';

    public string $kind = 'all';

    public ?string $message = null;

    public ?string $error = null;

    public function mount(AffiliateAccountService $accounts): void
    {
        $accounts->ensureForUser(Auth::user());
    }

    public function joinProgram(string $programId, AffiliateMarketplaceService $marketplace): void
    {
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
        try {
            $application = $marketplace->applyToOffer(Auth::user()->affiliate, $offerId, 'I want to promote this offer.');
            $this->message = $application->isApproved() ? 'Offer approved. It is ready for a deep link.' : 'Application sent for review.';
            $this->error = null;
        } catch (\Throwable $exception) {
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
        $marketplace = app(AffiliateMarketplaceService::class);

        $affiliate = $accounts->forUser(Auth::user());

        return view('livewire.marketplace-page', [
            'affiliate' => $affiliate,
            'programs' => $this->kind === 'offers' ? collect() : $marketplace->publicPrograms($this->search),
            'offers' => $this->kind === 'programs' ? collect() : $marketplace->publicOffers($this->search),
        ])->layout('layouts.app');
    }
}
