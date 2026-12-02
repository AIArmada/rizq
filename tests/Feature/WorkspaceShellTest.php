<?php

use AIArmada\AffiliateNetwork\Features\Attribution\Actions\CreateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Ledger\Actions\PostConversionLeg;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use App\Livewire\MarketplacePage;
use App\Models\User;
use App\Services\AffiliateDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

// Operators authenticate with the is_admin flag; the affiliate packages gate
// their Filament menus and policies on Spatie abilities. The app bridges the
// two so admins keep full console access.
test('admins can open the network console pages', function (): void {
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->get('/admin/affiliate-sites')->assertOk();
    $this->actingAs($admin)->get('/admin/affiliate-offers')->assertOk();
    $this->actingAs($admin)->get('/admin/affiliate-offer-applications')->assertOk();
    $this->actingAs($admin)->get('/admin/affiliate-network/merchant-dashboard')->assertOk();
    $this->actingAs($admin)->get('/admin/merchant-statements')->assertOk();
});

test('non-admins cannot open console pages', function (): void {
    $user = User::factory()->create(['is_admin' => false]);

    $this->actingAs($user)->get('/admin/affiliate-sites')->assertForbidden();
    $this->actingAs($user)->get('/admin/merchant-statements')->assertForbidden();
});

test('sign out works from the workspace shell', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/affiliate')->assertSee(route('logout'), false);

    $this->actingAs($user)->post(route('logout'))->assertRedirect(route('home'));

    expect(auth()->check())->toBeFalse();

    $this->get('/affiliate')->assertRedirect(route('login'));
});

test('dashboard offer links are clean and redirect', function (): void {
    $user = User::factory()->create();
    $site = AffiliateSite::factory()->verified()->create([
        'domain' => 'links-'.Str::random(8).'.example',
    ]);
    $offer = AffiliateOffer::factory()->published()->forSite($site)->create([
        'visibility' => 'public',
        'requires_approval' => false,
    ]);
    app(CreateOfferLink::class)->execute((string) $offer->getKey(), (string) $user->getKey());

    $displayUrl = app(AffiliateDashboardService::class)
        ->links((string) $user->getKey())
        ->first()
        ?->display_url;

    expect($displayUrl)->toBeString()->and($displayUrl)->toContain('/go/')
        ->and($displayUrl)->not->toContain('signature=')
        ->and($displayUrl)->not->toContain('expires=');

    $this->get($displayUrl)->assertRedirect();
});

test('workspace shell links to real destinations', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/affiliate')
        ->assertOk()
        ->assertSee('Merchant portal', false)
        ->assertSee('#create-link', false)
        ->assertSee('#analytics', false)
        ->assertDontSee('section=');
});

test('marketplace lists offers with search', function (): void {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test(MarketplacePage::class)
        ->assertSee('Curated marketplace')
        ->assertDontSee('More filters');
});

test('dashboard summary derives earnings from posted legs', function (): void {
    $user = User::factory()->create();
    $site = AffiliateSite::factory()->verified()->create([
        'domain' => 'earn-'.Str::random(8).'.example',
    ]);
    $offer = AffiliateOffer::factory()->published()->forSite($site)->create([
        'rate_base_bp' => 1000,
        'network_fee_bp' => 0,
        'requires_approval' => false,
    ]);
    $link = app(CreateOfferLink::class)->execute((string) $offer->getKey(), (string) $user->getKey());

    app(PostConversionLeg::class)->execute(
        offerId: (string) $offer->getKey(),
        affiliateId: (string) $user->getKey(),
        revenueMinor: 10000,
        currency: 'MYR',
        externalReference: 'RIZQ-EARN-1',
        linkId: (string) $link->getKey(),
        siteId: (string) $site->getKey(),
    );

    $summary = app(AffiliateDashboardService::class)->summary((string) $user->getKey());

    // 10% of RM100.00, no fee.
    expect($summary['earnings'])->toBe('RM 10.00')
        ->and($summary['earnings_by_currency'])->toBe(['MYR' => 1000]);
});
