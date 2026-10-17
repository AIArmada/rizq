<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Services\AffiliateMarketplaceService;
use Livewire\Attributes\Url;
use Livewire\Component;

final class MerchantIndexPage extends Component
{
    #[Url(as: 'search', except: '')]
    public string $search = '';

    public function render(): mixed
    {
        $sites = app(AffiliateMarketplaceService::class)->publicSites($this->search);

        return view('livewire.merchant-index-page', [
            'sites' => $sites,
        ])->layout('layouts.app');
    }
}
