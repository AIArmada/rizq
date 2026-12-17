<?php

use AIArmada\AffiliateNetwork\Data\ApplicationStatus;
use AIArmada\AffiliateNetwork\Data\ExternalCommissionOutcome;
use AIArmada\AffiliateNetwork\Data\PayoutOperator;
use AIArmada\AffiliateNetwork\Data\PostbackEventType;
use AIArmada\AffiliateNetwork\Database\Factories\AffiliateOfferAgreementFactory;
use AIArmada\AffiliateNetwork\Features\Attribution\Actions\CreateOfferLink;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferCoupon;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferInvitation;
use AIArmada\AffiliateNetwork\Features\Ledger\Actions\PostConversionLeg;
use AIArmada\AffiliateNetwork\Features\Ledger\Actions\ReverseConversionLeg;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\NetworkConversionLeg;
use AIArmada\AffiliateNetwork\Features\Postbacks\Models\CreatorPostbackDelivery;
use AIArmada\AffiliateNetwork\Features\Postbacks\Models\CreatorPostbackEndpoint;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\CommerceSupport\Support\OwnerContext;
use App\Livewire\AffiliateDashboardPage;
use App\Livewire\CreatorPostbacksPage;
use App\Livewire\MarketplaceOfferPage;
use App\Models\User;
use App\Services\AffiliateDashboardService;
use App\Services\AffiliateMarketplaceService;
use App\Services\CreatorIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function powerCreatorId(User $creator): string
{
    return app(CreatorIdentity::class)->for($creator);
}

function powerCreatorSite(): AffiliateSite
{
    return OwnerContext::withOwner(User::factory()->create(), fn (): AffiliateSite => AffiliateSite::factory()->verified()->create());
}

function powerCreatorMerchant(AffiliateSite $site, Closure $callback): mixed
{
    return OwnerContext::withOwner(OwnerContext::fromTypeAndIdOrFail($site->owner_type, $site->owner_id), $callback);
}

function powerLink(AffiliateOffer $offer, User $creator): AffiliateOfferLink
{
    $id = powerCreatorId($creator);

    return OwnerContext::withOwner($creator, fn (): AffiliateOfferLink => app(CreateOfferLink::class)->execute((string) $offer->getKey(), $id));
}

/**
 * @param  array<string, mixed>  $extra
 */
function powerLeg(AffiliateOfferLink $link, User $creator, int $revenueMinor, string $reference, int $commissionMinor, array $extra = []): NetworkConversionLeg
{
    return OwnerContext::withOwner($creator, fn (): NetworkConversionLeg => app(PostConversionLeg::class)->execute(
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
        externalCommission: new ExternalCommissionOutcome((string) $link->site_id, $reference, (string) ($extra['event_type'] ?? 'purchase'), $commissionMinor, $link->currency, 'power-'.$reference),
    ));
}

function powerOffer(AffiliateSite $site, array $attributes = []): AffiliateOffer
{
    return powerCreatorMerchant($site, fn (): AffiliateOffer => AffiliateOffer::factory()->published()->forSite($site)->create(array_merge([
        'payout_operator' => PayoutOperator::HostManual,
        'requires_approval' => false,
        'currency' => 'MYR',
        'rate_base_bp' => 1000,
        'rate_fixed_minor' => null,
        'volume_tiers' => null,
        'network_fee_bp' => 0,
        'locking_days' => 0,
    ], $attributes)));
}

test('dashboard separates pending commercial recorded and verified cash buckets', function (): void {
    $creator = User::factory()->create();
    $site = powerCreatorSite();

    $payableOffer = powerOffer($site);
    $pendingOffer = powerOffer($site, ['rate_base_bp' => 1500, 'network_fee_bp' => 200, 'locking_days' => 5]);
    $paidOffer = powerOffer($site);
    $reversedOffer = powerOffer($site);

    powerLeg(powerLink($payableOffer, $creator), $creator, 10000, 'BUCKET-PAYABLE', 1000);
    powerLeg(powerLink($pendingOffer, $creator), $creator, 89900, 'BUCKET-PENDING', 13485, [
        'event_type' => 'purchase',
        'coupon_code' => 'SAVE10',
        'sub_id' => 'creator-sub',
    ]);

    $paidLeg = powerLeg(powerLink($paidOffer, $creator), $creator, 10000, 'BUCKET-RECORDED', 1000);
    OwnerContext::withOwner($creator, fn () => $paidLeg->forceFill(['fulfilled_at' => now()])->save());

    $reversedLeg = powerLeg(powerLink($reversedOffer, $creator), $creator, 10000, 'BUCKET-REVERSED', 1000);
    app(ReverseConversionLeg::class)->execute((string) $reversedLeg->getKey(), 'Demo refund');

    $id = powerCreatorId($creator);
    $this->actingAs($creator);
    $summary = OwnerContext::withOwner($creator, fn (): array => app(AffiliateDashboardService::class)->summary($id));

    expect($summary)->toHaveKeys(['clicks', 'conversions', 'revenue', 'links', 'conversion_rate', 'earnings', 'earnings_by_currency', 'commercial_pending', 'balance_summaries', 'commercial_unfulfilled', 'commercial_recorded', 'verified_host_paid', 'reversed_earnings'])
        ->and($summary['commercial_unfulfilled'])->toBe('RM 10.00')
        ->and($summary['commercial_pending'])->toBe('RM 132.15')
        ->and($summary['commercial_recorded'])->toBe('RM 10.00')
        ->and($summary['reversed_earnings'])->toBe('RM 0.00')
        ->and($summary['verified_host_paid'])->toBe('RM 0.00')
        ->and($summary['available_earnings'])->toBe('RM 0.00');

    $this->actingAs($creator)->get('/affiliate')
        ->assertOk()
        ->assertSee('Available total')
        ->assertSee('Awaiting fulfillment')
        ->assertSee('Verified standalone cash')
        ->assertSee('Reversed')
        ->assertSee('RM 132.15')
        ->assertSee('purchase')
        ->assertSee('SAVE10')
        ->assertSee('creator-sub')
        ->assertSee('Locks');
});

test('dashboard lists creator promo codes and commercial agreements', function (): void {
    $creator = User::factory()->create();
    $offer = powerOffer($site = powerCreatorSite(), ['name' => 'Creator Perks Offer']);

    powerCreatorMerchant($site, fn () => AffiliateOfferCoupon::factory()
        ->forOffer($offer)
        ->forAffiliateId(powerCreatorId($creator))
        ->withCode('RIZQSAVE')
        ->create());

    powerCreatorMerchant($site, fn () => AffiliateOfferAgreementFactory::new()
        ->forOffer($offer)
        ->accepted()
        ->create(['affiliate_id' => powerCreatorId($creator), 'rate_base_bp' => 2200, 'notes' => 'Bespoke rate']));

    $this->actingAs($creator)->get('/affiliate')
        ->assertOk()
        ->assertSee('Promo codes')
        ->assertSee('RIZQSAVE')
        ->assertSee('Commercial agreements')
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

    expect((string) $endpoint->affiliate_id)->toBe(powerCreatorId($creator))
        ->and($endpoint->http_method)->toBe('POST')
        ->and($endpoint->events)->toBe([PostbackEventType::ConversionRecorded->value])
        ->and(decrypt((string) $endpoint->signing_secret_encrypted))->toBe('top-secret-value');
});

test('creator postback page shows delivery logs and deletes only owned endpoints', function (): void {
    $creator = User::factory()->create();
    $other = User::factory()->create();
    $offer = powerOffer($site = powerCreatorSite(), ['name' => 'Postback Scope Offer']);

    powerCreatorMerchant($site, fn () => AffiliateOfferApplication::factory()->forOffer($offer)->forAffiliateId(powerCreatorId($creator))->approved()->create());
    $leg = powerLeg(powerLink($offer, $creator), $creator, 10000, 'OWNED-POSTBACK', 1000);
    $foreignLeg = powerLeg(powerLink($offer, $other), $other, 10000, 'FOREIGN-POSTBACK', 1000);

    $endpoint = OwnerContext::withOwner($creator, function () use ($creator, $offer, $leg): CreatorPostbackEndpoint {
        $endpoint = CreatorPostbackEndpoint::factory()->forAffiliateId(powerCreatorId($creator))->create(['offer_id' => $offer->getKey()]);
        CreatorPostbackDelivery::factory()->forEndpoint($endpoint)->delivered()->create(['leg_id' => $leg->getKey()]);

        return $endpoint;
    });

    OwnerContext::withOwner($other, function () use ($other, $foreignLeg): void {
        $foreign = CreatorPostbackEndpoint::factory()->forAffiliateId(powerCreatorId($other))->create();
        CreatorPostbackDelivery::factory()->forEndpoint($foreign)->failed('Foreign endpoint boom')->create(['leg_id' => $foreignLeg->getKey()]);
    });

    $this->actingAs($creator)->get(route('affiliate.postbacks'))
        ->assertOk()
        ->assertSee('Postbacks')
        ->assertSee('Postback Scope Offer')
        ->assertSee('Delivered')
        ->assertSee('200')
        ->assertSee(PostbackEventType::ConversionRecorded->value)
        ->assertDontSee('Foreign endpoint boom');

    $foreignEndpoint = OwnerContext::withOwner($other, fn (): CreatorPostbackEndpoint => CreatorPostbackEndpoint::factory()->forAffiliateId(powerCreatorId($other))->create());

    try {
        app(AffiliateDashboardService::class)->deletePostbackEndpoint(powerCreatorId($creator), (string) $foreignEndpoint->getKey());
        $this->fail('Deleting another creator endpoint should fail.');
    } catch (HttpException $exception) {
        expect($exception->getStatusCode())->toBe(404);
    }

    Livewire::actingAs($creator)->test(CreatorPostbacksPage::class)
        ->call('deleteEndpoint', (string) $endpoint->getKey())
        ->assertHasNoErrors();

    expect(CreatorPostbackEndpoint::query()->whereKey($endpoint->getKey())->exists())->toBeFalse()
        ->and(OwnerContext::withOwner($other, fn (): bool => CreatorPostbackEndpoint::query()->whereKey($foreignEndpoint->getKey())->exists()))->toBeTrue();
});

test('link studio persists sub ids one two and three', function (): void {
    $creator = User::factory()->create();
    $offer = powerOffer($site = powerCreatorSite());
    OwnerContext::withOwner($creator, fn () => app(AffiliateMarketplaceService::class)->applyToOffer(powerCreatorId($creator), (string) $offer->getKey()));

    Livewire::actingAs($creator)->test(MarketplaceOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->set('linkCampaign', 'summer-campaign')
        ->set('linkSub2', 'newsletter')
        ->set('linkSub3', 'hero-banner')
        ->call('createOfferLink')
        ->assertSee('Your new tracked link');

    $link = AffiliateOfferLink::query()->where('sub_id', 'summer-campaign')->firstOrFail();

    expect($link->sub_id)->toBe('summer-campaign')
        ->and($link->sub_id_2)->toBe('newsletter')
        ->and($link->sub_id_3)->toBe('hero-banner');
});

test('approved private offers unlock link studio through an application', function (): void {
    $creator = User::factory()->create();
    $offer = powerOffer($site = powerCreatorSite(), ['requires_approval' => false, 'visibility' => 'private']);

    $invitation = powerCreatorMerchant($site, fn () => AffiliateOfferInvitation::factory()
        ->forOffer($offer)
        ->forAffiliateId(powerCreatorId($creator))
        ->create(['auto_approve' => true]));

    $marketplace = app(AffiliateMarketplaceService::class);
    $application = OwnerContext::withOwner($creator, fn () => $marketplace->acceptInvitation((string) $invitation->token, powerCreatorId($creator)));

    expect($application->status)->toBe(ApplicationStatus::Approved);

    $link = OwnerContext::withOwner($creator, fn () => $marketplace->createOfferLink(powerCreatorId($creator), (string) $offer->getKey()));

    expect((string) $link->offer_id)->toBe((string) $offer->getKey());
});

test('creator postback offer scope requires an approved application', function (): void {
    $creator = User::factory()->create();
    $offer = powerOffer($site = powerCreatorSite(), ['name' => 'Private postback offer']);
    $data = [
        'offer_id' => (string) $offer->getKey(),
        'url_template' => 'https://hooks.test/rizq?leg={leg_id}',
        'http_method' => 'POST',
        'events' => [PostbackEventType::ConversionRecorded->value],
    ];

    $dashboard = app(AffiliateDashboardService::class);
    $this->actingAs($creator);
    expect(fn () => $dashboard->createPostbackEndpoint(powerCreatorId($creator), $data))
        ->toThrow(HttpException::class);
    expect(CreatorPostbackEndpoint::query()->count())->toBe(0);

    powerCreatorMerchant($site, fn () => AffiliateOfferApplication::factory()->forOffer($offer)->forAffiliateId(powerCreatorId($creator))->approved()->create());

    $endpoint = $dashboard->createPostbackEndpoint(powerCreatorId($creator), $data);
    expect($endpoint->offer_id)->toBe($offer->getKey());
});

test('creator perks paginate independently and never expose another creator records', function (): void {
    $creator = User::factory()->create();
    $other = User::factory()->create();
    $site = powerCreatorSite();

    foreach (range(1, 13) as $index) {
        $offer = powerOffer($site, ['name' => sprintf('Perk offer %02d', $index)]);
        powerCreatorMerchant($site, fn () => AffiliateOfferCoupon::factory()->forOffer($offer)->forAffiliateId(powerCreatorId($creator))
            ->withCode(sprintf('PERK%02d', $index))->create(['created_at' => now()->addSeconds($index)]));
        powerCreatorMerchant($site, fn () => AffiliateOfferAgreementFactory::new()->forOffer($offer)->accepted()
            ->create(['affiliate_id' => powerCreatorId($creator), 'rate_base_bp' => 1000 + $index, 'created_at' => now()->addSeconds($index)]));
    }

    $foreign = powerOffer($site, ['name' => 'Foreign perk']);
    powerCreatorMerchant($site, fn () => AffiliateOfferCoupon::factory()->forOffer($foreign)->forAffiliateId(powerCreatorId($other))->withCode('FOREIGNPERK')->create());
    powerCreatorMerchant($site, fn () => AffiliateOfferAgreementFactory::new()->forOffer($foreign)->accepted()->create(['affiliate_id' => powerCreatorId($other), 'rate_base_bp' => 9000]));

    $this->actingAs($creator);
    $service = app(AffiliateDashboardService::class);
    expect($service->paginateCoupons(powerCreatorId($creator))->total())->toBe(13)
        ->and($service->paginateAgreements(powerCreatorId($creator))->total())->toBe(13);

    Livewire::actingAs($creator)->test(AffiliateDashboardPage::class)
        ->assertSee('PERK13')->assertDontSee('PERK01')->assertDontSee('FOREIGNPERK')
        ->call('setPage', 2, 'couponsPage')
        ->assertSee('PERK01')->assertDontSee('PERK13')
        ->assertSee('10.13%')->assertDontSee('10.01%')
        ->call('setPage', 2, 'agreementsPage')
        ->assertSee('10.01%')->assertDontSee('10.13%')
        ->assertSee('PERK01')->assertDontSee('FOREIGNPERK')->assertDontSee('90.00%');
});
