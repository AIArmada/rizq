<div>
    <section class="mt-2 max-w-2xl">
        <p class="eyebrow">Merchant portal</p>
        <h1 class="mt-3 font-display text-4xl leading-none tracking-[-0.06em] sm:text-5xl">Your <span class="text-[#4b855d]">sites.</span></h1>
        <p class="mt-3 max-w-xl text-sm leading-6 text-[#5c7a6c]">Register a store, wait for network approval, then list offers for affiliates to promote.</p>
    </section>

    @if($message)<div class="notice-success mt-5" role="status"><span>✓</span>{{ $message }}</div>@endif
    @if($error)<div class="notice-error mt-5" role="alert"><span>!</span>{{ $error }}</div>@endif

    <section class="mt-8 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
        @forelse($sites as $site)
            <article wire:key="merchant-site-{{ $site->id }}" class="program-card flex flex-col">
                <div class="flex items-start justify-between">
                    <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-[#e5f5c8] text-lg font-black text-[#315f43]">{{ mb_strtoupper(mb_substr($site->name, 0, 1)) }}</span>
                    <span class="rounded-full px-3 py-1 text-[10px] font-bold uppercase tracking-wider {{ $site->isVerified() ? 'bg-[#e5f5c8] text-[#315f43]' : ($site->isPending() ? 'bg-[#fdf3d7] text-[#8a6d1a]' : 'bg-[#fbe4e4] text-[#8a2a2a]') }}">{{ $site->status->value }}</span>
                </div>
                <h3 class="mt-6 text-lg font-bold">{{ $site->name }}</h3>
                <p class="mt-1 text-sm text-[#5c7a6c]">{{ $site->domain }}</p>
                @if($site->isPending())
                    <p class="mt-3 text-xs leading-5 text-[#9a8a5a]">Waiting for network approval. Nothing is visible yet.</p>
                @endif
                <div class="mt-auto pt-5">
                    <a href="{{ route('merchant.sites.show', $site->id) }}" class="text-xs font-bold text-[#315f43]">Manage site <span class="ml-1">→</span></a>
                </div>
            </article>
        @empty
            <div class="panel-card text-sm text-[#5c7a6c]">No sites yet. Register your first store below.</div>
        @endforelse
            <div class="col-span-full mt-4">{{ $sites->links() }}</div>
    </section>

    <section class="panel-card mt-8 max-w-2xl">
        <h2 class="text-lg font-bold">Register a new site</h2>
        <p class="mt-1 text-sm text-[#5c7a6c]">Approval is manual: the network team reviews every site before it can list offers.</p>
        <div class="mt-5 grid gap-5">
            <div><label class="field-label" for="name">Store name</label><input id="name" type="text" wire:model.blur="name" class="form-input" placeholder="CellMaxx"></div>
            <div><label class="field-label" for="domain">Domain</label><input id="domain" type="text" wire:model.blur="domain" class="form-input font-mono" placeholder="cellmaxx.test"></div>
            <div><label class="field-label" for="description">Description</label><textarea id="description" wire:model.blur="description" class="form-input" rows="2" placeholder="What do you sell?"></textarea></div>
            <div><label class="field-label" for="catalog_url">Catalog URL <span class="font-normal normal-case tracking-normal text-[#6b8a79]">(optional)</span></label><input id="catalog_url" type="url" wire:model.blur="catalog_url" class="form-input font-mono" placeholder="https://cellmaxx.test/api/catalog"></div>
            <div><button wire:click="registerSite" class="lime-button">Register site <span>→</span></button></div>
        </div>
    </section>
</div>
