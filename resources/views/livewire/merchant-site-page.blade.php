<div>
    <a href="{{ route('merchant.dashboard') }}" class="text-xs font-bold text-[#5c7a6c]">← All sites</a>
    <section class="mt-3 max-w-2xl">
        <p class="eyebrow">{{ $site->domain }}</p>
        <h1 class="mt-3 font-display text-4xl leading-none tracking-[-0.06em] sm:text-5xl">{{ $site->name }}</h1>
        <p class="mt-3 text-sm">
            <span class="rounded-full px-3 py-1 text-[10px] font-bold uppercase tracking-wider {{ $site->isVerified() ? 'bg-[#e5f5c8] text-[#315f43]' : ($site->isPending() ? 'bg-[#fdf3d7] text-[#8a6d1a]' : 'bg-[#fbe4e4] text-[#8a2a2a]') }}">{{ $site->status->value }}</span>
        </p>
        @if($site->isVerified())
            <p class="mt-3 text-sm"><a href="{{ route('merchants.show', $site->id) }}" class="font-bold text-[#315f43] hover:underline">View public profile ↗</a></p>
        @endif
    </section>

    @if($message)<div class="notice-success mt-5" role="status"><span>✓</span>{{ $message }}</div>@endif
    @if($error)<div class="notice-error mt-5" role="alert"><span>!</span>{{ $error }}</div>@endif

    @if(!$site->isVerified())
        <div class="panel-card mt-6 text-sm text-[#5c7a6c]">This site is <strong>{{ $site->status->value }}</strong>. Offers, links, and postbacks stay disabled until the network team approves it.</div>
    @endif

    @if($site->isPending())
        <section class="panel-card mt-6 max-w-2xl">
            <h2 class="text-lg font-bold">Verify your domain</h2>
            <p class="mt-1 text-sm text-[#5c7a6c]">Prove you control <span class="font-mono">{{ $site->domain }}</span> by publishing one of the records below, then press verify.</p>
            <div class="mt-5">
                <label class="field-label" for="verificationMethod">Verification method</label>
                <select id="verificationMethod" wire:model.live="verificationMethod" class="form-input">
                    @foreach($verificationMethods as $method)
                        <option value="{{ $method }}">{{ ucfirst(str_replace('_', ' ', $method)) }}</option>
                    @endforeach
                </select>
            </div>

            @if($verificationInstructions)
                <div class="mt-5 rounded-2xl border border-[#dbe6dc] bg-[#fbfcf9] p-4">
                    <p class="eyebrow">{{ $verificationInstructions['title'] ?? 'Verification' }}</p>
                    @isset($verificationInstructions['description'])
                        <p class="mt-2 text-sm text-[#5c7a6c]">{{ $verificationInstructions['description'] }}</p>
                    @endisset

                    @isset($verificationInstructions['record_type'])
                        <dl class="mt-4 grid gap-2 text-sm">
                            <div><dt class="field-label">Record type</dt><dd class="font-mono text-[#315f43]">{{ $verificationInstructions['record_type'] }}</dd></div>
                            <div><dt class="field-label">Record name</dt><dd class="font-mono text-[#315f43]">{{ $verificationInstructions['record_name'] ?? '@' }}</dd></div>
                            <div>
                                <dt class="field-label">Record value</dt>
                                <dd class="flex items-center gap-2">
                                    <code class="min-w-0 flex-1 break-all font-mono text-xs text-[#315f43]">{{ $verificationInstructions['record_value'] ?? '' }}</code>
                                    <button type="button" x-data="copyButton" data-copy-value="{{ $verificationInstructions['record_value'] ?? '' }}" x-on:click="copy" x-bind:disabled="pending" aria-live="polite" class="shrink-0 rounded-full border border-[#c7d9c3] px-3 py-1.5 text-[10px] font-bold text-[#315f43]"><span x-show="! copied && ! failed">Copy</span><span x-cloak x-show="copied">Copied ✓</span><span x-cloak x-show="failed">Copy failed</span></button>
                                </dd>
                            </div>
                        </dl>
                    @endisset

                    @isset($verificationInstructions['path'])
                        <dl class="mt-4 grid gap-2 text-sm">
                            <div><dt class="field-label">File path</dt><dd class="font-mono text-[#315f43]">{{ $verificationInstructions['path'] }}</dd></div>
                            <div>
                                <dt class="field-label">File contents</dt>
                                <dd class="flex items-center gap-2">
                                    <code class="min-w-0 flex-1 break-all font-mono text-xs text-[#315f43]">{{ $verificationInstructions['content'] ?? '' }}</code>
                                    <button type="button" x-data="copyButton" data-copy-value="{{ $verificationInstructions['content'] ?? '' }}" x-on:click="copy" x-bind:disabled="pending" aria-live="polite" class="shrink-0 rounded-full border border-[#c7d9c3] px-3 py-1.5 text-[10px] font-bold text-[#315f43]"><span x-show="! copied && ! failed">Copy</span><span x-cloak x-show="copied">Copied ✓</span><span x-cloak x-show="failed">Copy failed</span></button>
                                </dd>
                            </div>
                        </dl>
                    @endisset

                    @isset($verificationInstructions['html'])
                        <div class="mt-4">
                            <p class="field-label">Meta tag</p>
                            <div class="mt-2 flex items-start gap-2">
                                <pre class="min-w-0 flex-1 overflow-x-auto rounded-xl bg-[#082d25] p-3 font-mono text-xs leading-5 text-[#d9efe0]">{{ $verificationInstructions['html'] }}</pre>
                                <button type="button" x-data="copyButton" data-copy-value="{{ $verificationInstructions['html'] }}" x-on:click="copy" x-bind:disabled="pending" aria-live="polite" class="shrink-0 rounded-full border border-[#c7d9c3] px-3 py-1.5 text-[10px] font-bold text-[#315f43]"><span x-show="! copied && ! failed">Copy</span><span x-cloak x-show="copied">Copied ✓</span><span x-cloak x-show="failed">Copy failed</span></button>
                            </div>
                        </div>
                    @endisset
                </div>
            @endif

            <div class="mt-5"><button wire:click="verifySite" class="lime-button">Verify domain <span>→</span></button></div>
        </section>
    @endif

    <section class="panel-card mt-6 max-w-2xl">
        <h2 class="text-lg font-bold">Postback integration</h2>
        <dl class="mt-4 grid gap-3 text-sm">
            <div><dt class="field-label">Conversion endpoint</dt><dd class="form-input font-mono">{{ $integration['postback_url'] }}</dd></div>
            <div><dt class="field-label">Void endpoint</dt><dd class="form-input font-mono">{{ $integration['void_url'] }}</dd></div>
            <div><dt class="field-label">Adjust endpoint</dt><dd class="form-input font-mono">{{ $integration['adjust_url'] }}</dd></div>
            <div><dt class="field-label">Test-event endpoint</dt><dd class="form-input font-mono">{{ $integration['test_event_url'] }}</dd></div>
            <div><dt class="field-label">Site identifier</dt><dd class="form-input font-mono">{{ $integration['site_identifier'] }}</dd></div>
            <p class="text-[11px] text-[#668575] sm:col-span-2">Test events are isolated simulations: they prove your integration wiring without creating conversions, obligations, or payouts.</p>
            <div><dt class="field-label">Catalog token</dt><dd class="text-sm {{ $integration['token_set'] ? 'text-[#315f43]' : 'text-[#8a2a2a]' }}">{{ $integration['token_set'] ? 'Set — used as the Bearer token.' : 'Not set — postbacks will be rejected.' }}</dd></div>
        </dl>

        @if($rotatedToken !== null)
            <div class="mt-5 rounded-2xl border border-[#bcd9a1] bg-[#effbdc] p-4">
                <p class="eyebrow text-[#52764e]">New catalog token — shown once</p>
                <div class="mt-2 flex items-center gap-2">
                    <code class="min-w-0 flex-1 break-all font-mono text-xs text-[#315f43]">{{ $rotatedToken }}</code>
                    <button type="button" x-data="copyButton" data-copy-value="{{ $rotatedToken }}" x-on:click="copy" x-bind:disabled="pending" aria-live="polite" class="shrink-0 rounded-full bg-[#315f43] px-3.5 py-2 text-[10px] font-bold text-white"><span x-show="! copied && ! failed">Copy</span><span x-cloak x-show="copied">Copied ✓</span><span x-cloak x-show="failed">Copy failed</span></button>
                </div>
                <p class="mt-2 text-[11px] text-[#52764e]">Store it in your merchant app now. It cannot be shown again.</p>
            </div>
        @endif

        <div class="mt-5 grid gap-5">
            <div><label class="field-label" for="catalog_url">Catalog URL</label><input id="catalog_url" type="url" wire:model.blur="catalog_url" class="form-input font-mono" placeholder="https://example.com/api/catalog"></div>
            <div><label class="field-label" for="catalog_token">New catalog token <span class="font-normal normal-case tracking-normal text-[#6b8a79]">(leave blank to keep)</span></label><input id="catalog_token" type="password" wire:model.blur="catalog_token" class="form-input font-mono" placeholder="••••••••" autocomplete="new-password"></div>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <button wire:click="saveIntegration" class="lime-button">Save integration <span>→</span></button>
                <button wire:click="rotateToken" class="outline-button">Rotate catalog token</button>
            </div>
        </div>
    </section>

    <section class="panel-card mt-6 max-w-2xl">
        <h2 class="text-lg font-bold">Settlement, locking &amp; budget</h2>
        <p class="mt-1 text-sm text-[#5c7a6c]">Control how long conversions are held before payout and the spend ceiling the network enforces for this site.</p>

        @if($site->prepaid_balance_minor !== null)
            <div class="mt-4 rounded-2xl border border-[#dbe6dc] bg-[#fbfcf9] p-4">
                <p class="eyebrow">Prepaid balance</p>
                <p class="mt-2 text-xl font-black">{{ $money->money((int) $site->prepaid_balance_minor, $site->budget_currency ?? 'MYR') }}</p>
            </div>
        @endif

        <div class="mt-5 grid gap-5 sm:grid-cols-2">
            <div><label class="field-label" for="settlement_locking_days">Default locking days</label><input id="settlement_locking_days" type="number" min="0" wire:model.blur="settlement_locking_days" class="form-input"></div>
            <div><label class="field-label" for="settlement_exposure_limit_minor">Postpaid exposure limit (minor)</label><input id="settlement_exposure_limit_minor" type="number" min="0" wire:model.blur="settlement_exposure_limit_minor" class="form-input" placeholder="Unlimited"></div>
            <div><label class="field-label">Funding currency</label><p class="form-input">{{ $site->budget_currency ?? 'Set by first verified deposit' }}</p><p class="mt-1 text-[11px] text-[#668575]">Read-only. Established by the first verified funding deposit.</p></div>
            <div><label class="field-label" for="settlement_spend_cap_minor">Monthly spend cap (minor)</label><input id="settlement_spend_cap_minor" type="number" min="0" wire:model.blur="settlement_spend_cap_minor" class="form-input" placeholder="Unlimited"></div>
        </div>
        <label class="mt-4 flex items-center gap-2 text-sm text-[#587267]"><input type="checkbox" wire:model.blur="settlement_require_settled" class="h-4 w-4 rounded border-[#b9ccb9]"> Require settled conversions before payout</label>
        <div class="mt-5"><button wire:click="saveSettlementSettings" class="lime-button">Save settlement settings <span>→</span></button></div>
    </section>

    <section class="panel-card mt-6 max-w-3xl">
        <h2 class="text-lg font-bold">Funding &amp; integration health</h2>
        <p class="mt-1 text-sm text-[#5c7a6c]">Native funding reservations, movements, and integration signals for this site. Funding moves only against independently verified deposits — there is no manual deposit entry.</p>

        <div class="mt-5 space-y-3">
            @forelse($funding['summaries'] as $fundingSummary)
                <div wire:key="funding-{{ $fundingSummary['currency'] }}" class="rounded-2xl border border-[#dbe6dc] bg-[#fbfcf9] p-4">
                    <p class="font-bold">{{ $fundingSummary['currency'] }}</p>
                    <dl class="mt-2 grid grid-cols-2 gap-3 text-xs sm:grid-cols-3">
                        <div><dt class="field-label">Prepaid balance</dt><dd class="font-bold">@if($fundingSummary['prepaid_balance_minor'] !== null){{ $money->money((int) $fundingSummary['prepaid_balance_minor'], $fundingSummary['currency']) }}@else Exposure-tracked @endif</dd></div>
                        <div><dt class="field-label">Reserved</dt><dd class="font-bold">{{ $money->money((int) $fundingSummary['reserved_minor'], $fundingSummary['currency']) }}</dd></div>
                        <div><dt class="field-label">Consumed</dt><dd class="font-bold">{{ $money->money((int) $fundingSummary['consumed_minor'], $fundingSummary['currency']) }}</dd></div>
                        <div><dt class="field-label">Open exposure</dt><dd class="font-bold">{{ $money->money((int) $fundingSummary['exposure_minor'], $fundingSummary['currency']) }}</dd></div>
                        <div><dt class="field-label">Exposure limit</dt><dd class="font-bold">@if($fundingSummary['exposure_limit_minor'] !== null){{ $money->money((int) $fundingSummary['exposure_limit_minor'], $fundingSummary['currency']) }}@else Unlimited @endif</dd></div>
                        <div><dt class="field-label">Overdue statements</dt><dd class="font-bold">{{ $money->money((int) $fundingSummary['overdue_minor'], $fundingSummary['currency']) }}</dd></div>
                    </dl>
                </div>
            @empty
                <div class="rounded-2xl border border-dashed border-[#c7d9c3] p-4 text-sm text-[#5c7a6c]">No funding activity yet.</div>
            @endforelse
        </div>

        @if($funding['movements']->isNotEmpty())
            <p class="eyebrow mt-6">Recent funding movements</p>
            <div class="mt-3 space-y-2">
                @foreach($funding['movements'] as $movement)
                    <div wire:key="movement-{{ $movement->id }}" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-[#dbe6dc] bg-white p-3 text-xs">
                        <span class="font-bold">{{ $movement->type }}</span>
                        <span>{{ $money->money((int) $movement->amount_minor, $movement->currency) }}</span>
                        <span class="text-[#668575]">{{ $movement->reference ?? '—' }}</span>
                        <span class="text-[#668575]">{{ $movement->occurred_at->setTimezone(config('app.display_timezone'))->format('j M Y') }}</span>
                    </div>
                @endforeach
            </div>
        @endif

        @if($funding['reservations']->isNotEmpty())
            <p class="eyebrow mt-6">Recent funding reservations</p>
            <div class="mt-3 space-y-2">
                @foreach($funding['reservations'] as $reservation)
                    <div wire:key="reservation-{{ $reservation->id }}" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-[#dbe6dc] bg-white p-3 text-xs">
                        <span class="font-bold uppercase">{{ $reservation->status }}</span>
                        <span>{{ $money->money((int) $reservation->amount_minor, $reservation->currency) }} reserved</span>
                        <span>{{ $money->money((int) $reservation->funded_minor, $reservation->currency) }} funded</span>
                        <span class="text-[#668575]">{{ $reservation->reserved_at->setTimezone(config('app.display_timezone'))->format('j M Y') }}</span>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="mt-6 border-t border-[#e2ebe0] pt-5">
            <p class="eyebrow">Integration health</p>
            <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="field-label">Last health check</dt><dd class="font-bold">{{ $integrationHealth['last_check_status'] ? ucfirst($integrationHealth['last_check_status']).' · '.\Carbon\CarbonImmutable::parse($integrationHealth['last_check_at'])->setTimezone(config('app.display_timezone'))->format('j M Y H:i') : 'Never run' }}</dd></div>
                <div><dt class="field-label">Failed requests (24h)</dt><dd class="font-bold">{{ $integrationHealth['recent_failure_count'] }}</dd></div>
                <div><dt class="field-label">Last genuine activity</dt><dd class="font-bold">{{ $integrationHealth['last_genuine_activity_at'] ? \Carbon\CarbonImmutable::parse($integrationHealth['last_genuine_activity_at'])->setTimezone(config('app.display_timezone'))->format('j M Y H:i') : 'None observed yet' }}</dd></div>
                <div><dt class="field-label">Last test event</dt><dd class="font-bold">{{ $integrationHealth['last_test_event_at'] ? \Carbon\CarbonImmutable::parse($integrationHealth['last_test_event_at'])->setTimezone(config('app.display_timezone'))->format('j M Y H:i') : 'None yet' }}</dd></div>
            </dl>
            @if($integrationHealth['inactive'])
                <p class="mt-3 text-[11px] font-bold text-[#8a6d1a]">No successful merchant activity was observed in the configured window. Inactivity alone is not proof of failure — run a health check or send a test event.</p>
            @endif
            @if($site->isVerified())
                <div class="mt-4"><button wire:click="runHealthCheck" class="lime-button">Run integration health check <span>→</span></button></div>
            @endif
        </div>
    </section>

    <section class="mt-10 max-w-3xl">
        <h2 class="text-lg font-bold">Statements</h2>
        <p class="mt-1 text-sm text-[#5c7a6c]">Monthly settlement statements issued against this site.</p>
        <div class="mt-4 overflow-x-auto">
            @forelse($statements as $statement)
                <article wire:key="statement-{{ $statement->id }}" class="program-card mb-3">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 class="font-mono text-sm font-bold text-[#315f43]">{{ $statement->statement_number }}</h3>
                            <p class="mt-1 text-xs text-[#5c7a6c]">{{ $statement->period_start->format('j M Y') }} – {{ $statement->period_end->format('j M Y') }} · {{ $statement->leg_count }} conversions</p>
                        </div>
                        <span class="rounded-full px-3 py-1 text-[10px] font-bold uppercase tracking-wider {{ $statement->status->value === 'paid' ? 'bg-[#e5f5c8] text-[#315f43]' : ($statement->status->value === 'void' ? 'bg-[#fbe4e4] text-[#8a2a2a]' : 'bg-[#f1f5ed] text-[#5c7a6c]') }}">{{ $statement->status->label() }}</span>
                    </div>
                    <dl class="mt-4 grid grid-cols-2 gap-3 text-xs sm:grid-cols-4">
                        <div><dt class="field-label">Commission</dt><dd class="font-bold">{{ $money->money((int) $statement->commission_minor, $statement->currency) }}</dd></div>
                        <div><dt class="field-label">Network fee</dt><dd class="font-bold">{{ $money->money((int) $statement->fee_minor, $statement->currency) }}</dd></div>
                        <div><dt class="field-label">Payout</dt><dd class="font-bold text-[#315f43]">{{ $money->money((int) $statement->payout_minor, $statement->currency) }}</dd></div>
                        <div><dt class="field-label">Due</dt><dd class="font-bold">{{ $statement->due_at?->setTimezone(config('app.display_timezone'))->format('j M Y') ?? '—' }}</dd></div>
                    </dl>
                    @if($statement->paid_at !== null)
                        <p class="mt-3 text-[11px] font-bold text-[#315f43]">Paid {{ $statement->paid_at->setTimezone(config('app.display_timezone'))->format('j M Y') }}</p>
                    @endif
                </article>
            @empty
                <div class="panel-card text-sm text-[#5c7a6c]">No statements issued yet.</div>
            @endforelse
            <div class="col-span-full mt-4">{{ $statements->links() }}</div>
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
                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label class="field-label" for="offer_visibility">Visibility</label>
                        <select id="offer_visibility" wire:model.blur="offer_visibility" class="form-input">
                            <option value="public">Public — listed in the marketplace</option>
                            <option value="unlisted">Unlisted — link only</option>
                            <option value="private">Private — invitation only</option>
                        </select>
                    </div>
                    <div><label class="field-label" for="offer_locking_days">Locking days <span class="font-normal normal-case tracking-normal text-[#6b8a79]">(optional)</span></label><input id="offer_locking_days" type="number" min="0" wire:model.blur="offer_locking_days" class="form-input" placeholder="Site default"></div>
                </div>
                <label class="flex items-center gap-2 text-sm text-[#587267]"><input type="checkbox" wire:model.blur="offer_requires_approval" class="h-4 w-4 rounded border-[#b9ccb9]"> Manually review affiliate applications</label>
                <div><button wire:click="submitOffer" class="lime-button">Submit for review <span>→</span></button></div>
            </div>
        </section>
    @endif
</div>
