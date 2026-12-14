<?php

use AIArmada\AffiliateNetwork\Data\ApplicationStatus;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\CommerceSupport\Support\OwnerContext;
use App\Livewire\MarketplacePage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function marketplaceSite(): AffiliateSite
{
    $merchant = User::factory()->create();

    return OwnerContext::withOwner($merchant, fn (): AffiliateSite => AffiliateSite::factory()->verified()->create([
        'domain' => 'marketplace-'.Str::random(8).'.example',
    ]));
}

function marketplaceOffer(AffiliateSite $site, bool $requiresApproval = true): AffiliateOffer
{
    $merchant = OwnerContext::fromTypeAndIdOrFail($site->owner_type, $site->owner_id);

    return OwnerContext::withOwner($merchant, fn (): AffiliateOffer => AffiliateOffer::factory()->published()->forSite($site)->create([
        'visibility' => 'public',
        'requires_approval' => $requiresApproval,
    ]));
}

test('offer card swaps apply for pending review after applying', function (): void {
    config(['affiliate-network.applications.auto_approve' => false]);

    $user = User::factory()->create();
    $site = marketplaceSite();
    $offer = marketplaceOffer($site);

    Livewire::actingAs($user)
        ->test(MarketplacePage::class)
        ->assertSee('Apply')
        ->call('applyToOffer', (string) $offer->getKey())
        ->assertSee('Pending review');

    $merchant = OwnerContext::fromTypeAndIdOrFail($site->owner_type, $site->owner_id);
    $application = OwnerContext::withOwner($merchant, fn (): AffiliateOfferApplication => AffiliateOfferApplication::query()->where('offer_id', $offer->getKey())->firstOrFail());

    expect($application->status)->toBe(ApplicationStatus::Pending);
});

test('offer card swaps apply for approved pill on instant approval offers', function (): void {
    $user = User::factory()->create();
    $offer = marketplaceOffer(marketplaceSite(), requiresApproval: false);

    Livewire::actingAs($user)
        ->test(MarketplacePage::class)
        ->call('applyToOffer', (string) $offer->getKey())
        ->assertSee('✓ Approved');
});

test('approved offer card offers a deep link that can be created', function (): void {
    $user = User::factory()->create();
    $offer = marketplaceOffer(marketplaceSite(), requiresApproval: false);

    Livewire::actingAs($user)
        ->test(MarketplacePage::class)
        ->call('applyToOffer', (string) $offer->getKey())
        ->assertSee('Copy link')
        ->assertSee('/go/')
        ->call('createOfferLink', (string) $offer->getKey())
        ->assertSee('Your new tracked link')
        ->assertSee('/go/');
});

test('deep link creation without approval shows an error', function (): void {
    $user = User::factory()->create();
    $offer = marketplaceOffer(marketplaceSite());

    Livewire::actingAs($user)
        ->test(MarketplacePage::class)
        ->call('createOfferLink', (string) $offer->getKey())
        ->assertSee('Apply and get approved before creating a link.');
});
