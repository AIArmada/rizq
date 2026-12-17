<div>
    <a href="{{ route('merchant.sites.show', $offer->site_id) }}" class="text-xs font-bold text-[#5c7a6c]">← Back to site</a>
    <section class="mt-3 max-w-2xl">
        <p class="eyebrow">Merchant offer · {{ $offer->status->value }}</p>
        <h1 class="mt-3 font-display text-4xl leading-none tracking-[-0.06em] sm:text-5xl">{{ $offer->name }}</h1>
        @if($offer->isActive() && $offer->visibility === \AIArmada\AffiliateNetwork\Data\OfferVisibility::Public && $siteIsVerified)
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

    <section class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div class="panel-card"><p class="eyebrow">EPC</p><p class="mt-2 text-2xl font-black">{{ $money->money((int) round($metrics->epcMinor), $metrics->currency) }}</p></div>
        <div class="panel-card"><p class="eyebrow">Conversion rate</p><p class="mt-2 text-2xl font-black">{{ number_format($metrics->conversionRate * 100, 1) }}%</p></div>
        <div class="panel-card"><p class="eyebrow">Reversal rate</p><p class="mt-2 text-2xl font-black">{{ number_format($metrics->reversalRate * 100, 1) }}%</p></div>
        <div class="panel-card"><p class="eyebrow">Avg approval time</p><p class="mt-2 text-2xl font-black">{{ $metrics->avgApprovalHours !== null ? number_format($metrics->avgApprovalHours, 1).'h' : '—' }}</p></div>
    </section>

    <section class="panel-card mt-6 max-w-2xl">
        <h2 class="text-lg font-bold">Affiliate approvals</h2>
        <label class="mt-4 flex items-center gap-2 text-sm text-[#587267]"><input type="checkbox" wire:model.blur="requires_approval" class="h-4 w-4 rounded border-[#b9ccb9]"> Manually review each application (off = auto-approve)</label>
        <div class="mt-4"><button wire:click="saveApprovalMode" class="lime-button">Save approval mode <span>→</span></button></div>
    </section>

    <section class="panel-card mt-6 max-w-2xl">
        <h2 class="text-lg font-bold">Controls, fallback &amp; caps</h2>
        <p class="mt-1 text-sm text-[#5c7a6c]">Budget safeguards apply immediately, even on live offers.</p>

        <div class="mt-5 grid gap-5">
            <label class="flex items-center gap-2 text-sm text-[#587267]"><input type="checkbox" wire:model.blur="allow_deep_linking" class="h-4 w-4 rounded border-[#b9ccb9]"> Allow deep linking to any page on the merchant site</label>
            <div><label class="field-label" for="fallback_url">Fallback URL</label><input id="fallback_url" type="url" wire:model.blur="fallback_url" class="form-input font-mono" placeholder="https://example.com/offers"></div>

            <div class="grid gap-5 sm:grid-cols-3">
                <div><label class="field-label" for="daily_conversion_cap">Daily conversions cap</label><input id="daily_conversion_cap" type="number" min="0" wire:model.blur="daily_conversion_cap" class="form-input" placeholder="Unlimited"></div>
                <div><label class="field-label" for="monthly_conversion_cap">Monthly conversions cap</label><input id="monthly_conversion_cap" type="number" min="0" wire:model.blur="monthly_conversion_cap" class="form-input" placeholder="Unlimited"></div>
                <div><label class="field-label" for="total_conversion_cap">Total conversions cap</label><input id="total_conversion_cap" type="number" min="0" wire:model.blur="total_conversion_cap" class="form-input" placeholder="Unlimited"></div>
                <div><label class="field-label" for="per_affiliate_conversion_cap">Per-affiliate conversions cap</label><input id="per_affiliate_conversion_cap" type="number" min="0" wire:model.blur="per_affiliate_conversion_cap" class="form-input" placeholder="Unlimited"></div>
                <div><label class="field-label" for="monthly_payout_cap_minor">Monthly payout cap (minor)</label><input id="monthly_payout_cap_minor" type="number" min="0" wire:model.blur="monthly_payout_cap_minor" class="form-input" placeholder="Unlimited"></div>
                <div><label class="field-label" for="total_payout_cap_minor">Total payout cap (minor)</label><input id="total_payout_cap_minor" type="number" min="0" wire:model.blur="total_payout_cap_minor" class="form-input" placeholder="Unlimited"></div>
            </div>

            <div><button wire:click="saveControls" class="lime-button">Save controls <span>→</span></button></div>
        </div>
    </section>

    @if($offer->isDraft())
        <section class="panel-card mt-6 max-w-3xl">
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
                    <div><label class="field-label" for="locking_days">Locking days</label><input id="locking_days" type="number" min="0" wire:model.blur="locking_days" class="form-input"></div>
                    <div>
                        <label class="field-label" for="visibility">Visibility</label>
                        <select id="visibility" wire:model.blur="visibility" class="form-input">
                            <option value="public">Public</option>
                            <option value="unlisted">Unlisted</option>
                            <option value="private">Private</option>
                        </select>
                    </div>
                </div>

                <div class="border-t border-[#e2ebe0] pt-5">
                    <p class="eyebrow">Restrictions</p>
                    <div class="mt-3 grid gap-5 sm:grid-cols-3">
                        <div><label class="field-label" for="allowed_countries_csv">Allowed countries <span class="font-normal normal-case tracking-normal text-[#6b8a79]">(CSV)</span></label><input id="allowed_countries_csv" type="text" wire:model.blur="allowed_countries_csv" class="form-input" placeholder="MY, SG"></div>
                        <div><label class="field-label" for="allowed_channels_csv">Allowed channels <span class="font-normal normal-case tracking-normal text-[#6b8a79]">(CSV)</span></label><input id="allowed_channels_csv" type="text" wire:model.blur="allowed_channels_csv" class="form-input" placeholder="web, app"></div>
                        <div><label class="field-label" for="allowed_devices_csv">Allowed devices <span class="font-normal normal-case tracking-normal text-[#6b8a79]">(CSV)</span></label><input id="allowed_devices_csv" type="text" wire:model.blur="allowed_devices_csv" class="form-input" placeholder="mobile, desktop"></div>
                        <div><label class="field-label" for="min_order_minor">Min order (minor)</label><input id="min_order_minor" type="number" min="0" wire:model.blur="min_order_minor" class="form-input"></div>
                        <div><label class="field-label" for="max_order_minor">Max order (minor)</label><input id="max_order_minor" type="number" min="0" wire:model.blur="max_order_minor" class="form-input"></div>
                    </div>
                </div>

                <div class="border-t border-[#e2ebe0] pt-5">
                    <div class="flex items-center justify-between">
                        <p class="eyebrow">Active promotions</p>
                        <button type="button" wire:click="addPromotion" class="rounded-full border border-[#c7d9c3] px-3.5 py-2 text-[10px] font-bold text-[#315f43]">Add promotion</button>
                    </div>
                    <div class="mt-3 grid gap-3">
                        @forelse($promotions as $index => $promotion)
                            <div wire:key="promo-{{ $index }}" class="rounded-2xl border border-[#dbe6dc] bg-[#fbfcf9] p-4">
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div><label class="field-label">Name</label><input type="text" wire:model.blur="promotions.{{ $index }}.name" class="form-input" placeholder="Double commission"></div>
                                    <div><label class="field-label">Bonus rate (bp)</label><input type="number" min="0" wire:model.blur="promotions.{{ $index }}.bonus_rate_bp" class="form-input"></div>
                                    <div><label class="field-label">Bonus fixed (minor)</label><input type="number" min="0" wire:model.blur="promotions.{{ $index }}.bonus_fixed_minor" class="form-input"></div>
                                    <div class="grid grid-cols-2 gap-3">
                                        <div><label class="field-label">Starts at</label><input type="datetime-local" wire:model.blur="promotions.{{ $index }}.starts_at" class="form-input"></div>
                                        <div><label class="field-label">Ends at</label><input type="datetime-local" wire:model.blur="promotions.{{ $index }}.ends_at" class="form-input"></div>
                                    </div>
                                </div>
                                <div class="mt-3"><button type="button" wire:click="removePromotion({{ $index }})" class="text-[10px] font-bold text-[#8a2a2a]">Remove promotion</button></div>
                            </div>
                        @empty
                            <div class="rounded-2xl border border-dashed border-[#c7d9c3] p-5 text-sm text-[#5c7a6c]">No promotions — the base rate applies.</div>
                        @endforelse
                    </div>
                </div>

                <div class="border-t border-[#e2ebe0] pt-5">
                    <div class="flex items-center justify-between">
                        <p class="eyebrow">Multi-event CPA</p>
                        <button type="button" wire:click="addEventRate" class="rounded-full border border-[#c7d9c3] px-3.5 py-2 text-[10px] font-bold text-[#315f43]">Add event rate</button>
                    </div>
                    <div class="mt-3 grid gap-3">
                        @forelse($eventRates as $index => $rate)
                            <div wire:key="event-rate-{{ $index }}" class="rounded-2xl border border-[#dbe6dc] bg-[#fbfcf9] p-4">
                                <div class="grid gap-3 sm:grid-cols-3">
                                    <div><label class="field-label">Event type</label><input type="text" wire:model.blur="eventRates.{{ $index }}.event_type" class="form-input" placeholder="purchase"></div>
                                    <div><label class="field-label">Rate (bp)</label><input type="number" min="0" wire:model.blur="eventRates.{{ $index }}.rate_base_bp" class="form-input"></div>
                                    <div><label class="field-label">Fixed (minor)</label><input type="number" min="0" wire:model.blur="eventRates.{{ $index }}.rate_fixed_minor" class="form-input"></div>
                                </div>
                                <div class="mt-3"><button type="button" wire:click="removeEventRate({{ $index }})" class="text-[10px] font-bold text-[#8a2a2a]">Remove event rate</button></div>
                            </div>
                        @empty
                            <div class="rounded-2xl border border-dashed border-[#c7d9c3] p-5 text-sm text-[#5c7a6c]">No per-event rates — the offer rate applies to every event.</div>
                        @endforelse
                    </div>
                </div>

                <div><button wire:click="saveDraft" class="lime-button">Save draft <span>→</span></button></div>
            </div>
        </section>
    @endif

    <section class="mt-10 max-w-3xl">
        <h2 class="text-lg font-bold">Invitations</h2>
        <p class="mt-1 text-sm text-[#5c7a6c]">Invite a specific creator to a private or unlisted offer.</p>

        <div class="panel-card mt-4">
            <div class="grid gap-5 sm:grid-cols-3">
                <div><label class="field-label" for="invite_email">Affiliate email <span class="font-normal normal-case tracking-normal text-[#6b8a79]">(optional for open invite)</span></label><input id="invite_email" type="email" wire:model.blur="invite_email" class="form-input" placeholder="creator@example.com"></div>
                <div><label class="field-label" for="invite_expires_days">Expires in days</label><input id="invite_expires_days" type="number" min="0" wire:model.blur="invite_expires_days" class="form-input" placeholder="Never"></div>
                <label class="mt-7 flex items-center gap-2 text-sm text-[#587267]"><input type="checkbox" wire:model.blur="invite_auto_approve" class="h-4 w-4 rounded border-[#b9ccb9]"> Auto-approve on accept</label>
            </div>
            <div class="mt-5"><button wire:click="createInvitation" class="lime-button">Create invitation <span>→</span></button></div>
        </div>

        <div class="mt-4 grid gap-3">
            @forelse($invitations as $invitation)
                <article wire:key="invitation-{{ $invitation->id }}" class="program-card">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            @php
                                $affiliate = $affiliates[(string) $invitation->affiliate_id] ?? null;
                            @endphp
                            <h3 class="font-bold">{{ $affiliate?->name ?? 'Open invitation' }}</h3>
                            <p class="mt-1 truncate text-xs text-[#5c7a6c]">{{ $affiliate?->email ?? data_get($invitation->metadata, 'invited_email', 'Anyone with the link') }}</p>
                            <p class="mt-2 break-all font-mono text-[10px] text-[#668575]">{{ route('invitations.accept', $invitation->token) }}</p>
                        </div>
                        @php
                            $invitationStatus = $invitation->revoked_at !== null
                                ? 'revoked'
                                : ($invitation->accepted_at !== null
                                    ? 'accepted'
                                    : ($invitation->expires_at !== null && $invitation->expires_at->isPast() ? 'expired' : 'active'));
                        @endphp
                        <span class="rounded-full px-3 py-1 text-[10px] font-bold uppercase tracking-wider {{ $invitationStatus === 'active' ? 'bg-[#e5f5c8] text-[#315f43]' : ($invitationStatus === 'revoked' || $invitationStatus === 'expired' ? 'bg-[#fbe4e4] text-[#8a2a2a]' : 'bg-[#f1f5ed] text-[#5c7a6c]') }}">{{ $invitationStatus }}</span>
                    </div>
                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        <button type="button" x-data="copyButton" data-copy-value="{{ route('invitations.accept', $invitation->token) }}" x-on:click="copy" x-bind:disabled="pending" aria-live="polite" class="rounded-full border border-[#c7d9c3] px-3.5 py-2 text-[10px] font-bold text-[#315f43]"><span x-show="! copied && ! failed">Copy link</span><span x-cloak x-show="copied">Copied ✓</span><span x-cloak x-show="failed">Copy failed</span></button>
                        @if($invitationStatus === 'active')
                            <button wire:click="revokeInvitation('{{ $invitation->id }}')" class="rounded-full border border-[#c7d9c3] px-3.5 py-2 text-[10px] font-bold text-[#8a2a2a]">Revoke</button>
                        @endif
                    </div>
                </article>
            @empty
                <div class="panel-card text-sm text-[#5c7a6c]">No invitations yet.</div>
            @endforelse
            <div class="col-span-full mt-4">{{ $invitations->links() }}</div>
        </div>
    </section>

    <section class="mt-10 max-w-3xl">
        <h2 class="text-lg font-bold">Custom affiliate agreements</h2>
        <p class="mt-1 text-sm text-[#5c7a6c]">Propose bespoke versioned terms for one creator. Nothing changes until the creator accepts, and proposed terms stay inert.</p>

        <div class="panel-card mt-4">
            <div class="grid gap-5 sm:grid-cols-2">
                <div><label class="field-label" for="agreement_affiliate_email">Affiliate email</label><input id="agreement_affiliate_email" type="email" wire:model.blur="agreement_affiliate_email" class="form-input" placeholder="creator@example.com"></div>
                @if($offer->managed_program_id === null)
                    <div><label class="field-label" for="agreement_rate_base_bp">Rate (bp)</label><input id="agreement_rate_base_bp" type="number" min="0" wire:model.blur="agreement_rate_base_bp" class="form-input"></div>
                    <div><label class="field-label" for="agreement_rate_fixed_minor">Fixed (minor)</label><input id="agreement_rate_fixed_minor" type="number" min="0" wire:model.blur="agreement_rate_fixed_minor" class="form-input"></div>
                @else
                    <p class="text-sm text-[#5c7a6c] sm:col-span-2">Managed program offer: commission terms are configured in the affiliate program and cannot be overridden here. You can still propose network fee, settlement, and payment terms.</p>
                @endif
                <div><label class="field-label" for="agreement_network_fee_bp">Network fee (bp)</label><input id="agreement_network_fee_bp" type="number" min="0" max="10000" wire:model.blur="agreement_network_fee_bp" class="form-input"></div>
                <div>
                    <label class="field-label" for="agreement_settlement_responsibility">Settlement responsibility</label>
                    <select id="agreement_settlement_responsibility" wire:model.blur="agreement_settlement_responsibility" class="form-input">
                        <option value="merchant">Merchant pays creator</option>
                        <option value="network">Network pays creator</option>
                    </select>
                </div>
                <div><label class="field-label" for="agreement_payment_terms_days">Payment terms (days)</label><input id="agreement_payment_terms_days" type="number" min="0" max="365" wire:model.blur="agreement_payment_terms_days" class="form-input"></div>
                <div><label class="field-label" for="agreement_starts_at">Effective from</label><input id="agreement_starts_at" type="datetime-local" wire:model.blur="agreement_starts_at" class="form-input"></div>
                <div><label class="field-label" for="agreement_ends_at">Expires at</label><input id="agreement_ends_at" type="datetime-local" wire:model.blur="agreement_ends_at" class="form-input"></div>
                <div class="sm:col-span-2"><label class="field-label" for="agreement_notes">Notes</label><textarea id="agreement_notes" wire:model.blur="agreement_notes" rows="2" class="form-input"></textarea></div>
            </div>
            <div class="mt-5"><button wire:click="proposeAgreement" class="lime-button">Propose agreement terms <span>→</span></button></div>
        </div>

        <div class="mt-4 grid gap-3">
            @forelse($agreements as $agreement)
                <article wire:key="agreement-{{ $agreement->id }}" class="program-card">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            @php
                                $affiliate = $affiliates[(string) $agreement->affiliate_id] ?? null;
                            @endphp
                            <h3 class="font-bold">{{ $affiliate?->name ?? 'Affiliate' }}</h3>
                            <p class="mt-1 text-xs text-[#5c7a6c]">{{ $affiliate?->email }}</p>
                        </div>
                        <span class="rounded-full px-3 py-1 text-[10px] font-bold uppercase tracking-wider {{ $agreement->status->value === 'accepted' ? 'bg-[#e5f5c8] text-[#315f43]' : ($agreement->status->value === 'proposed' ? 'bg-[#fdf3d7] text-[#8a6d1a]' : 'bg-[#f1f5ed] text-[#5c7a6c]') }}">{{ $agreement->status->value }} · v{{ $agreement->version }}</span>
                    </div>
                    <p class="mt-3 text-xs font-bold text-[#315f43]">
                        @if($agreement->rate_fixed_minor !== null)
                            {{ $money->money((int) $agreement->rate_fixed_minor, $agreement->currency ?? 'MYR') }} fixed
                        @elseif($agreement->rate_base_bp !== null)
                            {{ number_format($agreement->rate_base_bp / 100, 2) }}%
                        @else
                            Offer rate
                        @endif
                        @if($agreement->network_fee_bp !== null) · {{ number_format($agreement->network_fee_bp / 100, 2) }}% network fee @endif
                        · {{ $agreement->settlement_responsibility->value === 'network' ? 'Network settles' : 'Merchant settles' }}
                        @if($agreement->payment_terms_days > 0) · {{ $agreement->payment_terms_days }}-day payment terms @endif
                    </p>
                    @if($agreement->starts_at)<p class="mt-1 text-[11px] text-[#668575]">Effective {{ $agreement->starts_at->setTimezone(config('app.display_timezone'))->format('j M Y') }}</p>@endif
                    @if($agreement->ends_at)<p class="mt-1 text-[11px] text-[#668575]">Expires {{ $agreement->ends_at->setTimezone(config('app.display_timezone'))->format('j M Y') }}</p>@endif
                    @if($agreement->notes)<p class="mt-2 text-sm text-[#5c7a6c]">{{ $agreement->notes }}</p>@endif
                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        @if($agreement->status->value === 'proposed')
                            <button wire:click="withdrawAgreement('{{ $agreement->id }}')" class="rounded-full border border-[#c7d9c3] px-3.5 py-2 text-[10px] font-bold text-[#8a2a2a]">Withdraw proposal</button>
                        @endif
                        @if($agreement->status->value === 'accepted')
                            <input type="text" wire:model.blur="agreement_termination_reason" class="form-input max-w-56" placeholder="Termination reason (optional)">
                            <button wire:click="terminateAgreement('{{ $agreement->id }}')" class="rounded-full border border-[#c7d9c3] px-3.5 py-2 text-[10px] font-bold text-[#8a2a2a]">Terminate</button>
                        @endif
                        @if(in_array($agreement->status->value, ['accepted', 'superseded', 'terminated'], true))
                            <button wire:click="renewAgreement('{{ $agreement->id }}')" class="rounded-full border border-[#c7d9c3] px-3.5 py-2 text-[10px] font-bold text-[#315f43]">Renew</button>
                        @endif
                    </div>
                </article>
            @empty
                <div class="panel-card text-sm text-[#5c7a6c]">No custom agreements yet.</div>
            @endforelse
            <div class="col-span-full mt-4">{{ $agreements->links() }}</div>
        </div>
    </section>

    <section class="mt-10 max-w-3xl">
        <h2 class="text-lg font-bold">Promo coupons</h2>
        <p class="mt-1 text-sm text-[#5c7a6c]">Assign a tracked promo code to a creator so their conversions are attributed by code.</p>

        <div class="panel-card mt-4">
            <div class="grid gap-5 sm:grid-cols-3">
                <div><label class="field-label" for="coupon_affiliate_email">Affiliate email</label><input id="coupon_affiliate_email" type="email" wire:model.blur="coupon_affiliate_email" class="form-input" placeholder="creator@example.com"></div>
                <div><label class="field-label" for="coupon_code">Coupon code</label><input id="coupon_code" type="text" wire:model.blur="coupon_code" class="form-input font-mono uppercase" placeholder="SAVE10"></div>
                <div><label class="field-label" for="coupon_ends_at">Ends at <span class="font-normal normal-case tracking-normal text-[#6b8a79]">(optional)</span></label><input id="coupon_ends_at" type="date" wire:model.blur="coupon_ends_at" class="form-input"></div>
            </div>
            <div class="mt-5"><button wire:click="createCoupon" class="lime-button">Assign coupon <span>→</span></button></div>
        </div>

        <div class="mt-4 grid gap-3">
            @forelse($coupons as $coupon)
                <article wire:key="coupon-{{ $coupon->id }}" class="program-card">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 class="font-mono font-bold text-[#315f43]">{{ $coupon->code }}</h3>
                            @php
                                $affiliate = $affiliates[(string) $coupon->affiliate_id] ?? null;
                            @endphp
                            <p class="mt-1 text-xs text-[#5c7a6c]">{{ $affiliate?->name ?? 'Affiliate' }} · {{ $affiliate?->email }}</p>
                            @if($coupon->ends_at !== null)<p class="mt-1 text-[11px] text-[#668575]">Ends {{ $coupon->ends_at->setTimezone(config('app.display_timezone'))->format('j M Y') }}</p>@endif
                        </div>
                        <span class="rounded-full px-3 py-1 text-[10px] font-bold uppercase tracking-wider {{ $coupon->is_active ? 'bg-[#e5f5c8] text-[#315f43]' : 'bg-[#f1f5ed] text-[#5c7a6c]' }}">{{ $coupon->is_active ? 'active' : 'revoked' }}</span>
                    </div>
                    @if($coupon->is_active)
                        <div class="mt-4"><button wire:click="revokeCoupon('{{ $coupon->id }}')" class="rounded-full border border-[#c7d9c3] px-3.5 py-2 text-[10px] font-bold text-[#8a2a2a]">Revoke coupon</button></div>
                    @endif
                </article>
            @empty
                <div class="panel-card text-sm text-[#5c7a6c]">No promo coupons yet.</div>
            @endforelse
            <div class="col-span-full mt-4">{{ $coupons->links() }}</div>
        </div>
    </section>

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
