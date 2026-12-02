<div>
    <a href="{{ route('merchant.sites.show', $offer->site_id) }}" class="text-xs font-bold text-[#5c7a6c]">← Back to site</a>
    <section class="mt-3 max-w-2xl">
        <p class="eyebrow">Merchant offer · {{ $offer->status->value }}</p>
        <h1 class="mt-3 font-display text-4xl leading-none tracking-[-0.06em] sm:text-5xl">{{ $offer->name }}</h1>
        @if($offer->isActive() && $offer->visibility === \AIArmada\AffiliateNetwork\Data\OfferVisibility::Public && $offer->site?->isVerified())
            <p class="mt-3 text-sm"><a href="{{ route('marketplace.offers.show', $offer->id) }}" class="font-bold text-[#315f43] hover:underline">View public offer ↗</a></p>
        @endif
    </section>

    @if($message)<div class="notice-success mt-5" role="status"><span>✓</span>{{ $message }}</div>@endif
    @if($error)<div class="notice-error mt-5" role="alert"><span>!</span>{{ $error }}</div>@endif

    <section class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div class="panel-card"><p class="eyebrow">Clicks</p><p class="mt-2 text-3xl font-black">{{ number_format($stats['clicks']) }}</p></div>
        <div class="panel-card"><p class="eyebrow">Conversions</p><p class="mt-2 text-3xl font-black">{{ number_format($stats['conversions']) }}</p></div>
        <div class="panel-card"><p class="eyebrow">Referred sales</p><p class="mt-2 text-3xl font-black">{{ $money->money($stats['revenue_minor'], $offer->currency ?? 'MYR') }}</p></div>
        <div class="panel-card"><p class="eyebrow">Applications</p><p class="mt-2 text-3xl font-black">{{ number_format($stats['applications']) }} <span class="text-sm font-bold text-[#5c7a6c]">({{ number_format($stats['pending_applications']) }} pending)</span></p></div>
    </section>

    <section class="panel-card mt-6 max-w-2xl">
        <h2 class="text-lg font-bold">Affiliate approvals</h2>
        <label class="mt-4 flex items-center gap-2 text-sm text-[#587267]"><input type="checkbox" wire:model.blur="requires_approval" class="h-4 w-4 rounded border-[#b9ccb9]"> Manually review each application (off = auto-approve)</label>
        <div class="mt-4"><button wire:click="saveApprovalMode" class="lime-button">Save approval mode <span>→</span></button></div>
    </section>

    @if($offer->isDraft())
        <section class="panel-card mt-6 max-w-2xl">
            <h2 class="text-lg font-bold">Edit draft</h2>
            <p class="mt-1 text-sm text-[#5c7a6c]">Live offer terms are locked once published — contact the network team for changes.</p>
            <div class="mt-5 grid gap-5">
                <div><label class="field-label" for="name">Name</label><input id="name" type="text" wire:model.blur="name" class="form-input"></div>
                <div><label class="field-label" for="description">Description</label><textarea id="description" wire:model.blur="description" class="form-input" rows="2"></textarea></div>
                <div><label class="field-label" for="landing_url">Landing URL</label><input id="landing_url" type="url" wire:model.blur="landing_url" class="form-input font-mono"></div>
                <div class="grid gap-5 sm:grid-cols-3">
                    <div><label class="field-label" for="rate_base_bp">Rate (bp)</label><input id="rate_base_bp" type="number" wire:model.blur="rate_base_bp" class="form-input"></div>
                    <div><label class="field-label" for="rate_fixed_minor">Fixed (minor)</label><input id="rate_fixed_minor" type="number" wire:model.blur="rate_fixed_minor" class="form-input"></div>
                    <div><label class="field-label" for="currency">Currency</label><input id="currency" type="text" wire:model.blur="currency" class="form-input" maxlength="3"></div>
                    <div><label class="field-label" for="cookie_days">Cookie days</label><input id="cookie_days" type="number" wire:model.blur="cookie_days" class="form-input"></div>
                </div>
                <div><button wire:click="saveDraft" class="lime-button">Save draft <span>→</span></button></div>
            </div>
        </section>
    @endif

    <section class="mt-10 max-w-2xl">
        <h2 class="text-lg font-bold">Pending applications</h2>
        <div class="mt-4 grid gap-3">
            @forelse($applications as $application)
                <article wire:key="merchant-application-{{ $application->id }}" class="program-card">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h3 class="font-bold">Affiliate <span class="font-mono text-xs text-[#5c7a6c]">{{ \Illuminate\Support\Str::limit($application->affiliate_id, 8, '') }}</span></h3>
                            @if($application->reason)<p class="mt-1 text-sm text-[#5c7a6c]">{{ $application->reason }}</p>@endif
                        </div>
                    </div>
                    <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center">
                        <button wire:click="approveApplication('{{ $application->id }}')" class="lime-button">Approve</button>
                        <div class="flex flex-1 gap-2">
                            <input type="text" wire:model.blur="rejection_reason" class="form-input mt-0" placeholder="Rejection reason (required to reject)">
                            <button wire:click="rejectApplication('{{ $application->id }}')" class="rounded-full border border-[#c7d9c3] px-4 py-2.5 text-xs font-bold text-[#8a2a2a]">Reject</button>
                        </div>
                    </div>
                </article>
            @empty
                <div class="panel-card text-sm text-[#5c7a6c]">No pending applications.</div>
            @endforelse
            <div class="col-span-full mt-4">{{ $applications->links() }}</div>
        </div>
    </section>
</div>
