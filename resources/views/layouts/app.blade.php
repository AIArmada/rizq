<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/rizq-mark.svg') }}">
    <title>{{ $title ?? 'Rizq dashboard' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-[#f2f5ee] text-[#0a2921] antialiased">
    <div x-data="{ sidebarOpen: false }" class="min-h-screen lg:flex">
        <div x-cloak x-show="sidebarOpen" x-transition.opacity class="fixed inset-0 z-40 bg-[#061d17]/60 backdrop-blur-sm lg:hidden" x-on:click="sidebarOpen = false" aria-hidden="true"></div>

        <aside x-cloak x-bind:class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'" class="fixed inset-y-0 left-0 z-50 flex w-[18.5rem] shrink-0 -translate-x-full flex-col bg-[#082d25] px-5 py-6 text-[#f5f8ed] shadow-2xl shadow-[#082d25]/20 transition-transform duration-300 lg:sticky lg:top-0 lg:h-screen lg:translate-x-0 lg:shadow-none">
            <div class="flex items-center justify-between">
                <a href="{{ route('affiliate.dashboard') }}" class="flex items-center gap-3 px-2 text-lg font-semibold tracking-tight">
                    <span class="brand-mark brand-mark-light">R</span>
                    <span>Rizq</span>
                </a>
                <button type="button" class="rounded-full p-2 text-[#a7c5b6] hover:bg-white/10 lg:hidden" x-on:click="sidebarOpen = false" aria-label="Close navigation">✕</button>
            </div>

            <div class="mt-14 space-y-2">
                <p class="px-3 pb-2 text-[10px] font-bold uppercase tracking-[0.24em] text-[#779b8d]">Workspace</p>
                <a href="{{ route('affiliate.dashboard') }}" class="sidebar-link {{ request()->routeIs('affiliate.dashboard') ? 'sidebar-link-active' : '' }}"><span class="flex items-center gap-3"><span class="sidebar-icon">⌂</span>Overview</span><span class="text-xs opacity-70">↗</span></a>
                <a href="{{ route('marketplace') }}" class="sidebar-link {{ request()->routeIs('marketplace') ? 'sidebar-link-active' : '' }}"><span class="flex items-center gap-3"><span class="sidebar-icon">◈</span>Marketplace</span><span class="text-xs opacity-70">⌘</span></a>
                <a href="{{ route('merchant.dashboard') }}" class="sidebar-link {{ request()->routeIs('merchant.*') ? 'sidebar-link-active' : '' }}"><span class="flex items-center gap-3"><span class="sidebar-icon">▤</span>Merchant portal</span><span class="text-xs opacity-70">↗</span></a>
                <a href="{{ route('affiliate.dashboard') }}#create-link" class="sidebar-link"><span class="flex items-center gap-3"><span class="sidebar-icon">↗</span>Your links</span><span class="text-xs opacity-70">↗</span></a>
                <a href="{{ route('affiliate.dashboard') }}#analytics" class="sidebar-link"><span class="flex items-center gap-3"><span class="sidebar-icon">▥</span>Analytics</span><span class="text-xs opacity-70">↗</span></a>
                <a href="{{ route('affiliate.dashboard') }}#payouts" class="sidebar-link"><span class="flex items-center gap-3"><span class="sidebar-icon">▣</span>Payouts</span><span class="text-xs opacity-70">↗</span></a>
            </div>

            <div class="mt-auto space-y-5">
                <div class="sidebar-invite">
                    <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-[#b9ef53]">Your invite code</p>
                    <p class="mt-2 font-mono text-lg font-semibold tracking-wide">{{ auth()->user()->affiliate?->code ?? '—' }}</p>
                    <p class="mt-2 text-xs leading-5 text-[#a7c5b6]">Invite a friend and build your downline over time.</p>
                    <a href="{{ auth()->user()->affiliate ? url('/r/' . auth()->user()->affiliate->code) : '#' }}" class="mt-4 inline-flex text-xs font-bold text-[#b9ef53]">Open referral link <span class="ml-1">↗</span></a>
                </div>
                <div class="flex items-center gap-3 border-t border-white/10 px-2 pt-5">
                    <span class="brand-mark brand-mark-light h-8 w-8 text-xs">R</span>
                    <div><p class="text-sm font-semibold">Rizq</p><p class="text-[11px] text-[#779b8d]">A more meaningful internet.</p></div>
                </div>
            </div>
        </aside>

        <main class="min-w-0 flex-1">
            <header class="sticky top-0 z-30 flex items-center justify-between border-b border-[#dbe6dc]/80 bg-[#f2f5ee]/90 px-4 py-3.5 backdrop-blur-md sm:px-7 lg:px-10">
                <div class="flex items-center gap-3">
                    <button type="button" class="mobile-menu-button lg:hidden" x-on:click="sidebarOpen = true" aria-label="Open navigation"><span></span><span></span><span></span></button>
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-[0.23em] text-[#78988a]">Rizq workspace</p>
                        <p class="mt-1 hidden text-sm font-medium text-[#476d5d] sm:block">{{ now()->format('l, j F Y') }}</p>
                    </div>
                </div>
                <div class="flex items-center gap-2.5 sm:gap-4">
                    <a href="{{ route('marketplace') }}" class="topbar-icon hidden sm:inline-flex" aria-label="Search the marketplace">⌕</a>
                    @if(auth()->user()->is_admin)
                        <a href="{{ url('/admin') }}" class="hidden rounded-full border border-[#b7ccbd] px-4 py-2 text-xs font-bold text-[#31594b] transition hover:border-[#0a2921] sm:inline-flex">Operator console</a>
                    @endif
                    <div class="hidden items-center gap-2 sm:flex"><span class="avatar avatar-dark">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span><span class="text-xs font-semibold text-[#31594b]">{{ \Illuminate\Support\Str::of(auth()->user()->name)->explode(' ')->first() }}</span></div>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="rounded-full bg-[#082d25] px-3.5 py-2 text-xs font-bold text-white transition hover:bg-[#1d5443] sm:px-4">Sign out</button></form>
                </div>
            </header>
            <div class="px-4 py-6 sm:px-7 sm:py-8 lg:px-10 lg:py-10">
                {{ $slot }}
            </div>
        </main>
    </div>
    @livewireScripts
</body>
</html>
