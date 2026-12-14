<?php

use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\NetworkConversionLeg;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\CommerceSupport\Support\OwnerContext;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\CellmaxxNetworkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('database seeder runs cleanly and idempotently end to end', function (): void {
    config(['demo.cellmaxx_token' => null]);

    $this->seed(DatabaseSeeder::class);

    $offers = AffiliateOffer::query()->withoutOwnerScope()->count();
    $legs = NetworkConversionLeg::query()->withoutOwnerScope()->count();
    $links = AffiliateOfferLink::query()->withoutOwnerScope()->count();

    expect($offers)->toBe(3)
        ->and($legs)->toBe(6)
        ->and($links)->toBe(3)
        ->and(AffiliateSite::query()->withoutOwnerScope()->where('domain', 'rakan.tools')->value('status')->value)->toBe('verified')
        ->and(User::query()->where('email', 'admin@rizq.test')->value('is_admin'))->toBeTrue();

    $this->seed(DatabaseSeeder::class);

    expect(AffiliateOffer::query()->withoutOwnerScope()->count())->toBe($offers)
        ->and(NetworkConversionLeg::query()->withoutOwnerScope()->count())->toBe($legs)
        ->and(AffiliateOfferLink::query()->withoutOwnerScope()->count())->toBe($links);
});

test('demo seeding is rejected in production before creating accounts', function (): void {
    $previous = app()->environment();
    app()->instance('env', 'production');

    try {
        expect(fn () => (new DatabaseSeeder)->run())->toThrow(RuntimeException::class, 'Demo accounts are only available');
        expect(User::query()->count())->toBe(0);
    } finally {
        app()->instance('env', $previous);
    }
});

test('demo seed cannot take over a real merchant domain', function (): void {
    config(['demo.cellmaxx_token' => null]);
    $owner = User::factory()->create();
    $site = OwnerContext::withOwner($owner, fn (): AffiliateSite => AffiliateSite::factory()->forOwner($owner)->pending()->create(['domain' => 'rakan.tools']));

    expect(fn () => (new DatabaseSeeder)->run())->toThrow(RuntimeException::class, 'already owned by another account');
    expect($site->refresh()->isPending())->toBeTrue()
        ->and((string) $site->owner_id)->toBe((string) $owner->getKey())
        ->and(User::query()->where('email', 'admin@rizq.test')->exists())->toBeFalse();
});

test('reference seed cannot take over a foreign cellmaxx domain', function (): void {
    config(['demo.cellmaxx_token' => 'test-token']);
    $owner = User::factory()->create();
    $site = OwnerContext::withOwner($owner, fn (): AffiliateSite => AffiliateSite::factory()->forOwner($owner)->pending()->create(['domain' => 'cellmaxx.test']));

    expect(fn () => (new CellmaxxNetworkSeeder)->run())->toThrow(RuntimeException::class, 'already owned by another account');
    expect($site->refresh()->isPending())->toBeTrue()
        ->and((string) $site->owner_id)->toBe((string) $owner->getKey())
        ->and($site->catalog_url)->toBeNull();
});
