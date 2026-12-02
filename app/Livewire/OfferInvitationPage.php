<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Support\ActionFailure;
use App\Services\AffiliateMarketplaceService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Throwable;

final class OfferInvitationPage extends Component
{
    #[\Livewire\Attributes\Locked]
    public string $token = '';

    public ?string $message = null;

    public ?string $error = null;

    public function mount(string $token): void
    {
        $this->token = $token;
    }

    public function accept(AffiliateMarketplaceService $marketplace): void
    {
        $this->message = null;
        $this->error = null;

        try {
            $application = $marketplace->acceptInvitation($this->token, $this->affiliateId());

            $this->redirectRoute('marketplace.offers.show', ['offer' => $application->offer_id]);
        } catch (Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function render(): mixed
    {
        $marketplace = app(AffiliateMarketplaceService::class);

        return view('livewire.offer-invitation-page', [
            'invitation' => $marketplace->findActiveInvitation($this->token, $this->affiliateId()),
        ])->layout('layouts.app');
    }

    private function affiliateId(): string
    {
        return (string) Auth::user()->getKey();
    }
}
