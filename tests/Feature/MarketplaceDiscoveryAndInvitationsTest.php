<?php

use AIArmada\AffiliateNetwork\Data\ApplicationStatus;
use AIArmada\AffiliateNetwork\Data\ExternalCommissionOutcome;
use AIArmada\AffiliateNetwork\Data\PayoutOperator;
use AIArmada\CommerceSupport\Support\OwnerContext;
use App\Services\CreatorIdentity;
use AIArmada\AffiliateNetwork\Data\OfferDiscoveryFilter;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOfferCategory;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferInvitation;
use AIArmada\AffiliateNetwork\Features\Ledger\Actions\PostConversionLeg;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use App\Livewire\MarketplaceOfferPage;
use App\Livewire\MarketplacePage;
use App\Livewire\OfferInvitationPage;
use App\Models\User;
use App\Services\AffiliateMarketplaceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function discoverySite(): AffiliateSite
{
    $merchant = User::factory()->create();

    return OwnerContext::withOwner($merchant, fn (): AffiliateSite => AffiliateSite::factory()->verified()->create());
}

function discoveryMerchant(AffiliateSite $site, Closure $callback): mixed
{
    return OwnerContext::withOwner(OwnerContext::fromTypeAndIdOrFail($site->owner_type, $site->owner_id), $callback);
}

function discoveryIdentity(User $creator): string
{
    return app(CreatorIdentity::class)->for($creator);
}

function discoveryOffer(AffiliateSite $site, array $attributes = []): AffiliateOffer
{
    return discoveryMerchant($site, fn (): AffiliateOffer => AffiliateOffer::factory()->published()->forSite($site)->create(array_merge([
        'payout_operator' => PayoutOperator::HostManual,
        'requires_approval' => false,
        'currency' => 'MYR',
        'rate_base_bp' => 1000,
        'rate_fixed_minor' => null,
        'volume_tiers' => null,
        'network_fee_bp' => 0,
    ], $attributes)));
}

test('marketplace discovery filters by category subtree currency rate and approval', function (): void {
    $user = User::factory()->create();
    $affiliateId = discoveryIdentity($user);
    $site = discoverySite();

    $parent = discoveryMerchant($site, fn () => AffiliateOfferCategory::factory()->create(['name' => 'Parent category']));
    $child = discoveryMerchant($site, fn () => AffiliateOfferCategory::factory()->forParent($parent)->create(['name' => 'Child category']));

    $inCategory = discoveryOffer($site, [
        'name' => 'Exclusive MYR Deal',
        'category_id' => $child->getKey(),
        'currency' => 'MYR',
        'rate_base_bp' => 2500,
        'requires_approval' => false,
        'is_featured' => true,
        'published_at' => now()->subDays(2),
    ]);

    $other = discoveryOffer($site, [
        'name' => 'Budget USD Deal',
        'currency' => 'USD',
        'rate_base_bp' => 500,
        'requires_approval' => true,
        'published_at' => now()->subHour(),
    ]);

    Livewire::actingAs($user)->test(MarketplacePage::class)
        ->assertDontSee('More filters')
        ->set('categoryId', (string) $parent->getKey())
        ->assertSee($inCategory->name)
        ->assertDontSee($other->name)
        ->set('categoryId', '')
        ->set('currency', 'USD')
        ->assertSee($other->name)
        ->assertDontSee($inCategory->name)
        ->set('currency', '')
        ->set('minRatePercent', '20')
        ->assertSee($inCategory->name)
        ->assertDontSee($other->name)
        ->set('minRatePercent', '')
        ->set('approval', 'instant')
        ->assertSee($inCategory->name)
        ->assertDontSee($other->name)
        ->set('approval', 'manual')
        ->assertSee($other->name)
        ->assertDontSee($inCategory->name)
        ->set('approval', '')
        ->set('sort', 'highest_rate')
        ->assertSeeInOrder([$inCategory->name, $other->name])
        ->set('sort', 'newest')
        ->assertSeeInOrder([$other->name, $inCategory->name]);
});

test('discovery sort modes order by rate recency and epc', function (): void {
    $user = User::factory()->create();
    $affiliateId = discoveryIdentity($user);
    $site = discoverySite();

    $highRate = discoveryOffer($site, ['name' => 'High rate', 'rate_base_bp' => 3000, 'published_at' => now()->subDays(2)]);
    $newest = discoveryOffer($site, ['name' => 'Newest', 'rate_base_bp' => 1000, 'published_at' => now()->subHour()]);
    $epc = discoveryOffer($site, ['name' => 'Best EPC', 'rate_base_bp' => 1000, 'published_at' => now()->subDays(2)]);

    $link = OwnerContext::withOwner($user, fn (): AffiliateOfferLink => AffiliateOfferLink::factory()
        ->forOffer($epc)
        ->forAffiliateId($affiliateId)
        ->withStats(10, 1, 0)
        ->create());

    OwnerContext::withOwner($user, fn () => app(PostConversionLeg::class)->execute(
        offerId: (string) $epc->getKey(),
        affiliateId: $affiliateId,
        revenueMinor: 10000,
        currency: 'MYR',
        externalReference: 'DISCOVERY-EPC',
        linkId: (string) $link->getKey(),
        siteId: (string) $site->getKey(),
        externalCommission: new ExternalCommissionOutcome((string) $site->getKey(), 'DISCOVERY-EPC', 'purchase', 1000, 'MYR', 'fixture-DISCOVERY-EPC'),
    ));

    $marketplace = app(AffiliateMarketplaceService::class);

    expect($marketplace->discoverOffers(new OfferDiscoveryFilter(sort: 'highest_rate'))['offers']->first()?->getKey())->toBe($highRate->getKey())
        ->and($marketplace->discoverOffers(new OfferDiscoveryFilter(sort: 'newest'))['offers']->first()?->getKey())->toBe($newest->getKey())
        ->and($marketplace->discoverOffers(new OfferDiscoveryFilter(sort: 'epc'))['offers']->first()?->getKey())->toBe($epc->getKey());
});

test('offer page renders metrics promotions restrictions locking and event rates', function (): void {
    $user = User::factory()->create();
    $affiliateId = discoveryIdentity($user);
    $site = discoverySite();

    $offer = discoveryOffer($site, [
        'name' => 'Power Feature Offer',
        'locking_days' => 7,
        'active_promotions' => [[
            'id' => 'promo-1',
            'name' => 'Double commission',
            'bonus_rate_bp' => 500,
            'starts_at' => now()->subDay()->toIso8601String(),
            'ends_at' => now()->addDay()->toIso8601String(),
        ]],
        'restrictions' => [
            'allowed_countries' => ['MY', 'SG'],
            'min_order_minor' => 5000,
        ],
        'event_rates' => [
            'purchase' => ['rate_fixed_minor' => 1000],
            'subscription' => ['rate_base_bp' => 500],
        ],
    ]);

    $link = OwnerContext::withOwner($user, fn (): AffiliateOfferLink => AffiliateOfferLink::factory()
        ->forOffer($offer)
        ->forAffiliateId($affiliateId)
        ->withStats(20, 2, 0)
        ->create());

    OwnerContext::withOwner($user, fn () => app(PostConversionLeg::class)->execute(
        offerId: (string) $offer->getKey(),
        affiliateId: $affiliateId,
        revenueMinor: 10000,
        currency: 'MYR',
        externalReference: 'POWER-OFFER-1',
        linkId: (string) $link->getKey(),
        siteId: (string) $site->getKey(),
        externalCommission: new ExternalCommissionOutcome((string) $site->getKey(), 'POWER-OFFER-1', 'purchase', 1000, 'MYR', 'fixture-POWER-OFFER-1'),
        country: 'MY',
    ));

    Livewire::actingAs($user)->test(MarketplaceOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->assertSee('EPC')
        ->assertSee('Conversion rate')
        ->assertSee('Reversal rate')
        ->assertSee('Avg approval')
        ->assertSee('Active promotion')
        ->assertSee('Double commission')
        ->assertSee('Allowed countries: MY, SG')
        ->assertSee('Min order RM 50.00')
        ->assertSee('Multi-event CPA')
        ->assertSee('subscription')
        ->assertSee('7-day lock');
});

test('private and unlisted offers stay hidden without an invitation or application', function (): void {
    $user = User::factory()->create();
    $affiliateId = discoveryIdentity($user);
    $site = discoverySite();

    $private = discoveryOffer($site, ['name' => 'Private Deal', 'visibility' => 'private']);
    $unlisted = discoveryOffer($site, ['name' => 'Unlisted Deal', 'visibility' => 'unlisted']);

    $this->actingAs($user)->get(route('marketplace.offers.show', $private->getKey()))->assertNotFound();
    $this->actingAs($user)->get(route('marketplace.offers.show', $unlisted->getKey()))->assertNotFound();

    expect(fn () => app(AffiliateMarketplaceService::class)->applyToOffer($affiliateId, (string) $private->getKey()))
        ->toThrow(HttpException::class);
});

test('invitation page accepts a valid private offer and redirects to the offer', function (): void {
    $user = User::factory()->create();
    $affiliateId = discoveryIdentity($user);
    $site = discoverySite();
    $offer = discoveryOffer($site, ['name' => 'Invitation Only Deal', 'visibility' => 'private', 'requires_approval' => true]);

    $invitation = discoveryMerchant($site, fn (): AffiliateOfferInvitation => AffiliateOfferInvitation::factory()
        ->forOffer($offer)
        ->forAffiliateId($affiliateId)
        ->pending()
        ->create(['auto_approve' => true]));

    $this->actingAs($user)->get(route('invitations.accept', $invitation->token))
        ->assertOk()
        ->assertSee('Invitation Only Deal')
        ->assertSee('Accept invitation');

    Livewire::actingAs($user)->test(OfferInvitationPage::class, ['token' => (string) $invitation->token])
        ->call('accept')
        ->assertRedirect(route('marketplace.offers.show', ['offer' => $offer->getKey()]));

    $application = discoveryMerchant($site, fn () => AffiliateOfferApplication::query()
        ->where('offer_id', $offer->getKey())
        ->where('affiliate_id', $affiliateId)
        ->firstOrFail());

    expect($application->status)->toBe(ApplicationStatus::Approved)
        ->and(discoveryMerchant($site, fn () => $invitation->refresh()->accepted_at))->not->toBeNull();
});

test('invitation tokens gate applying to private offers and reject another creator', function (): void {
    $user = User::factory()->create();
    $affiliateId = discoveryIdentity($user);
    $other = User::factory()->create();
    $otherAffiliateId = discoveryIdentity($other);
    $site = discoverySite();

    $offer = discoveryOffer($site, ['name' => 'Token Gated Deal', 'visibility' => 'private', 'requires_approval' => true]);
    $invitation = discoveryMerchant($site, fn (): AffiliateOfferInvitation => AffiliateOfferInvitation::factory()
        ->forOffer($offer)
        ->create(['affiliate_id' => null, 'auto_approve' => true]));

    Livewire::withQueryParams(['invite' => (string) $invitation->token])
        ->actingAs($user)
        ->test(MarketplaceOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->assertSee('Token Gated Deal')
        ->call('applyToOffer', (string) $offer->getKey())
        ->assertSee('Offer approved');

    expect(discoveryMerchant($site, fn () => AffiliateOfferApplication::query()
        ->where('offer_id', $offer->getKey())
        ->where('affiliate_id', $affiliateId)
        ->firstOrFail()
        ->status))->toBe(ApplicationStatus::Approved);

    $foreignOffer = discoveryOffer($site, ['name' => 'Foreign Deal', 'visibility' => 'private']);
    $foreign = discoveryMerchant($site, fn (): AffiliateOfferInvitation => AffiliateOfferInvitation::factory()
        ->forOffer($foreignOffer)
        ->forAffiliateId($otherAffiliateId)
        ->pending()
        ->create());

    $this->actingAs($user)->get(route('invitations.accept', $foreign->token))
        ->assertOk()
        ->assertSee('This invitation');

    try {
        app(AffiliateMarketplaceService::class)->acceptInvitation((string) $foreign->token, $affiliateId);
        $this->fail('Accepting another creator invitation should fail.');
    } catch (HttpException $exception) {
        expect($exception->getStatusCode())->toBe(403);
    }
});

test('marketplace uses canonical cursor pages and resets them when filters change', function (): void {
    $user = User::factory()->create();
    $affiliateId = discoveryIdentity($user);
    $site = discoverySite();

    foreach (range(1, 21) as $index) {
        discoveryOffer($site, [
            'name' => sprintf('Cursor offer %02d', $index),
            'rate_base_bp' => $index * 100,
            'visibility' => 'public',
        ]);
    }

    Livewire::actingAs($user)->test(MarketplacePage::class)
        ->set('sort', 'highest_rate')
        ->assertSee('Cursor offer 21')
        ->assertDontSee('Cursor offer 01')
        ->call('nextDiscoveryPage')
        ->assertSee('Cursor offer 01')
        ->assertDontSee('Cursor offer 21')
        ->call('previousDiscoveryPage')
        ->assertSee('Cursor offer 21')
        ->call('nextDiscoveryPage')
        ->set('search', 'Cursor offer 21')
        ->assertSee('Cursor offer 21')
        ->assertSet('discoveryCursor', null)
        ->assertSet('nextDiscoveryCursor', null);
});

test('public offer applications reject foreign and unrelated invitation tokens', function (): void {
    $user = User::factory()->create();
    $affiliateId = discoveryIdentity($user);
    $other = User::factory()->create();
    $otherAffiliateId = discoveryIdentity($other);
    $site = discoverySite();
    $offer = discoveryOffer($site, ['requires_approval' => true]);
    $unrelated = discoveryOffer($site, ['requires_approval' => true]);
    $foreign = discoveryMerchant($site, fn (): AffiliateOfferInvitation => AffiliateOfferInvitation::factory()->forOffer($offer)->forAffiliateId($otherAffiliateId)->pending()->create(['auto_approve' => true]));
    $wrongOffer = discoveryMerchant($site, fn (): AffiliateOfferInvitation => AffiliateOfferInvitation::factory()->forOffer($unrelated)->forAffiliateId($affiliateId)->pending()->create(['auto_approve' => true]));

    $this->actingAs($user);
    $marketplace = app(AffiliateMarketplaceService::class);

    foreach ([$foreign, $wrongOffer] as $invitation) {
        try {
            $marketplace->applyToOffer($affiliateId, (string) $offer->getKey(), invitationToken: (string) $invitation->token);
            $this->fail('Invalid invitation must not be accepted.');
        } catch (HttpException $exception) {
            expect($exception->getStatusCode())->toBe(404);
        }
    }

    expect(discoveryMerchant($site, fn () => AffiliateOfferApplication::query()->where('affiliate_id', $affiliateId)->where('offer_id', $offer->getKey())->exists()))->toBeFalse()
        ->and($marketplace->applyToOffer($affiliateId, (string) $offer->getKey())->status)->toBe(ApplicationStatus::Pending);
});

test('public offer invitation tokens are consumed once by canonical enrollment', function (): void {
    $user = User::factory()->create();
    $affiliateId = discoveryIdentity($user);
    $other = User::factory()->create();
    $otherAffiliateId = discoveryIdentity($other);
    $site = discoverySite();
    $offer = discoveryOffer($site, ['requires_approval' => true]);
    $invitation = discoveryMerchant($site, fn (): AffiliateOfferInvitation => AffiliateOfferInvitation::factory()->forOffer($offer)->pending()->create([
        'affiliate_id' => null,
        'auto_approve' => true,
    ]));

    $marketplace = app(AffiliateMarketplaceService::class);
    $this->actingAs($user);

    $application = $marketplace->applyToOffer($affiliateId, (string) $offer->getKey(), invitationToken: $invitation->token);

    expect($application->status)->toBe(ApplicationStatus::Approved)
        ->and($application->invitation_id)->toBe($invitation->getKey())
        ->and(discoveryMerchant($site, fn () => $invitation->refresh()->accepted_at))->not->toBeNull();

    $this->actingAs($other);

    foreach ([
        fn () => $marketplace->applyToOffer($otherAffiliateId, (string) $offer->getKey(), invitationToken: $invitation->token),
        fn () => $marketplace->acceptInvitation($invitation->token, $otherAffiliateId),
    ] as $attempt) {
        try {
            $attempt();
            $this->fail('Consumed invitation must not be accepted.');
        } catch (HttpException $exception) {
            expect($exception->getStatusCode())->toBe(404);
        }
    }

    expect(discoveryMerchant($site, fn () => AffiliateOfferApplication::query()->where('affiliate_id', $otherAffiliateId)->where('offer_id', $offer->getKey())->exists()))->toBeFalse()
        ->and($marketplace->applyToOffer($otherAffiliateId, (string) $offer->getKey())->status)->toBe(ApplicationStatus::Pending);
});
