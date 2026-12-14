<?php

use AIArmada\AffiliateNetwork\Data\ApplicationStatus;
use AIArmada\AffiliateNetwork\Data\SiteStatus;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\ApplyToOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\CommerceSupport\Support\OwnerContext;
use App\Livewire\MerchantDashboardPage;
use App\Livewire\MerchantOfferPage;
use App\Livewire\MerchantSitePage;
use App\Models\User;
use App\Services\CreatorIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function merchantUser(string $name = 'Merchant'): User
{
    return User::factory()->create(['name' => $name]);
}

test('merchant registers a site and sees it pending', function (): void {
    $user = merchantUser();

    Livewire::actingAs($user)
        ->test(MerchantDashboardPage::class)
        ->set('name', 'Merchant Store')
        ->set('domain', 'merchant-portal.example')
        ->set('description', 'A fine store.')
        ->call('registerSite')
        ->assertSee('stays invisible until the network team approves it');

    $site = AffiliateSite::query()->where('domain', 'merchant-portal.example')->firstOrFail();

    expect($site->status)->toBe(SiteStatus::Pending)
        ->and($site->owner_type)->toBe($user->getMorphClass())
        ->and((string) $site->owner_id)->toBe((string) $user->getKey());
});

test('merchant cannot touch another merchant site', function (): void {
    $owner = merchantUser('Owner');
    $intruder = merchantUser('Intruder');

    $site = OwnerContext::withOwner($owner, fn (): AffiliateSite => AffiliateSite::factory()->pending()->create([
        'domain' => 'owned.example',
        'owner_type' => $owner->getMorphClass(),
        'owner_id' => $owner->getKey(),
    ]));

    Livewire::actingAs($intruder)
        ->test(MerchantSitePage::class, ['site' => (string) $site->getKey()])
        ->assertForbidden();
});

test('verified merchant submits an offer draft and toggles auto-approve', function (): void {
    $user = merchantUser();

    $site = OwnerContext::withOwner($user, fn (): AffiliateSite => AffiliateSite::factory()->verified()->create([
        'domain' => 'drafts.example',
        'owner_type' => $user->getMorphClass(),
        'owner_id' => $user->getKey(),
    ]));

    Livewire::actingAs($user)
        ->test(MerchantSitePage::class, ['site' => (string) $site->getKey()])
        ->set('offer_name', 'Portal Deal')
        ->set('offer_rate_base_bp', '1500')
        ->call('submitOffer')
        ->assertSee('submitted as a draft');

    $offer = AffiliateOffer::query()->where('site_id', $site->getKey())->firstOrFail();

    expect($offer->isDraft())->toBeTrue();

    Livewire::actingAs($user)
        ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->set('requires_approval', false)
        ->call('saveApprovalMode')
        ->assertSee('Auto-approve enabled');

    expect($offer->fresh()->requires_approval)->toBeFalse();
});

test('pending merchant cannot submit offers', function (): void {
    $user = merchantUser();

    $site = OwnerContext::withOwner($user, fn (): AffiliateSite => AffiliateSite::factory()->pending()->create([
        'domain' => 'pending-portal.example',
        'owner_type' => $user->getMorphClass(),
        'owner_id' => $user->getKey(),
    ]));

    Livewire::actingAs($user)
        ->test(MerchantSitePage::class, ['site' => (string) $site->getKey()])
        ->set('offer_name', 'Sneaky Deal')
        ->call('submitOffer')
        ->assertSee('Only verified sites can submit offers');

    expect(AffiliateOffer::query()->where('site_id', $site->getKey())->count())->toBe(0);
});

test('merchant self-approves an application to their offer', function (): void {
    $user = merchantUser();

    $site = OwnerContext::withOwner($user, fn (): AffiliateSite => AffiliateSite::factory()->verified()->create([
        'domain' => 'approvals.example',
        'owner_type' => $user->getMorphClass(),
        'owner_id' => $user->getKey(),
    ]));
    $offer = OwnerContext::withOwner($user, fn (): AffiliateOffer => AffiliateOffer::factory()->published()->forSite($site)->create([
        'visibility' => 'public',
        'requires_approval' => true,
    ]));
    $affiliate = User::factory()->create();

    $affiliateId = app(CreatorIdentity::class)->for($affiliate);
    $application = OwnerContext::withOwner($affiliate, fn (): AffiliateOfferApplication => app(ApplyToOffer::class)
        ->execute((string) $offer->getKey(), $affiliateId, 'Please approve me.'));

    Livewire::actingAs($user)
        ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->call('approveApplication', (string) $application->getKey())
        ->assertSee('Application approved');

    expect($application->fresh()->status)->toBe(ApplicationStatus::Approved);
});

test('merchant updates postback integration without exposing the token', function (): void {
    $user = merchantUser();

    $site = OwnerContext::withOwner($user, fn (): AffiliateSite => AffiliateSite::factory()->verified()->create([
        'domain' => 'integration.example',
        'owner_type' => $user->getMorphClass(),
        'owner_id' => $user->getKey(),
    ]));

    Livewire::actingAs($user)
        ->test(MerchantSitePage::class, ['site' => (string) $site->getKey()])
        ->set('catalog_url', 'https://integration.example/api/catalog')
        ->set('catalog_token', 'super-secret-token')
        ->call('saveIntegration')
        ->assertSee('Integration settings saved')
        ->assertDontSee('super-secret-token');

    $site->refresh();

    expect($site->catalog_url)->toBe('https://integration.example/api/catalog')
        ->and(decrypt($site->catalog_token_encrypted))->toBe('super-secret-token');
});
