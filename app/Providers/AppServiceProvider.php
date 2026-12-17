<?php

namespace App\Providers;

use AIArmada\AffiliateNetwork\Contracts\CommercialAgreementAuthorizer as CommercialAgreementAuthorizerContract;
use AIArmada\AffiliateNetwork\Events\ApplicationApproved;
use AIArmada\CommerceSupport\Contracts\OwnerResolverInterface;
use AIArmada\CommerceSupport\Support\PublicHttpUrlGuard;
use App\Listeners\MintDefaultOfferLink;
use App\Models\User;
use App\Services\CommercialAgreementAuthorizer;
use App\Support\AuthenticatedOwnerResolver;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(OwnerResolverInterface::class, AuthenticatedOwnerResolver::class);
        // TEST-ONLY: allow catalog sync from local `.test` merchant domains
        // via the package's sanctioned testing seam. Double-gated on local
        // env + explicit opt-in flag.
        if ($this->app->environment('local') && (bool) config('demo.allow_test_domains')) {
            PublicHttpUrlGuard::allowHostsForTesting(['cellmaxx.test']);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->app->bind(CommercialAgreementAuthorizerContract::class, CommercialAgreementAuthorizer::class);

        FilamentTimezone::set(config('app.display_timezone'));

        // Rizq's source of truth for operators is the is_admin flag. Admins
        // keep full console access; everyone else falls through to defaults.
        Gate::before(fn (object $user): ?bool => $user instanceof User && $user->is_admin ? true : null);

        Event::listen(ApplicationApproved::class, MintDefaultOfferLink::class);
    }
}
