<?php

declare(strict_types=1);

use AIArmada\AffiliateNetwork\Contracts\AffiliateIdentityResolver;
use AIArmada\Affiliates\Features\Identity\Models\Affiliate;
use AIArmada\CommerceSupport\Support\OwnerContext;
use App\Models\User;
use App\Services\CreatorIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('native creator identity is not the user key and is reused', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $identity = app(CreatorIdentity::class);
    $id = $identity->for($user);

    expect($id)->not->toBe((string) $user->getKey())
        ->and($identity->for($user))->toBe($id)
        ->and($identity->for($other))->not->toBe($id)
        ->and(app(AffiliateIdentityResolver::class)->requiresMerchantProfile())->toBeTrue();

    OwnerContext::withOwner($user, function () use ($id, $user): void {
        $profile = Affiliate::query()->whereKey($id)->firstOrFail();
        expect($profile->owner_id)->toBe((string) $user->getKey());
    });
    OwnerContext::withOwner($other, function () use ($id): void {
        expect(app(AffiliateIdentityResolver::class)->findAccessible($id))->toBeNull();
    });
});

test('unverified users cannot access creator identity or workspace', function (): void {
    $user = User::factory()->unverified()->create();
    $this->actingAs($user)->get('/affiliate')->assertRedirect(route('verification.notice'));
    expect(fn () => app(CreatorIdentity::class)->for($user))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});
