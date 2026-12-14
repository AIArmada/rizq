<?php

use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferCoupon;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\NetworkConversionLeg;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\CommerceSupport\Support\OwnerContext;
use AIArmada\Links\Models\LinkClick;
use App\Livewire\LandingPage;
use App\Livewire\MarketplaceOfferPage;
use App\Livewire\MarketplacePage;
use App\Models\User;
use App\Services\AffiliateDashboardService;
use App\Services\AffiliateMarketplaceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('offer detail actions cannot target another offer through submitted arguments', function (): void {
    $creator = User::factory()->create();
    $site = AffiliateSite::factory()->verified()->create();
    $mounted = AffiliateOffer::factory()->published()->forSite($site)->create(['visibility' => 'public', 'requires_approval' => false]);
    $other = AffiliateOffer::factory()->published()->forSite($site)->create(['visibility' => 'public', 'requires_approval' => false]);
    $affiliateId = (string) $creator->getKey();

    $page = Livewire::actingAs($creator)->test(MarketplaceOfferPage::class, ['offer' => (string) $mounted->getKey()])
        ->call('applyToOffer', (string) $other->getKey())
        ->assertSee('Offer approved')
        ->assertSet('offerId', (string) $mounted->getKey());

    expect(AffiliateOfferApplication::query()->where('affiliate_id', $affiliateId)->where('offer_id', $mounted->getKey())->exists())->toBeTrue()
        ->and(AffiliateOfferApplication::query()->where('affiliate_id', $affiliateId)->where('offer_id', $other->getKey())->exists())->toBeFalse();

    AffiliateOfferApplication::factory()->forOffer($other)->forAffiliateId($affiliateId)->approved()->create();
    $otherCount = AffiliateOfferLink::query()->where('affiliate_id', $affiliateId)->where('offer_id', $other->getKey())->count();

    $page->set('linkCampaign', 'locked-offer-regression')
        ->call('createOfferLink', (string) $other->getKey())
        ->assertSee('Your new tracked link');

    expect(AffiliateOfferLink::query()->where('affiliate_id', $affiliateId)->where('offer_id', $mounted->getKey())->where('sub_id', 'locked-offer-regression')->exists())->toBeTrue()
        ->and(AffiliateOfferLink::query()->where('affiliate_id', $affiliateId)->where('offer_id', $other->getKey())->count())->toBe($otherCount);

    expect(fn () => $page->set('offerId', (string) $other->getKey()))
        ->toThrow(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
});

test('URL rate filter ignores invalid values and clamps finite extremes', function (string $value, bool $showLow, bool $showHigh): void {
    $creator = User::factory()->create();
    $site = AffiliateSite::factory()->verified()->create();
    AffiliateOffer::factory()->published()->forSite($site)->create([
        'name' => 'Low rate regression offer', 'visibility' => 'public', 'rate_base_bp' => 1000, 'rate_fixed_minor' => null,
    ]);
    AffiliateOffer::factory()->published()->forSite($site)->create([
        'name' => 'High rate regression offer', 'visibility' => 'public', 'rate_base_bp' => 10000, 'rate_fixed_minor' => null,
    ]);

    $response = $this->actingAs($creator)->get(route('marketplace', ['min_rate' => $value]))->assertOk();

    $showLow ? $response->assertSee('Low rate regression offer') : $response->assertDontSee('Low rate regression offer');
    $showHigh ? $response->assertSee('High rate regression offer') : $response->assertDontSee('High rate regression offer');
})->with([
    ['-1', true, true],
    ['not-numeric', true, true],
    ['1e999', true, true],
    ['1e100', false, true],
    ['10000000000000000000000000000000', false, true],
    ['20', false, true],
]);

test('creator and public aggregates retain merchant records when ownership is enabled', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create();
    $other = User::factory()->create();
    $site = AffiliateSite::factory()->verified()->forOwner($merchant)->create();
    $offer = AffiliateOffer::factory()->published()->forSite($site)->create(['visibility' => 'public', 'name' => 'Merchant-owned public offer']);
    $private = AffiliateOffer::factory()->published()->forSite($site)->create(['visibility' => 'private']);
    $affiliateId = (string) $creator->getKey();

    $own = AffiliateOfferLink::factory()->forOffer($offer)->forAffiliateId($affiliateId)->withStats(7, 2)->create();
    $foreign = AffiliateOfferLink::factory()->forOffer($offer)->forAffiliateId((string) $other->getKey())->withStats(31, 4)->create();
    $hidden = AffiliateOfferLink::factory()->forOffer($private)->forAffiliateId((string) $merchant->getKey())->withStats(12, 1)->create();

    $leg = NetworkConversionLeg::factory()->forLink($own)->create(['revenue_minor' => 10000, 'payout_minor' => 1000]);
    NetworkConversionLeg::factory()->forLink($foreign)->create(['revenue_minor' => 20000, 'payout_minor' => 2000]);
    NetworkConversionLeg::factory()->forLink($hidden)->create(['revenue_minor' => 90000, 'payout_minor' => 9000]);

    foreach ([$own, $foreign, $hidden] as $link) {
        LinkClick::query()->create([
            'link_id' => $link->link_id,
            'subject_type' => $link->getMorphClass(),
            'subject_id' => $link->getKey(),
            'occurred_at' => now(),
            'is_bot' => false,
            'owner_type' => $merchant->getMorphClass(),
            'owner_id' => $merchant->getKey(),
        ]);
    }

    config([
        'affiliate-network.owner.enabled' => true,
        'affiliate-network.owner.include_global' => false,
        'links.owner.enabled' => true,
        'links.owner.include_global' => false,
    ]);

    OwnerContext::withOwner($creator, function () use ($creator, $affiliateId, $offer, $own, $leg): void {
        expect(AffiliateOfferLink::query()->whereKey($own->getKey())->exists())->toBeFalse()
            ->and(LinkClick::query()->where('link_id', $own->link_id)->exists())->toBeFalse();

        $dashboard = app(AffiliateDashboardService::class);
        $summary = $dashboard->summary($affiliateId);
        expect($summary['clicks'])->toBe(7)
            ->and($summary['conversions'])->toBe(2)
            ->and($summary['links'])->toBe(1)
            ->and($summary['revenue'])->toBe('RM 100.00')
            ->and($summary['earnings_by_currency'])->toBe(['MYR' => 1000])
            ->and($dashboard->conversions($affiliateId)->modelKeys())->toBe([$leg->getKey()])
            ->and($dashboard->conversions($affiliateId)->first()->offer->getKey())->toBe($offer->getKey())
            ->and($dashboard->links($affiliateId)->pluck('id')->all())->toBe([$own->getKey()])
            ->and($dashboard->linksForOffer($affiliateId, (string) $offer->getKey())->first()->display_name)->toBe($offer->name)
            ->and(array_sum(array_column($dashboard->clicksTrend($affiliateId), 'value')))->toBe(1);
    });

    OwnerContext::withOwner(null, function () use ($site): void {
        Livewire::test(LandingPage::class)
            ->assertViewHas('earnerCount', 2)
            ->assertViewHas('earningsMinor', 3000)
            ->assertViewHas('offerCount', 1)
            ->assertViewHas('featuredOffers', fn ($offers) => $offers->first()->site->getKey() === $site->getKey());
    });
});

test('offer coupons are bounded ordered active and restricted to the creator and offer', function (): void {
    $creator = User::factory()->create();
    $other = User::factory()->create();
    $site = AffiliateSite::factory()->verified()->create();
    $offer = AffiliateOffer::factory()->published()->forSite($site)->create();
    $otherOffer = AffiliateOffer::factory()->published()->forSite($site)->create();
    $affiliateId = (string) $creator->getKey();

    $factory = AffiliateOfferCoupon::factory()->forOffer($offer)->forAffiliateId($affiliateId);
    $active = $factory->count(26)->create(['created_at' => now()->subDay()]);
    $factory->inactive()->create();
    $factory->expired()->create();
    $factory->create(['starts_at' => now()->addDay()]);
    AffiliateOfferCoupon::factory()->forOffer($offer)->forAffiliateId((string) $other->getKey())->create();
    AffiliateOfferCoupon::factory()->forOffer($otherOffer)->forAffiliateId($affiliateId)->create();

    $coupons = app(AffiliateMarketplaceService::class)->couponsForOffer($affiliateId, (string) $offer->getKey());
    expect($coupons)->toHaveCount(24)
        ->and($coupons->modelKeys())->toBe($active->modelKeys() === [] ? [] : collect($active->modelKeys())->sort()->take(24)->values()->all())
        ->and($coupons->every(fn ($coupon) => ! $coupon->relationLoaded('offer')))->toBeTrue();
});
