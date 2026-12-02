<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Support\ActionFailure;
use App\Services\AffiliateMerchantService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

final class MerchantDashboardPage extends Component
{
    use WithPagination;

    public string $name = '';

    public string $domain = '';

    public string $description = '';

    public string $catalog_url = '';

    public ?string $message = null;

    public ?string $error = null;

    public function registerSite(AffiliateMerchantService $merchants): void
    {
        try {
            $site = $merchants->registerSite(Auth::user(), [
                'name' => $this->name,
                'domain' => $this->domain,
                'description' => $this->description !== '' ? $this->description : null,
                'catalog_url' => $this->catalog_url !== '' ? $this->catalog_url : null,
            ]);

            $this->resetPage();
            $this->reset(['name', 'domain', 'description', 'catalog_url']);
            $this->message = "Site '{$site->domain}' registered. It stays invisible until the network team approves it.";
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function render(): mixed
    {
        $merchants = app(AffiliateMerchantService::class);

        return view('livewire.merchant-dashboard-page', [
            'sites' => $merchants->paginateSitesFor(Auth::user()),
        ])->layout('layouts.app');
    }
}
