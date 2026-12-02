<?php

use App\Livewire\Auth\LoginPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('login throttles failed credentials before accepting further attempts', function (): void {
    $user = User::factory()->create();
    $component = Livewire::test(LoginPage::class)
        ->set('email', $user->email)
        ->set('password', 'wrong-password');

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $component->call('login')->assertHasErrors('email');
    }

    $component->set('password', 'password')->call('login')
        ->assertHasErrors('email')->assertSee('Too many login attempts');

    expect(auth()->check())->toBeFalse();
});
