<div>
    <a href="{{ route('merchant.dashboard') }}" class="text-xs font-bold text-[#5c7a6c]">← All sites</a>
    <section class="mt-3 max-w-2xl">
        <p class="eyebrow">{{ $site->domain }}</p>
        <h1 class="mt-3 font-display text-4xl leading-none tracking-[-0.06em] sm:text-5xl">{{ $site->name }}</h1>
        <p class="mt-3 text-sm">
            <span class="rounded-full px-3 py-1 text-[10px] font-bold uppercase tracking-wider {{ $site->isVerified() ? 'bg-[#e5f5c8] text-[#315f43]' : ($site->isPending() ? 'bg-[#fdf3d7] text-[#8a6d1a]' : 'bg-[#fbe4e4] text-[#8a2a2a]') }}">{{ $site->status->label() }}</span>
        </p>
        @if($site->isVerified())
            <p class="mt-3 text-sm"><a href="{{ route('merchants.show', $site->id) }}" class="font-bold text-[#315f43] hover:underline">View public profile ↗</a></p>
        @endif
    </section>

    @if($message)<div class="notice-success mt-5" role="status"><span>✓</span>{{ $message }}</div>@endif
    @if($error)<div class="notice-error mt-5" role="alert"><span>!</span>{{ $error }}</div>@endif

    @if(!$site->isVerified())
        <div class="panel-card mt-6 text-sm text-[#5c7a6c]">This site is <strong>{{ $site->status->label() }}</strong>. Offers, links, and postbacks stay disabled until the network team approves it.</div>
    @endif

    <section class="panel-card mt-6 max-w-2xl">
        <h2 class="text-lg font-bold">Postback integration</h2>
        <dl class="mt-4 grid gap-3 text-sm">
            <div><dt class="field-label">Endpoint</dt><dd class="form-input font-mono">{{ $integration['postback_url'] }}</dd></div>
            <div><dt class="field-label">Site identifier</dt><dd class="form-input font-mono">{{ $integration['site_identifier'] }}</dd></div>
            <div><dt class="field-label">Catalog token</dt><dd class="text-sm {{ $integration['token_set'] ? 'text-[#315f43]' : 'text-[#8a2a2a]' }}">{{ $integration['token_set'] ? 'Set — used as the Bearer token.' : 'Not set — postbacks will be rejected.' }}</dd></div>
        </dl>
        <div class="mt-5 grid gap-5">
            <div><label class="field-label" for="catalog_url">Catalog URL</label><input id="catalog_url" type="url" wire:model.blur="catalog_url" class="form-input font-mono" placeholder="https://example.com/api/catalog"></div>
            <div><label class="field-label" for="catalog_token">New catalog token <span class="font-normal normal-case tracking-normal text-[#6b8a79]">(leave blank to keep)</span></label><input id="catalog_token" type="password" wire:model.blur="catalog_token" class="form-input font-mono" placeholder="••••••••" autocomplete="new-password"></div>
            <div><button wire:click="saveIntegration" class="lime-button">Save integration <span>→</span></button></div>
        </div>
    </section>

    <section class="mt-10">
        <h2 class="text-lg font-bold">Offers</h2>
        <div class="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @forelse($offers as $offer)
                <article wire:key="merchant-offer-{{ $offer->id }}" class="program-card flex flex-col">
                    <div class="flex items-start justify-between">
                        <h3 class="text-lg font-bold">{{ $offer->name }}</h3>
                        <span class="rounded-full bg-[#f1f5ed] px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-[#5c7a6c]">{{ $offer->status->value }}</span>
                    </div>
                    <p class="mt-2 text-sm text-[#5c7a6c]">{{ $offer->applications_count }} applications · {{ $offer->links_count }} links</p>
                    <div class="mt-auto pt-5">
                        <a href="{{ route('merchant.offers.show', $offer->id) }}" class="text-xs font-bold text-[#315f43]">Manage offer <span class="ml-1">→</span></a>
                    </div>
                </article>
            @empty
                <div class="panel-card text-sm text-[#5c7a6c]">No offers yet.</div>
            @endforelse
            <div class="col-span-full mt-4">{{ $offers->links() }}</div>
        </div>
    </section>

    @if($site->isVerified())
        <section class="panel-card mt-8 max-w-2xl">
            <h2 class="text-lg font-bold">Submit a new offer</h2>
            <p class="mt-1 text-sm text-[#5c7a6c]">Submitted as a draft — the network team publishes it after review.</p>
            <div class="mt-5 grid gap-5">
                <div><label class="field-label" for="offer_name">Offer name</label><input id="offer_name" type="text" wire:model.blur="offer_name" class="form-input" placeholder="5G Booster Launch Deal"></div>
                <div><label class="field-label" for="offer_description">Description</label><textarea id="offer_description" wire:model.blur="offer_description" class="form-input" rows="2"></textarea></div>
                <div><label class="field-label" for="offer_landing_url">Landing URL</label><input id="offer_landing_url" type="url" wire:model.blur="offer_landing_url" class="form-input font-mono" placeholder="https://example.com/deal"></div>
                <div class="grid gap-5 sm:grid-cols-3">
                    <div><label class="field-label" for="offer_rate_base_bp">Rate (bp)</label><input id="offer_rate_base_bp" type="number" wire:model.blur="offer_rate_base_bp" class="form-input" placeholder="1500"></div>
                    <div><label class="field-label" for="offer_currency">Currency</label><input id="offer_currency" type="text" wire:model.blur="offer_currency" class="form-input" maxlength="3"></div>
                    <div><label class="field-label" for="offer_cookie_days">Cookie days</label><input id="offer_cookie_days" type="number" wire:model.blur="offer_cookie_days" class="form-input"></div>
                </div>
                <label class="flex items-center gap-2 text-sm text-[#587267]"><input type="checkbox" wire:model.blur="offer_requires_approval" class="h-4 w-4 rounded border-[#b9ccb9]"> Manually review affiliate applications</label>
                <div><button wire:click="submitOffer" class="lime-button">Submit for review <span>→</span></button></div>
            </div>
        </section>
    @endif
</div>
