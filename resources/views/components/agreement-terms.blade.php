@props(['agreement', 'audience' => 'creator', 'managed' => null])
@php
    $rateBaseBp = data_get($agreement, 'rate_base_bp') ?? data_get($agreement, 'rateBaseBp');
    $rateFixedMinor = data_get($agreement, 'rate_fixed_minor') ?? data_get($agreement, 'rateFixedMinor');
    $networkFeeBp = data_get($agreement, 'network_fee_bp') ?? data_get($agreement, 'networkFeeBp');
    $currency = data_get($agreement, 'currency');
    $currency = is_string($currency) && trim($currency) !== '' ? trim($currency) : null;
    $volumeTiers = data_get($agreement, 'volume_tiers') ?? data_get($agreement, 'volumeTiers') ?? [];
    $volumeTiers = is_array($volumeTiers) ? $volumeTiers : [];
    $settlementOperator = data_get($agreement, 'settlement_operator') ?? data_get($agreement, 'settlementOperator');
    $settlementOperatorValue = $settlementOperator instanceof UnitEnum ? $settlementOperator->value : (is_string($settlementOperator) && $settlementOperator !== '' ? $settlementOperator : null);
    $settlementResponsibility = data_get($agreement, 'settlement_responsibility') ?? data_get($agreement, 'settlementResponsibility');
    $responsibilityValue = $settlementResponsibility instanceof UnitEnum ? $settlementResponsibility->value : (is_string($settlementResponsibility) && $settlementResponsibility !== '' ? $settlementResponsibility : null);
    $paymentTermsDays = (int) (data_get($agreement, 'payment_terms_days') ?? data_get($agreement, 'paymentTermsDays') ?? 0);
    $startsAt = data_get($agreement, 'starts_at') ?? data_get($agreement, 'startsAt');
    $startsAt = is_string($startsAt) ? \Carbon\CarbonImmutable::parse($startsAt) : $startsAt;
    $endsAt = data_get($agreement, 'ends_at') ?? data_get($agreement, 'endsAt');
    $endsAt = is_string($endsAt) ? \Carbon\CarbonImmutable::parse($endsAt) : $endsAt;
    $notes = data_get($agreement, 'notes');
    $status = data_get($agreement, 'status');
    $statusValue = $status instanceof UnitEnum ? $status->value : (is_string($status) ? $status : null);
    $isManaged = $managed ?? (is_object($agreement) && method_exists($agreement, 'relationLoaded') && $agreement->relationLoaded('offer') ? $agreement->offer?->managed_program_id !== null : false);
    $operatorLabels = [
        'host-manual' => 'Merchant-reported (host manual)',
        'affiliate-ledger' => 'Affiliate ledger',
    ];
    $moneyFor = function (int $minor, ?string $tierCurrency) use ($currency): string {
        $resolved = $tierCurrency ?? $currency;

        return $resolved !== null && $resolved !== ''
            ? app(\App\Services\AffiliateDashboardService::class)->money($minor, $resolved)
            : number_format($minor).' minor';
    };
@endphp
<div {{ $attributes }}>
    <ul class="space-y-1 text-xs leading-5 text-[#5c7a6c]">
        @if($rateBaseBp !== null)
            <li><span class="font-bold text-[#315f43]">Base rate:</span> {{ number_format($rateBaseBp / 100, 2) }}%</li>
        @endif
        @if($rateFixedMinor !== null)
            <li><span class="font-bold text-[#315f43]">Fixed rate:</span> {{ $moneyFor((int) $rateFixedMinor, null) }} per conversion</li>
        @endif
        @if($rateBaseBp === null && $rateFixedMinor === null)
            <li><span class="font-bold text-[#315f43]">Commission rate:</span> {{ $isManaged ? 'managed by the affiliate program' : 'inherits the offer rate' }}</li>
        @endif
        @foreach($volumeTiers as $tier)
            @if(is_array($tier) && isset($tier['min_volume_minor'], $tier['rate_bp']))
                <li><span class="font-bold text-[#315f43]">Volume tier:</span> from {{ $moneyFor((int) $tier['min_volume_minor'], is_string($tier['currency'] ?? null) && trim($tier['currency']) !== '' ? trim($tier['currency']) : null) }} at {{ number_format(((int) $tier['rate_bp']) / 100, 2) }}%</li>
            @endif
        @endforeach
        @if($currency !== null)
            <li><span class="font-bold text-[#315f43]">Currency:</span> {{ $currency }}</li>
        @elseif($rateFixedMinor !== null || $volumeTiers !== [])
            <li><span class="font-bold text-[#315f43]">Currency:</span> not specified</li>
        @endif
        <li>
            <span class="font-bold text-[#315f43]">Network fee:</span>
            @if($networkFeeBp !== null)
                {{ number_format($networkFeeBp / 100, 2) }}%
            @else
                inherits the offer network fee
            @endif
        </li>
        @if($settlementOperatorValue !== null)
            <li><span class="font-bold text-[#315f43]">Settlement operator:</span> {{ $operatorLabels[$settlementOperatorValue] ?? ucfirst(str_replace('-', ' ', $settlementOperatorValue)) }}</li>
        @endif
        @if($responsibilityValue !== null)
            <li>
                <span class="font-bold text-[#315f43]">Settlement:</span>
                @if($audience === 'merchant')
                    {{ $responsibilityValue === 'network' ? 'Network settles' : 'Merchant settles' }}
                @else
                    {{ $responsibilityValue === 'network' ? 'Network pays you' : 'Merchant pays you' }}
                @endif
            </li>
        @endif
        <li>
            <span class="font-bold text-[#315f43]">Payment terms:</span>
            @if($paymentTermsDays > 0)
                {{ $paymentTermsDays }} days
            @else
                immediate (0 days)
            @endif
        </li>
        @if($startsAt !== null)
            <li><span class="font-bold text-[#315f43]">Effective from:</span> {{ $startsAt->setTimezone(config('app.display_timezone'))->format('j M Y') }}</li>
        @elseif($statusValue === null || $statusValue === 'proposed')
            <li><span class="font-bold text-[#315f43]">Effective:</span> on acceptance</li>
        @endif
        @if($endsAt !== null)
            <li><span class="font-bold text-[#315f43]">Expires:</span> {{ $endsAt->setTimezone(config('app.display_timezone'))->format('j M Y') }}</li>
        @endif
        @if(is_string($notes) && trim($notes) !== '')
            <li><span class="font-bold text-[#315f43]">Notes:</span> {{ $notes }}</li>
        @endif
    </ul>
</div>
