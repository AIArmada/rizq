<div>
    <div class="workspace-hero workspace-hero-dashboard relative overflow-hidden rounded-[2rem] px-5 py-7 sm:px-8 sm:py-9 lg:px-10 lg:py-10">
        <div class="relative z-10 max-w-2xl"><p class="eyebrow text-[#527463]">Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 18 ? 'afternoon' : 'evening') }}, {{ \Illuminate\Support\Str::of(auth()->user()->name)->explode(' ')->first() }}</p><h1 class="mt-4 max-w-2xl font-display text-5xl leading-[0.88] tracking-[-0.07em] sm:text-6xl lg:text-7xl">Your earning<br><span class="text-[#4b855d]">command center.</span></h1><p class="mt-5 max-w-xl text-sm leading-6 text-[#5e7b6e] sm:text-base">Track your progress. Share what you believe in. Earn with trust.</p><p class="mt-2 max-w-xl text-sm leading-6 text-[#5c7a6c]">Rizq makes it easy to turn your influence into meaningful income — with real products, real people, and real opportunities.</p></div>
        <span class="hero-script hero-script-dashboard" aria-hidden="true">More<br>opportunity<br>together.</span>
    </div>

    @if($message)<div class="notice-success mt-5" role="status"><span>✓</span>{{ $message }}</div>@endif
    @if($error)<div class="notice-error mt-5" role="alert"><span>!</span>{{ $error }}</div>@endif
    @if($createdLink)<div class="mt-4 flex flex-col gap-3 rounded-2xl border border-[#bcd9a1] bg-[#effbdc] p-4 sm:flex-row sm:items-center sm:justify-between"><div class="min-w-0"><p class="eyebrow text-[#52764e]">Your new tracked link</p><p class="mt-1 truncate font-mono text-sm text-[#315f43]">{{ $createdLink }}</p></div><button type="button" x-data="copyButton" data-copy-value="{{ $createdLink }}" x-on:click="copy" x-bind:disabled="pending" aria-live="polite" class="shrink-0 rounded-full bg-[#315f43] px-4 py-2 text-xs font-bold text-white"><span x-show="! copied && ! failed">Copy link</span><span x-cloak x-show="copied">Copied ✓</span><span x-cloak x-show="failed">Copy failed</span></button></div>@endif

    <section class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div class="metric-card metric-card-dark"><div class="metric-icon metric-icon-dark">⌁</div><p>Tracked clicks</p><strong>{{ number_format($summary['clicks']) }}</strong><span class="metric-foot">{{ $summary['links'] }} active links <span class="float-right text-lg">›</span></span></div>
        <div class="metric-card"><div class="metric-icon">▥</div><p>Conversions</p><strong>{{ number_format($summary['conversions']) }}</strong><span class="metric-foot">{{ $summary['conversion_rate'] }}% conversion rate</span></div>
        <div class="metric-card"><div class="metric-icon">▣</div><p>Attributed revenue</p><strong>{{ $summary['revenue'] }}</strong><span class="metric-foot">Reported by merchants</span></div>
        <div class="metric-card"><div class="metric-icon">♧</div><p>Earnings</p><strong>{{ $summary['earnings'] }}</strong><span class="metric-foot">Lifetime native earnings</span></div>
    </section>

    <section class="mt-3 panel-card">
        <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-end"><div><p class="eyebrow">Earnings balance</p><h2 class="mt-2 font-display text-2xl leading-none tracking-[-0.05em]">Where your money sits</h2></div><span class="text-[11px] font-semibold text-[#668575]">Native balances; totals across payers are reporting only</span></div>
        <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-2xl border border-[#bcd9a1] bg-[#effbdc] p-4"><p class="text-[10px] font-black uppercase tracking-[0.16em] text-[#52764e]">Available total</p><strong class="mt-1 block text-lg font-bold text-[#315f43]">{{ $summary['available_earnings'] }}</strong></div>
            <div class="rounded-2xl border border-[#dbe6dc] bg-[#fbfcf9] p-4"><p class="text-[10px] font-black uppercase tracking-[0.16em] text-[#5c7a6c]">Native holding</p><strong class="mt-1 block text-lg font-bold text-[#0a2921]">{{ $summary['holding_earnings'] }}</strong></div>
            <div class="rounded-2xl border border-[#dbe6dc] bg-white p-4"><p class="text-[10px] font-black uppercase tracking-[0.16em] text-[#5c7a6c]">Verified standalone cash</p><strong class="mt-1 block text-lg font-bold text-[#0a2921]">{{ $summary['verified_host_paid'] }}</strong></div>
            <div class="rounded-2xl border border-[#edc0b8] bg-[#fff7f5] p-4"><p class="text-[10px] font-black uppercase tracking-[0.16em] text-[#a44338]">Commercial reversals</p><strong class="mt-1 block text-lg font-bold text-[#a44338]">{{ $summary['reversed_earnings'] }}</strong></div>
        </div>
    </section>

    <section id="analytics" class="mt-3 grid grid-cols-1 gap-3 scroll-mt-24 xl:grid-cols-[minmax(0,1.45fr)_minmax(0,0.55fr)]">
        <div class="panel-card min-w-0">
            <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start"><div><p class="eyebrow">Click momentum</p><h2 class="mt-3 max-w-lg font-display text-3xl leading-[0.92] tracking-[-0.06em] sm:text-4xl">Steady traffic creates<br><span class="text-[#4b855d]">extraordinary possibility.</span></h2></div><span class="inline-flex items-center gap-1 rounded-full border border-[#d5e2d2] bg-white p-1 text-xs font-bold text-[#527463]" role="group" aria-label="Trend range"><button type="button" wire:click="$set('trendDays', 7)" class="rounded-full px-3 py-1.5 {{ $trendDays === 7 ? 'bg-[#082d25] text-white' : '' }}">7 days</button><button type="button" wire:click="$set('trendDays', 30)" class="rounded-full px-3 py-1.5 {{ $trendDays === 30 ? 'bg-[#082d25] text-white' : '' }}">30 days</button></span></div>
            @php($maxTrend = max(1, max(array_column($trend, 'value'))))
            <div class="chart-shell mt-8"><div class="chart-grid" aria-hidden="true"><span></span><span></span><span></span><span></span></div><div class="relative z-10 flex h-44 items-end gap-2 sm:h-52 sm:gap-3">@foreach($trend as $index => $point)<div wire:key="trend-{{ $index }}-{{ $point['label'] }}" class="flex h-full flex-1 flex-col items-center justify-end gap-3"><div class="relative flex h-full w-full items-end"><div class="chart-bar" style="height: {{ max(8, ($point['value'] / $maxTrend) * 100) }}%" title="{{ number_format($point['value']) }} clicks"></div></div><span class="text-[10px] font-bold uppercase tracking-wider text-[#668575]">{{ $point['label'] }}</span></div>@endforeach</div></div>
            <div class="mt-6 space-y-3">
        <h3 class="font-bold">Balances by payer and currency</h3>
        @forelse($summary['balance_summaries'] as $balance)
            <div wire:key="balance-{{ $balance->id }}" class="rounded-2xl border border-[#dbe6dc] p-4">
                <p class="font-bold">{{ $balance->payerReference }} · {{ $balance->currency }}</p>
                <p>Available: {{ app(\App\Services\AffiliateDashboardService::class)->money($balance->availableMinor, $balance->currency) }}</p>
                <p>Holding: {{ app(\App\Services\AffiliateDashboardService::class)->money($balance->holdingMinor, $balance->currency) }}</p>
                <p>Minimum payout: {{ app(\App\Services\AffiliateDashboardService::class)->money($balance->minimumPayoutMinor, $balance->currency) }}</p>
            </div>
        @empty
            <p class="text-sm">No native balances yet.</p>
        @endforelse
        <h3 class="font-bold">Commercial network obligations</h3>
        <p>Pending: {{ $summary['commercial_pending'] }}</p>
        <p>Awaiting fulfillment: {{ $summary['commercial_unfulfilled'] }}</p>
        <p>Recorded fulfillment (not proof of payment): {{ $summary['commercial_recorded'] }}</p>
        <p>Verified paid: {{ $summary['verified_paid_earnings'] }}</p>
        <p>Outstanding: {{ $summary['earnings_outstanding'] }}</p>
        @if($summary['paid_evidence_unknown'])<p class="text-[11px] font-bold text-[#8a2a2a]">Some payout evidence cannot be attested yet, so verified paid and outstanding amounts may be incomplete.</p>@endif
    </div>
    <div class="mt-7 grid grid-cols-2 divide-x divide-[#e2ebe0] border-t border-[#e2ebe0] pt-5 sm:grid-cols-4"><div class="dashboard-stat"><span class="stat-icon">▣</span><div><strong>{{ $summary['revenue'] }}</strong><span>Attributed revenue</span></div></div><div class="dashboard-stat"><span class="stat-icon">⌁</span><div><strong>{{ number_format($summary['clicks']) }}</strong><span>Clicks</span></div></div><div class="dashboard-stat"><span class="stat-icon">↔</span><div><strong>{{ $summary['conversions'] }}</strong><span>Conversions</span></div></div><div class="dashboard-stat"><span class="stat-icon">%</span><div><strong>{{ $summary['conversion_rate'] }}%</strong><span>Conversion rate</span></div></div></div>
        </div>
        <div class="payout-card"><p class="eyebrow text-[#b9ef53]">Ready when you are</p><h2 class="mt-4 font-display text-4xl leading-[0.9] tracking-[-0.06em]">One good link can change the month.</h2><p class="mt-5 text-sm leading-6 text-[#c4ded0]">Apply to a marketplace offer and mint a tracked deep link. Put it where your best recommendations already live.</p><a href="{{ route('marketplace') }}" class="lime-button mt-7">Browse offers <span>→</span></a><div class="mt-7 space-y-4 border-t border-white/10 pt-5"><div class="trust-item trust-item-dark"><span>◉</span><div><strong>Transparent tracking</strong><p>See every click and conversion.</p></div></div><div class="trust-item trust-item-dark"><span>⌑</span><div><strong>Trusted attribution</strong><p>Every click is securely attributed to you.</p></div></div><div class="trust-item trust-item-dark"><span>♧</span><div><strong>Built on trust</strong><p>Real brands. Real value. Real people.</p></div></div></div></div>
    </section>

    <section id="create-link" class="mt-3 panel-card">
        <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center"><div><p class="eyebrow">Link studio</p><h2 class="mt-3 font-display text-3xl leading-none tracking-[-0.05em]">Mint links from live offers</h2><p class="mt-2 text-sm text-[#5c7a6c]">Apply to an offer below, then mint a tracked deep link for it. Every click and conversion flows back here.</p></div><span class="hidden rounded-full border border-[#d5e2d2] px-3 py-1 text-xs font-bold text-[#527463] sm:inline-flex">● Trusted attribution</span></div>
        <div class="mt-7 grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-end"><div><label class="field-label" for="linkCampaign">Campaign sub ID</label><input id="linkCampaign" type="text" wire:model.blur="linkCampaign" class="form-input" placeholder="my-first-campaign"></div><a href="{{ route('marketplace') }}" class="primary-button text-center">Browse offers <span>→</span></a></div>
    </section>

    <section class="mt-3 panel-card">
        <div><p class="eyebrow">Public handle</p><h2 class="mt-3 font-display text-3xl leading-none tracking-[-0.05em]">Your links, your name</h2><p class="mt-2 text-sm text-[#5c7a6c]">Branded links look like <span class="font-mono text-xs text-[#315f43]">{{ rtrim(config('app.url'), '/') }}/go/{{ $currentHandle }}/summer-a1b2c3</span>. Pick a handle once — published links keep working even if you change it later.</p></div>
        <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end"><div><label class="field-label" for="handle">Handle</label><input id="handle" type="text" wire:model.blur="handle" class="form-input" placeholder="saifreviews" autocomplete="off">@error('handle')<p class="mt-2 text-xs font-bold text-[#8a2a2a]">{{ $message }}</p>@enderror</div><button wire:loading.attr="disabled" wire:click="saveHandle" class="lime-button">Save handle <span>→</span></button></div>
    </section>

    <section class="mt-10 flex items-end justify-between gap-4"><div><p class="eyebrow">Featured for you</p><h2 class="mt-3 font-display text-3xl leading-none tracking-[-0.05em]">Offers worth a look</h2></div><a href="{{ route('marketplace') }}" class="hidden text-sm font-bold text-[#315f43] sm:inline-flex">View all offers <span class="ml-2">→</span></a></section>
    <div class="mt-5 grid grid-cols-1 gap-3 lg:grid-cols-3">
        @forelse($offers as $offer)
            <article wire:key="dashboard-offer-{{ $offer->id }}" class="program-card"><div class="flex items-start justify-between"><span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#e5f5c8] font-black text-[#315f43]">{{ mb_strtoupper(mb_substr($offer->name, 0, 1)) }}</span><span class="rate-pill">{{ $offer->formattedRate() }}</span></div><h3 class="mt-6 font-bold"><a href="{{ route('marketplace.offers.show', $offer->id) }}" class="transition hover:text-[#4b855d] hover:underline">{{ $offer->name }}</a></h3><p class="mt-2 line-clamp-2 text-sm leading-6 text-[#5c7a6c]">{{ $offer->description }}</p><div class="mt-6 flex items-center justify-between border-t border-[#e3ece1] pt-4 text-xs text-[#5c7a6c]"><span>{{ $offer->cookie_days }} day tracking</span>@if(($applicationStatuses[$offer->id] ?? null) === \AIArmada\AffiliateNetwork\Data\ApplicationStatus::Approved)@if(isset($defaultLinks[$offer->id]))<button type="button" x-data="copyButton" data-copy-value="{{ $defaultLinks[$offer->id] }}" x-on:click="copy" x-bind:disabled="pending" aria-live="polite" class="font-bold text-[#315f43]"><span x-show="! copied && ! failed">Copy link</span><span x-cloak x-show="copied">Copied ✓</span><span x-cloak x-show="failed">Copy failed</span></button>@else<button wire:loading.attr="disabled" wire:click="createOfferLink('{{ $offer->id }}')" class="font-bold text-[#315f43]">Get link <span class="ml-1">→</span></button>@endif@elseif(($applicationStatuses[$offer->id] ?? null) === \AIArmada\AffiliateNetwork\Data\ApplicationStatus::Pending)<span>Pending review</span>@else<button wire:loading.attr="disabled" wire:click="applyToOffer('{{ $offer->id }}')" class="font-bold text-[#315f43]">Apply <span class="ml-1">→</span></button>@endif</div></article>
        @empty
            <div class="panel-card text-sm text-[#5c7a6c]">Offers are loading into the network. Check back shortly.</div>
        @endforelse
    </div>

    <section class="mt-10">
        <div><div class="flex items-end justify-between gap-3"><div><p class="eyebrow">Recent links</p><h2 class="mt-3 font-display text-3xl leading-none tracking-[-0.05em]">Your earning assets</h2></div><a href="{{ route('marketplace') }}" class="text-xs font-bold text-[#315f43]">Create one <span class="ml-1">→</span></a></div><div class="mt-5 space-y-3">@forelse($links as $link)<div wire:key="link-{{ $link->id }}" class="flex items-center gap-3 rounded-2xl border border-[#dbe6dc] bg-white p-4 sm:gap-4"><div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#edf7df] text-lg text-[#315f43]">↗</div><div class="min-w-0 flex-1"><p class="truncate text-sm font-bold">{{ $link->display_name }}</p><p class="mt-1 truncate font-mono text-[10px] text-[#668575]">{{ $link->display_url }}</p><div class="mt-2 flex gap-4 text-xs font-bold text-[#315f43]"><a href="{{ $link->display_url }}">Open link ↗</a><button type="button" x-data="copyButton" data-copy-value="{{ $link->display_url }}" x-on:click="copy" x-bind:disabled="pending" aria-live="polite"><span x-show="! copied && ! failed">Copy link</span><span x-cloak x-show="copied">Copied ✓</span><span x-cloak x-show="failed">Copy failed</span></button>@if($link->sub_id)<span class="font-normal text-[#668575]">Campaign: {{ $link->sub_id }}</span>@endif</div></div><div class="shrink-0 text-right"><p class="text-sm font-bold">{{ number_format($link->clicks) }}</p><p class="text-[10px] uppercase tracking-wider text-[#668575]">clicks</p></div></div>@empty<div class="rounded-2xl border border-dashed border-[#c7d9c3] p-7 text-center text-sm text-[#5c7a6c]">Apply to an offer to mint your first link.</div>@endforelse</div></div>
    </section>
<section class="mt-10 panel-card"><p class="eyebrow">Conversion receipts</p><h2 class="mt-3 font-display text-3xl tracking-[-0.05em]">Every order. Every earning.</h2><div class="mt-5 overflow-x-auto"><table class="w-full text-left text-xs"><thead class="text-[#668575]"><tr><th class="p-3">Order / offer</th><th class="p-3">Event</th><th class="p-3">Commission</th><th class="p-3">Network fee</th><th class="p-3">Your earnings</th><th class="p-3">Status</th></tr></thead><tbody>@forelse($conversions as $conversion)<tr wire:key="receipt-{{ $conversion->id }}" class="border-t border-[#dbe6dc]"><td class="p-3"><strong>{{ $conversion->external_reference }}</strong><p class="mt-1 text-[#668575]">@if($conversion->offer?->isActive() && $conversion->offer->visibility === \AIArmada\AffiliateNetwork\Data\OfferVisibility::Public)<a href="{{ route('marketplace.offers.show', $conversion->offer_id) }}" class="font-bold text-[#315f43] hover:underline">{{ $conversion->offer->name }}</a>@else{{ $conversion->offer?->name }}@endif</p>@if($conversion->coupon_code)<span class="mt-2 inline-flex rounded-full bg-[#e5f5c8] px-2 py-0.5 font-mono text-[10px] font-bold text-[#315f43]">{{ $conversion->coupon_code }}</span>@endif @if($conversion->sub_id)<span class="mt-2 inline-flex rounded-full bg-[#f1f5ed] px-2 py-0.5 text-[10px] font-bold text-[#527463]">sub: {{ $conversion->sub_id }}</span>@endif</td><td class="p-3"><span class="inline-flex rounded-full bg-[#082d25] px-2.5 py-1 text-[10px] font-bold text-white">{{ $conversion->event_type }}</span></td><td class="p-3 whitespace-nowrap">{{ app(\App\Services\AffiliateDashboardService::class)->money((int) $conversion->commission_minor, $conversion->commission_currency) }}</td><td class="p-3 whitespace-nowrap">{{ app(\App\Services\AffiliateDashboardService::class)->money((int) $conversion->fee_minor, $conversion->commission_currency) }}</td><td class="p-3 whitespace-nowrap">{{ app(\App\Services\AffiliateDashboardService::class)->money((int) $conversion->payout_minor, $conversion->commission_currency) }}</td><td class="p-3">{{ $conversion->status->label() }}@if($conversion->status === \AIArmada\AffiliateNetwork\Data\LegStatus::Pending && $conversion->locks_at)<p class="mt-1 text-[10px] text-[#668575]">Locks {{ $conversion->locks_at->setTimezone(config('app.display_timezone'))->format('j M Y') }}</p>@endif</td></tr>@empty<tr><td colspan="6" class="py-8 text-[#668575]">Your first tracked order will appear here. Share a link to get started.</td></tr>@endforelse</tbody></table></div></section>

<section class="mt-10 grid grid-cols-1 gap-3 lg:grid-cols-2">
    <div class="panel-card">
        <p class="eyebrow">Promo codes</p>
        <h2 class="mt-3 font-display text-3xl tracking-[-0.05em]">Share a saving.</h2>
        <div class="mt-5 space-y-3">
            @forelse($coupons as $coupon)
                <div wire:key="coupon-{{ $coupon->id }}" class="flex items-center justify-between gap-3 rounded-2xl border border-[#dbe6dc] bg-white p-4">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-bold">{{ $coupon->offer?->name ?? 'Marketplace offer' }}</p>
                        <p class="mt-1 font-mono text-xs font-bold text-[#315f43]">{{ $coupon->code }}</p>
                        @if($coupon->ends_at)<p class="mt-1 text-[10px] text-[#668575]">Ends {{ $coupon->ends_at->setTimezone(config('app.display_timezone'))->format('j M Y') }}</p>@endif
                    </div>
                    <button type="button" x-data="copyButton" data-copy-value="{{ $coupon->code }}" x-on:click="copy" x-bind:disabled="pending" aria-live="polite" class="shrink-0 rounded-full bg-[#082d25] px-3.5 py-2 text-xs font-bold text-white transition hover:bg-[#315f43]"><span x-show="! copied && ! failed">Copy code</span><span x-cloak x-show="copied">Copied ✓</span><span x-cloak x-show="failed">Copy failed</span></button>
                </div>
            @empty
                <div class="rounded-2xl border border-dashed border-[#c7d9c3] p-6 text-sm text-[#5c7a6c]">No promo codes assigned yet. Merchants can hand you exclusive codes for your audience.</div>
            @endforelse
        </div>
        <div class="mt-4">{{ $coupons->links() }}</div>
    </div>
    <div class="panel-card">
        <p class="eyebrow">Commercial agreements</p>
        <h2 class="mt-3 font-display text-3xl tracking-[-0.05em]">Your private terms.</h2>
        <div class="mt-5 space-y-3">
            @forelse($agreements as $agreement)
                <div wire:key="agreement-{{ $agreement->id }}" class="rounded-2xl border border-[#dbe6dc] bg-white p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0"><p class="truncate text-sm font-bold">{{ $agreement->offer?->name ?? 'Marketplace offer' }}</p><p class="mt-1 text-[10px] font-bold uppercase tracking-wider text-[#668575]">{{ app(\App\Services\AffiliateDashboardService::class)->agreementStatusLabel($agreement) }} · v{{ $agreement->version }}</p></div>
                        <span class="rate-pill shrink-0">@if($agreement->rate_fixed_minor !== null){{ app(\App\Services\AffiliateDashboardService::class)->money((int) $agreement->rate_fixed_minor, $agreement->currency ?? 'MYR') }}@elseif($agreement->rate_base_bp !== null){{ number_format($agreement->rate_base_bp / 100, 2) }}%@else—@endif</span>
                    </div>
                    @if($agreement->network_fee_bp !== null)<p class="mt-3 text-[11px] text-[#5c7a6c]">Your fee: {{ number_format($agreement->network_fee_bp / 100, 2) }}%</p>@endif
                    @if($agreement->ends_at)<p class="mt-1 text-[10px] text-[#668575]">Ends {{ $agreement->ends_at->setTimezone(config('app.display_timezone'))->format('j M Y') }}</p>@endif
                    @if($agreement->status->value === 'proposed')
                        <p class="mt-3 text-[11px] font-bold text-[#315f43]">{{ $agreement->settlement_responsibility->value === 'network' ? 'Network pays you' : 'Merchant pays you' }}@if($agreement->payment_terms_days > 0) · {{ $agreement->payment_terms_days }}-day payment terms @endif</p>
                        @if($agreement->starts_at)<p class="mt-1 text-[11px] text-[#668575]">Effective {{ $agreement->starts_at->setTimezone(config('app.display_timezone'))->format('j M Y') }}</p>@endif
                        @if($agreement->notes)<p class="mt-2 text-sm leading-6 text-[#5c7a6c]">{{ $agreement->notes }}</p>@endif
                        <p class="mt-2 text-[11px] text-[#668575]">These terms have no effect until you accept them. Declining leaves your current terms for this offer unchanged.</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <button wire:click="acceptAgreement('{{ $agreement->id }}')" class="lime-button">Accept terms <span>→</span></button>
                            <button wire:click="rejectAgreement('{{ $agreement->id }}')" class="rounded-full border border-[#c7d9c3] px-4 py-2.5 text-xs font-bold text-[#8a2a2a]">Decline</button>
                        </div>
                    @endif
                </div>
            @empty
                <div class="rounded-2xl border border-dashed border-[#c7d9c3] p-6 text-sm text-[#5c7a6c]">No bespoke agreements yet. A merchant can propose private terms when your traffic performs.</div>
            @endforelse
        </div>
        <div class="mt-4">{{ $agreements->links() }}</div>
    </div>
</section>
</div>
