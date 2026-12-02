<?php

use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOfferCreative;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\AffiliateNetwork\Features\Ledger\Queries\CreatorBalancesQuery;
use AIArmada\AffiliateNetwork\Data\OfferSource;
use AIArmada\CommerceSupport\Support\PublicHttpUrlGuard;
use App\Models\User;
use App\Services\AffiliateMarketplaceService;
use Database\Seeders\CellmaxxNetworkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('reference merchant catalog creates a published offer without generating fictitious earnings', function (): void {
    Storage::fake('public');

    config(['demo.cellmaxx_token' => 'test-catalog-token']);
    $this->app->bind(PublicHttpUrlGuard::class, fn () => new PublicHttpUrlGuard(fn () => ['93.184.216.34']));
    Http::preventStrayRequests();
    Http::fake([
        'https://cellmaxx.test/api/affiliates/programs' => fn () => Http::response(['data' => [['program_id' => 'cellmaxx-program']]]),
        'https://cellmaxx.test/api/affiliates/programs/cellmaxx-program/catalog' => fn () => Http::response([
            'version' => 'v2', 'program_id' => 'cellmaxx-program', 'currency' => 'MYR', 'cookie_days' => 30,
            'subjects' => [[
                'subject_type' => 'product', 'subject_key' => 'CELLMAXX-5G-PRO',
                'title' => 'CellMaxx 5G Signal Booster Pro', 'url' => 'https://cellmaxx.test/products/cellmaxx-5g-pro',
                'currency' => 'MYR', 'effective' => ['commission_type' => 'percentage', 'rate_bp' => 1500],
            ]],
            'creatives' => [[
                'id' => 'cellmaxx-hero', 'type' => 'banner', 'name' => 'CellMaxx hero banner',
                'description' => null, 'asset_url' => 'https://cellmaxx.test/images/hero.png',
                'destination_url' => null, 'width' => 1200, 'height' => 628,
                'tracking_code' => 'HERO', 'metadata' => null,
            ]],
        ]),
    ]);

    $this->seed(CellmaxxNetworkSeeder::class);
    $this->seed(CellmaxxNetworkSeeder::class);

    $offer = AffiliateOffer::query()->firstOrFail();
    expect($offer->rate_base_bp)->toBe(1500);
    expect($offer->source)->toBe(OfferSource::Mirrored);
    expect($offer->isActive())->toBeTrue();
    expect($offer->site->owner->email)->toBe('merchant@cellmaxx.test');
    $this->assertDatabaseCount($offer->getTable(), 1);
    $this->assertDatabaseCount('affiliate_network_conversion_legs', 0);

    $mirrored = AffiliateOfferCreative::query()->where('offer_id', $offer->getKey())->whereNotNull('external_creative_id')->firstOrFail();
    expect($mirrored->external_creative_id)->toBe('cellmaxx-hero')
        ->and($mirrored->getAssetUrl())->toBe('https://cellmaxx.test/images/hero.png');
    $this->assertDatabaseCount($mirrored->getTable(), 2);

    $banner = AffiliateOfferCreative::query()->where('offer_id', $offer->getKey())->whereNull('external_creative_id')->firstOrFail();
    expect($banner->hasMedia('creative_asset'))->toBeTrue()
        ->and($banner->getAssetUrl())->not->toBeNull();
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-catalog-token'));
    $this->get('/')->assertSee('CellMaxx 5G Signal Booster Pro');
});

test('a CellMaxx order credits the creator once and remains reconciled after duplicate postbacks', function (): void {
    $creator = User::factory()->create();
    $site = AffiliateSite::factory()->verified()->create([
        'domain' => 'cellmaxx.test', 'catalog_token_encrypted' => encrypt('test-merchant-token'),
    ]);
    $offer = AffiliateOffer::factory()->published()->forSite($site)->create([
        'name' => 'CellMaxx 5G Signal Booster Pro', 'landing_url' => 'https://cellmaxx.test/products/cellmaxx-5g-pro',
        'visibility' => 'public', 'requires_approval' => false, 'currency' => 'MYR',
        'rate_base_bp' => 1500, 'rate_fixed_minor' => null, 'volume_tiers' => null, 'network_fee_bp' => 200,
    ]);
    $marketplace = app(AffiliateMarketplaceService::class);
    $marketplace->applyToOffer((string) $creator->id, (string) $offer->id);
    $link = $marketplace->createOfferLink((string) $creator->id, (string) $offer->id);
    $payload = ['site' => 'cellmaxx.test', 'link_code' => $link->trackedSlug(), 'external_reference' => 'CMX-REFERENCE-1', 'revenue_minor' => 89900, 'currency' => 'MYR', 'engine_touch_at' => null, 'network_clicked_at' => now()->toIso8601String()];

    $this->postJson('/api/affiliate-network/conversions', $payload, ['Authorization' => 'Bearer test-merchant-token'])
        ->assertOk()->assertJsonPath('duplicate', false)->assertJsonPath('decision.attribution_winner', 'network')->assertJsonPath('conversion.commissionMinor', 13485)
        ->assertJsonPath('conversion.feeMinor', 270)->assertJsonPath('conversion.payoutMinor', 13215);
    $this->postJson('/api/affiliate-network/conversions', $payload, ['Authorization' => 'Bearer test-merchant-token'])
        ->assertOk()->assertJsonPath('duplicate', true);
    expect($link->refresh()->conversions)->toBe(1);

    expect(app(CreatorBalancesQuery::class)->for((string) $creator->id)['MYR']->payableMinor)->toBe(13215);

    $engineWins = array_replace($payload, [
        'external_reference' => 'CMX-ENGINE-WINS',
        'engine_touch_at' => now()->toIso8601String(),
        'network_clicked_at' => now()->subMinute()->toIso8601String(),
    ]);
    $this->postJson('/api/affiliate-network/conversions', $engineWins, ['Authorization' => 'Bearer test-merchant-token'])
        ->assertOk()->assertJsonPath('decision.attribution_winner', 'engine')->assertJsonPath('conversion.status', 'superseded');
    expect(app(CreatorBalancesQuery::class)->for((string) $creator->id)['MYR']->payableMinor)->toBe(13215);

    $missingTouch = $payload;
    unset($missingTouch['network_clicked_at'], $missingTouch['engine_touch_at']);
    $this->postJson('/api/affiliate-network/conversions', $missingTouch, ['Authorization' => 'Bearer test-merchant-token'])
        ->assertUnprocessable()->assertJsonValidationErrors(['network_clicked_at', 'engine_touch_at']);
    expect((string) $link->affiliate_id)->toBe((string) $creator->getKey());
    $this->actingAs($creator)->get('/affiliate')->assertSee('RM 132.15');
});
