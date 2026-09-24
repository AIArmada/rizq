<!doctype html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/rizq-mark.svg') }}">
    <title>{{ $title ?? 'Rizq — earn from what you already know' }}</title>
    <meta name="description" content="Rizq gives creators, communities, and consultants a simple way to earn from trusted recommendations.">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-[#f6f7f1] text-[#0a2921] antialiased">
    {{ $slot }}
    @livewireScripts
</body>
</html>
