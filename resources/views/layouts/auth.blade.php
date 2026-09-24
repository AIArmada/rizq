<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/rizq-mark.svg') }}">
    <title>{{ $title ?? 'Join Rizq' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-[#10251f] text-[#10251f] antialiased">
    <div class="grid min-h-screen lg:grid-cols-[0.9fr_1.1fr]">
        <aside class="hidden flex-col justify-between bg-[#10251f] p-10 text-[#f4f6f0] lg:flex">
            <a href="{{ route('home') }}" class="flex items-center gap-3 text-lg font-semibold tracking-tight">
                <span class="flex h-9 w-9 items-center justify-center rounded-2xl bg-[#c8f26c] font-black text-[#10251f]">R</span>
                Rizq Network
            </a>
            <div class="max-w-md">
                <p class="mb-5 text-sm font-semibold uppercase tracking-[0.24em] text-[#c8f26c]">Your audience is an asset</p>
                <h1 class="font-display text-5xl leading-[0.95] tracking-[-0.06em]">Share trust.<br>Keep the upside.</h1>
                <p class="mt-6 max-w-sm text-base leading-7 text-[#b7c9c0]">One link, real attribution, and a balance that makes every recommendation feel more intentional.</p>
            </div>
            <p class="text-xs text-[#78958a]">Built for creators, communities, consultants, and curious people.</p>
        </aside>
        <main class="flex min-h-screen items-center justify-center bg-[#f4f6f0] px-6 py-10 sm:px-10">
            <div class="w-full max-w-md">
                <a href="{{ route('home') }}" class="mb-10 inline-flex items-center gap-2 text-sm font-semibold text-[#4c6e60] lg:hidden">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-[#c8f26c] font-black text-[#10251f]">R</span>
                    Rizq Network
                </a>
                {{ $slot }}
            </div>
        </main>
    </div>
    @livewireScripts
</body>
</html>
