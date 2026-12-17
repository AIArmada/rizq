@props(['agreement', 'audience' => 'creator', 'managed' => false])
@php
    $terms = $agreement->toTerms();
    $currency = $terms->currency !== null && trim($terms->currency) !== '' ? trim($terms->currency) : null;
    $volumeTiers = $terms->volumeTiers ?? [];
    $notes = $agreement->notes;
    $statusValue = $agreement->status->value;
    $acceptanceExpired = app(\App\Services\AffiliateDashboardService::class)->agreementAcceptanceExpired($agreement);
    $effectiveBound = $agreement->accepted_at !== null ? $agreement->effectiveStart() : $terms->startsAt;
    $operatorLabel = match ($terms->settlementOperator) {
        \AIArmada\AffiliateNetwork\Data\PayoutOperator::AffiliateLedger => 'Affiliate ledger',
        \AIArmada\AffiliateNetwork\Data\PayoutOperator::HostManual => 'Merchant-reported (host manual)',
    };
    $displayTimezone = config('app.display_timezone');
    $formatBound = static fn ($bound): string => $bound->setTimezone($displayTimezone)->format('j M Y, H:i T');
    $moneyFor = function (int $minor, ?string $tierCurrency) use ($currency): string {
        $resolved = $tierCurrency ?? $currency;

        return $resolved !== null && $resolved !== ''
            ? app(\App\Services\AffiliateDashboardService::class)->money($minor, $resolved)
            : number_format($minor).' minor';
    };
@endphp
<div {{ $attributes }}>
    <ul class="space-y-1 text-xs leading-5 text-[#5c7a6c]">
        @if($terms->rateBaseBp !== null)
            <li><span class="font-bold text-[#315f43]">Base rate:</span> {{ number_format($terms->rateBaseBp / 100, 2) }}%</li>
        @endif
        @if($terms->rateFixedMinor !== null)
            <li><span class="font-bold text-[#315f43]">Fixed rate:</span> {{ $moneyFor($terms->rateFixedMinor, null) }} per conversion</li>
        @endif
        @if($terms->rateBaseBp === null && $terms->rateFixedMinor === null)
            <li><span class="font-bold text-[#315f43]">Commission rate:</span> {{ $managed ? 'managed by the affiliate program' : 'inherits the offer rate' }}</li>
        @endif
        @foreach($volumeTiers as $tier)
            @if(is_array($tier) && isset($tier['min_volume_minor'], $tier['rate_bp']))
                <li><span class="font-bold text-[#315f43]">Volume tier:</span> from {{ $moneyFor((int) $tier['min_volume_minor'], is_string($tier['currency'] ?? null) && trim($tier['currency']) !== '' ? trim($tier['currency']) : null) }} at {{ number_format(((int) $tier['rate_bp']) / 100, 2) }}%</li>
            @endif
        @endforeach
        @if($currency !== null)
            <li><span class="font-bold text-[#315f43]">Currency:</span> {{ $currency }}</li>
        @elseif($terms->rateFixedMinor !== null || $volumeTiers !== [])
            <li><span class="font-bold text-[#315f43]">Currency:</span> not specified</li>
        @endif
        <li>
            <span class="font-bold text-[#315f43]">Network fee:</span>
            @if($terms->networkFeeBp !== null)
                {{ number_format($terms->networkFeeBp / 100, 2) }}%
            @else
                inherits the offer network fee
            @endif
        </li>
        <li><span class="font-bold text-[#315f43]">Settlement operator:</span> {{ $operatorLabel }}</li>
        <li>
            <span class="font-bold text-[#315f43]">Settlement:</span>
            @if($audience === 'merchant')
                {{ $terms->settlementResponsibility->value === 'network' ? 'Network settles' : 'Merchant settles' }}
            @else
                {{ $terms->settlementResponsibility->value === 'network' ? 'Network pays you' : 'Merchant pays you' }}
            @endif
        </li>
        <li><span class="font-bold text-[#315f43]">Payment terms:</span> {{ $terms->paymentTermsDays }} days</li>
        @if($effectiveBound !== null)
            <li><span class="font-bold text-[#315f43]">Effective from:</span> {{ $formatBound($effectiveBound) }}</li>
        @elseif($statusValue === 'proposed' && ! $acceptanceExpired)
            <li><span class="font-bold text-[#315f43]">Effective:</span> on acceptance</li>
        @endif
        @if($terms->endsAt !== null)
            <li><span class="font-bold text-[#315f43]">Expires:</span> {{ $formatBound($terms->endsAt) }}</li>
        @endif
        @if($acceptanceExpired)
            <li><span class="font-bold text-[#315f43]">Acceptance:</span> expired — these proposed terms can no longer be accepted</li>
        @endif
        @if(is_string($notes) && trim($notes) !== '')
            <li><span class="font-bold text-[#315f43]">Notes:</span> {{ $notes }}</li>
        @endif
    </ul>
</div>
