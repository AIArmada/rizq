<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Services\AffiliateDashboardService;
use App\Services\AffiliateMerchantService;
use App\Support\ActionFailure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

final class MerchantSitePage extends Component
{
    use WithPagination;

    /**
     * @var list<string>
     */
    private const array VERIFICATION_METHODS = ['dns', 'meta_tag', 'file'];

    #[Locked]
    public string $siteId = '';

    public string $catalog_url = '';

    public string $catalog_token = '';

    public string $verificationMethod = 'dns';

    public ?string $rotatedToken = null;

    public string $settlement_locking_days = '0';

    public bool $settlement_require_settled = false;

    public string $settlement_spend_cap_minor = '';

    public string $settlement_exposure_limit_minor = '';

    public string $offer_name = '';

    public string $offer_description = '';

    public string $offer_landing_url = '';

    public string $offer_rate_base_bp = '';

    public string $offer_fixed_minor = '';

    public string $offer_currency = 'MYR';

    public string $offer_cookie_days = '30';

    public string $offer_visibility = 'public';

    public string $offer_locking_days = '';

    public bool $offer_requires_approval = true;

    public ?string $message = null;

    public ?string $error = null;

    public function mount(string $site, AffiliateMerchantService $merchants): void
    {
        $record = $merchants->siteFor(Auth::user(), $site);

        $this->siteId = (string) $record->getKey();
        $this->catalog_url = (string) ($record->catalog_url ?? '');
        $this->settlement_locking_days = (string) (int) $record->default_locking_days;
        $this->settlement_require_settled = (bool) $record->require_settled_for_payout;
        $this->settlement_spend_cap_minor = $record->monthly_spend_cap_minor !== null
            ? (string) $record->monthly_spend_cap_minor
            : '';
        $this->settlement_exposure_limit_minor = $record->exposure_limit_minor !== null
            ? (string) $record->exposure_limit_minor
            : '';
        $this->rotatedToken = null;
    }

    public function verifySite(AffiliateMerchantService $merchants): void
    {
        $this->rotatedToken = null;

        $this->validate([
            'verificationMethod' => ['required', Rule::in(self::VERIFICATION_METHODS)],
        ]);

        try {
            $merchants->verifySite(Auth::user(), $this->siteId, $this->verificationMethod);

            $this->message = "Domain verified via {$this->verificationMethod}. Offers and tracking are now unlocked.";
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function saveIntegration(AffiliateMerchantService $merchants): void
    {
        $this->rotatedToken = null;

        try {
            $merchants->updateIntegration(Auth::user(), $this->siteId, [
                'catalog_url' => $this->catalog_url,
                'catalog_token' => $this->catalog_token,
            ]);

            $this->catalog_token = '';
            $this->message = 'Integration settings saved.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function rotateToken(AffiliateMerchantService $merchants): void
    {
        try {
            $this->rotatedToken = $merchants->rotateCatalogToken(Auth::user(), $this->siteId);
            $this->message = 'Catalog token rotated. Copy it now — it is shown only once.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->rotatedToken = null;
            $this->error = ActionFailure::message($exception);
        }
    }

    public function saveSettlementSettings(AffiliateMerchantService $merchants): void
    {
        $this->rotatedToken = null;

        try {
            $this->validate([
                'settlement_locking_days' => ['nullable', 'integer', 'min:0', 'max:365'],
                'settlement_spend_cap_minor' => ['nullable', 'integer', 'min:0'],
                'settlement_exposure_limit_minor' => ['nullable', 'integer', 'min:0'],
            ]);

            $merchants->updateSettlementSettings(Auth::user(), $this->siteId, [
                'default_locking_days' => $this->settlement_locking_days !== '' ? (int) $this->settlement_locking_days : 0,
                'require_settled_for_payout' => $this->settlement_require_settled,
                'monthly_spend_cap_minor' => $this->settlement_spend_cap_minor !== '' ? (int) $this->settlement_spend_cap_minor : null,
                'exposure_limit_minor' => $this->settlement_exposure_limit_minor !== '' ? (int) $this->settlement_exposure_limit_minor : null,
            ]);

            $this->message = 'Settlement and budget settings saved.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function runHealthCheck(AffiliateMerchantService $merchants): void
    {
        $this->rotatedToken = null;

        try {
            $signal = $merchants->runIntegrationHealth(Auth::user(), $merchants->siteFor(Auth::user(), $this->siteId));
            $this->message = $signal->status === 'passed'
                ? 'Integration health check passed. Test events simulate conversions without creating obligations.'
                : 'Integration health check failed. Review recent failures below, then run the check again.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function submitOffer(AffiliateMerchantService $merchants): void
    {
        $this->rotatedToken = null;

        $this->validate([
            'offer_visibility' => ['required', Rule::in(['public', 'unlisted', 'private'])],
        ]);

        try {
            $this->validate([
                'offer_rate_base_bp' => ['nullable', 'integer', 'min:0'],
                'offer_fixed_minor' => ['nullable', 'integer', 'min:0'],
                'offer_cookie_days' => ['nullable', 'integer', 'min:0'],
                'offer_locking_days' => ['nullable', 'integer', 'min:0'],
            ]);

            $offer = $merchants->submitOffer(Auth::user(), $this->siteId, [
                'name' => $this->offer_name,
                'description' => $this->offer_description !== '' ? $this->offer_description : null,
                'landing_url' => $this->offer_landing_url !== '' ? $this->offer_landing_url : null,
                'rate_base_bp' => $this->offer_rate_base_bp !== '' ? (int) $this->offer_rate_base_bp : null,
                'rate_fixed_minor' => $this->offer_fixed_minor !== '' ? (int) $this->offer_fixed_minor : null,
                'currency' => $this->offer_currency,
                'cookie_days' => $this->offer_cookie_days !== '' ? (int) $this->offer_cookie_days : null,
                'visibility' => $this->offer_visibility,
                'locking_days' => $this->offer_locking_days !== '' ? (int) $this->offer_locking_days : 0,
                'requires_approval' => $this->offer_requires_approval,
            ]);

            $this->resetPage('offersPage');
            $this->reset([
                'offer_name', 'offer_description', 'offer_landing_url', 'offer_rate_base_bp',
                'offer_fixed_minor', 'offer_cookie_days', 'offer_locking_days',
            ]);
            $this->offer_visibility = 'public';
            $this->message = "Offer '{$offer->name}' submitted as a draft for network review.";
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function render(): mixed
    {
        $merchants = app(AffiliateMerchantService::class);
        $user = Auth::user();
        $site = $merchants->siteFor($user, $this->siteId);

        $instructions = null;

        if ($site->isPending()) {
            try {
                $instructions = $merchants->verificationInstructions($user, $this->siteId, $this->verificationMethod);
            } catch (\Throwable) {
                $instructions = null;
            }
        }

        return view('livewire.merchant-site-page', [
            'site' => $site,
            'integration' => $merchants->integrationFor($site),
            'offers' => $merchants->paginateOffersForSite($user, $site),
            'verificationInstructions' => $instructions,
            'verificationMethods' => self::VERIFICATION_METHODS,
            'statements' => $merchants->statementsForSite($user, $site),
            'funding' => $merchants->fundingForSite($user, $site),
            'integrationHealth' => $merchants->integrationHealthForSite($user, $site),
            'money' => app(AffiliateDashboardService::class),
        ])->layout('layouts.app');
    }
}
