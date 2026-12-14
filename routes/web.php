<?php

declare(strict_types=1);

use App\Livewire\AffiliateDashboardPage;
use App\Livewire\Auth\LoginPage;
use App\Livewire\Auth\RegisterPage;
use App\Livewire\CreatorPostbacksPage;
use App\Livewire\LandingPage;
use App\Livewire\MarketplaceOfferPage;
use App\Livewire\MarketplacePage;
use App\Livewire\MerchantDashboardPage;
use App\Livewire\MerchantIndexPage;
use App\Livewire\MerchantOfferPage;
use App\Livewire\MerchantProfilePage;
use App\Livewire\MerchantSitePage;
use App\Livewire\OfferInvitationPage;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', LandingPage::class)->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', LoginPage::class)->name('login');
    Route::get('/register', RegisterPage::class)->name('register');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', function () {
        Auth::logout();

        if (request()->hasSession()) {
            request()->session()->invalidate();
            request()->session()->regenerateToken();
        }

        return redirect()->route('home');
    })->name('logout');
    Route::get('/email/verify', fn () => view('auth.verify-email'))->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
        $request->fulfill();

        return redirect()->route('affiliate.dashboard');
    })->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', function (Request $request) {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return back();
    })->middleware('throttle:6,1')->name('verification.send');
});

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/dashboard', fn () => redirect()->route('affiliate.dashboard'))->name('dashboard');
    Route::get('/affiliate', AffiliateDashboardPage::class)->name('affiliate.dashboard');
    Route::get('/affiliate/postbacks', CreatorPostbacksPage::class)->name('affiliate.postbacks');
    Route::get('/marketplace', MarketplacePage::class)->name('marketplace');
    Route::get('/marketplace/offers/{offer}', MarketplaceOfferPage::class)->name('marketplace.offers.show');
    Route::get('/invitations/{token}', OfferInvitationPage::class)->name('invitations.accept');
    Route::get('/merchants', MerchantIndexPage::class)->name('merchants.index');
    Route::get('/merchants/{site}', MerchantProfilePage::class)->name('merchants.show');
    Route::get('/merchant', MerchantDashboardPage::class)->name('merchant.dashboard');
    Route::get('/merchant/sites/{site}', MerchantSitePage::class)->name('merchant.sites.show');
    Route::get('/merchant/offers/{offer}', MerchantOfferPage::class)->name('merchant.offers.show');
});
