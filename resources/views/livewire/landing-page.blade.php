<div x-data="{ mobileOpen: false }" class="overflow-hidden">
    <a href="#main-content" class="skip-link">Skip to content</a>

    <header class="relative z-30 border-b border-[#dbe6dc]/70 bg-[#f6f7f1]/85 backdrop-blur-md">
        <nav class="mx-auto flex max-w-[1440px] items-center justify-between px-5 py-4 sm:px-8 lg:px-12">
            <a href="{{ route('home') }}" class="flex items-center gap-3 text-lg font-bold tracking-tight">
                <span class="brand-mark">R</span>
                <span>Rizq</span>
            </a>
            <div class="hidden items-center gap-9 text-sm font-semibold text-[#527264] lg:flex">
                <a href="#how-it-works" class="nav-link">How it works</a>
                <a href="#programs" class="nav-link">Programs</a>
                <a href="#earnings" class="nav-link">Earnings</a>
                <a href="#trust" class="nav-link">About</a>
            </div>
            <div class="flex items-center gap-2 sm:gap-3">
                <a href="{{ route('login') }}" class="hidden px-3 py-2 text-sm font-bold text-[#31594b] transition hover:text-[#0a2921] sm:inline-flex">Log in</a>
                <a href="{{ route('register') }}" class="lime-button">Start earning <span>↗</span></a>
                <button type="button" class="mobile-menu-button lg:hidden" x-on:click="mobileOpen = !mobileOpen" aria-label="Toggle navigation"><span></span><span></span><span></span></button>
            </div>
        </nav>
        <div x-cloak x-show="mobileOpen" x-transition class="border-t border-[#dbe6dc] bg-[#f6f7f1] px-5 py-4 lg:hidden">
            <div class="mx-auto flex max-w-[1440px] flex-col gap-1 text-sm font-semibold text-[#31594b]">
                <a href="#how-it-works" x-on:click="mobileOpen = false" class="mobile-nav-link">How it works</a>
                <a href="#programs" x-on:click="mobileOpen = false" class="mobile-nav-link">Programs</a>
                <a href="#earnings" x-on:click="mobileOpen = false" class="mobile-nav-link">Earnings</a>
                <a href="#trust" x-on:click="mobileOpen = false" class="mobile-nav-link">About</a>
                <a href="{{ route('login') }}" class="mobile-nav-link sm:hidden">Log in</a>
            </div>
        </div>
    </header>

    <main id="main-content">
        <section class="landing-hero relative isolate overflow-hidden">
            <div class="hero-mountain" aria-hidden="true"></div>
            <div class="absolute inset-0 bg-gradient-to-r from-[#f6f7f1] via-[#f6f7f1]/92 to-transparent lg:via-[#f6f7f1]/60"></div>
            <div class="relative mx-auto grid max-w-[1440px] gap-12 px-5 pb-16 pt-14 sm:px-8 sm:pt-20 lg:grid-cols-[1fr_0.9fr] lg:items-center lg:px-12 lg:pb-24 lg:pt-24">
                <div class="max-w-2xl">
                    <div class="eyebrow inline-flex items-center gap-2 rounded-full border border-[#cfdec8] bg-white/60 px-4 py-2 text-[#537463]"><span class="h-2 w-2 rounded-full bg-[#aade44]"></span> Trusted earnings from what you share</div>
                    <h1 class="mt-7 max-w-3xl font-display text-[4.1rem] leading-[0.84] tracking-[-0.075em] text-[#0a2921] sm:text-7xl lg:text-[7rem]">Turn what you<br>share into <span class="text-[#4b855d]">Rizq.</span></h1>
                    <p class="mt-8 max-w-xl text-base leading-7 text-[#5e7b6e] sm:text-lg">Join a trusted network of creators, communities, and everyday people earning from genuine recommendations. Real products. Real value. A more meaningful income — together.</p>
                    <div class="mt-9 flex flex-col gap-3 sm:flex-row sm:items-center">
                        <a href="{{ route('register') }}" class="lime-button lime-button-large">Create your free account <span>→</span></a>
                        <a href="#how-it-works" class="outline-button">See how it works</a>
                    </div>
                    <div class="mt-10 flex items-center gap-4 text-sm text-[#5e7b6e]">
                        <div class="flex -space-x-2" aria-hidden="true"><span class="avatar avatar-peach">A</span><span class="avatar avatar-sage">M</span><span class="avatar avatar-lilac">S</span><span class="avatar avatar-gold">+</span></div>
                        <p><span class="font-bold text-[#0a2921]">2,400+</span> people are already earning with Rizq</p>
                    </div>
                </div>

                <div class="relative mx-auto w-full max-w-[29rem] lg:ml-auto">
                    <div class="absolute -inset-8 rounded-full bg-[#c6ed73]/35 blur-3xl" aria-hidden="true"></div>
                    <div class="snapshot-card relative">
                        <div class="flex items-start justify-between border-b border-white/10 pb-5">
                            <div><p class="eyebrow text-[#9ec1ad]">Live earning snapshot</p><p class="mt-2 text-sm text-[#deebe0]">Creator account · @nadiar</p></div>
                            <span class="rounded-full bg-[#22503b] px-3 py-1 text-xs font-bold text-[#c7f15c]">● Live</span>
                        </div>
                        <div class="py-8">
                            <p class="text-sm text-[#9ec1ad]">Total earnings this month</p>
                            <div class="mt-2 flex items-end gap-3"><p class="font-display text-5xl tracking-[-0.07em] sm:text-6xl">RM 2,840<span class="text-3xl text-[#9ec1ad]">.60</span></p><span class="mb-2 rounded-full bg-[#22503b] px-2.5 py-1 text-[11px] font-bold text-[#c7f15c]">+18.4%</span></div>
                            <p class="mt-2 text-xs text-[#9ec1ad]">+ RM 440.20 from last month</p>
                            <div class="mt-7 h-24"><svg viewBox="0 0 500 100" class="h-full w-full" fill="none" preserveAspectRatio="none" aria-hidden="true"><path d="M0 82C32 82 39 71 66 76S103 61 136 69S176 48 212 57S250 38 287 47S326 60 357 35S401 44 432 23S475 27 500 5" stroke="#c7f15c" stroke-width="4" stroke-linecap="round"/><path d="M0 82C32 82 39 71 66 76S103 61 136 69S176 48 212 57S250 38 287 47S326 60 357 35S401 44 432 23S475 27 500 5V100H0Z" fill="url(#snapshotFill)" opacity=".23"/><defs><linearGradient id="snapshotFill" x1="0" y1="0" x2="0" y2="1"><stop stop-color="#c7f15c"/><stop offset="1" stop-color="#c7f15c" stop-opacity="0"/></linearGradient></defs></svg></div>
                        </div>
                        <div class="grid grid-cols-3 gap-3 border-t border-white/10 pt-5"><div><p class="text-[11px] text-[#9ec1ad]">Clicks</p><p class="mt-1 text-lg font-semibold">4,260</p></div><div><p class="text-[11px] text-[#9ec1ad]">Conversions</p><p class="mt-1 text-lg font-semibold">312</p></div><div><p class="text-[11px] text-[#9ec1ad]">Rate</p><p class="mt-1 text-lg font-semibold">7.3%</p></div></div>
                        <div class="mt-5 flex items-center gap-3 rounded-2xl bg-[#1d4937] p-3"><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#c7f15c] text-lg font-black text-[#0a2921]">ϟ</span><div><p class="text-[11px] text-[#9ec1ad]">Last conversion</p><p class="text-sm font-bold text-[#c7f15c]">+ RM 48.20 <span class="font-normal text-[#a9c7b5]">· 12 minutes ago</span></p></div></div>
                    </div>
                    <div class="absolute -bottom-6 -left-3 hidden rounded-2xl border border-[#d9e4d4] bg-white/95 px-4 py-3 shadow-xl sm:block lg:-left-10"><p class="eyebrow">A brighter tomorrow</p><p class="mt-1 text-sm font-bold text-[#0a2921]">Good people share good things.</p></div>
                </div>
            </div>
            <div class="hero-script" aria-hidden="true">More<br>opportunity<br>together.</div>
        </section>

        <section class="border-y border-[#dbe6dc] bg-white/60">
            <div class="mx-auto grid max-w-[1440px] gap-6 px-5 py-7 sm:grid-cols-3 sm:px-8 lg:grid-cols-[1.1fr_1.1fr_1.1fr_2fr] lg:px-12">
                <div class="community-stat"><span class="stat-icon">♧</span><div><strong>2,400+</strong><span>active earners</span></div></div>
                <div class="community-stat"><span class="stat-icon">▥</span><div><strong>RM 1M+</strong><span>in earnings generated</span></div></div>
                <div class="community-stat"><span class="stat-icon">◎</span><div><strong>30+</strong><span>countries</span></div></div>
                <div class="hidden items-center justify-between border-l border-[#dbe6dc] pl-8 lg:flex"><p class="eyebrow">Featured in</p><div class="flex items-center gap-5 text-sm font-bold text-[#80988c]"><span>Product Hunt</span><span>Indie Hackers</span><span>Creator Economy</span></div></div>
            </div>
        </section>

        <section id="how-it-works" class="mx-auto max-w-[1440px] px-5 py-20 sm:px-8 lg:px-12 lg:py-28">
            <div class="flex flex-col justify-between gap-6 lg:flex-row lg:items-end"><div><p class="eyebrow">How it works</p><h2 class="mt-4 max-w-xl font-display text-5xl leading-[0.9] tracking-[-0.07em] sm:text-6xl">Four simple steps<br>to a more <span class="text-[#4b855d]">meaningful income.</span></h2></div><p class="max-w-sm text-sm leading-6 text-[#78988a]">Rizq makes it easy to earn from what you already share. No complex setup. Just authentic recommendations.</p></div>
            <div class="mt-10 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="step-card"><div class="flex items-start justify-between"><span class="step-number">01</span><span class="step-icon">♙</span></div><h3>Join in minutes</h3><p>Create your free account and get a personal earning link instantly.</p></div>
                <div class="step-card"><div class="flex items-start justify-between"><span class="step-number">02</span><span class="step-icon">↗</span></div><h3>Share what you love</h3><p>Share your links with your audience — on social media, blogs, or anywhere.</p></div>
                <div class="step-card"><div class="flex items-start justify-between"><span class="step-number">03</span><span class="step-icon">▥</span></div><h3>Track your progress</h3><p>See clicks, conversions, and earnings in real time from your dashboard.</p></div>
                <div class="step-card"><div class="flex items-start justify-between"><span class="step-number">04</span><span class="step-icon">▣</span></div><h3>Get paid</h3><p>Withdraw your earnings securely and grow your income over time.</p></div>
            </div>
        </section>

        <section id="earnings" class="mx-auto max-w-[1440px] px-5 pb-20 sm:px-8 lg:px-12 lg:pb-28">
            <div class="overflow-hidden rounded-[2rem] border border-[#cfe1bd] bg-[#e7f8bd] lg:grid lg:grid-cols-[0.88fr_1.12fr]">
                <div class="p-7 sm:p-10 lg:p-14"><p class="eyebrow text-[#52764e]">Your potential</p><h2 class="mt-4 max-w-md font-display text-5xl leading-[0.9] tracking-[-0.07em]">See what’s<br><span class="text-[#4b855d]">possible.</span></h2><p class="mt-6 max-w-md text-sm leading-6 text-[#52764e]">Use the calculator to explore your potential earnings. Real programs. Real outcomes.</p></div>
                <div class="bg-[#f9fbf4] p-7 sm:p-10 lg:p-14"><div class="grid gap-8 sm:grid-cols-2"><label class="block"><span class="field-label">Monthly referrals</span><div class="mt-5 flex items-center gap-4"><input type="range" min="5" max="100" step="5" wire:model.live="monthlyReferrals" class="w-full accent-[#4b855d]"><span class="flex h-9 min-w-10 items-center justify-center rounded-xl border border-[#d8e4d2] bg-white px-2 text-sm font-bold">{{ $monthlyReferrals }}</span></div></label><label class="block"><span class="field-label">Average order value</span><div class="relative mt-4"><input type="number" min="25" max="2000" wire:model.live="averageOrderValue" class="form-input mt-0 pr-16" aria-label="Average order value"><span class="absolute right-4 top-1/2 -translate-y-1/2 text-xs font-bold text-[#91a99a]">MYR</span></div></label></div><div class="mt-10 flex flex-col gap-3 border-t border-[#dbe6dc] pt-7 sm:flex-row sm:items-end sm:justify-between"><div><p class="field-label">Estimated monthly earnings</p><p class="mt-2 font-display text-5xl tracking-[-0.07em] text-[#315f43]">{{ $estimatedEarnings }}</p></div><span class="w-fit rounded-full bg-[#e6f7c8] px-3 py-1 text-xs font-bold text-[#52764e]">at 10%</span></div></div>
            </div>
        </section>

        <section id="programs" class="bg-[#082d25] text-[#f5f8ed]">
            <div class="mx-auto max-w-[1440px] px-5 py-20 sm:px-8 lg:px-12 lg:py-28">
                <div class="flex flex-col justify-between gap-6 sm:flex-row sm:items-end"><div><p class="eyebrow text-[#b9ef53]">Featured programs</p><h2 class="mt-4 font-display text-5xl leading-[0.9] tracking-[-0.07em] sm:text-6xl">Start with something<br><span class="text-[#b9ef53]">worth sharing.</span></h2></div><a href="{{ route('register') }}" class="text-sm font-bold text-[#b9ef53]">Explore all programs <span class="ml-2">→</span></a></div>
                <div class="mt-11 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    @forelse($programs as $program)
                        <article class="dark-program-card"><div class="flex items-start justify-between"><span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-[#e7f8bd] text-xl font-black text-[#315f43]">{{ mb_strtoupper(mb_substr($program->name, 0, 1)) }}</span><span class="rounded-full bg-[#1d503b] px-3 py-1 text-xs font-bold text-[#b9ef53]">{{ number_format($program->default_commission_rate_basis_points / 100, 0) }}% commission</span></div><h3 class="mt-7 text-xl font-bold">{{ $program->name }}</h3><p class="mt-3 min-h-14 text-sm leading-6 text-[#a7c5b6]">{{ $program->description }}</p><div class="mt-7 flex items-center justify-between border-t border-white/10 pt-4 text-xs text-[#9ec1ad]"><span>{{ $program->cookie_lifetime_days }} day tracking window</span><a href="{{ route('register') }}" class="font-bold text-[#b9ef53]">View offer <span class="ml-1">→</span></a></div></article>
                    @empty
                        <div class="rounded-3xl border border-white/10 p-6 text-[#a7c5b6]">New programs are being curated now. Join the waitlist to be first in.</div>
                    @endforelse
                </div>
            </div>
        </section>

        <section id="trust" class="mx-auto grid max-w-[1440px] gap-4 px-5 py-20 sm:px-8 lg:grid-cols-[1fr_1fr] lg:px-12 lg:py-28">
            <div class="trust-quote"><p class="font-display text-3xl leading-[0.98] tracking-[-0.05em] sm:text-4xl">“Rizq has been a game changer for our community. It’s simple, transparent, and actually aligned with our values.”</p><div class="mt-10 flex items-center gap-3"><span class="avatar avatar-sage h-11 w-11 border-[#315f43]">A</span><div><p class="text-sm font-bold">Amir Iskandar</p><p class="text-xs text-[#9ec1ad]">Creator &amp; Community Builder</p></div><span class="ml-auto text-[#c7f15c]">★★★★★</span></div><span class="trust-stamp">Real people<br>real stories<br>real Rizq</span></div>
            <div class="trust-panel"><p class="eyebrow">A platform built on trust</p><h2 class="mt-4 font-display text-5xl leading-[0.9] tracking-[-0.07em]">More than earnings.<br><span class="text-[#4b855d]">A better way forward.</span></h2><p class="mt-6 max-w-lg text-sm leading-6 text-[#78988a]">Rizq is built for a more open, transparent, and sustainable creator economy — where people earn from what they genuinely recommend.</p><a href="{{ route('register') }}" class="lime-button mt-8">Join Rizq today <span>→</span></a><div class="mt-10 grid gap-4 sm:grid-cols-2"><div class="trust-item"><span>◉</span><div><strong>Transparent tracking</strong><p>See every click, conversion and payout.</p></div></div><div class="trust-item"><span>♡</span><div><strong>Curated programs</strong><p>Partner with quality brands and tools.</p></div></div><div class="trust-item"><span>▣</span><div><strong>Reliable payouts</strong><p>Get paid securely, on time.</p></div></div><div class="trust-item"><span>◎</span><div><strong>A meaningful internet</strong><p>Real recommendations. Real value.</p></div></div></div></div>
        </section>
    </main>

    <section class="bg-[#082d25] text-[#f5f8ed]"><div class="mx-auto flex max-w-[1440px] flex-col gap-8 px-5 py-12 sm:px-8 lg:flex-row lg:items-center lg:justify-between lg:px-12"><div><p class="eyebrow text-[#b9ef53]">Join a brighter tomorrow</p><h2 class="mt-3 font-display text-4xl leading-none tracking-[-0.06em] sm:text-5xl">Good people share good things.<br><span class="text-[#b9ef53]">Let’s grow together.</span></h2></div><div class="flex flex-col gap-4 sm:flex-row sm:items-center"><p class="max-w-xs text-sm leading-6 text-[#a7c5b6]">Be part of a global network turning recommendations into real opportunities.</p><a href="{{ route('register') }}" class="lime-button">Create your free account <span>→</span></a></div></div></section>

    <footer class="mx-auto flex max-w-[1440px] flex-col gap-5 px-5 py-7 text-sm text-[#78988a] sm:flex-row sm:items-center sm:justify-between sm:px-8 lg:px-12"><a href="{{ route('home') }}" class="flex items-center gap-2 font-bold text-[#0a2921]"><span class="brand-mark h-7 w-7 text-[10px]">R</span>Rizq</a><span>© {{ date('Y') }} Rizq. All rights reserved.</span><div class="flex flex-wrap gap-5"><a href="{{ route('login') }}" class="hover:text-[#0a2921]">Log in</a><a href="{{ route('register') }}" class="hover:text-[#0a2921]">Create account</a><a href="#" class="hover:text-[#0a2921]">Privacy</a><a href="#" class="hover:text-[#0a2921]">Contact</a></div></footer>
</div>
