<?php

namespace Tests\Feature;

use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\CommerceSupport\Support\OwnerContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        OwnerContext::withOwner(User::factory()->create(), function (): void {
            $site = AffiliateSite::factory()->verified()->create();
            AffiliateOffer::factory()->published()->forSite($site)->create(['name' => 'Homepage Test Offer']);
        });

        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('Turn what you')
            ->assertSee('A fairer, brighter tomorrow')
            ->assertSee('Four simple steps to a more')
            ->assertSee('Homepage Test Offer')
            ->assertSee('x-data="earningsCalculator"', false)
            ->assertSee('RM 450')
            ->assertDontSee('wire:model.live="monthlyReferrals"', false)
            ->assertDontSee('wire:model.live="averageOrderValue"', false)
            ->assertSee('Create your free account')
            ->assertDontSee('Shopee')
            ->assertDontSee('2,400+');
    }

    public function test_authenticated_dashboard_uses_the_responsive_workspace_shell(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/affiliate');

        $response->assertOk()
            ->assertSee('Your earning')
            ->assertSee('mobile-menu-button')
            ->assertSee('Link studio');
    }

    public function test_authenticated_marketplace_uses_the_responsive_workspace_shell(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/marketplace');

        $response->assertOk()
            ->assertSee('Find your')
            ->assertSee('mobile-menu-button')
            ->assertSee('Search offers, brands, or categories');
    }
}
