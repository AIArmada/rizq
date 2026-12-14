<div x-data="{ mobileOpen: false }" class="homepage overflow-hidden">
    <a href="#main-content" class="skip-link">Skip to content</a>

    <header class="home-header">
        <nav class="home-header__inner" aria-label="Main navigation">
            <a href="{{ route('home') }}" class="home-brand" aria-label="Rizq home">
                <svg viewBox="0 0 32 32" aria-hidden="true" class="home-brand__mark">
                    <path d="M5 16.3c8.4-.3 14-4.4 18.2-12.1 2 10.6-2.1 19.8-10.4 21.8C7.5 27.2 4.2 22.4 5 16.3Z" fill="currentColor" />
                    <path d="M9.5 24.2 23 8.1" fill="none" stroke="#f6f7f1" stroke-linecap="round" stroke-width="1.4" />
                </svg>
                <span>Rizq</span>
            </a>

            <div class="home-header__links">
                <a href="#how-it-works">How it works</a>
                <a href="#offers">Offers</a>
                <a href="#earnings">Earnings</a>
                <a href="#trust">About</a>
            </div>

            <div class="home-header__actions">
                <a href="{{ route('login') }}" class="home-login">Log in</a>
                <a href="{{ route('register') }}" class="home-account-button">Create free account <span aria-hidden="true">→</span></a>
                <button type="button" class="home-menu-button" x-on:click="mobileOpen = !mobileOpen" aria-label="Toggle navigation" aria-expanded="false">
                    <span></span><span></span><span></span>
                </button>
            </div>
        </nav>

        <div x-cloak x-show="mobileOpen" x-transition class="home-mobile-nav">
            <a href="#how-it-works" x-on:click="mobileOpen = false">How it works</a>
            <a href="#offers" x-on:click="mobileOpen = false">Offers</a>
            <a href="#earnings" x-on:click="mobileOpen = false">Earnings</a>
            <a href="#trust" x-on:click="mobileOpen = false">About</a>
            <a href="{{ route('login') }}">Log in</a>
        </div>
    </header>

    <main id="main-content">
        <section class="home-hero" aria-labelledby="home-title">
            <div class="home-hero__wash" aria-hidden="true"></div>
            <div class="home-hero__house" aria-hidden="true">
                <div class="home-hero__sign">PEOPLE<br>PURPOSE<br>PROGRESS</div>
            </div>

            <div class="home-hero__inner">
                <div class="home-hero__copy">
                    <p class="home-eyebrow">A fairer, brighter tomorrow</p>
                    <h1 id="home-title">Turn what you<br>share into <span>Rizq.</span></h1>
                    <p class="home-hero__description">Join a trusted network of creators, communities, and everyday people earning from genuine recommendations. Real products. Real value. A more meaningful income — together.</p>
                    <div class="home-hero__buttons">
                        <a href="{{ route('register') }}" class="home-account-button home-account-button--large">Create your free account <span aria-hidden="true">→</span></a>
                        <a href="#how-it-works" class="home-outline-button"><span aria-hidden="true">▷</span> See how it works</a>
                    </div>
                    <div class="home-social-proof">
                        <div class="home-avatars" aria-hidden="true">
                            <span class="home-avatar home-avatar--photo"></span>
                            <span class="home-avatar home-avatar--peach">N</span>
                            <span class="home-avatar home-avatar--sage">A</span>
                            <span class="home-avatar home-avatar--gold">S</span>
                        </div>
                        @if ($earnerCount > 0)
                            <p><strong>{{ number_format($earnerCount) }}</strong> {{ Str::plural('earner', $earnerCount) }} sharing marketplace offers</p>
                        @else
                            <p>Be among the first to earn with Rizq</p>
                        @endif
                    </div>
                    <div class="home-hero__handwritten" aria-hidden="true">
                        <svg viewBox="0 0 43 24" fill="none"><path d="M2 4c7 10 16 12 25 5 4-3 7-5 14-5M35 1l6 3-5 5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" /></svg>
                        <span>Real people.<br>Real opportunities.</span>
                    </div>
                </div>

                <aside class="home-snapshot" aria-label="Sample earnings snapshot">
                    <div class="home-snapshot__head">
                        <div>
                            <p class="home-snapshot__title">Earnings snapshot</p>
                            <p class="home-snapshot__account">Sample creator dashboard</p>
                        </div>
                        <span class="home-live"><i></i> Sample</span>
                    </div>

                    <div class="home-snapshot__earnings">
                        <p class="home-snapshot__label">Total earnings this month</p>
                        <div class="home-snapshot__amount">RM 2,840<span>.60</span><b>+18.4%</b></div>
                        <p class="home-snapshot__change">+ RM 442.20 from last month</p>
                    </div>

                    <div class="home-chart" aria-label="Earnings rose from January to June">
                        <svg viewBox="0 0 500 120" preserveAspectRatio="none" role="img" aria-hidden="true">
                            <defs><linearGradient id="home-chart-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#b9ef53" stop-opacity=".28"/><stop offset="1" stop-color="#b9ef53" stop-opacity="0"/></linearGradient></defs>
                            <path class="home-chart__grid" d="M0 25H500M0 67H500M0 108H500" />
                            <path class="home-chart__area" d="M0 91 48 84 72 77 105 60 142 67 183 67 205 61 242 65 279 42 315 27 359 37 390 44 425 22 457 28 500 12V112H0Z" />
                            <path class="home-chart__line" d="M0 91 48 84 72 77 105 60 142 67 183 67 205 61 242 65 279 42 315 27 359 37 390 44 425 22 457 28 500 12" />
                            <circle cx="0" cy="91" r="4"/><circle cx="105" cy="60" r="4"/><circle cx="315" cy="27" r="4"/><circle cx="500" cy="12" r="4"/>
                        </svg>
                        <div class="home-chart__months"><span>Jan</span><span>Feb</span><span>Mar</span><span>Apr</span><span>May</span><span>Jun</span></div>
                    </div>

                    <div class="home-snapshot__stats">
                        <div><span>Clicks</span><strong>4,260</strong></div>
                        <div><span>Conversions</span><strong>312</strong></div>
                        <div><span>Rate</span><strong>7.3%</strong></div>
                    </div>

                    <div class="home-conversion">
                        <span class="home-conversion__avatar" aria-hidden="true"></span>
                        <div><span>Last conversion</span><strong>+ RM 48.20 <small>· 12 minutes ago</small></strong><p>“Good people share good things.”</p></div>
                    </div>
                </aside>
            </div>

            <p class="home-hero__note" aria-hidden="true">More<br>good things<br>together.</p>
        </section>

        <section class="home-community" aria-label="Rizq community in numbers">
            <div class="home-community__inner">
                <div class="home-stat"><span class="home-stat__icon" aria-hidden="true">♟</span><p><strong>{{ number_format($earnerCount) }}</strong><small>tracked creators</small></p></div>
                <div class="home-stat"><span class="home-stat__icon" aria-hidden="true">▤</span><p><strong>RM {{ number_format($earningsMinor / 100, 2) }}</strong><small>posted commercial obligations (MYR)</small></p></div>
                <div class="home-stat"><span class="home-stat__icon" aria-hidden="true">◎</span><p><strong>{{ number_format($offerCount) }}</strong><small>live offers</small></p></div>
            </div>
        </section>

        <section id="how-it-works" class="home-how" aria-labelledby="how-title">
            <div class="home-how__inner">
                <div class="home-how__intro">
                    <div>
                        <p class="home-eyebrow">How it works</p>
                        <h2 id="how-title">Four simple steps to a more<br><span>meaningful income.</span></h2>
                    </div>
                    <p>Rizq makes it easy to earn from what you already share. No complex setup. Just authentic recommendations.</p>
                </div>

                <div class="home-steps">
                    <article class="home-step-card">
                        <div class="home-step-card__photo home-step-card__photo--one" aria-hidden="true"></div><span class="home-step-card__number">01</span><span class="home-step-card__icon" aria-hidden="true">♙</span>
                        <div class="home-step-card__body"><h3>Join in minutes</h3><p>Create your free account, join an offer, and generate your personal link.</p></div>
                    </article>
                    <article class="home-step-card">
                        <div class="home-step-card__photo home-step-card__photo--two" aria-hidden="true"></div><span class="home-step-card__number">02</span><span class="home-step-card__icon" aria-hidden="true">↗</span>
                        <div class="home-step-card__body"><h3>Share what you love</h3><p>Share our links with your audience — on social media, blogs, or anywhere.</p></div>
                    </article>
                    <article class="home-step-card">
                        <div class="home-step-card__photo home-step-card__photo--three" aria-hidden="true"></div><span class="home-step-card__number">03</span><span class="home-step-card__icon" aria-hidden="true">▮</span>
                        <div class="home-step-card__body"><h3>Track your progress</h3><p>See clicks, conversions, and earnings in real time from your dashboard.</p></div>
                    </article>
                    <article class="home-step-card">
                        <div class="home-step-card__photo home-step-card__photo--four" aria-hidden="true"></div><span class="home-step-card__number">04</span><span class="home-step-card__icon" aria-hidden="true">▣</span>
                        <div class="home-step-card__body"><h3>See your earnings</h3><p>Review each order, commission, and network fee. Payouts are simulated in this reference network.</p></div>
                    </article>
                </div>
            </div>
        </section>

        <section id="earnings" class="home-calculator-section" aria-labelledby="potential-title">
            <div class="home-calculator">
                <div class="home-calculator__intro">
                    <p class="home-eyebrow">Your potential</p>
                    <h2 id="potential-title">See what’s<br><span>possible.</span></h2>
                    <p>Use the calculator to explore your potential earnings. Real offers. Real outcomes.</p>
                </div>

                <div class="home-calculator__controls" x-data="earningsCalculator">
                    <div class="home-calculator__inputs">
                        <label for="monthly-referrals"><span>Monthly referrals</span><div class="home-range-row"><input id="monthly-referrals" name="monthlyReferrals" type="range" min="5" max="100" step="5" value="25" x-model.number="monthlyReferrals"><output for="monthly-referrals" x-text="monthlyReferrals">25</output></div></label>
                        <label for="average-order-value"><span>Average order value</span><div class="home-value-input"><input id="average-order-value" name="averageOrderValue" type="number" min="25" max="2000" value="180" x-model.number="averageOrderValue"><small>MYR</small></div></label>
                    </div>
                    <div class="home-calculator__result"><div><span>Estimated monthly earnings</span><strong x-text="estimatedEarnings" aria-live="polite">RM 450</strong></div><small>Illustration at 10% · before fees</small></div>
                    <p class="home-calculator__note" aria-hidden="true">Small steps<br>&amp; a brighter you <span>↶</span></p>
                </div>
            </div>
        </section>

        <section id="offers" class="home-programs" aria-labelledby="offers-title">
            <div class="home-programs__inner">
                <div class="home-programs__heading">
                    <div><p class="home-eyebrow">Featured offers</p><h2 id="offers-title">Start with something<br><span>worth sharing.</span></h2></div>
                    <a href="{{ route('marketplace') }}">Explore all offers <span aria-hidden="true">→</span></a>
                </div>

                <div class="home-program-grid">
                    @forelse ($featuredOffers as $featuredOffer)
                        <article class="home-program-card">
                            <div class="home-program-card__photo home-program-card__photo--{{ ['one', 'two', 'three', 'four'][$loop->index % 4] }}"><span class="home-commission">{{ $featuredOffer->rate_base_bp !== null ? rtrim(rtrim(number_format($featuredOffer->rate_base_bp / 100, 2), '0'), '.').'% commission' : 'RM '.number_format(($featuredOffer->rate_fixed_minor ?? 0) / 100, 2).' / sale' }}</span><a href="{{ route('merchants.show', $featuredOffer->site_id) }}" class="home-brand-logo" aria-label="View {{ $featuredOffer->site?->name ?? $featuredOffer->name }} profile">{{ mb_strtoupper(mb_substr($featuredOffer->site?->name ?? $featuredOffer->name, 0, 1)) }}</a></div>
                            <div class="home-program-card__body"><h3>{{ $featuredOffer->name }}</h3><p>{{ Str::words($featuredOffer->description ?? '', 10) }}</p><div><span>{{ $featuredOffer->cookie_days }} day tracking window</span><a href="{{ route('marketplace.offers.show', $featuredOffer->id) }}">View offer <b>→</b></a></div></div>
                        </article>
                    @empty
                        <p class="home-program-grid__empty">Fresh offers are being added — create a free account and explore the marketplace.</p>
                    @endforelse
                </div>
            </div>
        </section>

        <section id="trust" class="home-trust" aria-label="Our community and values">
            <div class="home-trust__grid home-trust__grid--solo">
                <article class="home-trust-panel">
                    <p class="home-eyebrow">A platform built on trust</p>
                    <h2>More than earnings.<br><span>A better way forward.</span></h2>
                    <p class="home-trust-panel__intro">Rizq is built for a more open, transparent, and sustainable creator economy — where people earn from what they genuinely recommend.</p>
                    <div class="home-trust-items">
                        <div><i>▣</i><p><strong>Transparent tracking</strong><small>See every click and conversion.</small></p></div>
                        <div><i>♡</i><p><strong>Curated offers</strong><small>Partner with quality brands and tools.</small></p></div>
                        <div><i>♧</i><p><strong>Accurate attribution</strong><small>Every click tracked end to end.</small></p></div>
                        <div><i>◩</i><p><strong>A meaningful internet</strong><small>Real recommendations. Real value.</small></p></div>
                    </div>
                </article>
            </div>
        </section>

        <section class="home-join" aria-labelledby="join-title">
            <div class="home-join__inner">
                <div><p class="home-eyebrow">Join a brighter tomorrow</p><h2 id="join-title">Good people share good things.<br><span>Let’s grow together.</span></h2></div>
                <p>Be part of a growing network turning recommendations into real opportunities.</p>
                <a href="{{ route('register') }}" class="home-account-button home-account-button--large">Create your free account <span aria-hidden="true">→</span></a>
            </div>
        </section>
    </main>

    <footer class="home-footer">
        <a href="{{ route('home') }}" class="home-footer__brand"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M5 16.3c8.4-.3 14-4.4 18.2-12.1 2 10.6-2.1 19.8-10.4 21.8C7.5 27.2 4.2 22.4 5 16.3Z" fill="currentColor"/><path d="M9.5 24.2 23 8.1" fill="none" stroke="#082d25" stroke-linecap="round" stroke-width="1.4"/></svg>Rizq</a>
        <span class="home-footer__copyright">© {{ date('Y') }} Rizq. All rights reserved.</span>
        <nav class="home-footer__links" aria-label="Footer navigation"><a href="{{ route('login') }}">Log in</a><a href="{{ route('register') }}">Create account</a><a href="{{ route('marketplace') }}">Marketplace</a><a href="{{ route('merchants.index') }}">Merchants</a></nav>
        <p class="home-footer__note">A kinder,<br>brighter internet<br>together.</p>
    </footer>
</div>
