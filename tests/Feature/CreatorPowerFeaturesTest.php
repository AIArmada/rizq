<?php

use AIArmada\AffiliateNetwork\Data\ApplicationStatus;
use AIArmada\AffiliateNetwork\Data\PostbackEventType;
use AIArmada\AffiliateNetwork\Features\Attribution\Actions\CreateOfferLink;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferCoupon;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferDeal;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferInvitation;
use AIArmada\AffiliateNetwork\Features\Ledger\Actions\PostConversionLeg;
use AIArmada\AffiliateNetwork\Features\Ledger\Actions\ReverseConversionLeg;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\NetworkConversionLeg;
use AIArmada\AffiliateNetwork\Features\Postbacks\Models\CreatorPostbackDelivery;
use AIArmada\AffiliateNetwork\Features\Postbacks\Models\CreatorPostbackEndpoint;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use App\Livewire\AffiliateDashboardPage;
use App\Livewire\CreatorPostbacksPage;
use App\Livewire\MarketplaceOfferPage;
use App\Models\User;
use App\Services\AffiliateDashboardService;
use App\Services\AffiliateMarketplaceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function powerLink(AffiliateOffer $offer, string $affiliateId): AffiliateOfferLink
{
    return app(CreateOfferLink::class)->execute((string) $offer->getKey(), $affiliateId);
}

/**
 * @param  array<string, mixed>  $extra
 */
function powerLeg(AffiliateOfferLink $link, int $revenueMinor, string $reference, array $extra = []): NetworkConversionLeg
{
    return app(PostConversionLeg::class)->execute(
        offerId: (string) $link->offer_id,
        affiliateId: (string) $link->affiliate_id,
        revenueMinor: $revenueMinor,
        currency: $link->currency,
        externalReference: $reference,
        linkId: (string) $link->getKey(),
        siteId: $link->site_id === null ? null : (string) $link->site_id,
        eventType: (string) ($extra['event_type'] ?? 'purchase'),
        couponCode: $extra['coupon_code'] ?? null,
        subId: $extra['sub_id'] ?? null,
    );
}

function powerOffer(AffiliateSite $site, array $attributes = []): AffiliateOffer
{
    return AffiliateOffer::factory()->published()->forSite($site)->create(array_merge([
        'requires_approval' => false,
        'currency' => 'MYR',
        'rate_base_bp' => 1000,
        'rate_fixed_minor' => null,
        'volume_tiers' => null,
        'network_fee_bp' => 0,
        'locking_days' => 0,
    ], $attributes));
}

test('dashboard exposes pending payable paid and reversed balance buckets', function (): void {
    $creator = User::factory()->create();
    $site = AffiliateSite::factory()->verified()->create();

    $payableOffer = powerOffer($site);
    $pendingOffer = powerOffer($site, ['rate_base_bp' => 1500, 'network_fee_bp' => 200, 'locking_days' => 5]);
    $paidOffer = powerOffer($site);
    $reversedOffer = powerOffer($site);

    powerLeg(powerLink($payableOffer, (string) $creator->id), 10000, 'BUCKET-PAYABLE');
    powerLeg(powerLink($pendingOffer, (string) $creator->id), 89900, 'BUCKET-PENDING', [
        'event_type' => 'purchase',
        'coupon_code' => 'SAVE10',
        'sub_id' => 'creator-sub',
    ]);

    $paidLeg = powerLeg(powerLink($paidOffer, (string) $creator->id), 10000, 'BUCKET-PAID');
    $paidLeg->forceFill(['fulfilled_at' => now()])->save();

    $reversedLeg = powerLeg(powerLink($reversedOffer, (string) $creator->id), 10000, 'BUCKET-REVERSED');
    app(ReverseConversionLeg::class)->execute((string) $reversedLeg->getKey(), 'Demo refund');

    $summary = app(AffiliateDashboardService::class)->summary((string) $creator->id);

    expect($summary)->toHaveKeys(['clicks', 'conversions', 'revenue', 'links', 'conversion_rate', 'earnings', 'earnings_by_currency', 'pending_earnings', 'balance_summaries', 'payable_earnings', 'paid_earnings', 'reversed_earnings'])
        ->and($summary['payable_earnings'])->toBe('RM 10.00')
        ->and($summary['pending_earnings'])->toBe('RM 132.15')
        ->and($summary['paid_earnings'])->toBe('RM 10.00')
        ->and($summary['reversed_earnings'])->toBe('RM 0.00');

    $this->actingAs($creator)->get('/affiliate')
        ->assertOk()
        ->assertSee('Payable now')
        ->assertSee('Pending lock')
        ->assertSee('Paid')
        ->assertSee('Reversed')
        ->assertSee('RM 132.15')
        ->assertSee('purchase')
        ->assertSee('SAVE10')
        ->assertSee('creator-sub')
        ->assertSee('Locks');
});

test('dashboard lists creator promo codes and custom deals', function (): void {
    $creator = User::factory()->create();
    $offer = powerOffer(AffiliateSite::factory()->verified()->create(), ['name' => 'Creator Perks Offer']);

    AffiliateOfferCoupon::factory()
        ->forOffer($offer)
        ->forAffiliateId((string) $creator->id)
        ->withCode('RIZQSAVE')
        ->create();

    AffiliateOfferDeal::factory()
        ->forOffer($offer)
        ->forAffiliateId((string) $creator->id)
        ->percentage(2200)
        ->create(['notes' => 'Bespoke rate']);

    $this->actingAs($creator)->get('/affiliate')
        ->assertOk()
        ->assertSee('Promo codes')
        ->assertSee('RIZQSAVE')
        ->assertSee('Custom deals')
        ->assertSee('22.00%');
});

test('creator postback endpoints validate macros and store secrets encrypted', function (): void {
    $creator = User::factory()->create();

    Livewire::actingAs($creator)->test(CreatorPostbacksPage::class)
        ->set('urlTemplate', 'ftp://hooks.test/rizq')
        ->set('events', [PostbackEventType::ConversionRecorded->value])
        ->call('saveEndpoint')
        ->assertHasErrors(['urlTemplate']);

    Livewire::actingAs($creator)->test(CreatorPostbacksPage::class)
        ->set('urlTemplate', 'https://hooks.test/rizq?leg={unknown_macro}')
        ->set('events', [PostbackEventType::ConversionRecorded->value])
        ->call('saveEndpoint')
        ->assertHasErrors(['urlTemplate']);

    Livewire::actingAs($creator)->test(CreatorPostbacksPage::class)
        ->set('urlTemplate', 'https://hooks.test/rizq?leg={leg_id}&event={event_type}')
        ->set('httpMethod', 'POST')
        ->set('events', [PostbackEventType::ConversionRecorded->value])
        ->set('signingSecret', 'top-secret-value')
        ->call('saveEndpoint')
        ->assertHasNoErrors()
        ->assertSet('urlTemplate', '')
        ->assertDontSee('top-secret-value');

    $endpoint = CreatorPostbackEndpoint::query()->firstOrFail();

    expect((string) $endpoint->affiliate_id)->toBe((string) $creator->id)
        ->and($endpoint->http_method)->toBe('POST')
        ->and($endpoint->events)->toBe([PostbackEventType::ConversionRecorded->value])
        ->and(decrypt((string) $endpoint->signing_secret_encrypted))->toBe('top-secret-value');
});

test('creator postback page shows delivery logs and deletes only owned endpoints', function (): void {
    $creator = User::factory()->create();
    $other = User::factory()->create();
    $offer = powerOffer(AffiliateSite::factory()->verified()->create(), ['name' => 'Postback Scope Offer']);

    AffiliateOfferApplication::factory()->forOffer($offer)->forAffiliateId((string) $creator->id)->approved()->create();
    $endpoint = CreatorPostbackEndpoint::factory()->forAffiliateId((string) $creator->id)->create([
        'offer_id' => $offer->getKey(),
    ]);
    CreatorPostbackDelivery::factory()->forEndpoint($endpoint)->delivered()->create();

    $foreign = CreatorPostbackEndpoint::factory()->forAffiliateId((string) $other->id)->create();
    CreatorPostbackDelivery::factory()->forEndpoint($foreign)->failed('Foreign endpoint boom')->create();

    $this->actingAs($creator)->get(route('affiliate.postbacks'))
        ->assertOk()
        ->assertSee('Postbacks')
        ->assertSee('Postback Scope Offer')
        ->assertSee('Delivered')
        ->assertSee('200')
        ->assertSee(PostbackEventType::ConversionRecorded->value)
        ->assertDontSee('Foreign endpoint boom');

    $foreignEndpoint = CreatorPostbackEndpoint::factory()->forAffiliateId((string) $other->id)->create();

    try {
        app(AffiliateDashboardService::class)->deletePostbackEndpoint((string) $creator->id, (string) $foreignEndpoint->getKey());
        $this->fail('Deleting another creator endpoint should fail.');
    } catch (HttpException $exception) {
        expect($exception->getStatusCode())->toBe(403);
    }

    Livewire::actingAs($creator)->test(CreatorPostbacksPage::class)
        ->call('deleteEndpoint', (string) $endpoint->getKey())
        ->assertHasNoErrors();

    expect(CreatorPostbackEndpoint::query()->whereKey($endpoint->getKey())->exists())->toBeFalse();
});

test('link studio persists sub ids one two and three', function (): void {
    $creator = User::factory()->create();
    $offer = powerOffer(AffiliateSite::factory()->verified()->create());
    app(AffiliateMarketplaceService::class)->applyToOffer((string) $creator->id, (string) $offer->getKey());

    Livewire::actingAs($creator)->test(MarketplaceOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->set('linkCampaign', 'summer-campaign')
        ->set('linkSub2', 'newsletter')
        ->set('linkSub3', 'hero-banner')
        ->call('createOfferLink', (string) $offer->getKey())
        ->assertSee('Your new tracked link');

    $link = AffiliateOfferLink::query()->where('sub_id', 'summer-campaign')->firstOrFail();

    expect($link->sub_id)->toBe('summer-campaign')
        ->and($link->sub_id_2)->toBe('newsletter')
        ->and($link->sub_id_3)->toBe('hero-banner');
});

test('approved private offers unlock link studio through an application', function (): void {
    $creator = User::factory()->create();
    $offer = AffiliateOffer::factory()->published()->private()->forSite(AffiliateSite::factory()->verified()->create())->create([
        'requires_approval' => false,
    ]);

    $invitation = AffiliateOfferInvitation::factory()
        ->forOffer($offer)
        ->forAffiliateId((string) $creator->id)
        ->create(['auto_approve' => true]);

    $marketplace = app(AffiliateMarketplaceService::class);
    $application = $marketplace->acceptInvitation((string) $invitation->token, (string) $creator->id);

    expect($application->status)->toBe(ApplicationStatus::Approved);

    $link = $marketplace->createOfferLink((string) $creator->id, (string) $offer->getKey());

    expect((string) $link->offer_id)->toBe((string) $offer->getKey());
});

test('creator postback offer scope requires an approved application', function (): void {
    $creator = User::factory()->create();
    $offer = powerOffer(AffiliateSite::factory()->verified()->create(), ['name' => 'Private postback offer']);
    $data = [
        'offer_id' => (string) $offer->getKey(),
        'url_template' => 'https://hooks.test/rizq?leg={leg_id}',
        'http_method' => 'POST',
        'events' => [PostbackEventType::ConversionRecorded->value],
    ];

    $dashboard = app(AffiliateDashboardService::class);
    expect(fn () => $dashboard->createPostbackEndpoint((string) $creator->id, $data))
        ->toThrow(HttpException::class);
    expect(CreatorPostbackEndpoint::query()->count())->toBe(0);

    AffiliateOfferApplication::factory()->forOffer($offer)->forAffiliateId((string) $creator->id)->approved()->create();

    $endpoint = $dashboard->createPostbackEndpoint((string) $creator->id, $data);
    expect($endpoint->offer_id)->toBe($offer->getKey());
});

test('creator perks paginate independently and never expose another creator records', function (): void {
    $creator = User::factory()->create();
    $other = User::factory()->create();
    $site = AffiliateSite::factory()->verified()->create();

    foreach (range(1, 13) as $index) {
        $offer = powerOffer($site, ['name' => sprintf('Perk offer %02d', $index)]);
        AffiliateOfferCoupon::factory()->forOffer($offer)->forAffiliateId((string) $creator->id)
            ->withCode(sprintf('PERK%02d', $index))->create(['created_at' => now()->addSeconds($index)]);
        AffiliateOfferDeal::factory()->forOffer($offer)->forAffiliateId((string) $creator->id)
            ->percentage(1000 + $index)->create(['created_at' => now()->addSeconds($index)]);
    }

    $foreign = powerOffer($site, ['name' => 'Foreign perk']);
    AffiliateOfferCoupon::factory()->forOffer($foreign)->forAffiliateId((string) $other->id)->withCode('FOREIGNPERK')->create();
    AffiliateOfferDeal::factory()->forOffer($foreign)->forAffiliateId((string) $other->id)->percentage(9000)->create();

    $service = app(AffiliateDashboardService::class);
    expect($service->paginateCoupons((string) $creator->id)->total())->toBe(13)
        ->and($service->paginateDeals((string) $creator->id)->total())->toBe(13);

    Livewire::actingAs($creator)->test(AffiliateDashboardPage::class)
        ->assertSee('PERK13')->assertDontSee('PERK01')->assertDontSee('FOREIGNPERK')
        ->call('setPage', 2, 'couponsPage')
        ->assertSee('PERK01')->assertDontSee('PERK13')
        ->assertSee('10.13%')->assertDontSee('10.01%')
        ->call('setPage', 2, 'dealsPage')
        ->assertSee('10.01%')->assertDontSee('10.13%')
        ->assertSee('PERK01')->assertDontSee('FOREIGNPERK')->assertDontSee('90.00%');
});
