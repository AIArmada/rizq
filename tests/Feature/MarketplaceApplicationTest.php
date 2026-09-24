<?php

use AIArmada\AffiliateNetwork\Enums\ApplicationStatus;
use AIArmada\AffiliateNetwork\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Models\AffiliateSite;
use AIArmada\Affiliates\Enums\CommissionType;
use AIArmada\Affiliates\Enums\ProgramStatus;
use AIArmada\Affiliates\Enums\ProgramVisibility;
use AIArmada\Affiliates\Models\AffiliateProgram;
use App\Livewire\MarketplacePage;
use App\Models\User;
use App\Services\AffiliateAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function marketplaceSite(): AffiliateSite
{
    return AffiliateSite::factory()->verified()->create([
        'domain' => 'marketplace-'.Str::random(8).'.example',
    ]);
}

function marketplaceOffer(AffiliateSite $site, bool $requiresApproval = true): AffiliateOffer
{
    return AffiliateOffer::factory()->published()->forSite($site)->create([
        'visibility' => 'public',
        'requires_approval' => $requiresApproval,
    ]);
}

function marketplaceProgram(): AffiliateProgram
{
    return AffiliateProgram::query()->create([
        'name' => 'Marketplace Program '.Str::random(6),
        'slug' => 'marketplace-program-'.Str::random(6),
        'description' => 'A program for marketplace card state.',
        'status' => ProgramStatus::Active,
        'visibility' => ProgramVisibility::Public,
        'requires_approval' => false,
        'default_commission_rate_basis_points' => 1500,
        'commission_type' => CommissionType::Percentage,
        'currency' => 'MYR',
        'cookie_lifetime_days' => 30,
    ]);
}

test('offer card swaps apply for pending review after applying', function (): void {
    config(['affiliate-network.applications.auto_approve' => false]);

    $user = User::factory()->create();
    app(AffiliateAccountService::class)->ensureForUser($user);
    $offer = marketplaceOffer(marketplaceSite());

    Livewire::actingAs($user)
        ->test(MarketplacePage::class)
        ->assertSee('Apply')
        ->call('applyToOffer', (string) $offer->getKey())
        ->assertSee('Pending review');

    expect(AffiliateOfferApplication::query()->where('offer_id', $offer->getKey())->firstOrFail()->status)
        ->toBe(ApplicationStatus::Pending);
});

test('offer card swaps apply for approved pill on instant approval offers', function (): void {
    $user = User::factory()->create();
    app(AffiliateAccountService::class)->ensureForUser($user);
    $offer = marketplaceOffer(marketplaceSite(), requiresApproval: false);

    Livewire::actingAs($user)
        ->test(MarketplacePage::class)
        ->call('applyToOffer', (string) $offer->getKey())
        ->assertSee('✓ Approved');
});

test('approved offer card offers a deep link that can be created', function (): void {
    $user = User::factory()->create();
    app(AffiliateAccountService::class)->ensureForUser($user);
    $offer = marketplaceOffer(marketplaceSite(), requiresApproval: false);

    Livewire::actingAs($user)
        ->test(MarketplacePage::class)
        ->call('applyToOffer', (string) $offer->getKey())
        ->assertSee('Get link')
        ->call('createOfferLink', (string) $offer->getKey())
        ->assertSee('Your new tracked link')
        ->assertSee('/go/');
});

test('deep link creation without approval shows an error', function (): void {
    $user = User::factory()->create();
    app(AffiliateAccountService::class)->ensureForUser($user);
    $offer = marketplaceOffer(marketplaceSite());

    Livewire::actingAs($user)
        ->test(MarketplacePage::class)
        ->call('createOfferLink', (string) $offer->getKey())
        ->assertSee('Apply and get approved before creating a link.');
});

test('program card swaps join for joined pill after joining', function (): void {
    $user = User::factory()->create();
    app(AffiliateAccountService::class)->ensureForUser($user);
    $program = marketplaceProgram();

    Livewire::actingAs($user)
        ->test(MarketplacePage::class)
        ->assertSee('Join program')
        ->call('joinProgram', (string) $program->getKey())
        ->assertSee('✓ Joined');
});
