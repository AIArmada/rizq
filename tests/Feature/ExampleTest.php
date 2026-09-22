<?php

namespace Tests\Feature;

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
        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('Turn what you')
            ->assertSee('Create your free account');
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
            ->assertSee('Search programs, brands, or categories');
    }
}
