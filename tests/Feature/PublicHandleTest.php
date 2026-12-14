<?php

use AIArmada\CommerceSupport\Support\PublicHandle;
use App\Livewire\AffiliateDashboardPage;
use App\Livewire\Auth\RegisterPage;
use App\Models\User;
use App\Services\AffiliateMarketplaceService;
use App\Services\CreatorIdentity;
use AIArmada\Affiliates\Features\Identity\Models\Affiliate;
use AIArmada\CommerceSupport\Support\OwnerContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('dashboard shows the automatic handle when none is chosen', function (): void {
    $user = User::factory()->create();

    $id = app(CreatorIdentity::class)->for($user);
    $handle = OwnerContext::withOwner($user, fn () => Affiliate::query()->findOrFail($id)->handle);

    Livewire::actingAs($user)
        ->test(AffiliateDashboardPage::class)
        ->assertSee($handle)
        ->assertSee('/go/'.$handle.'/', false);
});

test('dashboard shows the chosen handle', function (): void {
    $user = User::factory()->create(['handle' => 'saifreviews']);

    Livewire::actingAs($user)
        ->test(AffiliateDashboardPage::class)
        ->assertSee('/go/saifreviews/', false);
});

test('creator can claim a handle', function (): void {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test(AffiliateDashboardPage::class)
        ->set('handle', '  SaifReviews ')
        ->call('saveHandle')
        ->assertSee('New branded links will use @saifreviews');

    expect(OwnerContext::withOwner($user, fn () => Affiliate::query()->findOrFail(app(CreatorIdentity::class)->for($user))->handle))->toBe('saifreviews');
});

test('invalid handles are rejected', function (): void {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test(AffiliateDashboardPage::class)
        ->set('handle', 'ab')
        ->call('saveHandle')
        ->assertHasErrors('handle');

    Livewire::actingAs($user)
        ->test(AffiliateDashboardPage::class)
        ->set('handle', 'admin')
        ->call('saveHandle')
        ->assertHasErrors('handle');

    Livewire::actingAs($user)
        ->test(AffiliateDashboardPage::class)
        ->set('handle', 'not a handle!')
        ->call('saveHandle')
        ->assertHasErrors('handle');

    expect($user->refresh()->handle)->toBeNull();
});

test('registration assigns a readable handle from the name', function (): void {
    Livewire::test(RegisterPage::class)
        ->set('name', 'Saif Reviews')
        ->set('email', 'saif@example.com')
        ->set('password', 'password123')
        ->set('password_confirmation', 'password123')
        ->call('register')
        ->assertRedirect(route('verification.notice'));

    $handle = User::query()->where('email', 'saif@example.com')->firstOrFail()->handle;

    expect($handle)->toStartWith('saif-reviews-')
        ->and(Validator::make(['handle' => $handle], ['handle' => PublicHandle::rules()])->passes())->toBeTrue();
});

test('generated handles stay unique at volume', function (): void {
    $service = app(AffiliateMarketplaceService::class);
    $handles = [];

    for ($i = 0; $i < 25; $i++) {
        $handles[] = $handle = $service->generateUniqueHandle('Saif Reviews');
        User::factory()->create(['email' => "generated{$i}@example.com", 'handle' => $handle]);
    }

    expect(array_unique($handles))->toHaveCount(25);
});

test('handles are unique across creators', function (): void {
    $existing = User::factory()->create(['handle' => 'saifreviews']);
    app(CreatorIdentity::class)->for($existing);
    $other = User::factory()->create();

    Livewire::actingAs($other)
        ->test(AffiliateDashboardPage::class)
        ->set('handle', 'saifreviews')
        ->call('saveHandle')
        ->assertHasErrors('handle');

    expect($other->refresh()->handle)->toBeNull();
});
