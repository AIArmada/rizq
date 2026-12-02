<?php

use AIArmada\AffiliateNetwork\Data\ApplicationStatus;
use AIArmada\AffiliateNetwork\Events\ApplicationApproved;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use App\Listeners\MintDefaultOfferLink;
use App\Livewire\MarketplacePage;
use App\Models\User;
use App\Services\AffiliateMarketplaceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function defaultLinkSite(array $attributes = []): AffiliateSite
{
    return AffiliateSite::factory()->verified()->create([
        'domain' => 'defaultlink-'.Str::random(8).'.example',
        ...$attributes,
    ]);
}

function defaultLinkOffer(AffiliateSite $site, array $attributes = []): AffiliateOffer
{
    return AffiliateOffer::factory()->published()->forSite($site)->create([
        'visibility' => 'public',
        ...$attributes,
    ]);
}

test('approval mints a default short link', function (): void {
    $user = User::factory()->create();
    $offer = defaultLinkOffer(defaultLinkSite(), ['requires_approval' => false]);
    $application = app(AffiliateMarketplaceService::class)->applyToOffer((string) $user->getKey(), (string) $offer->getKey());

    (new MintDefaultOfferLink)->handle(new ApplicationApproved((string) $application->getKey(), (string) $offer->getKey(), $offer->name, (string) $offer->site_id, (string) $application->affiliate_id, $application->refresh()->status->value));

    $link = AffiliateOfferLink::query()->where('affiliate_id', $user->getKey())->where('offer_id', $offer->getKey())->firstOrFail();

    expect($link->metadata['created_from'] ?? null)->toBe('auto_default')
        ->and($link->link->slug_prefix)->toBeNull();
});

test('default link minting is idempotent', function (): void {
    $user = User::factory()->create();
    $offer = defaultLinkOffer(defaultLinkSite(), ['requires_approval' => false]);
    $application = app(AffiliateMarketplaceService::class)->applyToOffer((string) $user->getKey(), (string) $offer->getKey());

    $listener = new MintDefaultOfferLink;
    $listener->handle(new ApplicationApproved((string) $application->getKey(), (string) $offer->getKey(), $offer->name, (string) $offer->site_id, (string) $application->affiliate_id, $application->refresh()->status->value));
    $listener->handle(new ApplicationApproved((string) $application->getKey(), (string) $offer->getKey(), $offer->name, (string) $offer->site_id, (string) $application->affiliate_id, $application->refresh()->status->value));

    expect(AffiliateOfferLink::query()->where('affiliate_id', $user->getKey())->where('offer_id', $offer->getKey())->count())->toBe(1);
});

test('default links are not minted for pending applications', function (): void {
    config(['affiliate-network.applications.auto_approve' => false]);

    $user = User::factory()->create();
    $offer = defaultLinkOffer(defaultLinkSite());
    $application = app(AffiliateMarketplaceService::class)->applyToOffer((string) $user->getKey(), (string) $offer->getKey());

    expect($application->status)->toBe(ApplicationStatus::Pending);

    (new MintDefaultOfferLink)->handle(new ApplicationApproved((string) $application->getKey(), (string) $offer->getKey(), $offer->name, (string) $offer->site_id, (string) $application->affiliate_id, $application->refresh()->status->value));

    expect(AffiliateOfferLink::query()->where('affiliate_id', $user->getKey())->count())->toBe(0);
});

test('listener is registered for approvals', function (): void {
    expect(Event::hasListeners(ApplicationApproved::class))->toBeTrue();
});

test('instant approval dispatches the approved event', function (): void {
    Event::fake([ApplicationApproved::class]);

    $user = User::factory()->create();
    $offer = defaultLinkOffer(defaultLinkSite(), ['requires_approval' => false]);

    app(AffiliateMarketplaceService::class)->applyToOffer((string) $user->getKey(), (string) $offer->getKey());

    Event::assertDispatched(ApplicationApproved::class);
});

test('marketplace cards copy the default link instead of minting', function (): void {
    $user = User::factory()->create();
    $offer = defaultLinkOffer(defaultLinkSite(), ['requires_approval' => false]);
    $marketplace = app(AffiliateMarketplaceService::class);
    $application = $marketplace->applyToOffer((string) $user->getKey(), (string) $offer->getKey());
    (new MintDefaultOfferLink)->handle(new ApplicationApproved((string) $application->getKey(), (string) $offer->getKey(), $offer->name, (string) $offer->site_id, (string) $application->affiliate_id, $application->refresh()->status->value));
    $url = $marketplace->offerTrackingUrl(AffiliateOfferLink::query()->where('offer_id', $offer->getKey())->firstOrFail());

    Livewire::actingAs($user)
        ->test(MarketplacePage::class)
        ->assertSee('Copy link')
        ->assertSee($url, false)
        ->assertDontSee('Get link');
});
