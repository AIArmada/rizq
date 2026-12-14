<?php

use AIArmada\AffiliateNetwork\Data\ApplicationStatus;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\CommerceSupport\Support\OwnerContext;
use App\Livewire\MarketplacePage;
use App\Livewire\MerchantProfilePage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function profileSite(array $attributes = []): AffiliateSite
{
    $owner = isset($attributes['owner_id']) ? User::query()->findOrFail($attributes['owner_id']) : User::factory()->create();

    return OwnerContext::withOwner($owner, fn (): AffiliateSite => AffiliateSite::factory()->verified()->create([
        'domain' => 'profile-'.Str::random(8).'.example',
        ...$attributes,
    ]));
}

function profileOffer(AffiliateSite $site, bool $requiresApproval = true): AffiliateOffer
{
    $owner = OwnerContext::fromTypeAndIdOrFail($site->owner_type, $site->owner_id);

    return OwnerContext::withOwner($owner, fn (): AffiliateOffer => AffiliateOffer::factory()->published()->forSite($site)->create([
        'visibility' => 'public',
        'requires_approval' => $requiresApproval,
    ]));
}

test('guests are redirected to login', function (): void {
    $site = profileSite();

    $this->get(route('merchants.show', $site))->assertRedirect(route('login'));
});

test('verified merchant profile shows brand details and only its own offers', function (): void {
    $user = User::factory()->create();
    $site = profileSite(['name' => 'CellMaxx Store', 'description' => 'Health products we trust.']);
    $ownOffer = profileOffer($site);
    $otherOffer = profileOffer(profileSite());

    $this->actingAs($user)->get(route('merchants.show', $site))
        ->assertOk()
        ->assertSee('CellMaxx Store')
        ->assertSee('Health products we trust.')
        ->assertSee('Verified by Rizq')
        ->assertSee($site->domain)
        ->assertSee($ownOffer->name)
        ->assertDontSee($otherOffer->name);
});

test('pending and suspended sites return 404', function (): void {
    $user = User::factory()->create();
    $merchant = User::factory()->create();
    $pending = OwnerContext::withOwner($merchant, fn (): AffiliateSite => AffiliateSite::factory()->pending()->create([
        'domain' => 'pending-'.Str::random(8).'.example',
    ]));
    $suspended = OwnerContext::withOwner($merchant, fn (): AffiliateSite => AffiliateSite::factory()->suspended()->create([
        'domain' => 'suspended-'.Str::random(8).'.example',
    ]));

    $this->actingAs($user)->get(route('merchants.show', $pending))->assertNotFound();
    $this->actingAs($user)->get(route('merchants.show', $suspended))->assertNotFound();
});

test('profile shows only its own offers and verified merchant chrome', function (): void {
    $user = User::factory()->create();
    $site = profileSite(['name' => 'CellMaxx Store']);
    profileOffer($site);

    $this->actingAs($user)->get(route('merchants.show', $site))
        ->assertOk()
        ->assertSee('CellMaxx Store')
        ->assertSee('Verified by Rizq');
});

test('offer card on profile swaps apply for pending review after applying', function (): void {
    config(['affiliate-network.applications.auto_approve' => false]);

    $user = User::factory()->create();
    $site = profileSite();
    $offer = profileOffer($site);

    Livewire::actingAs($user)
        ->test(MerchantProfilePage::class, ['site' => (string) $offer->site_id])
        ->assertSee('Apply')
        ->call('applyToOffer', (string) $offer->getKey())
        ->assertSee('Pending review');

    $owner = OwnerContext::fromTypeAndIdOrFail($site->owner_type, $site->owner_id);
    $application = OwnerContext::withOwner($owner, fn (): AffiliateOfferApplication => AffiliateOfferApplication::query()->where('offer_id', $offer->getKey())->firstOrFail());

    expect($application->status)->toBe(ApplicationStatus::Pending);
});

test('approved offer on profile offers a deep link that can be created', function (): void {
    $user = User::factory()->create();
    $offer = profileOffer(profileSite(), requiresApproval: false);

    Livewire::actingAs($user)
        ->test(MerchantProfilePage::class, ['site' => (string) $offer->site_id])
        ->call('applyToOffer', (string) $offer->getKey())
        ->assertSee('Copy link')
        ->assertSee('/go/')
        ->call('createOfferLink', (string) $offer->getKey())
        ->assertSee('Your new tracked link')
        ->assertSee('/go/');
});

test('marketplace cards link to the merchant profile', function (): void {
    $user = User::factory()->create();
    $offer = profileOffer(profileSite());

    Livewire::actingAs($user)
        ->test(MarketplacePage::class)
        ->assertSee(route('merchants.show', $offer->site_id), false);
});

test('merchant site page previews the public profile once verified', function (): void {
    $merchant = User::factory()->create();
    $site = profileSite(['owner_type' => $merchant->getMorphClass(), 'owner_id' => $merchant->getKey()]);
    $pending = OwnerContext::withOwner($merchant, fn (): AffiliateSite => AffiliateSite::factory()->pending()->create([
        'domain' => 'preview-pending-'.Str::random(8).'.example',
        'owner_type' => $merchant->getMorphClass(),
        'owner_id' => $merchant->getKey(),
    ]));

    $this->actingAs($merchant)->get(route('merchant.sites.show', $site))
        ->assertOk()
        ->assertSee('View public profile')
        ->assertSee(route('merchants.show', $site), false);

    $this->actingAs($merchant)->get(route('merchant.sites.show', $pending))
        ->assertOk()
        ->assertDontSee('View public profile');
});
