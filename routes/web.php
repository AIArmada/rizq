<?php

declare(strict_types=1);

use AIArmada\Affiliates\Http\Controllers\PublicAffiliateReferralController;
use App\Livewire\AffiliateDashboardPage;
use App\Livewire\Auth\LoginPage;
use App\Livewire\Auth\RegisterPage;
use App\Livewire\LandingPage;
use App\Livewire\MarketplacePage;
use Illuminate\Support\Facades\Route;

Route::get('/', LandingPage::class)->name('home');

Route::get('/r/{affiliateCode}', PublicAffiliateReferralController::class)
    ->middleware('web')
    ->name('affiliate.referral.entry');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', LoginPage::class)->name('login');
    Route::get('/register', RegisterPage::class)->name('register');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard', fn () => redirect()->route('affiliate.dashboard'))->name('dashboard');
    Route::get('/affiliate', AffiliateDashboardPage::class)->name('affiliate.dashboard');
    Route::get('/marketplace', MarketplacePage::class)->name('marketplace');
});
