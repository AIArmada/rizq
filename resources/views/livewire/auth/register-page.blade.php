<div>
    <p class="eyebrow">Start earning</p>
    <h1 class="mt-4 font-display text-5xl leading-none tracking-[-0.06em]">Your next<br>chapter starts here.</h1>
    <p class="mt-5 text-sm leading-6 text-[#587267]">Create a free account and get a trackable link you can share today.</p>
    <form wire:submit="register" class="mt-9 space-y-5">
        <div><label class="field-label" for="name">Your name</label><input id="name" type="text" wire:model="name" autocomplete="name" class="form-input" placeholder="Nadia Rahman">@error('name')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div><label class="field-label" for="email">Email address</label><input id="email" type="email" wire:model="email" autocomplete="email" class="form-input" placeholder="you@example.com">@error('email')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div class="grid gap-5 sm:grid-cols-2"><div><label class="field-label" for="password">Password</label><input id="password" type="password" wire:model="password" autocomplete="new-password" class="form-input" placeholder="••••••••">@error('password')<p class="form-error">{{ $message }}</p>@enderror</div><div><label class="field-label" for="password_confirmation">Confirm</label><input id="password_confirmation" type="password" wire:model="password_confirmation" autocomplete="new-password" class="form-input" placeholder="••••••••"></div></div>
        <div><label class="field-label" for="parentCode">Invite code <span class="font-normal normal-case tracking-normal text-[#6b8a79]">(optional)</span></label><input id="parentCode" type="text" wire:model="parentCode" class="form-input font-mono uppercase" placeholder="RIZQFRIEND"><p class="mt-2 text-xs leading-5 text-[#78958a]">Have a friend on Rizq? Add their code so they can earn a referral bonus too.</p></div>
        <button type="submit" class="primary-button w-full">Create my earning account <span>→</span></button>
    </form>
    <p class="mt-8 text-center text-sm text-[#587267]">Already have an account? <a href="{{ route('login') }}" class="font-bold text-[#315b3d]">Log in</a></p>
</div>
