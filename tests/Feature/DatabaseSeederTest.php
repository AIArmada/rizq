<?php

use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\NetworkConversionLeg;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('database seeder runs cleanly and idempotently end to end', function (): void {
    config(['demo.cellmaxx_token' => null]);

    $this->seed(DatabaseSeeder::class);

    $offers = AffiliateOffer::query()->count();
    $legs = NetworkConversionLeg::query()->count();
    $links = AffiliateOfferLink::query()->count();

    expect($offers)->toBe(3)
        ->and($legs)->toBe(6)
        ->and($links)->toBe(3)
        ->and(AffiliateSite::query()->where('domain', 'rakan.tools')->value('status')->value)->toBe('verified')
        ->and(User::query()->where('email', 'admin@rizq.test')->value('is_admin'))->toBeTrue();

    $this->seed(DatabaseSeeder::class);

    expect(AffiliateOffer::query()->count())->toBe($offers)
        ->and(NetworkConversionLeg::query()->count())->toBe($legs)
        ->and(AffiliateOfferLink::query()->count())->toBe($links);
});
