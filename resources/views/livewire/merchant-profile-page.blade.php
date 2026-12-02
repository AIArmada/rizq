<div>
    <a href="{{ route('marketplace') }}" class="text-xs font-bold text-[#5c7a6c]">← All offers</a>

    <section class="workspace-hero workspace-hero-marketplace relative overflow-hidden rounded-[2rem] px-5 py-8 sm:px-8 sm:py-10 lg:px-10 lg:py-12">
        <div class="relative z-10 max-w-2xl">
            <p class="eyebrow text-[#527463]">Verified merchant · {{ $site->domain }}</p>
            <h1 class="mt-4 font-display text-5xl leading-[0.88] tracking-[-0.07em] sm:text-6xl">{{ $site->name }}</h1>
            <p class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-[#e5f5c8] px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-[#315f43]">✓ Verified by Rizq</p>
            <p class="mt-5 max-w-xl text-sm leading-6 text-[#5e7b6e] sm:text-base">{{ $site->description ?: 'A verified Rizq partner. Apply to an offer below to start earning.' }}</p>
            <div class="mt-6 flex flex-wrap items-center gap-2 text-xs font-bold">
                <a href="https://{{ $site->domain }}" target="_blank" rel="noreferrer" class="rounded-full border border-[#c7d9c3] bg-white/60 px-3.5 py-2 text-[#315f43]">Visit {{ $site->domain }} ↗</a>
                <a href="#offers" class="lime-button">View offers <span>→</span></a>
            </div>
            @if($publicContactMethods->isNotEmpty())
                <div class="mt-6 flex flex-wrap gap-2">
                    @foreach($publicContactMethods as $contact)
                        @php($display = $contact->display_value ?: $contact->value)
                        @if($contact->type === 'email')
                            <a wire:key="contact-{{ $contact->id }}" href="mailto:{{ $contact->value }}" class="rounded-full border border-[#c7d9c3] bg-white/60 px-3.5 py-2 text-xs font-bold text-[#315f43]">{{ $contact->label ?: 'Email' }}: {{ $display }}</a>
                        @elseif($contact->type === 'website')
                            <a wire:key="contact-{{ $contact->id }}" href="{{ \Illuminate\Support\Str::startsWith($contact->value, ['http://', 'https://']) ? $contact->value : 'https://'.$contact->value }}" target="_blank" rel="noreferrer" class="rounded-full border border-[#c7d9c3] bg-white/60 px-3.5 py-2 text-xs font-bold text-[#315f43]">{{ $contact->label ?: 'Website' }} ↗</a>
                        @elseif(in_array($contact->type, ['phone', 'mobile'], true))
                            <a wire:key="contact-{{ $contact->id }}" href="tel:{{ $contact->value }}" class="rounded-full border border-[#c7d9c3] bg-white/60 px-3.5 py-2 text-xs font-bold text-[#315f43]">{{ $contact->label ?: ucfirst($contact->type) }}: {{ $display }}</a>
                        @else
                            <span wire:key="contact-{{ $contact->id }}" class="rounded-full border border-[#c7d9c3] bg-white/60 px-3.5 py-2 text-xs font-bold text-[#315f43]">{{ $contact->label ?: ucfirst($contact->type) }}: {{ $display }}</span>
                        @endif
                    @endforeach
                </div>
            @endif
            @if($publicSocialProfiles->isNotEmpty())
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach($publicSocialProfiles as $profile)
                        @if($profile->profileUrl())
                            <a wire:key="social-{{ $profile->id }}" href="{{ $profile->profileUrl() }}" target="_blank" rel="noreferrer" class="rounded-full border border-[#c7d9c3] bg-white/60 px-3.5 py-2 text-xs font-bold text-[#315f43]">{{ ucfirst($profile->platform) }}{{ $profile->handle ? ' · '.$profile->handle : '' }} ↗</a>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>
        <span class="hero-script hero-script-marketplace" aria-hidden="true">More<br>opportunity<br>together.</span>
    </section>

    @if($message)<div class="notice-success mt-5" role="status"><span>✓</span>{{ $message }}</div>@endif
    @if($error)<div class="notice-error mt-5" role="alert"><span>!</span>{{ $error }}</div>@endif
    @if($createdLink)<div class="mt-4 flex flex-col gap-3 rounded-2xl border border-[#bcd9a1] bg-[#effbdc] p-4 sm:flex-row sm:items-center sm:justify-between"><div class="min-w-0"><p class="eyebrow text-[#52764e]">Your new tracked link</p><p class="mt-1 truncate font-mono text-sm text-[#315f43]">{{ $createdLink }}</p></div><a href="{{ $createdLink }}" class="shrink-0 text-xs font-bold text-[#315f43]">Open link ↗</a><button type="button" x-data="copyButton(@js($createdLink))" x-on:click="copy" class="shrink-0 rounded-full bg-[#315f43] px-4 py-2 text-xs font-bold text-white"><span x-show="! copied">Copy link</span><span x-cloak x-show="copied">Copied ✓</span></button></div>@endif

    <section id="offers" class="mt-12">
        <div class="flex items-end justify-between gap-4">
            <div>
                <p class="eyebrow">Live offers</p>
                <h2 class="mt-3 font-display text-4xl leading-none tracking-[-0.06em] sm:text-5xl">Offers from <span class="text-[#4b855d]">{{ $site->name }}.</span></h2>
            </div>
            <span class="hidden text-sm font-semibold text-[#5c7a6c] sm:inline">{{ $offers->total() }} available <span class="ml-1">→</span></span>
        </div>
        <div class="mt-6 grid grid-cols-1 gap-3 lg:grid-cols-2 2xl:grid-cols-3">
            @forelse($offers as $offer)
                <article wire:key="merchant-profile-offer-{{ $offer->id }}" class="offer-card">
                    <div class="offer-art offer-art-{{ $loop->iteration % 3 + 1 }}">
                        @php($art = $offer->creatives->firstWhere('type', \AIArmada\AffiliateNetwork\Data\CreativeType::Banner)?->getAssetUrl())
                        @if($art)<img src="{{ $art }}" alt="{{ $offer->name }}" class="absolute inset-0 h-full w-full object-cover" loading="lazy">@endif
                        <span class="offer-art-label relative z-10">{{ $offer->category?->name ?? 'Partner offer' }}</span>
                    </div>
                    <div class="flex min-w-0 flex-1 flex-col p-5">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="eyebrow">{{ $offer->is_featured ? 'Featured opportunity' : 'Partner offer' }}</p>
                                <h3 class="mt-2 text-lg font-bold"><a href="{{ route('marketplace.offers.show', $offer->id) }}" class="transition hover:text-[#4b855d] hover:underline">{{ $offer->name }}</a></h3>
                            </div>
                            <span class="rate-pill shrink-0">{{ $offer->formattedRate() }}</span>
                        </div>
                        <p class="mt-3 text-sm leading-6 text-[#5c7a6c]">{{ $offer->description }}</p>
                        <div class="mt-auto flex flex-wrap items-center justify-between gap-3 border-t border-[#edf2eb] pt-5">
                            <span class="text-xs text-[#668575]">{{ $offer->cookie_days }} day tracking · {{ ($offer->network_fee_bp ?? config('affiliate-network.fees.default_bp', 0)) / 100 }}% fee on commission</span>
                            <div class="flex flex-wrap gap-2">
                                <a href="{{ $offer->landing_url }}" target="_blank" rel="noreferrer" class="rounded-full border border-[#c7d9c3] px-3.5 py-2 text-xs font-bold text-[#315f43]">Preview</a>
                                @if(($applicationStatuses[$offer->id] ?? null) === \AIArmada\AffiliateNetwork\Data\ApplicationStatus::Approved)
                                    <span class="rounded-full bg-[#e5f5c8] px-3.5 py-2 text-xs font-bold text-[#315f43]">✓ Approved</span>
                                    @if(isset($defaultLinks[$offer->id]))
                                        <a href="{{ $defaultLinks[$offer->id] }}" class="text-xs font-bold text-[#315f43]">Open link ↗</a>
                                        <button type="button" x-data="copyButton(@js($defaultLinks[$offer->id]))" x-on:click="copy" class="rounded-full bg-[#082d25] px-3.5 py-2 text-xs font-bold text-white transition hover:bg-[#315f43]"><span x-show="! copied">Copy link</span><span x-cloak x-show="copied">Copied ✓</span></button>
                                    @else
                                        <button wire:loading.attr="disabled" wire:click="createOfferLink('{{ $offer->id }}')" class="rounded-full bg-[#082d25] px-3.5 py-2 text-xs font-bold text-white transition hover:bg-[#315f43]">Get link <span class="ml-1">→</span></button>
                                    @endif
                                @elseif(($applicationStatuses[$offer->id] ?? null) === \AIArmada\AffiliateNetwork\Data\ApplicationStatus::Pending)
                                    <span class="rounded-full bg-[#f1f5ed] px-3.5 py-2 text-xs font-bold text-[#5c7a6c]">Pending review</span>
                                @elseif(isset($applicationStatuses[$offer->id]))
                                    <span class="rounded-full bg-[#f1f5ed] px-3.5 py-2 text-xs font-bold text-[#5c7a6c]">{{ $applicationStatuses[$offer->id]->label() }}</span>
                                @else
                                    <button wire:loading.attr="disabled" wire:click="applyToOffer('{{ $offer->id }}')" class="rounded-full bg-[#082d25] px-3.5 py-2 text-xs font-bold text-white transition hover:bg-[#315f43]">Apply <span class="ml-1">→</span></button>
                                @endif
                            </div>
                        </div>
                    </div>
                </article>
            @empty
                <div class="panel-card text-sm text-[#5c7a6c]">No live offers from this merchant yet.</div>
            @endforelse
        </div>
        <div class="mt-6">{{ $offers->links() }}</div>
    </section>
</div>
