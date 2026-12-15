<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Verify your email | RIZQ</title>@vite(['resources/css/app.css', 'resources/js/app.js'])</head>
<body class="min-h-screen bg-[#f1f5ed] p-8 text-[#082d25]">
<main class="mx-auto mt-20 max-w-lg rounded-3xl bg-white p-8">
    <h1 class="text-2xl font-bold">Verify your email</h1>
    <p class="mt-4">Confirm your email using the verification link before accessing the creator or merchant workspace.</p>
    <form class="mt-6" method="POST" action="{{ route('verification.send') }}">@csrf<button class="rounded-full bg-[#082d25] px-5 py-3 text-white">Resend verification email</button></form>
    <form class="mt-4" method="POST" action="{{ route('logout') }}">@csrf<button class="underline">Sign out</button></form>
</main>
</body>
</html>
