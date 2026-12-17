<div>
    <nav class="flex flex-wrap items-center gap-2 text-xs font-bold text-[#5c7a6c]" aria-label="Breadcrumb">
        <a href="{{ route('marketplace') }}" class="hover:text-[#315f43]">← Marketplace</a>
        <span aria-hidden="true">/</span>
        <a href="{{ route('merchants.show', $offer->site_id) }}" class="hover:text-[#315f43]">{{ $offer->site?->name ?? 'Merchant' }}</a>
        <span aria-hidden="true">/</span>
        <span class="text-[#315f43]">{{ $offer->name }}</span>
    </nav>

    <section class="workspace-hero workspace-hero-marketplace relative mt-3 overflow-hidden rounded-[2rem] px-5 py-8 sm:px-8 sm:py-10 lg:px-10 lg:py-12">
        <div class="relative z-10 max-w-2xl">
            <p class="eyebrow text-[#527463]">
                <a href="{{ route('merchants.show', $offer->site_id) }}" class="hover:text-[#315f43] hover:underline">{{ $offer->site?->name ?? 'Rizq partner' }}</a>
                @if($offer->category)· {{ $offer->category->name }}@endif
            </p>
            <h1 class="mt-4 font-display text-5xl leading-[0.88] tracking-[-0.07em] sm:text-6xl">{{ $offer->name }}</h1>
            <div class="mt-4 flex flex-wrap items-center gap-2">
                <span class="rate-pill">{{ $offer->formattedRate() }}</span>
                @if($offer->is_featured)<span class="rounded-full bg-[#082d25] px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-white">Featured</span>@endif
                <span class="rounded-full bg-[#e5f5c8] px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-[#315f43]">✓ Verified merchant</span>
                @if($agreement)<span class="rounded-full bg-[#082d25] px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-[#c7f15c]">Agreed terms · @if($agreement->rateFixedMinor !== null){{ app(\App\Services\AffiliateDashboardService::class)->money((int) $agreement->rateFixedMinor, $agreement->currency ?? 'MYR') }}@elseif($agreement->rateBaseBp !== null){{ number_format($agreement->rateBaseBp / 100, 2) }}%@endif · v{{ $agreement->version }}</span>@endif
                @if($lockingDays > 0)<span class="rounded-full bg-[#f1f5ed] px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-[#527463]">{{ $lockingDays }}-day lock</span>@endif
            </div>
            @if($offer->description)<p class="mt-5 max-w-xl text-sm leading-6 text-[#5e7b6e] sm:text-base">{{ $offer->description }}</p>@endif
            <p class="mt-3 text-xs text-[#668575">{{ $offer->cookie_days }} day tracking · {{ ($offer->network_fee_bp ?? config('affiliate-network.fees.default_bp', 0)) / 100 }}% fee on commission · {{ $offer->requires_approval ? 'Application review required' : 'Instant approval' }}</p>
            <div class="mt-6 flex flex-wrap items-center gap-2">
                <a href="{{ $offer->landing_url }}" target="_blank" rel="noreferrer" class="outline-button">Preview landing page ↗</a>
                @if($applicationStatus === \AIArmada\AffiliateNetwork\Data\ApplicationStatus::Approved)
                    <a href="#link-studio" class="lime-button">Create your link <span>→</span></a>
                @elseif($applicationStatus === \AIArmada\AffiliateNetwork\Data\ApplicationStatus::Pending)
                    <span class="rounded-full bg-[#f1f5ed] px-4 py-2.5 text-xs font-bold text-[#5c7a6c]">Pending review</span>
                @elseif($applicationStatus !== null)
                    <span class="rounded-full bg-[#f1f5ed] px-4 py-2.5 text-xs font-bold text-[#5c7a6c]">{{ $applicationStatus->label() }}</span>
                @else
                    <button wire:loading.attr="disabled" wire:click="applyToOffer" class="lime-button">Apply to promote <span>→</span></button>
                @endif
            </div>
        </div>
        <span class="hero-script hero-script-marketplace" aria-hidden="true">More<br>opportunity<br>together.</span>
    </section>

    <section class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
        <div class="rounded-2xl border border-[#dbe6dc] bg-white p-4"><p class="text-[10px] font-black uppercase tracking-[0.16em] text-[#5c7a6c]">EPC</p><strong class="mt-1 block text-lg font-bold text-[#0a2921]">{{ app(\App\Services\AffiliateDashboardService::class)->money((int) round($metrics->epcMinor), $metrics->currency) }}</strong></div>
        <div class="rounded-2xl border border-[#dbe6dc] bg-white p-4"><p class="text-[10px] font-black uppercase tracking-[0.16em] text-[#5c7a6c]">Conversion rate</p><strong class="mt-1 block text-lg font-bold text-[#0a2921]">{{ number_format($metrics->conversionRate * 100, 1) }}%</strong></div>
        <div class="rounded-2xl border border-[#dbe6dc] bg-white p-4"><p class="text-[10px] font-black uppercase tracking-[0.16em] text-[#5c7a6c]">Reversal rate</p><strong class="mt-1 block text-lg font-bold text-[#0a2921]">{{ number_format($metrics->reversalRate * 100, 1) }}%</strong></div>
        <div class="rounded-2xl border border-[#dbe6dc] bg-white p-4"><p class="text-[10px] font-black uppercase tracking-[0.16em] text-[#5c7a6c]">Avg approval</p><strong class="mt-1 block text-lg font-bold text-[#0a2921]">{{ $metrics->avgApprovalHours !== null ? number_format($metrics->avgApprovalHours, 1).'h' : '—' }}</strong></div>
    </section>

    @if($promotion)
        <section class="mt-5 flex flex-col gap-2 rounded-3xl border border-[#bcd9a1] bg-[#effbdc] p-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="eyebrow text-[#52764e]">Active promotion</p>
                <p class="mt-2 text-sm font-bold text-[#315f43]">{{ $promotion['name'] ?? $promotion['label'] ?? $promotion['title'] ?? 'Bonus earning window' }}</p>
                @if(isset($promotion['ends_at']))<p class="mt-1 text-[11px] text-[#52764e]">Runs until {{ \Carbon\CarbonImmutable::parse($promotion['ends_at'])->setTimezone(config('app.display_timezone'))->format('j M Y') }}</p>@endif
            </div>
            <span class="rate-pill shrink-0">@if(isset($promotion['override_rate_bp'])){{ number_format(((int) $promotion['override_rate_bp']) / 100, 2) }}% override @elseif(isset($promotion['bonus_rate_bp']))+{{ number_format(((int) $promotion['bonus_rate_bp']) / 100, 2) }}% bonus @elseif(isset($promotion['bonus_fixed_minor']))+{{ app(\App\Services\AffiliateDashboardService::class)->money((int) $promotion['bonus_fixed_minor'], $offer->currency ?? 'MYR') }} bonus @elseif(isset($promotion['multiplier'])){{ number_format((float) $promotion['multiplier'], 2) }}× multiplier @else Limited-time bonus @endif</span>
        </section>
    @endif

    @if($pendingAgreement)
        <section class="mt-5 panel-card">
            <p class="eyebrow">Proposed custom terms</p>
            <h2 class="mt-2 font-display text-2xl leading-none tracking-[-0.05em]">Private terms proposed for you</h2>
            <p class="mt-3 text-sm font-bold text-[#315f43]">
                @if($pendingAgreement->rate_fixed_minor !== null)
                    {{ app(\App\Services\AffiliateDashboardService::class)->money((int) $pendingAgreement->rate_fixed_minor, $pendingAgreement->currency ?? 'MYR') }} fixed
                @elseif($pendingAgreement->rate_base_bp !== null)
                    {{ number_format($pendingAgreement->rate_base_bp / 100, 2) }}% commission
                @else
                    Standard offer rate
                @endif
                @if($pendingAgreement->network_fee_bp !== null) · {{ number_format($pendingAgreement->network_fee_bp / 100, 2) }}% network fee @endif
                · {{ $pendingAgreement->settlement_responsibility->value === 'network' ? 'Network pays you' : 'Merchant pays you' }}
                @if($pendingAgreement->payment_terms_days > 0) · {{ $pendingAgreement->payment_terms_days }}-day payment terms @endif
            </p>
            @if($pendingAgreement->starts_at)<p class="mt-1 text-[11px] text-[#668575]">Effective {{ $pendingAgreement->starts_at->setTimezone(config('app.display_timezone'))->format('j M Y') }}</p>@endif
            @if($pendingAgreement->ends_at)<p class="mt-1 text-[11px] text-[#668575]">Expires {{ $pendingAgreement->ends_at->setTimezone(config('app.display_timezone'))->format('j M Y') }}</p>@endif
            @if($pendingAgreement->notes)<p class="mt-2 text-sm leading-6 text-[#5c7a6c]">{{ $pendingAgreement->notes }}</p>@endif
            <p class="mt-2 text-[11px] text-[#668575]">These terms have no effect until you accept them. Declining leaves the standard offer rate in place.</p>
            <div class="mt-4 flex flex-wrap gap-2">
                <button wire:click="acceptAgreement('{{ $pendingAgreement->id }}')" class="lime-button">Accept these terms <span>→</span></button>
                <button wire:click="rejectAgreement('{{ $pendingAgreement->id }}')" class="rounded-full border border-[#c7d9c3] px-4 py-2.5 text-xs font-bold text-[#8a2a2a]">Decline</button>
            </div>
        </section>
    @endif

    @php($restrictions = $offer->restrictions ?? [])
    @if($restrictions !== [])
        <section class="mt-5 panel-card">
            <p class="eyebrow">Offer restrictions</p>
            <div class="mt-3 flex flex-wrap gap-2 text-[11px] font-bold">
                @foreach(['allowed_countries' => 'Allowed countries', 'blocked_countries' => 'Blocked countries', 'allowed_channels' => 'Allowed channels', 'blocked_channels' => 'Blocked channels', 'allowed_devices' => 'Allowed devices', 'blocked_devices' => 'Blocked devices'] as $key => $label)
                    @if(! empty($restrictions[$key]) && is_array($restrictions[$key]))
                        <span class="rounded-full bg-[#f1f5ed] px-3 py-1.5 text-[#527463]">{{ $label }}: {{ implode(', ', $restrictions[$key]) }}</span>
                    @endif
                @endforeach
                @if(isset($restrictions['min_order_minor']))
                    <span class="rounded-full bg-[#f1f5ed] px-3 py-1.5 text-[#527463]">Min order {{ app(\App\Services\AffiliateDashboardService::class)->money((int) $restrictions['min_order_minor'], $offer->currency ?? 'MYR') }}</span>
                @endif
                @if(isset($restrictions['max_order_minor']))
                    <span class="rounded-full bg-[#f1f5ed] px-3 py-1.5 text-[#527463]">Max order {{ app(\App\Services\AffiliateDashboardService::class)->money((int) $restrictions['max_order_minor'], $offer->currency ?? 'MYR') }}</span>
                @endif
            </div>
        </section>
    @endif

    @if(! empty($offer->event_rates))
        <section class="mt-5 panel-card">
            <p class="eyebrow">Multi-event CPA</p>
            <h2 class="mt-2 font-display text-2xl leading-none tracking-[-0.05em]">Earn on more than a purchase</h2>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="text-[#668575]"><tr><th class="p-3">Event</th><th class="p-3">Rate</th></tr></thead>
                    <tbody>
                        @foreach($offer->event_rates as $eventName => $rate)
                            <tr class="border-t border-[#dbe6dc]">
                                <td class="p-3 font-bold text-[#315f43]">{{ $eventName }}</td>
                                <td class="p-3">
                                    @if(is_array($rate))
                                        @if(isset($rate['rate_fixed_minor']) && is_numeric($rate['rate_fixed_minor']))
                                            {{ app(\App\Services\AffiliateDashboardService::class)->money((int) $rate['rate_fixed_minor'], $offer->currency ?? 'MYR') }}
                                        @elseif(isset($rate['rate_base_bp']) && is_numeric($rate['rate_base_bp']))
                                            {{ number_format(((int) $rate['rate_base_bp']) / 100, 2) }}%
                                        @else
                                            —
                                        @endif
                                    @elseif(is_numeric($rate))
                                        {{ app(\App\Services\AffiliateDashboardService::class)->money((int) $rate, $offer->currency ?? 'MYR') }}
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if($coupons->isNotEmpty())
        <section class="mt-5 panel-card">
            <p class="eyebrow">Your promo codes</p>
            <h2 class="mt-2 font-display text-2xl leading-none tracking-[-0.05em]">Exclusive to your audience</h2>
            <div class="mt-4 flex flex-wrap gap-2">
                @foreach($coupons as $coupon)
                    <span wire:key="offer-coupon-{{ $coupon->id }}" class="inline-flex items-center gap-2 rounded-full border border-[#dbe6dc] bg-[#fbfcf9] px-3 py-2">
                        <span class="font-mono text-xs font-bold text-[#315f43]">{{ $coupon->code }}</span>
                        <button type="button" x-data="copyButton" data-copy-value="{{ $coupon->code }}" x-on:click="copy" x-bind:disabled="pending" aria-live="polite" class="text-[10px] font-bold text-[#527463]"><span x-show="! copied && ! failed">Copy</span><span x-cloak x-show="copied">Copied ✓</span><span x-cloak x-show="failed">Copy failed</span></button>
                    </span>
                @endforeach
            </div>
        </section>
    @endif

    @if($message)<div class="notice-success mt-5" role="status"><span>✓</span>{{ $message }}</div>@endif
    @if($error)<div class="notice-error mt-5" role="alert"><span>!</span>{{ $error }}</div>@endif

    @if($offer->terms)
        <section class="panel-card mt-5 max-w-3xl">
            <p class="eyebrow">Offer terms</p>
            <p class="mt-3 text-sm leading-6 text-[#5c7a6c]">{{ $offer->terms }}</p>
        </section>
    @endif

    <section class="mt-12">
        <div><p class="eyebrow">Marketing assets</p><h2 class="mt-3 font-display text-4xl leading-none tracking-[-0.06em] sm:text-5xl">Creatives ready <span class="text-[#4b855d]">to share.</span></h2></div>
        <div class="mt-6 grid grid-cols-1 gap-3 lg:grid-cols-2">
            @forelse($offer->creatives->where('is_active', true)->sortBy('sort_order') as $creative)
                <article wire:key="creative-{{ $creative->id }}" class="program-card">
                    @php($assetUrl = $creative->getAssetUrl())
                    <div class="flex items-start justify-between gap-3">
                        <div><h3 class="font-bold">{{ $creative->name }}</h3><p class="mt-1 text-[10px] font-bold uppercase tracking-wider text-[#668575]">{{ $creative->type->value }}</p></div>
                    </div>
                    @if(in_array($creative->type, [\AIArmada\AffiliateNetwork\Data\CreativeType::Banner, \AIArmada\AffiliateNetwork\Data\CreativeType::Image], true) && $assetUrl)
                        <img src="{{ $assetUrl }}" alt="{{ $creative->name }}" class="mt-4 w-full rounded-xl border border-[#dbe6dc] object-cover" loading="lazy">
                        <p class="mt-2 text-xs text-[#668575]">@if($creative->width && $creative->height){{ $creative->width }} × {{ $creative->height }} · @endif<a href="{{ $assetUrl }}" target="_blank" rel="noreferrer" class="font-bold text-[#315f43]">Open full size ↗</a></p>
                        <div class="mt-3 flex flex-wrap gap-2"><button type="button" x-data="copyButton" data-copy-value="{{ $assetUrl }}" x-on:click="copy" x-bind:disabled="pending" aria-live="polite" class="rounded-full border border-[#c7d9c3] px-3.5 py-2 text-xs font-bold text-[#315f43]"><span x-show="! copied && ! failed">Copy image URL</span><span x-cloak x-show="copied">Copied ✓</span><span x-cloak x-show="failed">Copy failed</span></button></div>
                    @elseif(in_array($creative->type, [\AIArmada\AffiliateNetwork\Data\CreativeType::Text, \AIArmada\AffiliateNetwork\Data\CreativeType::Email], true) && $creative->description)
                        <p class="mt-4 rounded-xl bg-[#f1f5ed] p-4 text-sm leading-6 text-[#3c5a4d]">{{ $creative->description }}</p>
                        <div class="mt-3 flex flex-wrap gap-2"><button type="button" x-data="copyButton" data-copy-value="{{ $creative->description }}" x-on:click="copy" x-bind:disabled="pending" aria-live="polite" class="rounded-full border border-[#c7d9c3] px-3.5 py-2 text-xs font-bold text-[#315f43]"><span x-show="! copied && ! failed">Copy text</span><span x-cloak x-show="copied">Copied ✓</span><span x-cloak x-show="failed">Copy failed</span></button></div>
                    @elseif($creative->type === \AIArmada\AffiliateNetwork\Data\CreativeType::Html && $creative->html_code)
                        <pre class="mt-4 overflow-x-auto rounded-xl bg-[#082d25] p-4 font-mono text-xs leading-5 text-[#d9efe0]">{{ $creative->html_code }}</pre>
                        <div class="mt-3 flex flex-wrap gap-2"><button type="button" x-data="copyButton" data-copy-value="{{ $creative->html_code }}" x-on:click="copy" x-bind:disabled="pending" aria-live="polite" class="rounded-full border border-[#c7d9c3] px-3.5 py-2 text-xs font-bold text-[#315f43]"><span x-show="! copied && ! failed">Copy HTML</span><span x-cloak x-show="copied">Copied ✓</span><span x-cloak x-show="failed">Copy failed</span></button></div>
                    @elseif($assetUrl)
                        <div class="mt-4"><a href="{{ $assetUrl }}" target="_blank" rel="noreferrer" class="font-bold text-[#315f43]">@if($creative->type === \AIArmada\AffiliateNetwork\Data\CreativeType::Video)Open video @elseif($creative->type === \AIArmada\AffiliateNetwork\Data\CreativeType::Document)Open document @elseOpen asset @endif↗</a></div>
                        <div class="mt-3 flex flex-wrap gap-2"><button type="button" x-data="copyButton" data-copy-value="{{ $assetUrl }}" x-on:click="copy" x-bind:disabled="pending" aria-live="polite" class="rounded-full border border-[#c7d9c3] px-3.5 py-2 text-xs font-bold text-[#315f43]"><span x-show="! copied && ! failed">Copy URL</span><span x-cloak x-show="copied">Copied ✓</span><span x-cloak x-show="failed">Copy failed</span></button></div>
                    @endif
                    @if($applicationStatus === \AIArmada\AffiliateNetwork\Data\ApplicationStatus::Approved && $links->isNotEmpty())
                        @php($embedCode = app(\App\Services\AffiliateMarketplaceService::class)->creativeEmbedCode($creative, $links->first()->display_url))
                        @if($embedCode)
                            <div class="mt-3 flex flex-wrap gap-2"><button type="button" x-data="copyButton" data-copy-value="{{ $embedCode }}" x-on:click="copy" x-bind:disabled="pending" aria-live="polite" class="rounded-full bg-[#082d25] px-3.5 py-2 text-xs font-bold text-white transition hover:bg-[#315f43]"><span x-show="! copied && ! failed">Copy embed code</span><span x-cloak x-show="copied">Copied ✓</span><span x-cloak x-show="failed">Copy failed</span></button></div>
                        @endif
                    @endif
                </article>
            @empty
                <div class="panel-card text-sm text-[#5c7a6c]">No marketing assets yet — your tracking link below is all you need.</div>
            @endforelse
        </div>
    </section>

    <section id="link-studio" class="panel-card mt-12 max-w-3xl scroll-mt-24">
        <p class="eyebrow">Link studio</p>
        <h2 class="mt-3 font-display text-3xl leading-none tracking-[-0.05em]">Your tracking links</h2>
        @if($applicationStatus === \AIArmada\AffiliateNetwork\Data\ApplicationStatus::Approved)
            <p class="mt-2 text-sm text-[#5c7a6c]">Mint a tracked deep link for this offer. Every click and conversion flows back to your dashboard.</p>
            <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div><label class="field-label" for="linkCampaign">Campaign sub ID</label><input id="linkCampaign" type="text" wire:model.blur="linkCampaign" class="form-input" placeholder="my-first-campaign"></div>
                <div><label class="field-label" for="linkSub2">Sub ID 2 <span class="font-normal normal-case tracking-normal text-[#6b8a79]">(optional)</span></label><input id="linkSub2" type="text" wire:model.blur="linkSub2" class="form-input" placeholder="audience" autocomplete="off"></div>
                <div><label class="field-label" for="linkSub3">Sub ID 3 <span class="font-normal normal-case tracking-normal text-[#6b8a79]">(optional)</span></label><input id="linkSub3" type="text" wire:model.blur="linkSub3" class="form-input" placeholder="placement" autocomplete="off"></div>
            </div>
            <div class="mt-4"><button wire:loading.attr="disabled" wire:click="createOfferLink" class="lime-button">Create link <span>→</span></button></div>
            <div class="mt-5 border-t border-[#e2ebe0] pt-5">
                <p class="field-label">Link style</p>
                <div class="mt-2 flex flex-wrap gap-4" role="radiogroup" aria-label="Link style">
                    <label class="flex cursor-pointer items-center gap-2 text-sm font-bold text-[#315f43]"><input type="radio" wire:model.live="linkStyle" value="short" class="h-4 w-4 accent-[#315f43]"> Short</label>
                    <label class="flex cursor-pointer items-center gap-2 text-sm font-bold text-[#315f43]"><input type="radio" wire:model.live="linkStyle" value="branded" class="h-4 w-4 accent-[#315f43]"> Branded <span class="font-mono text-xs font-normal text-[#668575]">/go/{{ $handle }}/…</span></label>
                </div>
                @if($linkStyle === 'branded')
                    <div class="mt-3 max-w-sm"><label class="field-label" for="linkLabel">Link label <span class="font-normal normal-case tracking-normal text-[#6b8a79]">(optional)</span></label><input id="linkLabel" type="text" wire:model.blur="linkLabel" class="form-input" placeholder="summer" autocomplete="off"></div>
                @endif
            </div>
            <div class="mt-5 border-t border-[#e2ebe0] pt-5">
                <p class="field-label">UTM tags <span class="font-normal normal-case tracking-normal text-[#6b8a79]">(optional — baked into this link)</span></p>
                <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div><label class="field-label" for="utmSource">Source</label><input id="utmSource" type="text" wire:model.blur="utm_source" class="form-input" placeholder="tiktok" autocomplete="off"></div>
                    <div><label class="field-label" for="utmMedium">Medium</label><input id="utmMedium" type="text" wire:model.blur="utm_medium" class="form-input" placeholder="social" autocomplete="off"></div>
                    <div><label class="field-label" for="utmCampaign">Campaign</label><input id="utmCampaign" type="text" wire:model.blur="utm_campaign" class="form-input" placeholder="launch-post" autocomplete="off"></div>
                    <div><label class="field-label" for="utmContent">Content</label><input id="utmContent" type="text" wire:model.blur="utm_content" class="form-input" placeholder="video-1" autocomplete="off"></div>
                    <div class="sm:col-span-2"><label class="field-label" for="utmTerm">Term</label><input id="utmTerm" type="text" wire:model.blur="utm_term" class="form-input" placeholder="signal-booster" autocomplete="off"></div>
                </div>
            </div>
            @if($createdLink)<div class="mt-4 flex flex-col gap-3 rounded-2xl border border-[#bcd9a1] bg-[#effbdc] p-4 sm:flex-row sm:items-center sm:justify-between"><div class="min-w-0"><p class="eyebrow text-[#52764e]">Your new tracked link</p><p class="mt-1 truncate font-mono text-sm text-[#315f43]">{{ $createdLink }}</p></div><a href="{{ $createdLink }}" class="shrink-0 text-xs font-bold text-[#315f43]">Open link ↗</a><button type="button" x-data="copyButton" data-copy-value="{{ $createdLink }}" x-on:click="copy" x-bind:disabled="pending" aria-live="polite" class="shrink-0 rounded-full bg-[#315f43] px-4 py-2 text-xs font-bold text-white"><span x-show="! copied && ! failed">Copy link</span><span x-cloak x-show="copied">Copied ✓</span><span x-cloak x-show="failed">Copy failed</span></button></div>@endif
            <div class="mt-6 space-y-3">
                @forelse($links as $link)
                    <div wire:key="offer-link-{{ $link->id }}" class="flex items-center gap-3 rounded-2xl border border-[#dbe6dc] bg-white p-4 sm:gap-4">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#edf7df] text-lg text-[#315f43]">↗</div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-mono text-[10px] text-[#668575]">{{ $link->display_url }}</p>
                            <div class="mt-2 flex gap-4 text-xs font-bold text-[#315f43]">
                                <a href="{{ $link->display_url }}">Open link ↗</a>
                                <button type="button" x-data="copyButton" data-copy-value="{{ $link->display_url }}" x-on:click="copy" x-bind:disabled="pending" aria-live="polite"><span x-show="! copied && ! failed">Copy link</span><span x-cloak x-show="copied">Copied ✓</span><span x-cloak x-show="failed">Copy failed</span></button>
                                @if($link->sub_id)<span class="font-normal text-[#668575]">Campaign: {{ $link->sub_id }}</span>@endif
                                @if($link->sub_id_2)<span class="font-normal text-[#668575]">Sub 2: {{ $link->sub_id_2 }}</span>@endif
                                @if($link->sub_id_3)<span class="font-normal text-[#668575]">Sub 3: {{ $link->sub_id_3 }}</span>@endif
                            </div>
                        </div>
                        <div class="shrink-0 text-right"><p class="text-sm font-bold">{{ number_format($link->clicks) }}</p><p class="text-[10px] uppercase tracking-wider text-[#668575]">clicks</p></div>
                    </div>
                @empty
                    <div class="rounded-2xl border border-dashed border-[#c7d9c3] p-7 text-center text-sm text-[#5c7a6c]">No links yet — create your first one above.</div>
                @endforelse
            </div>
        @elseif($applicationStatus === \AIArmada\AffiliateNetwork\Data\ApplicationStatus::Pending)
            <p class="mt-3 text-sm text-[#5c7a6c]">Your application is under review. The link studio unlocks once the merchant approves you.</p>
        @else
            <p class="mt-3 text-sm text-[#5c7a6c]">Apply to this offer to unlock the link studio and start earning.</p>
            <div class="mt-4"><button wire:loading.attr="disabled" wire:click="applyToOffer" class="lime-button">Apply to promote <span>→</span></button></div>
        @endif
    </section>
</div>
