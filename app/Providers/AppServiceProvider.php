<?php

namespace App\Providers;

use AIArmada\CommerceSupport\Support\PublicHttpUrlGuard;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // TEST-ONLY: allow catalog sync from local `.test` merchant domains
        // via the package's sanctioned testing seam. Double-gated on local
        // env + explicit opt-in flag.
        if ($this->app->environment('local') && (bool) env('RIZQ_ALLOW_TEST_DOMAINS', false)) {
            PublicHttpUrlGuard::allowHostsForTesting(['.test']);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Rizq's source of truth for operators is the is_admin flag. Admins
        // keep full console access; everyone else falls through to defaults.
        Gate::before(fn (object $user): ?bool => $user instanceof User && $user->is_admin ? true : null);
    }
}
