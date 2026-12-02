<?php

use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\NetworkConversionLeg;
use AIArmada\AffiliateNetwork\Features\Ledger\Actions\RecordNetworkConversion;
use AIArmada\AffiliateNetwork\Features\Ledger\Actions\ReverseConversionLeg;
use AIArmada\AffiliateNetwork\Features\Attribution\Actions\CreateOfferLink;
use App\Livewire\AffiliateDashboardPage;
use App\Models\User;
use App\Services\AffiliateDashboardService;
use App\Services\AffiliateMarketplaceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('creator receipts show fees and earnings without exposing another creators orders', function (): void {
    $creator = User::factory()->create();
    $other = User::factory()->create();
    $offer = AffiliateOffer::factory()->published()->forSite(AffiliateSite::factory()->verified()->create())->create([
        'requires_approval' => false, 'currency' => 'MYR', 'rate_base_bp' => 1500, 'rate_fixed_minor' => null, 'volume_tiers' => null, 'network_fee_bp' => 200,
    ]);
    $links = app(CreateOfferLink::class);
    $ownLink = $links->execute((string) $offer->getKey(), (string) $creator->id);
    $otherLink = $links->execute((string) $offer->getKey(), (string) $other->id);
    app(RecordNetworkConversion::class)->execute((string) $ownLink->offer_id, (string) $ownLink->affiliate_id, 89900, 'MYR', 'CMX-CREATOR-ORDER', linkId: (string) $ownLink->getKey());
    app(RecordNetworkConversion::class)->execute((string) $otherLink->offer_id, (string) $otherLink->affiliate_id, 89900, 'MYR', 'CMX-PRIVATE-ORDER', linkId: (string) $otherLink->getKey());

    $this->actingAs($creator)->get('/affiliate')->assertSee('CMX-CREATOR-ORDER')
        ->assertSee('RM 134.85')->assertSee('RM 2.70')->assertSee('RM 132.15')->assertDontSee('CMX-PRIVATE-ORDER');
});

test('dashboard totals display each currency separately', function (): void {
    $creator = User::factory()->create();
    $site = AffiliateSite::factory()->verified()->create();
    $myrOffer = AffiliateOffer::factory()->published()->forSite($site)->create(['requires_approval' => false, 'currency' => 'MYR', 'rate_base_bp' => 1000, 'rate_fixed_minor' => null, 'volume_tiers' => null, 'network_fee_bp' => 0]);
    $usdOffer = AffiliateOffer::factory()->published()->forSite($site)->create(['requires_approval' => false, 'currency' => 'USD', 'rate_base_bp' => 1000, 'rate_fixed_minor' => null, 'volume_tiers' => null, 'network_fee_bp' => 0]);
    $links = app(CreateOfferLink::class);
    $link = $links->execute((string) $myrOffer->getKey(), (string) $creator->id);
    app(RecordNetworkConversion::class)->execute((string) $link->offer_id, (string) $link->affiliate_id, 10000, 'MYR', 'MYR-ORDER', linkId: (string) $link->getKey());
    $link = $links->execute((string) $usdOffer->getKey(), (string) $creator->id);
    app(RecordNetworkConversion::class)->execute((string) $link->offer_id, (string) $link->affiliate_id, 20000, 'USD', 'USD-ORDER', linkId: (string) $link->getKey());

    $summary = app(AffiliateDashboardService::class)->summary((string) $creator->id);

    expect($summary['earnings'])->toBe('RM 10.00 · $ 20.00');
    expect($summary['revenue'])->toBe('RM 100.00 · $ 200.00');
});

test('approved creators can generate campaign links directly from the dashboard', function (): void {
    $creator = User::factory()->create();
    $offer = AffiliateOffer::factory()->published()->forSite(AffiliateSite::factory()->verified()->create())->create([
        'visibility' => 'public', 'requires_approval' => false,
    ]);
    app(AffiliateMarketplaceService::class)->applyToOffer((string) $creator->id, (string) $offer->id);

    Livewire::actingAs($creator)->test(AffiliateDashboardPage::class)
        ->assertSee('Copy link')->set('linkCampaign', 'launch-story')->call('createOfferLink', (string) $offer->id)
        ->assertSee('Your new tracked link')->assertSee('launch-story');
});

test('homepage reports net creator earnings instead of merchant revenue', function (): void {
    $creator = User::factory()->create();
    $offer = AffiliateOffer::factory()->published()->forSite(AffiliateSite::factory()->verified()->create())->create([
        'visibility' => 'public', 'requires_approval' => false, 'currency' => 'MYR', 'rate_base_bp' => 1500, 'rate_fixed_minor' => null, 'volume_tiers' => null, 'network_fee_bp' => 200,
    ]);
    $link = app(CreateOfferLink::class)->execute((string) $offer->getKey(), (string) $creator->id);
    app(RecordNetworkConversion::class)->execute((string) $link->offer_id, (string) $link->affiliate_id, 89900, 'MYR', 'CMX-HOMEPAGE-ORDER', linkId: (string) $link->getKey());

    $this->get('/')->assertSee('RM 132.15')->assertSee('in demo creator earnings (MYR)')->assertDontSee('RM 899.00');
});

test('reversed orders stop contributing to creator earnings and revenue', function (): void {
    $creator = User::factory()->create();
    $offer = AffiliateOffer::factory()->published()->forSite(AffiliateSite::factory()->verified()->create())->create([
        'requires_approval' => false, 'currency' => 'MYR', 'rate_base_bp' => 1500,
        'rate_fixed_minor' => null, 'volume_tiers' => null, 'network_fee_bp' => 200,
    ]);
    $link = app(CreateOfferLink::class)->execute((string) $offer->getKey(), (string) $creator->id);
    $books = app(RecordNetworkConversion::class);
    $leg = $books->execute((string) $link->offer_id, (string) $link->affiliate_id, 89900, 'MYR', 'CMX-REVERSED-ORDER', linkId: (string) $link->getKey());
    app(ReverseConversionLeg::class)->execute((string) $leg->getKey(), 'Demo refund');
    app(ReverseConversionLeg::class)->execute((string) $leg->getKey(), 'Demo refund retry');

    $summary = app(AffiliateDashboardService::class)->summary((string) $creator->id);

    expect($summary['earnings'])->toBe('RM 0.00');
    expect($summary['revenue'])->toBe('RM 0.00');
    $this->actingAs($creator)->get('/affiliate')->assertSee('CMX-REVERSED-ORDER')->assertSee('Reversed');
    expect(NetworkConversionLeg::query()->count())->toBe(2);
});

test('merchant sales are shown in ringgit rather than raw minor units', function (): void {
    $merchant = User::factory()->create();
    $site = AffiliateSite::factory()->verified()->create([
        'owner_type' => $merchant->getMorphClass(), 'owner_id' => $merchant->getKey(),
    ]);
    $offer = AffiliateOffer::factory()->published()->forSite($site)->create(['currency' => 'MYR']);
    AffiliateOfferLink::factory()->create([
        'offer_id' => $offer->id, 'revenue' => 89900, 'currency' => 'MYR',
    ]);

    $this->actingAs($merchant)->get(route('merchant.offers.show', $offer->id))
        ->assertOk()->assertSee('Referred sales')->assertSee('RM 899.00')->assertDontSee('Revenue (minor)');
});
