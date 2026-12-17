<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Services\AffiliateDashboardService;
use App\Services\AffiliateMerchantService;
use App\Support\ActionFailure;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

final class MerchantOfferPage extends Component
{
    use WithPagination;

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

    public string $visibility = 'public';

    public string $locking_days = '';

    public string $allowed_countries_csv = '';

    public string $allowed_channels_csv = '';

    public string $allowed_devices_csv = '';

    public string $min_order_minor = '';

    public string $max_order_minor = '';

    public bool $allow_deep_linking = true;

    public string $fallback_url = '';

    public string $daily_conversion_cap = '';

    public string $monthly_conversion_cap = '';

    public string $total_conversion_cap = '';

    public string $per_affiliate_conversion_cap = '';

    public string $monthly_payout_cap_minor = '';

    public string $total_payout_cap_minor = '';

    /**
     * @var list<array{name: string, bonus_rate_bp: string, bonus_fixed_minor: string, starts_at: string, ends_at: string}>
     */
    public array $promotions = [];

    /**
     * @var list<array{event_type: string, rate_base_bp: string, rate_fixed_minor: string}>
     */
    public array $eventRates = [];

    public string $invite_email = '';

    public bool $invite_auto_approve = true;

    public string $invite_expires_days = '';

    public string $agreement_affiliate_email = '';

    public string $agreement_rate_base_bp = '';

    public string $agreement_rate_fixed_minor = '';

    public string $agreement_network_fee_bp = '';

    public string $agreement_settlement_responsibility = 'merchant';

    public string $agreement_payment_terms_days = '';

    public string $agreement_starts_at = '';

    public string $agreement_ends_at = '';

    public string $agreement_notes = '';

    public string $agreement_termination_reason = '';

    public string $coupon_affiliate_email = '';

    public string $coupon_code = '';

    public string $coupon_ends_at = '';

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
        $this->visibility = $record->visibility->value;
        $this->locking_days = (string) (int) $record->locking_days;

        $restrictions = $record->restrictions ?? [];
        $this->allowed_countries_csv = $this->joinList($restrictions['allowed_countries'] ?? null);
        $this->allowed_channels_csv = $this->joinList($restrictions['allowed_channels'] ?? null);
        $this->allowed_devices_csv = $this->joinList($restrictions['allowed_devices'] ?? null);
        $this->min_order_minor = isset($restrictions['min_order_minor']) ? (string) $restrictions['min_order_minor'] : '';
        $this->max_order_minor = isset($restrictions['max_order_minor']) ? (string) $restrictions['max_order_minor'] : '';

        $this->allow_deep_linking = (bool) $record->allow_deep_linking;
        $this->fallback_url = (string) ($record->fallback_url ?? '');
        $this->daily_conversion_cap = $this->stringOrEmpty($record->daily_conversion_cap);
        $this->monthly_conversion_cap = $this->stringOrEmpty($record->monthly_conversion_cap);
        $this->total_conversion_cap = $this->stringOrEmpty($record->total_conversion_cap);
        $this->per_affiliate_conversion_cap = $this->stringOrEmpty($record->per_affiliate_conversion_cap);
        $this->monthly_payout_cap_minor = $this->stringOrEmpty($record->monthly_payout_cap_minor);
        $this->total_payout_cap_minor = $this->stringOrEmpty($record->total_payout_cap_minor);

        $this->promotions = $this->promotionsFromRecord($record->active_promotions ?? []);
        $this->eventRates = $this->eventRatesFromRecord($record->event_rates ?? []);
    }

    public function addPromotion(): void
    {
        $this->promotions[] = [
            'name' => '',
            'bonus_rate_bp' => '',
            'bonus_fixed_minor' => '',
            'starts_at' => '',
            'ends_at' => '',
        ];
    }

    public function removePromotion(int $index): void
    {
        unset($this->promotions[$index]);
        $this->promotions = array_values($this->promotions);
    }

    public function addEventRate(): void
    {
        $this->eventRates[] = [
            'event_type' => '',
            'rate_base_bp' => '',
            'rate_fixed_minor' => '',
        ];
    }

    public function removeEventRate(int $index): void
    {
        unset($this->eventRates[$index]);
        $this->eventRates = array_values($this->eventRates);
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
            $this->error = ActionFailure::message($exception);
        }
    }

    public function saveControls(AffiliateMerchantService $merchants): void
    {
        try {
            $this->validate([
                'daily_conversion_cap' => ['nullable', 'integer', 'min:0'],
                'monthly_conversion_cap' => ['nullable', 'integer', 'min:0'],
                'total_conversion_cap' => ['nullable', 'integer', 'min:0'],
                'per_affiliate_conversion_cap' => ['nullable', 'integer', 'min:0'],
                'monthly_payout_cap_minor' => ['nullable', 'integer', 'min:0'],
                'total_payout_cap_minor' => ['nullable', 'integer', 'min:0'],
            ]);
            $merchants->updateOffer(Auth::user(), $this->offerId, [
                'requires_approval' => $this->requires_approval,
                'allow_deep_linking' => $this->allow_deep_linking,
                'fallback_url' => $this->fallback_url !== '' ? $this->fallback_url : null,
                'daily_conversion_cap' => $this->intOrNull($this->daily_conversion_cap),
                'monthly_conversion_cap' => $this->intOrNull($this->monthly_conversion_cap),
                'total_conversion_cap' => $this->intOrNull($this->total_conversion_cap),
                'per_affiliate_conversion_cap' => $this->intOrNull($this->per_affiliate_conversion_cap),
                'monthly_payout_cap_minor' => $this->intOrNull($this->monthly_payout_cap_minor),
                'total_payout_cap_minor' => $this->intOrNull($this->total_payout_cap_minor),
            ]);

            $this->message = 'Offer controls and caps saved.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function saveDraft(AffiliateMerchantService $merchants): void
    {
        try {
            $this->validate([
                'rate_base_bp' => ['nullable', 'integer', 'min:0'],
                'rate_fixed_minor' => ['nullable', 'integer', 'min:0'],
                'cookie_days' => ['nullable', 'integer', 'min:0'],
                'locking_days' => ['nullable', 'integer', 'min:0'],
                'min_order_minor' => ['nullable', 'integer', 'min:0'],
                'max_order_minor' => ['nullable', 'integer', 'min:0'],
                'allowed_countries_csv' => ['nullable', 'string', 'max:1000'],
                'allowed_channels_csv' => ['nullable', 'string', 'max:1000'],
                'allowed_devices_csv' => ['nullable', 'string', 'max:1000'],
                'promotions' => ['array', 'max:50'],
                'promotions.*.name' => ['nullable', 'string', 'max:255'],
                'promotions.*.bonus_rate_bp' => ['nullable', 'integer', 'min:0'],
                'promotions.*.bonus_fixed_minor' => ['nullable', 'integer', 'min:0'],
                'promotions.*.starts_at' => ['nullable', 'date'],
                'promotions.*.ends_at' => ['nullable', 'date'],
                'eventRates' => ['array', 'max:50'],
                'eventRates.*.event_type' => ['nullable', 'string', 'max:100'],
                'eventRates.*.rate_base_bp' => ['nullable', 'integer', 'min:0'],
                'eventRates.*.rate_fixed_minor' => ['nullable', 'integer', 'min:0'],
            ]);
            $merchants->updateOffer(Auth::user(), $this->offerId, [
                'name' => $this->name,
                'description' => $this->description !== '' ? $this->description : null,
                'landing_url' => $this->landing_url !== '' ? $this->landing_url : null,
                'rate_base_bp' => $this->rate_base_bp !== '' ? (int) $this->rate_base_bp : null,
                'rate_fixed_minor' => $this->rate_fixed_minor !== '' ? (int) $this->rate_fixed_minor : null,
                'currency' => $this->currency !== '' ? $this->currency : null,
                'cookie_days' => $this->cookie_days !== '' ? (int) $this->cookie_days : null,
                'visibility' => $this->visibility,
                'locking_days' => $this->locking_days !== '' ? (int) $this->locking_days : 0,
                'restrictions' => $this->restrictionsPayload(),
                'active_promotions' => $this->promotionsPayload(),
                'event_rates' => $this->eventRatesPayload(),
            ]);

            $this->message = 'Draft updated.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function createInvitation(AffiliateMerchantService $merchants): void
    {
        try {
            $this->validate([
                'invite_email' => ['nullable', 'email', 'max:255'],
                'invite_expires_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            ]);
            $expiresAt = null;
            $days = $this->intOrNull($this->invite_expires_days);

            if ($days !== null && $days > 0) {
                $expiresAt = CarbonImmutable::now()->addDays($days);
            }

            $merchants->inviteToOffer(
                Auth::user(),
                $this->offerId,
                $this->invite_email !== '' ? $this->invite_email : null,
                $this->invite_auto_approve,
                $expiresAt,
            );

            $this->reset(['invite_email', 'invite_expires_days']);
            $this->invite_auto_approve = true;
            $this->resetPage('invitationsPage');
            $this->message = 'Invitation created.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function revokeInvitation(string $invitationId, AffiliateMerchantService $merchants): void
    {
        try {
            $merchants->revokeInvitation(Auth::user(), $this->offerId, $invitationId);
            $this->message = 'Invitation revoked.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function proposeAgreement(AffiliateMerchantService $merchants): void
    {
        $this->validate([
            'agreement_affiliate_email' => ['required', 'email', 'max:255'],
            'agreement_rate_base_bp' => ['nullable', 'integer', 'min:0'],
            'agreement_rate_fixed_minor' => ['nullable', 'integer', 'min:0'],
            'agreement_network_fee_bp' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'agreement_settlement_responsibility' => ['required', 'in:merchant,network'],
            'agreement_payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'agreement_starts_at' => ['nullable', 'date'],
            'agreement_ends_at' => ['nullable', 'date'],
            'agreement_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        try {
            $offer = $merchants->offerFor(Auth::user(), $this->offerId);
            $isManaged = $offer->managed_program_id !== null;

            $terms = array_filter([
                'rate_base_bp' => $this->intOrNull($this->agreement_rate_base_bp),
                'rate_fixed_minor' => $this->intOrNull($this->agreement_rate_fixed_minor),
                'network_fee_bp' => $this->intOrNull($this->agreement_network_fee_bp),
                'currency' => ! $isManaged && $this->currency !== '' ? $this->currency : null,
                'settlement_responsibility' => $this->agreement_settlement_responsibility,
                'payment_terms_days' => $this->intOrNull($this->agreement_payment_terms_days),
                'starts_at' => $this->agreement_starts_at !== '' ? CarbonImmutable::parse($this->agreement_starts_at, config('app.display_timezone'))->utc()->toIso8601String() : null,
                'ends_at' => $this->agreement_ends_at !== '' ? CarbonImmutable::parse($this->agreement_ends_at, config('app.display_timezone'))->utc()->toIso8601String() : null,
                'notes' => $this->agreement_notes !== '' ? $this->agreement_notes : null,
            ], static fn (mixed $value): bool => $value !== null && $value !== '');

            $agreement = $merchants->proposeAgreement(Auth::user(), $this->offerId, $this->agreement_affiliate_email, $terms);

            $this->reset(['agreement_affiliate_email', 'agreement_rate_base_bp', 'agreement_rate_fixed_minor', 'agreement_network_fee_bp', 'agreement_payment_terms_days', 'agreement_starts_at', 'agreement_ends_at', 'agreement_notes']);
            $this->agreement_settlement_responsibility = 'merchant';
            $this->resetPage('agreementsPage');
            $this->message = app(AffiliateDashboardService::class)->agreementAcceptanceExpired($agreement)
                ? 'Agreement terms proposed. These terms have already expired and cannot be accepted.'
                : ($agreement->starts_at !== null && $agreement->starts_at->isFuture()
                    ? 'Agreement terms proposed. They take effect no earlier than '.$agreement->starts_at->setTimezone(config('app.display_timezone'))->format('j M Y, H:i T').' and only after the creator accepts.'
                    : 'Agreement terms proposed. They take effect once the creator accepts.');
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function withdrawAgreement(string $agreementId, AffiliateMerchantService $merchants): void
    {
        try {
            $merchants->withdrawAgreement(Auth::user(), $this->offerId, $agreementId);
            $this->message = 'Agreement proposal withdrawn.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function terminateAgreement(string $agreementId, AffiliateMerchantService $merchants): void
    {
        try {
            $merchants->terminateAgreement(Auth::user(), $this->offerId, $agreementId, $this->agreement_termination_reason !== '' ? $this->agreement_termination_reason : null);
            $this->agreement_termination_reason = '';
            $this->message = 'Agreement terminated.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function renewAgreement(string $agreementId, AffiliateMerchantService $merchants): void
    {
        try {
            $merchants->renewAgreement(Auth::user(), $this->offerId, $agreementId);
            $this->resetPage('agreementsPage');
            $this->message = 'Renewal proposed with the same terms. It takes effect once the creator accepts.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function createCoupon(AffiliateMerchantService $merchants): void
    {
        $this->validate([
            'coupon_affiliate_email' => ['required', 'email'],
            'coupon_code' => ['required', 'string', 'max:64'],
            'coupon_ends_at' => ['nullable', 'date'],
        ]);

        try {
            $endsAt = null;

            if ($this->coupon_ends_at !== '') {
                $endsAt = CarbonImmutable::parse($this->coupon_ends_at, config('app.display_timezone'))->utc();
            }

            $merchants->assignCoupon(
                Auth::user(),
                $this->offerId,
                $this->coupon_affiliate_email,
                $this->coupon_code,
                $endsAt,
            );

            $this->reset(['coupon_affiliate_email', 'coupon_code', 'coupon_ends_at']);
            $this->resetPage('couponsPage');
            $this->message = 'Promo coupon assigned.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function revokeCoupon(string $couponId, AffiliateMerchantService $merchants): void
    {
        try {
            $merchants->revokeCoupon(Auth::user(), $this->offerId, $couponId);
            $this->message = 'Promo coupon revoked.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function approveApplication(string $applicationId, AffiliateMerchantService $merchants): void
    {
        try {
            $merchants->reviewApplication(Auth::user(), $this->offerId, $applicationId, true);

            $this->resetPage('applicationsPage');
            $this->message = 'Application approved. The affiliate can now build tracking links.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function rejectApplication(string $applicationId, AffiliateMerchantService $merchants): void
    {
        try {
            $merchants->reviewApplication(Auth::user(), $this->offerId, $applicationId, false, $this->rejection_reason);

            $this->rejection_reason = '';
            $this->resetPage('applicationsPage');
            $this->message = 'Application rejected.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function render(): mixed
    {
        $merchants = app(AffiliateMerchantService::class);
        $user = Auth::user();

        return view('livewire.merchant-offer-page', [
            ...$merchants->offerDetailsFor($user, $this->offerId),
            'money' => app(AffiliateDashboardService::class),
        ])->layout('layouts.app');
    }

    /**
     * @return array<string, mixed>
     */
    private function restrictionsPayload(): array
    {
        $restrictions = [
            'allowed_countries' => $this->splitCsv($this->allowed_countries_csv, true),
            'allowed_channels' => $this->splitCsv($this->allowed_channels_csv),
            'allowed_devices' => $this->splitCsv($this->allowed_devices_csv),
            'min_order_minor' => $this->intOrNull($this->min_order_minor),
            'max_order_minor' => $this->intOrNull($this->max_order_minor),
        ];

        return array_filter(
            $restrictions,
            static fn (mixed $value): bool => $value !== null && $value !== [],
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function promotionsPayload(): array
    {
        $promotions = [];

        foreach ($this->promotions as $promotion) {
            $name = mb_trim((string) ($promotion['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $entry = ['name' => $name];

            $rateBp = $this->intOrNull($promotion['bonus_rate_bp'] ?? '');
            $fixedMinor = $this->intOrNull($promotion['bonus_fixed_minor'] ?? '');

            if ($rateBp !== null) {
                $entry['bonus_rate_bp'] = $rateBp;
            }

            if ($fixedMinor !== null) {
                $entry['bonus_fixed_minor'] = $fixedMinor;
            }

            if (($promotion['starts_at'] ?? '') !== '') {
                $entry['starts_at'] = CarbonImmutable::parse((string) $promotion['starts_at'], config('app.display_timezone'))->utc()->toIso8601String();
            }

            if (($promotion['ends_at'] ?? '') !== '') {
                $entry['ends_at'] = CarbonImmutable::parse((string) $promotion['ends_at'], config('app.display_timezone'))->utc()->toIso8601String();
            }

            $promotions[] = $entry;
        }

        return $promotions;
    }

    /**
     * @return array<string, array<string, int>>
     */
    private function eventRatesPayload(): array
    {
        $rates = [];

        foreach ($this->eventRates as $row) {
            $eventType = mb_trim((string) ($row['event_type'] ?? ''));

            if ($eventType === '') {
                continue;
            }

            $entry = [];

            $baseBp = $this->intOrNull($row['rate_base_bp'] ?? '');
            $fixedMinor = $this->intOrNull($row['rate_fixed_minor'] ?? '');

            if ($baseBp !== null) {
                $entry['rate_base_bp'] = $baseBp;
            }

            if ($fixedMinor !== null) {
                $entry['rate_fixed_minor'] = $fixedMinor;
            }

            if ($entry !== []) {
                $rates[$eventType] = $entry;
            }
        }

        return $rates;
    }

    /**
     * @param  array<int, mixed>|null  $values
     */
    private function joinList(?array $values): string
    {
        return is_array($values)
            ? implode(', ', array_map(static fn (mixed $value): string => (string) $value, $values))
            : '';
    }

    /**
     * @return list<string>
     */
    private function splitCsv(string $csv, bool $uppercase = false): array
    {
        $values = array_filter(
            array_map(static fn (string $value): string => mb_trim($value), explode(',', $csv)),
            static fn (string $value): bool => $value !== '',
        );

        return array_values(array_map(
            static fn (string $value): string => $uppercase ? mb_strtoupper($value) : mb_strtolower($value),
            $values,
        ));
    }

    /**
     * @param  array<int, mixed>  $promotions
     * @return list<array{name: string, bonus_rate_bp: string, bonus_fixed_minor: string, starts_at: string, ends_at: string}>
     */
    private function promotionsFromRecord(array $promotions): array
    {
        $rows = [];

        foreach ($promotions as $promotion) {
            if (! is_array($promotion)) {
                continue;
            }

            $rows[] = [
                'name' => (string) ($promotion['name'] ?? ''),
                'bonus_rate_bp' => $this->stringOrEmpty($promotion['bonus_rate_bp'] ?? null),
                'bonus_fixed_minor' => $this->stringOrEmpty($promotion['bonus_fixed_minor'] ?? null),
                'starts_at' => $this->isoOrEmpty($promotion['starts_at'] ?? null),
                'ends_at' => $this->isoOrEmpty($promotion['ends_at'] ?? null),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $eventRates
     * @return list<array{event_type: string, rate_base_bp: string, rate_fixed_minor: string}>
     */
    private function eventRatesFromRecord(array $eventRates): array
    {
        $rows = [];

        foreach ($eventRates as $eventType => $rate) {
            if (! is_string($eventType) || ! is_array($rate)) {
                continue;
            }

            $rows[] = [
                'event_type' => $eventType,
                'rate_base_bp' => $this->stringOrEmpty($rate['rate_base_bp'] ?? null),
                'rate_fixed_minor' => $this->stringOrEmpty($rate['rate_fixed_minor'] ?? null),
            ];
        }

        return $rows;
    }

    private function isoOrEmpty(mixed $value): string
    {
        if (! is_string($value) || $value === '') {
            return '';
        }

        try {
            return CarbonImmutable::parse($value)->setTimezone(config('app.display_timezone'))->format('Y-m-d\TH:i');
        } catch (\Throwable) {
            return '';
        }
    }

    private function stringOrEmpty(mixed $value): string
    {
        return is_int($value) || is_float($value) || (is_string($value) && $value !== '')
            ? (string) $value
            : '';
    }

    private function intOrNull(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && mb_trim($value) !== '' && is_numeric($value)) {
            return (int) $value;
        }

        return null;
    }
}
