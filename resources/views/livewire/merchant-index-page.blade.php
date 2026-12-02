<div>
    <section class="workspace-hero workspace-hero-marketplace relative overflow-hidden rounded-[2rem] px-5 py-8 sm:px-8 sm:py-10 lg:px-10 lg:py-12">
        <div class="relative z-10 max-w-2xl">
            <p class="eyebrow text-[#527463]">Verified merchants</p>
            <h1 class="mt-4 font-display text-5xl leading-[0.88] tracking-[-0.07em] sm:text-6xl">Brands worth<br><span class="text-[#4b855d]">recommending.</span></h1>
            <p class="mt-5 max-w-xl text-sm leading-6 text-[#5e7b6e] sm:text-base">Every merchant below is reviewed and verified by the Rizq network. Find one you believe in, then earn from sharing them.</p>
            <div class="mt-7 flex flex-col gap-3 sm:flex-row">
                <a href="#merchants" class="lime-button lime-button-large">Browse merchants <span>→</span></a>
                <a href="{{ route('marketplace') }}" class="outline-button">Browse offers</a>
            </div>
        </div>
        <span class="hero-script hero-script-marketplace" aria-hidden="true">More<br>opportunity<br>together.</span>
    </section>

    <section class="marketplace-filter mt-5">
        <div class="relative min-w-0 flex-1">
            <span class="absolute left-4 top-1/2 -translate-y-1/2 text-lg text-[#8aa395]">⌕</span>
            <input type="search" wire:model.live.debounce.300ms="search" class="form-input mt-0 pl-11" placeholder="Search merchants by name or domain" aria-label="Search merchants by name or domain">
        </div>
    </section>

    <section id="merchants" class="mt-12">
        <div class="flex items-end justify-between gap-4">
            <div>
                <p class="eyebrow">Merchant directory</p>
                <h2 class="mt-3 font-display text-4xl leading-none tracking-[-0.06em] sm:text-5xl">Verified <span class="text-[#4b855d]">merchants.</span></h2>
            </div>
            <span class="hidden text-sm font-semibold text-[#5c7a6c] sm:inline">{{ $sites->total() }} verified <span class="ml-1">→</span></span>
        </div>
        <div class="mt-6 grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
            @forelse($sites as $site)
                <article wire:key="merchant-{{ $site->id }}" class="program-card flex flex-col">
                    <div class="flex items-start justify-between">
                        <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-[#e5f5c8] text-lg font-black text-[#315f43]">{{ mb_strtoupper(mb_substr($site->name, 0, 1)) }}</span>
                        <span class="rounded-full bg-[#e5f5c8] px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-[#315f43]">✓ Verified</span>
                    </div>
                    <h3 class="mt-6 text-lg font-bold">{{ $site->name }}</h3>
                    <p class="mt-1 text-sm text-[#5c7a6c]">{{ $site->domain }}</p>
                    <p class="mt-2 line-clamp-2 text-sm leading-6 text-[#5c7a6c]">{{ $site->description ?: 'A verified Rizq partner.' }}</p>
                    <div class="mt-auto flex items-center justify-between gap-3 pt-5">
                        <span class="text-xs text-[#668575]">{{ $site->offers_count }} {{ \Illuminate\Support\Str::plural('live offer', $site->offers_count) }}</span>
                        <a href="{{ route('merchants.show', $site->id) }}" class="text-xs font-bold text-[#315f43]">View profile <span class="ml-1">→</span></a>
                    </div>
                </article>
            @empty
                <div class="panel-card text-sm text-[#5c7a6c]">No merchants match that search.</div>
            @endforelse
        </div>
        <div class="mt-6">{{ $sites->links() }}</div>
    </section>
</div>
