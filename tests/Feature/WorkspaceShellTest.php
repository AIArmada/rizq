<?php

use AIArmada\AffiliateNetwork\Data\ExternalCommissionOutcome;
use AIArmada\CommerceSupport\Support\OwnerContext;
use App\Services\CreatorIdentity;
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
    [$site, $offer] = OwnerContext::withOwner(User::factory()->create(), function (): array {
        $site = AffiliateSite::factory()->verified()->create([
            'domain' => 'links-'.Str::random(8).'.example',
        ]);
        $offer = AffiliateOffer::factory()->published()->forSite($site)->create([
            'visibility' => 'public',
            'requires_approval' => false,
        ]);

        return [$site, $offer];
    });
    $this->actingAs($user);
    $affiliateId = app(CreatorIdentity::class)->for($user);
    app(CreateOfferLink::class)->execute((string) $offer->getKey(), $affiliateId);

    $displayUrl = app(AffiliateDashboardService::class)
        ->links($affiliateId)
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

test('dashboard separates commercial obligations from creator ledger earnings', function (): void {
    $user = User::factory()->create();
    [$site, $offer] = OwnerContext::withOwner(User::factory()->create(), function (): array {
        $site = AffiliateSite::factory()->verified()->create([
            'domain' => 'earn-'.Str::random(8).'.example',
        ]);
        $offer = AffiliateOffer::factory()->published()->forSite($site)->create([
            'rate_base_bp' => 1000,
            'network_fee_bp' => 0,
            'requires_approval' => false,
        ]);

        return [$site, $offer];
    });
    $this->actingAs($user);
    $affiliateId = app(CreatorIdentity::class)->for($user);
    $link = app(CreateOfferLink::class)->execute((string) $offer->getKey(), $affiliateId);

    app(PostConversionLeg::class)->execute(
        offerId: (string) $offer->getKey(),
        affiliateId: $affiliateId,
        revenueMinor: 10000,
        currency: 'MYR',
        externalReference: 'RIZQ-EARN-1',
        linkId: (string) $link->getKey(),
        siteId: (string) $site->getKey(),
        externalCommission: new ExternalCommissionOutcome((string) $site->getKey(), 'RIZQ-EARN-1', 'purchase', 1000, 'MYR', 'test-earn-1'),
    );

    $summary = app(AffiliateDashboardService::class)->summary($affiliateId);

    expect($summary['commercial_unfulfilled'])->toBe('RM 10.00')
        ->and($summary['earnings_by_currency'])->toBe([])
        ->and($summary['verified_host_paid'])->toBe('RM 0.00');
});
