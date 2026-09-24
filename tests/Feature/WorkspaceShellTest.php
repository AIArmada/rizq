<?php

use AIArmada\AffiliateNetwork\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Models\AffiliateSite;
use AIArmada\AffiliateNetwork\Services\OfferLinkService;
use App\Livewire\MarketplacePage;
use App\Models\User;
use App\Services\AffiliateAccountService;
use App\Services\AffiliateDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

// Operators authenticate with the is_admin flag; the affiliate packages gate
// their Filament menus and policies on Spatie abilities. The app bridges the
// two so admins keep full console access.
test('admins can open the network and affiliates console pages', function (): void {
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->get('/admin/affiliate-sites')->assertOk();
    $this->actingAs($admin)->get('/admin/affiliate-offers')->assertOk();
    $this->actingAs($admin)->get('/admin/affiliate-offer-applications')->assertOk();
    $this->actingAs($admin)->get('/admin/affiliate-network/merchant-dashboard')->assertOk();
    $this->actingAs($admin)->get('/admin/affiliates')->assertOk();
    $this->actingAs($admin)->get('/admin/affiliate-programs')->assertOk();
});

test('non-admins cannot open console pages', function (): void {
    $user = User::factory()->create(['is_admin' => false]);

    $this->actingAs($user)->get('/admin/affiliate-sites')->assertForbidden();
});

test('sign out works from the workspace shell', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/affiliate')->assertSee(route('logout'), false);

    $this->actingAs($user)->post(route('logout'))->assertRedirect(route('home'));

    expect(auth()->check())->toBeFalse();

    $this->get('/affiliate')->assertRedirect(route('login'));
});

test('dashboard offer links are signed and redirect', function (): void {
    $user = User::factory()->create();
    $affiliate = app(AffiliateAccountService::class)->ensureForUser($user);
    $site = AffiliateSite::factory()->verified()->create([
        'domain' => 'links-'.Str::random(8).'.example',
    ]);
    $offer = AffiliateOffer::factory()->published()->forSite($site)->create([
        'visibility' => 'public',
        'requires_approval' => false,
    ]);
    app(OfferLinkService::class)->createLink($offer, (string) $affiliate->getKey());

    $displayUrl = app(AffiliateDashboardService::class)
        ->links($affiliate)
        ->firstWhere('link_kind', 'offer')
        ?->display_url;

    expect($displayUrl)->toBeString()->and($displayUrl)->toContain('signature=');

    $this->get($displayUrl)->assertRedirect();
});

test('workspace shell links to real destinations', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/affiliate')
        ->assertOk()
        ->assertSee('Merchant portal', false)
        ->assertSee('#create-link', false)
        ->assertSee('#analytics', false)
        ->assertSee('#payouts', false)
        ->assertDontSee('section=');
});

test('marketplace kind filter switches between programs and offers', function (): void {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test(MarketplacePage::class)
        ->assertSee('Programs you can')
        ->assertSee('Curated marketplace')
        ->assertDontSee('More filters')
        ->set('kind', 'programs')
        ->assertSee('Programs you can')
        ->assertDontSee('Curated marketplace')
        ->set('kind', 'offers')
        ->assertSee('Curated marketplace')
        ->assertDontSee('Programs you can');
});
