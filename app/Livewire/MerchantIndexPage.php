<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Services\AffiliateMarketplaceService;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

final class MerchantIndexPage extends Component
{
    use WithPagination;

    #[Url(as: 'search', except: '')]
    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): mixed
    {
        $sites = app(AffiliateMarketplaceService::class)->paginatePublicSites($this->search);

        return view('livewire.merchant-index-page', [
            'sites' => $sites,
        ])->layout('layouts.app');
    }
}
