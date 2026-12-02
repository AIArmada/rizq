<div>
    <section class="workspace-hero workspace-hero-marketplace relative overflow-hidden rounded-[2rem] px-5 py-8 sm:px-8 sm:py-10 lg:px-10 lg:py-12">
        <div class="relative z-10 max-w-2xl">
            <p class="eyebrow text-[#527463]">Creator postbacks</p>
            <h1 class="mt-4 font-display text-5xl leading-[0.88] tracking-[-0.07em] sm:text-6xl">Your conversions,<br><span class="text-[#4b855d]">in your stack.</span></h1>
            <p class="mt-5 max-w-xl text-sm leading-6 text-[#5e7b6e] sm:text-base">Get a signed server-to-server callback whenever a conversion is recorded, locked, reversed, or adjusted — so your own tools stay in sync.</p>
        </div>
        <span class="hero-script hero-script-marketplace" aria-hidden="true">Signals<br>that travel<br>with you.</span>
    </section>

    @if($message)<div class="notice-success mt-5" role="status"><span>✓</span>{{ $message }}</div>@endif
    @if($error)<div class="notice-error mt-5" role="alert"><span>!</span>{{ $error }}</div>@endif

    <section class="mt-5 panel-card">
        <p class="eyebrow">New endpoint</p>
        <h2 class="mt-3 font-display text-3xl leading-none tracking-[-0.05em]">Send events somewhere useful</h2>
        <p class="mt-2 text-sm text-[#5c7a6c]">Add a URL template. Rizq fills the macros with live conversion values before it calls your server.</p>

        <form wire:submit="saveEndpoint" class="mt-6 grid grid-cols-1 gap-4 lg:grid-cols-2">
            <div>
                <label class="field-label" for="endpointOfferId">Offer scope</label>
                <select id="endpointOfferId" wire:model="endpointOfferId" class="form-input">
                    <option value="">All offers</option>
                    @foreach($offers as $offer)
                        <option value="{{ $offer->id }}">{{ $offer->name }}</option>
                    @endforeach
                </select>
                @error('endpointOfferId')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="field-label" for="httpMethod">HTTP method</label>
                <select id="httpMethod" wire:model="httpMethod" class="form-input">
                    <option value="POST">POST</option>
                    <option value="GET">GET</option>
                </select>
            </div>
            <div class="lg:col-span-2">
                <label class="field-label" for="urlTemplate">URL template</label>
                <input id="urlTemplate" type="text" wire:model.blur="urlTemplate" class="form-input" placeholder="https://your-app.test/hooks/rizq?leg={leg_id}&event={event_type}&payout={payout_minor}" autocomplete="off">
                @error('urlTemplate')<p class="form-error">{{ $message }}</p>@enderror
                <p class="mt-2 text-[11px] leading-5 text-[#668575]">Available macros: <span class="font-mono text-[10px] text-[#315f43]">{{ implode(' ', $urlMacros) }}</span></p>
            </div>
            <div class="lg:col-span-2">
                <p class="field-label">Subscribed events</p>
                <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                    @foreach($eventTypes as $eventType)
                        <label class="flex items-center gap-2 rounded-2xl border border-[#dbe6dc] bg-[#fbfcf9] px-4 py-3 text-sm font-bold text-[#315f43]">
                            <input type="checkbox" wire:model="events" value="{{ $eventType->value }}" class="h-4 w-4 accent-[#315f43]">
                            {{ $eventType->label() }}
                        </label>
                    @endforeach
                </div>
                @error('events')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <div class="lg:col-span-2">
                <label class="field-label" for="signingSecret">Signing secret <span class="font-normal normal-case tracking-normal text-[#6b8a79]">(optional — used for HMAC signatures)</span></label>
                <input id="signingSecret" type="password" wire:model.blur="signingSecret" class="form-input" placeholder="Leave blank for unsigned callbacks" autocomplete="new-password">
                @error('signingSecret')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <div class="lg:col-span-2">
                <button type="submit" class="lime-button" wire:loading.attr="disabled">Save endpoint <span>→</span></button>
            </div>
        </form>
    </section>

    <section class="mt-10">
        <div class="flex items-end justify-between gap-3">
            <div><p class="eyebrow">Configured endpoints</p><h2 class="mt-3 font-display text-3xl leading-none tracking-[-0.05em]">Where events go</h2></div>
            <span class="text-xs font-bold text-[#668575]">{{ $endpoints->total() }} {{ \Illuminate\Support\Str::plural('endpoint', $endpoints->total()) }}</span>
        </div>
        <div class="mt-5 space-y-3">
            @forelse($endpoints as $endpoint)
                <article wire:key="postback-endpoint-{{ $endpoint->id }}" class="rounded-2xl border border-[#dbe6dc] bg-white p-5">
                    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-full bg-[#082d25] px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-white">{{ $endpoint->http_method }}</span>
                                <span class="rounded-full bg-[#e5f5c8] px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-[#315f43]">{{ $endpoint->offer_id ? (($endpointOffers[(string) $endpoint->offer_id] ?? null)?->name ?? 'Offer') : 'All offers' }}</span>
                                @if($endpoint->signing_secret_encrypted)<span class="rounded-full bg-[#edf7df] px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-[#315f43]">Signed</span>@endif
                                @if(! $endpoint->is_active)<span class="rounded-full bg-[#f1f5ed] px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-[#5c7a6c]">Paused</span>@endif
                            </div>
                            <p class="mt-3 break-all font-mono text-xs text-[#315f43]">{{ $endpoint->url_template }}</p>
                            <div class="mt-3 flex flex-wrap gap-1.5">
                                @foreach($endpoint->eventTypes() as $eventType)
                                    <span class="rounded-full bg-[#f1f5ed] px-2.5 py-1 text-[10px] font-bold text-[#527463]">{{ $eventType->label() }}</span>
                                @endforeach
                            </div>
                            <p class="mt-3 text-[10px] text-[#668575]">Added {{ $endpoint->created_at->setTimezone(config('app.display_timezone'))->format('j M Y') }}</p>
                        </div>
                        <button type="button" wire:click="deleteEndpoint('{{ $endpoint->id }}')" wire:loading.attr="disabled" class="shrink-0 rounded-full border border-[#edc0b8] bg-[#fff7f5] px-4 py-2 text-xs font-bold text-[#a44338] transition hover:border-[#a44338]">Delete</button>
                    </div>
                </article>
            @empty
                <div class="rounded-2xl border border-dashed border-[#c7d9c3] p-7 text-center text-sm text-[#5c7a6c]">No endpoints yet. Add one above to receive your first callback.</div>
            @endforelse
        </div>
        <div class="mt-4">{{ $endpoints->links() }}</div>
    </section>

    <section class="mt-10 panel-card">
        <p class="eyebrow">Recent delivery log</p>
        <h2 class="mt-3 font-display text-3xl tracking-[-0.05em]">What we tried to send</h2>
        <div class="mt-5 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="text-[#668575]">
                    <tr>
                        <th class="p-3">Event</th>
                        <th class="p-3">Status</th>
                        <th class="p-3">HTTP</th>
                        <th class="p-3">Attempts</th>
                        <th class="p-3">Error</th>
                        <th class="p-3">When</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($deliveries as $delivery)
                        <tr wire:key="postback-delivery-{{ $delivery->id }}" class="border-t border-[#dbe6dc]">
                            <td class="p-3"><strong>{{ $delivery->event_type }}</strong><p class="mt-1 truncate font-mono text-[10px] text-[#668575]">{{ \Illuminate\Support\Str::limit($delivery->resolved_url, 72) }}</p></td>
                            <td class="p-3">
                                @php($tone = $delivery->status->color())
                                <span class="inline-flex rounded-full px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider {{ $tone === 'success' ? 'bg-[#e5f5c8] text-[#315f43]' : ($tone === 'danger' ? 'bg-[#fff0ed] text-[#a44338]' : 'bg-[#f1f5ed] text-[#527463]') }}">{{ $delivery->status->label() }}</span>
                            </td>
                            <td class="p-3">{{ $delivery->http_status ?? '—' }}</td>
                            <td class="p-3">{{ $delivery->attempts }}</td>
                            <td class="p-3 text-[#a44338]">{{ $delivery->last_error ?? '—' }}</td>
                            <td class="p-3 whitespace-nowrap">{{ $delivery->created_at->setTimezone(config('app.display_timezone'))->format('j M Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-8 text-[#668575]">No deliveries yet. Callbacks appear here once a conversion produces an event.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
