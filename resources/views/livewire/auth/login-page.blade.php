<div>
    <p class="eyebrow">Welcome back</p>
    <h1 class="mt-4 font-display text-5xl leading-none tracking-[-0.06em]">Pick up where<br>your income left off.</h1>
    <p class="mt-5 text-sm leading-6 text-[#587267]">Sign in to see your links, conversions, and available balance.</p>
    <form wire:submit="login" class="mt-9 space-y-5">
        <div><label class="field-label" for="email">Email address</label><input id="email" type="email" wire:model="email" autocomplete="email" class="form-input" placeholder="you@example.com">@error('email')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div><div class="flex items-center justify-between"><label class="field-label" for="password">Password</label><span class="text-xs text-[#78958a]">8+ characters</span></div><input id="password" type="password" wire:model="password" autocomplete="current-password" class="form-input" placeholder="••••••••">@error('password')<p class="form-error">{{ $message }}</p>@enderror</div>
        <label class="flex items-center gap-2 text-sm text-[#587267]"><input type="checkbox" wire:model="remember" class="h-4 w-4 rounded border-[#b9ccb9] text-[#315b3d] focus:ring-[#c8f26c]"> Remember me</label>
        <button type="submit" class="primary-button w-full">Sign in <span>→</span></button>
    </form>
    <p class="mt-8 text-center text-sm text-[#587267]">New to Rizq? <a href="{{ route('register') }}" class="font-bold text-[#315b3d]">Create an account</a></p>
</div>
