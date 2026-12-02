<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Services\AffiliateDashboardService;
use App\Services\AffiliateMerchantService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class MerchantOfferPage extends Component
{
    #[Locked]
    public string $offerId = '';

    public bool $requires_approval = true;

    public string $name = '';

    public string $description = '';

    public string $landing_url = '';

    public string $rate_base_bp = '';

    public string $rate_fixed_minor = '';

    public string $currency = '';

    public string $cookie_days = '';

    public string $rejection_reason = '';

    public ?string $message = null;

    public ?string $error = null;

    public function mount(string $offer, AffiliateMerchantService $merchants): void
    {
        $record = $merchants->offerFor(Auth::user(), $offer);

        $this->offerId = (string) $record->getKey();
        $this->requires_approval = (bool) $record->requires_approval;
        $this->name = (string) $record->name;
        $this->description = (string) ($record->description ?? '');
        $this->landing_url = (string) ($record->landing_url ?? '');
        $this->rate_base_bp = $record->rate_base_bp !== null ? (string) $record->rate_base_bp : '';
        $this->rate_fixed_minor = $record->rate_fixed_minor !== null ? (string) $record->rate_fixed_minor : '';
        $this->currency = (string) ($record->currency ?? '');
        $this->cookie_days = $record->cookie_days !== null ? (string) $record->cookie_days : '';
    }

    public function saveApprovalMode(AffiliateMerchantService $merchants): void
    {
        try {
            $merchants->updateOffer(Auth::user(), $this->offerId, [
                'requires_approval' => $this->requires_approval,
            ]);

            $this->message = $this->requires_approval
                ? 'Manual review enabled: new applications need your approval.'
                : 'Auto-approve enabled: new applications are approved instantly.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = $exception->getMessage();
        }
    }

    public function saveDraft(AffiliateMerchantService $merchants): void
    {
        try {
            $merchants->updateOffer(Auth::user(), $this->offerId, [
                'name' => $this->name,
                'description' => $this->description,
                'landing_url' => $this->landing_url !== '' ? $this->landing_url : null,
                'rate_base_bp' => $this->rate_base_bp !== '' ? (int) $this->rate_base_bp : null,
                'rate_fixed_minor' => $this->rate_fixed_minor !== '' ? (int) $this->rate_fixed_minor : null,
                'currency' => $this->currency !== '' ? $this->currency : null,
                'cookie_days' => $this->cookie_days !== '' ? (int) $this->cookie_days : null,
            ]);

            $this->message = 'Draft updated.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = $exception->getMessage();
        }
    }

    public function approveApplication(string $applicationId, AffiliateMerchantService $merchants): void
    {
        try {
            $merchants->reviewApplication(Auth::user(), $applicationId, true);

            $this->message = 'Application approved. The affiliate can now build tracking links.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = $exception->getMessage();
        }
    }

    public function rejectApplication(string $applicationId, AffiliateMerchantService $merchants): void
    {
        try {
            $merchants->reviewApplication(Auth::user(), $applicationId, false, $this->rejection_reason);

            $this->rejection_reason = '';
            $this->message = 'Application rejected.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = $exception->getMessage();
        }
    }

    public function render(): mixed
    {
        $merchants = app(AffiliateMerchantService::class);
        $offer = $merchants->offerFor(Auth::user(), $this->offerId);

        return view('livewire.merchant-offer-page', [
            'offer' => $offer,
            'stats' => $merchants->offerStats(Auth::user(), $offer),
            'money' => app(AffiliateDashboardService::class),
            'applications' => $merchants->pendingApplicationsForOffer(Auth::user(), $this->offerId),
        ])->layout('layouts.app');
    }
}
