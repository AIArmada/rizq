<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Models\User;
use App\Services\AffiliateMarketplaceService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Livewire\Component;

final class RegisterPage extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function register(): void
    {
        $key = 'rizq:register:'.hash('sha256', (string) request()->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Too many registration attempts. Try again shortly.']);
        }

        RateLimiter::hit($key, 60);

        $validated = $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'password' => ['required', 'string', 'min:8', 'max:72', 'same:password_confirmation', static function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('The password must not exceed 72 bytes.');
                }
            }],
            'password_confirmation' => ['required', 'string', 'max:72'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'handle' => app(AffiliateMarketplaceService::class)->generateUniqueHandle($validated['name']),
        ]);

        $this->reset(['password', 'password_confirmation']);
        Auth::login($user);
        event(new Registered($user));

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        $this->redirect(route('verification.notice'), navigate: true);
    }

    public function render(): mixed
    {
        return view('livewire.auth.register-page')->layout('layouts.auth');
    }
}
