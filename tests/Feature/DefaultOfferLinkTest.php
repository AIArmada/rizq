<?php

use AIArmada\AffiliateNetwork\Data\ApplicationStatus;
use AIArmada\AffiliateNetwork\Events\ApplicationApproved;
use AIArmada\AffiliateNetwork\Features\Attribution\Actions\CreateOfferLink;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\CommerceSupport\Support\OwnerContext;
use App\Services\CreatorIdentity;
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
    $merchant = User::factory()->create();

    return OwnerContext::withOwner($merchant, fn (): AffiliateSite => AffiliateSite::factory()->verified()->create([
        'domain' => 'defaultlink-'.Str::random(8).'.example',
        ...$attributes,
    ]));
}

function defaultLinkOffer(AffiliateSite $site, array $attributes = []): AffiliateOffer
{
    $merchant = OwnerContext::fromTypeAndIdOrFail($site->owner_type, $site->owner_id);

    return OwnerContext::withOwner($merchant, fn (): AffiliateOffer => AffiliateOffer::factory()->published()->forSite($site)->create([
        'visibility' => 'public',
        ...$attributes,
    ]));
}

function approvedEventFor(AffiliateOfferApplication $application, AffiliateOffer $offer): ApplicationApproved
{
    return new ApplicationApproved(
        applicationId: (string) $application->getKey(),
        offerId: (string) $offer->getKey(),
        offerName: (string) $offer->name,
        siteId: (string) $offer->site_id,
        affiliateId: (string) $application->affiliate_id,
        status: $application->status->value,
        occurredAt: now()->toISOString(),
        ownerType: $application->owner_type,
        ownerId: $application->owner_id,
    );
}

test('approval mints a default short link', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    $affiliateId = app(CreatorIdentity::class)->for($user);
    $offer = defaultLinkOffer(defaultLinkSite(), ['requires_approval' => false]);
    $application = OwnerContext::withOwner($user, fn () => app(AffiliateMarketplaceService::class)->applyToOffer($affiliateId, (string) $offer->getKey()));

    (new MintDefaultOfferLink)->handle(approvedEventFor($application, $offer));

    $link = OwnerContext::withOwner($user, fn () => AffiliateOfferLink::query()->where('affiliate_id', $affiliateId)->where('offer_id', $offer->getKey())->with('link')->firstOrFail());

    expect($link->metadata['created_from'] ?? null)->toBe('auto_default')
        ->and($link->link->slug_prefix)->toBeNull();
});

test('default link minting is idempotent', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    $affiliateId = app(CreatorIdentity::class)->for($user);
    $offer = defaultLinkOffer(defaultLinkSite(), ['requires_approval' => false]);
    $application = OwnerContext::withOwner($user, fn () => app(AffiliateMarketplaceService::class)->applyToOffer($affiliateId, (string) $offer->getKey()));
    $event = approvedEventFor($application, $offer);

    $listener = new MintDefaultOfferLink;
    $listener->handle($event);
    $listener->handle($event);

    expect(OwnerContext::withOwner($user, fn () => AffiliateOfferLink::query()->where('affiliate_id', $affiliateId)->where('offer_id', $offer->getKey())->count()))->toBe(1);
});

test('default links are not minted for pending applications', function (): void {
    config(['affiliate-network.applications.auto_approve' => false]);

    $user = User::factory()->create();
    $this->actingAs($user);
    $affiliateId = app(CreatorIdentity::class)->for($user);
    $offer = defaultLinkOffer(defaultLinkSite());
    $application = OwnerContext::withOwner($user, fn () => app(AffiliateMarketplaceService::class)->applyToOffer($affiliateId, (string) $offer->getKey()));

    expect($application->status)->toBe(ApplicationStatus::Pending);

    (new MintDefaultOfferLink)->handle(approvedEventFor($application, $offer));

    expect(OwnerContext::withOwner($user, fn () => AffiliateOfferLink::query()->where('affiliate_id', $affiliateId)->count()))->toBe(0);
});

test('listener is registered for approvals', function (): void {
    expect(Event::hasListeners(ApplicationApproved::class))->toBeTrue();
});

test('instant approval dispatches the approved event', function (): void {
    Event::fake([ApplicationApproved::class]);

    $user = User::factory()->create();
    $this->actingAs($user);
    $affiliateId = app(CreatorIdentity::class)->for($user);
    $offer = defaultLinkOffer(defaultLinkSite(), ['requires_approval' => false]);

    OwnerContext::withOwner($user, fn () => app(AffiliateMarketplaceService::class)->applyToOffer($affiliateId, (string) $offer->getKey()));

    Event::assertDispatched(ApplicationApproved::class);
});

test('marketplace cards copy the default link instead of minting', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    $affiliateId = app(CreatorIdentity::class)->for($user);
    $offer = defaultLinkOffer(defaultLinkSite(), ['requires_approval' => false]);
    $marketplace = app(AffiliateMarketplaceService::class);
    $application = OwnerContext::withOwner($user, fn () => $marketplace->applyToOffer($affiliateId, (string) $offer->getKey()));
    (new MintDefaultOfferLink)->handle(approvedEventFor($application, $offer));
    $url = OwnerContext::withOwner($user, fn () => $marketplace->offerTrackingUrl(AffiliateOfferLink::query()->where('offer_id', $offer->getKey())->where('affiliate_id', $affiliateId)->firstOrFail()));

    Livewire::actingAs($user)
        ->test(MarketplacePage::class)
        ->assertSee('Copy link')
        ->assertSee($url, false)
        ->assertDontSee('Get link');
});

test('default links exclude disabled and expired tracked links', function (): void {
    $creator = User::factory()->create();
    $offer = defaultLinkOffer(defaultLinkSite(), ['requires_approval' => false]);
    $marketplace = app(AffiliateMarketplaceService::class);
    $this->actingAs($creator);
    $affiliateId = app(CreatorIdentity::class)->for($creator);
    $offerId = (string) $offer->getKey();
    OwnerContext::withOwner($creator, function () use ($marketplace, $affiliateId, $offerId): void {
        $marketplace->applyToOffer($affiliateId, $offerId);
        $first = $marketplace->ensureDefaultLink($affiliateId, $offerId);
        $first->update(['is_active' => false]);

        $expired = app(CreateOfferLink::class)->execute($offerId, $affiliateId);
        $expired->link->update(['expires_at' => now()->subDay()]);
        $disabled = app(CreateOfferLink::class)->execute($offerId, $affiliateId);
        $disabled->link->update(['deactivated_at' => now()]);
        $exhausted = app(CreateOfferLink::class)->execute($offerId, $affiliateId);
        $exhausted->link->update(['max_clicks' => 1, 'total_clicks' => 1, 'human_clicks' => 0, 'counted_clicks' => 1]);

        expect($marketplace->defaultLinkUrls($affiliateId, [$offerId]))->toBe([]);

        $replacement = $marketplace->ensureDefaultLink($affiliateId, $offerId);

        expect($replacement->getKey())->not->toBe($first->getKey())
            ->and($marketplace->defaultLinkUrls($affiliateId, [$offerId]))
            ->toBe([$offerId => $marketplace->offerTrackingUrl($replacement)])
            ->and($marketplace->ensureDefaultLink($affiliateId, $offerId)->getKey())->toBe($replacement->getKey());
    });
});
