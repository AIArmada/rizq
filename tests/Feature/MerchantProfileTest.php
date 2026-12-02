<?php

use AIArmada\AffiliateNetwork\Data\ApplicationStatus;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\CommerceSupport\Support\OwnerContext;
use AIArmada\Contacting\Features\ContactMethods\Actions\CreateContactMethodAction;
use AIArmada\Contacting\Features\SocialProfiles\Actions\CreateSocialProfileAction;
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
    return AffiliateSite::factory()->verified()->create([
        'domain' => 'profile-'.Str::random(8).'.example',
        ...$attributes,
    ]);
}

function profileOffer(AffiliateSite $site, bool $requiresApproval = true): AffiliateOffer
{
    return AffiliateOffer::factory()->published()->forSite($site)->create([
        'visibility' => 'public',
        'requires_approval' => $requiresApproval,
    ]);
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
    $pending = AffiliateSite::factory()->pending()->create([
        'domain' => 'pending-'.Str::random(8).'.example',
    ]);
    $suspended = AffiliateSite::factory()->suspended()->create([
        'domain' => 'suspended-'.Str::random(8).'.example',
    ]);

    $this->actingAs($user)->get(route('merchants.show', $pending))->assertNotFound();
    $this->actingAs($user)->get(route('merchants.show', $suspended))->assertNotFound();
});

test('profile shows public contact methods and social profiles only', function (): void {
    $user = User::factory()->create();
    $merchant = User::factory()->create();
    $site = profileSite(['owner_type' => $merchant->getMorphClass(), 'owner_id' => $merchant->getKey()]);

    OwnerContext::withOwner($merchant, function () use ($site): void {
        app(CreateContactMethodAction::class)->execute($site, ['type' => 'email', 'purpose' => 'support', 'value' => 'support@example.com', 'is_public' => true]);
        app(CreateContactMethodAction::class)->execute($site, ['type' => 'phone', 'purpose' => 'admin', 'value' => '+60123456789', 'is_public' => false]);
        app(CreateSocialProfileAction::class)->execute($site, ['platform' => 'instagram', 'handle' => 'cellmaxx', 'url' => 'https://instagram.com/cellmaxx', 'is_public' => true]);
    });

    $this->actingAs($user)->get(route('merchants.show', $site))
        ->assertOk()
        ->assertSee('support@example.com')
        ->assertSee('mailto:support@example.com', false)
        ->assertDontSee('+60123456789')
        ->assertSee('Instagram')
        ->assertSee('cellmaxx');
});

test('offer card on profile swaps apply for pending review after applying', function (): void {
    config(['affiliate-network.applications.auto_approve' => false]);

    $user = User::factory()->create();
    $offer = profileOffer(profileSite());

    Livewire::actingAs($user)
        ->test(MerchantProfilePage::class, ['site' => (string) $offer->site_id])
        ->assertSee('Apply')
        ->call('applyToOffer', (string) $offer->getKey())
        ->assertSee('Pending review');

    expect(AffiliateOfferApplication::query()->where('offer_id', $offer->getKey())->firstOrFail()->status)
        ->toBe(ApplicationStatus::Pending);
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
    $pending = AffiliateSite::factory()->pending()->create([
        'domain' => 'preview-pending-'.Str::random(8).'.example',
        'owner_type' => $merchant->getMorphClass(),
        'owner_id' => $merchant->getKey(),
    ]);

    $this->actingAs($merchant)->get(route('merchant.sites.show', $site))
        ->assertOk()
        ->assertSee('View public profile')
        ->assertSee(route('merchants.show', $site), false);

    $this->actingAs($merchant)->get(route('merchant.sites.show', $pending))
        ->assertOk()
        ->assertDontSee('View public profile');
});
