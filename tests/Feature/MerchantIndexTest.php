<?php

use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use App\Livewire\MerchantIndexPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function merchantDirectorySite(array $attributes = []): AffiliateSite
{
    return AffiliateSite::factory()->verified()->create([
        'domain' => 'directory-'.Str::random(8).'.example',
        ...$attributes,
    ]);
}

function merchantDirectoryOffer(AffiliateSite $site): AffiliateOffer
{
    return AffiliateOffer::factory()->published()->forSite($site)->create([
        'visibility' => 'public',
    ]);
}

test('guests are redirected to login', function (): void {
    $this->get(route('merchants.index'))->assertRedirect(route('login'));
});

test('index lists verified merchants with offer counts and profile links', function (): void {
    $user = User::factory()->create();
    $site = merchantDirectorySite(['name' => 'CellMaxx Store']);
    merchantDirectoryOffer($site);
    merchantDirectoryOffer($site);
    $pending = AffiliateSite::factory()->pending()->create([
        'name' => 'Unverified Shop',
        'domain' => 'unverified-'.Str::random(8).'.example',
    ]);

    $this->actingAs($user)->get(route('merchants.index'))
        ->assertOk()
        ->assertSee('CellMaxx Store')
        ->assertSee('2 live offers')
        ->assertSee(route('merchants.show', $site), false)
        ->assertDontSee('Unverified Shop');
});

test('index search filters by name and domain', function (): void {
    $user = User::factory()->create();
    $match = merchantDirectorySite(['name' => 'CellMaxx Store']);
    $other = merchantDirectorySite(['name' => 'Other Brand']);

    Livewire::actingAs($user)
        ->test(MerchantIndexPage::class)
        ->assertSee($match->name)
        ->assertSee($other->name)
        ->set('search', 'CellMaxx')
        ->assertSee($match->name)
        ->assertDontSee($other->name)
        ->set('search', $other->domain)
        ->assertSee($other->name)
        ->assertDontSee($match->name);
});

test('workspace sidebar links to the merchants directory', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/affiliate')
        ->assertOk()
        ->assertSee('Merchants', false)
        ->assertSee(route('merchants.index'), false);
});

test('landing footer links to the merchants directory', function (): void {
    $this->get('/')->assertOk()->assertSee(route('merchants.index'), false);
});
