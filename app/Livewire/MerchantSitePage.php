<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Services\AffiliateMerchantService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

final class MerchantSitePage extends Component
{
    use WithPagination;

    #[Locked]
    public string $siteId = '';

    public string $catalog_url = '';

    public string $catalog_token = '';

    public string $offer_name = '';

    public string $offer_description = '';

    public string $offer_landing_url = '';

    public string $offer_rate_base_bp = '';

    public string $offer_fixed_minor = '';

    public string $offer_currency = 'MYR';

    public string $offer_cookie_days = '30';

    public bool $offer_requires_approval = true;

    public ?string $message = null;

    public ?string $error = null;

    public function mount(string $site, AffiliateMerchantService $merchants): void
    {
        $record = $merchants->siteFor(Auth::user(), $site);

        $this->siteId = (string) $record->getKey();
        $this->catalog_url = (string) ($record->catalog_url ?? '');
    }

    public function saveIntegration(AffiliateMerchantService $merchants): void
    {
        try {
            $merchants->updateIntegration(Auth::user(), $this->siteId, [
                'catalog_url' => $this->catalog_url,
                'catalog_token' => $this->catalog_token,
            ]);

            $this->catalog_token = '';
            $this->message = 'Integration settings saved.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = $exception->getMessage();
        }
    }

    public function submitOffer(AffiliateMerchantService $merchants): void
    {
        try {
            $offer = $merchants->submitOffer(Auth::user(), $this->siteId, [
                'name' => $this->offer_name,
                'description' => $this->offer_description !== '' ? $this->offer_description : null,
                'landing_url' => $this->offer_landing_url !== '' ? $this->offer_landing_url : null,
                'rate_base_bp' => $this->offer_rate_base_bp !== '' ? (int) $this->offer_rate_base_bp : null,
                'rate_fixed_minor' => $this->offer_fixed_minor !== '' ? (int) $this->offer_fixed_minor : null,
                'currency' => $this->offer_currency,
                'cookie_days' => $this->offer_cookie_days !== '' ? (int) $this->offer_cookie_days : null,
                'requires_approval' => $this->offer_requires_approval,
            ]);

            $this->resetPage();
            $this->reset([
                'offer_name', 'offer_description', 'offer_landing_url', 'offer_rate_base_bp',
                'offer_fixed_minor', 'offer_cookie_days',
            ]);
            $this->message = "Offer '{$offer->name}' submitted as a draft for network review.";
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = $exception->getMessage();
        }
    }

    public function render(): mixed
    {
        $merchants = app(AffiliateMerchantService::class);
        $site = $merchants->siteFor(Auth::user(), $this->siteId);

        return view('livewire.merchant-site-page', [
            'site' => $site,
            'integration' => $merchants->integrationFor($site),
            'offers' => $merchants->paginateOffersForSite(Auth::user(), $site),
        ])->layout('layouts.app');
    }
}
