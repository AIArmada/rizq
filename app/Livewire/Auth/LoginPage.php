<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

final class LoginPage extends Component
{
    public string $email = '';

    public string $password = '';

    public bool $remember = true;

    public function login(): void
    {
        $credentials = $this->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $ip = (string) request()->ip();
        $accountKey = 'rizq:login:'.hash('sha256', mb_strtolower($credentials['email']).'|'.$ip);
        $ipKey = 'rizq:login-ip:'.hash('sha256', $ip);

        if (RateLimiter::tooManyAttempts($accountKey, 5) || RateLimiter::tooManyAttempts($ipKey, 30)) {
            $seconds = max(RateLimiter::availableIn($accountKey), RateLimiter::availableIn($ipKey));

            throw ValidationException::withMessages([
                'email' => "Too many login attempts. Try again in {$seconds} seconds.",
            ]);
        }

        RateLimiter::hit($accountKey, 60);
        RateLimiter::hit($ipKey, 60);

        if (strlen($credentials['password']) > 72 || ! Auth::attempt($credentials, $this->remember)) {
            throw ValidationException::withMessages([
                'email' => 'Those details do not match our records.',
            ]);
        }

        RateLimiter::clear($accountKey);
        $this->reset('password');
        request()->session()->regenerate();

        $this->redirectIntended(route('affiliate.dashboard'), navigate: true);
    }

    public function render(): mixed
    {
        return view('livewire.auth.login-page')->layout('layouts.auth');
    }
}
