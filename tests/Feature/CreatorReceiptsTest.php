<?php

use AIArmada\AffiliateNetwork\Data\ExternalCommissionOutcome;
use AIArmada\AffiliateNetwork\Data\PayoutOperator;
use AIArmada\AffiliateNetwork\Features\Attribution\Actions\CreateOfferLink;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Ledger\Actions\PostConversionLeg;
use AIArmada\AffiliateNetwork\Features\Ledger\Actions\ReverseConversionLeg;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\NetworkConversionLeg;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use App\Livewire\AffiliateDashboardPage;
use App\Models\User;
use App\Services\AffiliateDashboardService;
use App\Services\AffiliateMarketplaceService;
use App\Services\CreatorIdentity;
use AIArmada\CommerceSupport\Support\OwnerContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function receiptSite(?User $merchant = null): AffiliateSite
{
    $merchant ??= User::factory()->create();

    return OwnerContext::withOwner($merchant, fn (): AffiliateSite => AffiliateSite::factory()->verified()->create());
}

function receiptOffer(AffiliateSite $site, array $attributes = []): AffiliateOffer
{
    $merchant = OwnerContext::fromTypeAndIdOrFail($site->owner_type, $site->owner_id);

    return OwnerContext::withOwner($merchant, fn (): AffiliateOffer => AffiliateOffer::factory()->published()->forSite($site)->create([
        'payout_operator' => PayoutOperator::HostManual,
        ...$attributes,
    ]));
}

function creatorLink(AffiliateOffer $offer, User $creator): AffiliateOfferLink
{
    $affiliateId = app(CreatorIdentity::class)->for($creator);

    return OwnerContext::withOwner($creator, function () use ($offer, $affiliateId): AffiliateOfferLink {
        app(AffiliateMarketplaceService::class)->applyToOffer($affiliateId, (string) $offer->getKey());

        return app(CreateOfferLink::class)->execute((string) $offer->getKey(), $affiliateId);
    });
}

function postLeg(AffiliateOfferLink $link, User $creator, int $revenueMinor, string $currency, string $reference, int $commissionMinor): NetworkConversionLeg
{
    return OwnerContext::withOwner($creator, fn (): NetworkConversionLeg => app(PostConversionLeg::class)->execute(
        offerId: (string) $link->offer_id,
        affiliateId: (string) $link->affiliate_id,
        revenueMinor: $revenueMinor,
        currency: $currency,
        externalReference: $reference,
        linkId: (string) $link->getKey(),
        siteId: (string) $link->site_id,
        externalCommission: new ExternalCommissionOutcome((string) $link->site_id, $reference, 'purchase', $commissionMinor, $currency, 'receipt-'.$reference),
    ));
}

test('creator receipts show fees and earnings without exposing another creators orders', function (): void {
    $creator = User::factory()->create();
    $other = User::factory()->create();
    $offer = receiptOffer(receiptSite(), [
        'requires_approval' => false, 'currency' => 'MYR', 'rate_base_bp' => 1500, 'rate_fixed_minor' => null, 'volume_tiers' => null, 'network_fee_bp' => 200,
    ]);
    $ownLink = creatorLink($offer, $creator);
    $otherLink = creatorLink($offer, $other);
    postLeg($ownLink, $creator, 89900, 'MYR', 'CMX-CREATOR-ORDER', 13485);
    postLeg($otherLink, $other, 89900, 'MYR', 'CMX-PRIVATE-ORDER', 13485);

    $this->actingAs($creator)->get('/affiliate')->assertSee('CMX-CREATOR-ORDER')
        ->assertSee('RM 134.85')->assertSee('RM 2.70')->assertSee('RM 132.15')->assertDontSee('CMX-PRIVATE-ORDER');
});

test('dashboard totals display each currency separately', function (): void {
    $creator = User::factory()->create();
    $site = receiptSite();
    $myrOffer = receiptOffer($site, ['requires_approval' => false, 'currency' => 'MYR', 'rate_base_bp' => 1000, 'rate_fixed_minor' => null, 'volume_tiers' => null, 'network_fee_bp' => 0]);
    $usdOffer = receiptOffer($site, ['requires_approval' => false, 'currency' => 'USD', 'rate_base_bp' => 1000, 'rate_fixed_minor' => null, 'volume_tiers' => null, 'network_fee_bp' => 0]);
    postLeg(creatorLink($myrOffer, $creator), $creator, 10000, 'MYR', 'MYR-ORDER', 1000);
    postLeg(creatorLink($usdOffer, $creator), $creator, 20000, 'USD', 'USD-ORDER', 2000);

    $affiliateId = app(CreatorIdentity::class)->for($creator);
    $this->actingAs($creator);
    $summary = OwnerContext::withOwner($creator, fn (): array => app(AffiliateDashboardService::class)->summary($affiliateId));

    expect($summary['commercial_unfulfilled'])->toBe('RM 10.00 · $ 20.00')
        ->and($summary['earnings'])->toBe('RM 0.00')
        ->and($summary['verified_host_paid'])->toBe('RM 0.00 · $ 0.00');
    expect($summary['revenue'])->toBe('RM 100.00 · $ 200.00');
});

test('approved creators can generate campaign links directly from the dashboard', function (): void {
    $creator = User::factory()->create();
    $offer = receiptOffer(receiptSite(), [
        'visibility' => 'public', 'requires_approval' => false,
    ]);
    $affiliateId = app(CreatorIdentity::class)->for($creator);
    OwnerContext::withOwner($creator, fn () => app(AffiliateMarketplaceService::class)->applyToOffer($affiliateId, (string) $offer->id));

    Livewire::actingAs($creator)->test(AffiliateDashboardPage::class)
        ->assertSee('Copy link')->set('linkCampaign', 'launch-story')->call('createOfferLink', (string) $offer->id)
        ->assertSee('Your new tracked link')->assertSee('launch-story');
});

test('homepage reports posted commercial obligations instead of merchant revenue', function (): void {
    $creator = User::factory()->create();
    $offer = receiptOffer(receiptSite(), [
        'visibility' => 'public', 'requires_approval' => false, 'currency' => 'MYR', 'rate_base_bp' => 1500, 'rate_fixed_minor' => null, 'volume_tiers' => null, 'network_fee_bp' => 200,
    ]);
    postLeg(creatorLink($offer, $creator), $creator, 89900, 'MYR', 'CMX-HOMEPAGE-ORDER', 13485);

    $this->get('/')->assertSee('RM 132.15')->assertSee('posted commercial obligations (MYR)')->assertDontSee('RM 899.00');
});

test('reversed orders stop contributing to creator earnings and revenue', function (): void {
    $creator = User::factory()->create();
    $offer = receiptOffer(receiptSite(), [
        'requires_approval' => false, 'currency' => 'MYR', 'rate_base_bp' => 1500,
        'rate_fixed_minor' => null, 'volume_tiers' => null, 'network_fee_bp' => 200,
    ]);
    $leg = postLeg(creatorLink($offer, $creator), $creator, 89900, 'MYR', 'CMX-REVERSED-ORDER', 13485);

    app(ReverseConversionLeg::class)->execute((string) $leg->getKey(), 'Demo refund');
    app(ReverseConversionLeg::class)->execute((string) $leg->getKey(), 'Demo refund retry');

    $affiliateId = app(CreatorIdentity::class)->for($creator);
    $this->actingAs($creator);
    $summary = OwnerContext::withOwner($creator, fn (): array => app(AffiliateDashboardService::class)->summary($affiliateId));

    expect($summary['earnings'])->toBe('RM 0.00');
    expect($summary['revenue'])->toBe('RM 0.00');
    $this->actingAs($creator)->get('/affiliate')->assertSee('CMX-REVERSED-ORDER')->assertSee('Reversed');
    expect(OwnerContext::withOwner($creator, fn (): int => NetworkConversionLeg::query()->count()))->toBe(2);
});

test('merchant sales are shown in ringgit rather than raw minor units', function (): void {
    $merchant = User::factory()->create();
    $site = receiptSite($merchant);
    $offer = receiptOffer($site, ['currency' => 'MYR', 'requires_approval' => false]);
    $creator = User::factory()->create();
    $link = creatorLink($offer, $creator);
    OwnerContext::withOwner($creator, fn () => $link->forceFill(['revenue' => 89900])->save());

    $this->actingAs($merchant)->get(route('merchant.offers.show', $offer->id))
        ->assertOk()->assertSee('Referred sales')->assertSee('RM 899.00')->assertDontSee('Revenue (minor)');
});
