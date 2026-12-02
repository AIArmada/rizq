<div>
    @if($message)<div class="notice-success" role="status"><span>✓</span>{{ $message }}</div>@endif
    @if($error)<div class="notice-error" role="alert"><span>!</span>{{ $error }}</div>@endif

    @if($invitation && $invitation->offer)
        @php($offer = $invitation->offer)
        <nav class="flex flex-wrap items-center gap-2 text-xs font-bold text-[#5c7a6c]" aria-label="Breadcrumb">
            <a href="{{ route('marketplace') }}" class="hover:text-[#315f43]">← Marketplace</a>
            <span aria-hidden="true">/</span>
            <span class="text-[#315f43]">Private invitation</span>
        </nav>

        <section class="workspace-hero workspace-hero-marketplace relative mt-3 overflow-hidden rounded-[2rem] px-5 py-8 sm:px-8 sm:py-10 lg:px-10 lg:py-12">
            <div class="relative z-10 max-w-2xl">
                <p class="eyebrow text-[#527463]">{{ $offer->site?->name ?? 'Rizq partner' }} @if($offer->category)· {{ $offer->category->name }}@endif</p>
                <h1 class="mt-4 font-display text-5xl leading-[0.88] tracking-[-0.07em] sm:text-6xl">{{ $offer->name }}</h1>
                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <span class="rate-pill">{{ $offer->formattedRate() }}</span>
                    <span class="rounded-full bg-[#082d25] px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-white">Invitation only</span>
                    @if($invitation->auto_approve)<span class="rounded-full bg-[#e5f5c8] px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-[#315f43]">Instant approval</span>@endif
                </div>
                @if($offer->description)<p class="mt-5 max-w-xl text-sm leading-6 text-[#5e7b6e] sm:text-base">{{ $offer->description }}</p>@endif
                @if($invitation->expires_at)<p class="mt-3 text-xs text-[#668575]">This invitation expires {{ $invitation->expires_at->setTimezone(config('app.display_timezone'))->format('j M Y') }}.</p>@endif
                <div class="mt-6 flex flex-wrap items-center gap-2">
                    <button wire:loading.attr="disabled" wire:click="accept" class="lime-button">Accept invitation <span>→</span></button>
                    <a href="{{ route('marketplace') }}" class="outline-button">Back to marketplace</a>
                </div>
            </div>
            <span class="hero-script hero-script-marketplace" aria-hidden="true">A seat<br>saved for<br>you.</span>
        </section>

        @if($offer->terms)
            <section class="panel-card mt-5 max-w-3xl">
                <p class="eyebrow">Offer terms</p>
                <p class="mt-3 text-sm leading-6 text-[#5c7a6c]">{{ $offer->terms }}</p>
            </section>
        @endif
    @else
        <section class="panel-card mt-3 max-w-3xl">
            <p class="eyebrow">Invitation</p>
            <h1 class="mt-3 font-display text-4xl leading-none tracking-[-0.06em]">This invitation isn’t available.</h1>
            <p class="mt-4 text-sm leading-6 text-[#5c7a6c]">The link may have expired, been withdrawn, already been accepted, or been sent to a different creator. Ask the merchant for a fresh invitation.</p>
            <div class="mt-6"><a href="{{ route('marketplace') }}" class="lime-button">Browse the marketplace <span>→</span></a></div>
        </section>
    @endif
</div>
