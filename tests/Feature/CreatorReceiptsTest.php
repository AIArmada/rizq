<?php

use AIArmada\AffiliateNetwork\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Models\AffiliateSite;
use AIArmada\AffiliateNetwork\Models\NetworkConversionLeg;
use AIArmada\AffiliateNetwork\Services\NetworkBooks;
use AIArmada\AffiliateNetwork\Services\OfferLinkService;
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
    $links = app(OfferLinkService::class);
    $ownLink = $links->createLink($offer, (string) $creator->id);
    $otherLink = $links->createLink($offer, (string) $other->id);
    app(NetworkBooks::class)->post($ownLink, 89900, 'MYR', 'CMX-CREATOR-ORDER');
    app(NetworkBooks::class)->post($otherLink, 89900, 'MYR', 'CMX-PRIVATE-ORDER');

    $this->actingAs($creator)->get('/affiliate')->assertSee('CMX-CREATOR-ORDER')
        ->assertSee('RM 134.85')->assertSee('RM 2.70')->assertSee('RM 132.15')->assertDontSee('CMX-PRIVATE-ORDER');
});

test('dashboard totals display each currency separately', function (): void {
    $creator = User::factory()->create();
    $site = AffiliateSite::factory()->verified()->create();
    $myrOffer = AffiliateOffer::factory()->published()->forSite($site)->create(['requires_approval' => false, 'currency' => 'MYR', 'rate_base_bp' => 1000, 'rate_fixed_minor' => null, 'volume_tiers' => null, 'network_fee_bp' => 0]);
    $usdOffer = AffiliateOffer::factory()->published()->forSite($site)->create(['requires_approval' => false, 'currency' => 'USD', 'rate_base_bp' => 1000, 'rate_fixed_minor' => null, 'volume_tiers' => null, 'network_fee_bp' => 0]);
    $links = app(OfferLinkService::class);
    app(NetworkBooks::class)->post($links->createLink($myrOffer, (string) $creator->id), 10000, 'MYR', 'MYR-ORDER');
    app(NetworkBooks::class)->post($links->createLink($usdOffer, (string) $creator->id), 20000, 'USD', 'USD-ORDER');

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
    $link = app(OfferLinkService::class)->createLink($offer, (string) $creator->id);
    app(NetworkBooks::class)->post($link, 89900, 'MYR', 'CMX-HOMEPAGE-ORDER');

    $this->get('/')->assertSee('RM 132.15')->assertSee('in demo creator earnings (MYR)')->assertDontSee('RM 899.00');
});

test('reversed orders stop contributing to creator earnings and revenue', function (): void {
    $creator = User::factory()->create();
    $offer = AffiliateOffer::factory()->published()->forSite(AffiliateSite::factory()->verified()->create())->create([
        'requires_approval' => false, 'currency' => 'MYR', 'rate_base_bp' => 1500,
        'rate_fixed_minor' => null, 'volume_tiers' => null, 'network_fee_bp' => 200,
    ]);
    $link = app(OfferLinkService::class)->createLink($offer, (string) $creator->id);
    $books = app(NetworkBooks::class);
    $leg = $books->post($link, 89900, 'MYR', 'CMX-REVERSED-ORDER');
    $books->reverse($leg, 'Demo refund');
    $books->reverse($leg, 'Demo refund retry');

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
