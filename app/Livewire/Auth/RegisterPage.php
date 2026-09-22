<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Models\User;
use App\Services\AffiliateAccountService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Component;

final class RegisterPage extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $parentCode = '';

    public function mount(): void
    {
        $this->parentCode = (string) request()->query('ref', '');
    }

    public function register(AffiliateAccountService $accounts): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'password' => ['required', 'string', 'min:8', 'same:password_confirmation'],
            'password_confirmation' => ['required', 'string'],
            'parentCode' => ['nullable', 'string', 'max:64'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);

        $accounts->ensureForUser($user, $validated['parentCode'] ?: null);

        Auth::login($user);
        request()->session()->regenerate();

        $this->redirect(route('affiliate.dashboard'), navigate: true);
    }

    public function render(): mixed
    {
        return view('livewire.auth.register-page')->layout('layouts.auth');
    }
}
