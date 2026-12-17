<?php

use AIArmada\AffiliateNetwork\Contracts\DnsResolver;
use AIArmada\AffiliateNetwork\Data\AgreementStatus;
use AIArmada\AffiliateNetwork\Data\ApplicationStatus;
use AIArmada\AffiliateNetwork\Data\ExternalCommissionOutcome;
use AIArmada\AffiliateNetwork\Data\RestrictionContext;
use AIArmada\AffiliateNetwork\Database\Factories\AffiliateOfferAgreementFactory;
use AIArmada\AffiliateNetwork\Features\Attribution\Actions\CreateOfferLink;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferCoupon;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Queries\EvaluateActivePromotion;
use AIArmada\AffiliateNetwork\Features\Catalog\Queries\EvaluateOfferRestrictions;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferAgreement;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferInvitation;
use AIArmada\AffiliateNetwork\Features\Ledger\Actions\PostConversionLeg;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\MerchantStatement;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\CommerceSupport\Support\OwnerContext;
use App\Livewire\MerchantOfferPage;
use App\Livewire\MerchantSitePage;
use App\Models\User;
use App\Services\AffiliateMerchantService;
use App\Services\CreatorIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Merchant site owned by the given user.
 *
 * @param  array<string, mixed>  $attributes
 */
function powerSite(User $owner, array $attributes = []): AffiliateSite
{
    return OwnerContext::withOwner($owner, fn (): AffiliateSite => AffiliateSite::factory()->verified()->create(array_merge([
        'owner_type' => $owner->getMorphClass(),
        'owner_id' => $owner->getKey(),
    ], $attributes)));
}

/**
 * Published offer under a merchant's own site.
 *
 * @param  array<string, mixed>  $attributes
 */
function powerMerchantOffer(AffiliateSite $site, array $attributes = []): AffiliateOffer
{
    $owner = OwnerContext::fromTypeAndIdOrFail($site->owner_type, $site->owner_id);

    return OwnerContext::withOwner($owner, fn (): AffiliateOffer => AffiliateOffer::factory()->published()->forSite($site)->create(array_merge([
        'requires_approval' => false,
        'currency' => 'MYR',
        'rate_base_bp' => 1000,
        'rate_fixed_minor' => null,
        'volume_tiers' => null,
        'network_fee_bp' => 0,
        'locking_days' => 0,
    ], $attributes)));
}

describe('site verification', function (): void {
    test('pending site shows dns file and meta tag instructions before verifying', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $site = powerSite($merchant, [
            'status' => 'pending',
            'verified_at' => null,
            'verification_token' => 'affiliatenetwork-verify-test-token',
            'domain' => 'verify-me.example',
        ]);

        $component = Livewire::actingAs($merchant)
            ->test(MerchantSitePage::class, ['site' => (string) $site->getKey()])
            ->set('verificationMethod', 'dns')
            ->assertSee('DNS TXT Record')
            ->assertSee('affiliatenetwork-verify-test-token')
            ->set('verificationMethod', 'file')
            ->assertSee('/.well-known/affiliate-network-verify.txt')
            ->assertSee('affiliatenetwork-verify-test-token')
            ->set('verificationMethod', 'meta_tag')
            ->assertSee('HTML Meta Tag')
            ->assertSee('affiliate-network-verify');

        expect($component->get('verificationMethod'))->toBe('meta_tag');
    });

    test('dns verification flips a pending site to verified through the portal', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $site = powerSite($merchant, [
            'status' => 'pending',
            'verified_at' => null,
            'verification_token' => 'affiliatenetwork-verify-abc123',
            'domain' => 'dns-verify.example',
        ]);

        $resolver = new class implements DnsResolver
        {
            /** @var list<string> */
            public array $requested = [];

            /**
             * @return array<int, array<string, mixed>>
             */
            public function getTxtRecords(string $hostname): array
            {
                $this->requested[] = $hostname;

                return [['txt' => 'affiliatenetwork-verify-abc123']];
            }
        };

        app()->instance(DnsResolver::class, $resolver);

        Livewire::actingAs($merchant)
            ->test(MerchantSitePage::class, ['site' => (string) $site->getKey()])
            ->set('verificationMethod', 'dns')
            ->call('verifySite')
            ->assertSee('Domain verified via dns');

        $site->refresh();

        expect($site->isVerified())->toBeTrue()
            ->and($site->verification_method)->toBe('dns')
            ->and($resolver->requested)->toContain('dns-verify.example');
    });

    test('a failed verification keeps the site pending', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $site = powerSite($merchant, [
            'status' => 'pending',
            'verified_at' => null,
            'verification_token' => 'affiliatenetwork-verify-abc123',
        ]);

        app()->instance(DnsResolver::class, new class implements DnsResolver
        {
            /**
             * @return array<int, array<string, mixed>>
             */
            public function getTxtRecords(string $hostname): array
            {
                return [];
            }
        });

        Livewire::actingAs($merchant)
            ->test(MerchantSitePage::class, ['site' => (string) $site->getKey()])
            ->set('verificationMethod', 'dns')
            ->call('verifySite')
            ->assertSee('Site verification failed');

        expect($site->fresh()->isPending())->toBeTrue();
    });
});

describe('integration and catalog token rotation', function (): void {
    test('portal shows all three conversion endpoints and rotates the catalog token once', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $site = powerSite($merchant, ['catalog_url' => 'https://shop.example/api/catalog']);

        $component = Livewire::actingAs($merchant)
            ->test(MerchantSitePage::class, ['site' => (string) $site->getKey()])
            ->assertSee('/conversions')
            ->assertSee('/conversions/void')
            ->assertSee('/conversions/adjust')
            ->call('rotateToken')
            ->assertSee('Catalog token rotated');

        $plain = $component->get('rotatedToken');

        expect($plain)->toBeString()
            ->and(strlen((string) $plain))->toBe(48);

        $site->refresh();

        expect($site->catalog_token_encrypted)->not->toBeNull()
            ->and(decrypt((string) $site->catalog_token_encrypted))->toBe($plain);

        $component->call('saveIntegration')->assertSet('rotatedToken', null);
    });

    test('integration payload exposes void and adjust endpoints', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $site = powerSite($merchant, ['domain' => 'endpoint-shop.example']);
        $integration = app(AffiliateMerchantService::class)->integrationFor($site);

        expect($integration)->toHaveKeys(['postback_url', 'void_url', 'adjust_url', 'site_identifier', 'token_set', 'catalog_url'])
            ->and($integration['postback_url'])->toEndWith('/conversions')
            ->and($integration['void_url'])->toEndWith('/conversions/void')
            ->and($integration['adjust_url'])->toEndWith('/conversions/adjust')
            ->and($integration['site_identifier'])->toBe('endpoint-shop.example');
    });
});

describe('settlement locking and statements', function (): void {
    test('settlement settings persist through the site portal', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $site = powerSite($merchant);

        Livewire::actingAs($merchant)
            ->test(MerchantSitePage::class, ['site' => (string) $site->getKey()])
            ->set('settlement_locking_days', '14')
            ->set('settlement_require_settled', true)
            ->set('settlement_spend_cap_minor', '250000')
            ->set('settlement_exposure_limit_minor', '500000')
            ->call('saveSettlementSettings')
            ->assertSee('Settlement and budget settings saved');

        $site->refresh();

        expect($site->default_locking_days)->toBe(14)
            ->and($site->require_settled_for_payout)->toBeTrue()
            ->and($site->monthly_spend_cap_minor)->toBe(250000)
            ->and($site->exposure_limit_minor)->toBe(500000)
            ->and($site->budget_currency)->toBeNull();
    });

    test('merchant statements render on the site portal', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $site = powerSite($merchant);

        $statement = MerchantStatement::factory()
            ->forSite($site)
            ->forOwner($merchant)
            ->issued()
            ->create([
                'statement_number' => 'MS-RIZQ-0001',
                'currency' => 'MYR',
                'leg_count' => 7,
                'gross_revenue_minor' => 500000,
                'commission_minor' => 50000,
                'fee_minor' => 5000,
                'payout_minor' => 45000,
            ]);

        Livewire::actingAs($merchant)
            ->test(MerchantSitePage::class, ['site' => (string) $site->getKey()])
            ->assertSee('MS-RIZQ-0001')
            ->assertSee('Issued')
            ->assertSee('RM 450.00')
            ->assertSee('7 conversions');

        expect($statement->status->value)->toBe('issued');
    });

    test('statements are ordered newest period first and pre-paid balance is displayed', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $site = powerSite($merchant, ['prepaid_balance_minor' => 123400, 'budget_currency' => 'MYR']);

        MerchantStatement::factory()->forSite($site)->forOwner($merchant)->create([
            'statement_number' => 'MS-OLDER',
            'period_start' => now()->subMonths(3)->startOfMonth(),
            'period_end' => now()->subMonths(2)->startOfMonth(),
        ]);
        MerchantStatement::factory()->forSite($site)->forOwner($merchant)->create([
            'statement_number' => 'MS-NEWER',
            'period_start' => now()->subMonth()->startOfMonth(),
            'period_end' => now()->startOfMonth(),
        ]);

        Livewire::actingAs($merchant)
            ->test(MerchantSitePage::class, ['site' => (string) $site->getKey()])
            ->assertSee('Prepaid balance')
            ->assertSee('RM 1,234.00')
            ->assertSeeInOrder(['MS-NEWER', 'MS-OLDER']);
    });
});

describe('offer metrics controls and caps', function (): void {
    test('merchant offer portal renders performance metrics', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $site = powerSite($merchant);
        $offer = powerMerchantOffer($site, ['name' => 'Metrics Offer']);
        $creator = User::factory()->create();

        OwnerContext::withOwner($creator, fn () => app(CreateOfferLink::class)->execute((string) $offer->getKey(), app(CreatorIdentity::class)->for($creator)));

        Livewire::actingAs($merchant)
            ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
            ->assertSee('EPC')
            ->assertSee('Conversion rate')
            ->assertSee('Reversal rate')
            ->assertSee('Avg approval time');
    });

    test('published offer accepts deep linking fallback and every cap without touching terms', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $site = powerSite($merchant);
        $offer = powerMerchantOffer($site, ['name' => 'Locked Terms Offer', 'rate_base_bp' => 1200]);

        Livewire::actingAs($merchant)
            ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
            ->set('allow_deep_linking', false)
            ->set('fallback_url', 'https://fallback.example/deal')
            ->set('daily_conversion_cap', '10')
            ->set('monthly_conversion_cap', '100')
            ->set('total_conversion_cap', '1000')
            ->set('per_affiliate_conversion_cap', '5')
            ->set('monthly_payout_cap_minor', '500000')
            ->set('total_payout_cap_minor', '5000000')
            ->call('saveControls')
            ->assertSee('Offer controls and caps saved');

        $offer->refresh();

        expect($offer->allow_deep_linking)->toBeFalse()
            ->and($offer->fallback_url)->toBe('https://fallback.example/deal')
            ->and($offer->daily_conversion_cap)->toBe(10)
            ->and($offer->monthly_conversion_cap)->toBe(100)
            ->and($offer->total_conversion_cap)->toBe(1000)
            ->and($offer->per_affiliate_conversion_cap)->toBe(5)
            ->and($offer->monthly_payout_cap_minor)->toBe(500000)
            ->and($offer->total_payout_cap_minor)->toBe(5000000)
            ->and($offer->status->value)->toBe('published')
            ->and($offer->rate_base_bp)->toBe(1200);
    });

    test('published offers still refuse term edits', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $site = powerSite($merchant);
        $offer = powerMerchantOffer($site, ['name' => 'Immutable Terms']);

        app(AffiliateMerchantService::class)->updateOffer($merchant, (string) $offer->getKey(), [
            'name' => 'Sneaky Rename',
            'rate_base_bp' => 9999,
        ]);

        $offer->refresh();

        expect($offer->name)->toBe('Immutable Terms')
            ->and($offer->rate_base_bp)->toBe(1000);
    });
});

describe('draft power settings feed the package evaluators', function (): void {
    test('draft editor persists visibility locking restrictions promotions and event rates', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $site = powerSite($merchant);
        $offer = AffiliateOffer::factory()->draft()->forSite($site)->create([
            'name' => 'Draft Power Offer',
            'currency' => 'MYR',
            'rate_base_bp' => 1000,
            'locking_days' => 0,
        ]);

        Livewire::actingAs($merchant)
            ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
            ->set('visibility', 'private')
            ->set('locking_days', '9')
            ->set('allowed_countries_csv', 'my, sg')
            ->set('allowed_channels_csv', 'web')
            ->set('allowed_devices_csv', 'mobile')
            ->set('min_order_minor', '5000')
            ->set('max_order_minor', '250000')
            ->set('promotions', [[
                'name' => 'Launch bonus',
                'bonus_rate_bp' => '500',
                'bonus_fixed_minor' => '',
                'starts_at' => '2026-12-03T08:30',
                'ends_at' => '2026-12-04T18:00',
            ]])
            ->set('eventRates', [
                ['event_type' => 'purchase', 'rate_base_bp' => '', 'rate_fixed_minor' => '1500'],
                ['event_type' => 'subscription', 'rate_base_bp' => '800', 'rate_fixed_minor' => ''],
            ])
            ->call('saveDraft')
            ->assertSee('Draft updated');

        $offer->refresh();

        expect($offer->visibility->value)->toBe('private')
            ->and($offer->locking_days)->toBe(9)
            ->and($offer->restrictions)->toMatchArray([
                'allowed_countries' => ['MY', 'SG'],
                'allowed_channels' => ['web'],
                'allowed_devices' => ['mobile'],
                'min_order_minor' => 5000,
                'max_order_minor' => 250000,
            ])
            ->and($offer->active_promotions)->toHaveCount(1)
            ->and($offer->active_promotions[0]['name'])->toBe('Launch bonus')
            ->and($offer->active_promotions[0]['bonus_rate_bp'])->toBe(500)
            ->and($offer->active_promotions[0]['starts_at'])->toBe('2026-12-03T00:30:00+00:00')
            ->and($offer->active_promotions[0]['ends_at'])->toBe('2026-12-04T10:00:00+00:00')
            ->and($offer->event_rates)->toMatchArray([
                'purchase' => ['rate_fixed_minor' => 1500],
                'subscription' => ['rate_base_bp' => 800],
            ]);
    });

    test('package restriction evaluator honours the saved draft restrictions', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $site = powerSite($merchant);
        $offer = AffiliateOffer::factory()->draft()->forSite($site)->create([
            'restrictions' => [
                'allowed_countries' => ['MY'],
                'allowed_devices' => ['mobile'],
                'min_order_minor' => 5000,
                'max_order_minor' => 250000,
            ],
        ]);

        $evaluator = app(EvaluateOfferRestrictions::class);
        $record = $offer->toRecord();

        expect($evaluator->evaluate($record, new RestrictionContext(country: 'MY', device: 'mobile', orderMinor: 10000)))->toBeNull()
            ->and($evaluator->evaluate($record, new RestrictionContext(country: 'US')))->toBe('country_restricted')
            ->and($evaluator->evaluate($record, new RestrictionContext(device: 'desktop')))->toBe('device_restricted')
            ->and($evaluator->evaluate($record, new RestrictionContext(orderMinor: 1000)))->toBe('order_below_minimum')
            ->and($evaluator->evaluate($record, new RestrictionContext(orderMinor: 999999)))->toBe('order_above_maximum');
    });

    test('package promotion evaluator picks the saved draft promotion', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $site = powerSite($merchant);
        $offer = AffiliateOffer::factory()->draft()->forSite($site)->create([
            'active_promotions' => [[
                'id' => 'promo-launch',
                'name' => 'Launch bonus',
                'bonus_rate_bp' => 500,
                'starts_at' => CarbonImmutable::now()->subDay()->toIso8601String(),
                'ends_at' => CarbonImmutable::now()->addDay()->toIso8601String(),
            ]],
        ]);

        $winner = app(EvaluateActivePromotion::class)->evaluate($offer->toRecord(), CarbonImmutable::now());

        expect($winner)->toBeArray()
            ->and($winner['id'])->toBe('promo-launch')
            ->and($winner['bonus_rate_bp'])->toBe(500);
    });

    test('external program ledger records explicit merchant event outcomes', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $creator = User::factory()->create();
        $site = powerSite($merchant);
        $offer = AffiliateOffer::factory()->published()->forSite($site)->create([
            'requires_approval' => false,
            'currency' => 'MYR',
            'rate_base_bp' => 1000,
            'locking_days' => 0,
            'network_fee_bp' => 0,
            'event_rates' => [
                'purchase' => ['rate_fixed_minor' => 1500],
                'subscription' => ['rate_base_bp' => 800],
            ],
        ]);

        $link = OwnerContext::withOwner($creator, fn () => app(CreateOfferLink::class)->execute((string) $offer->getKey(), app(CreatorIdentity::class)->for($creator)));

        $purchase = OwnerContext::withOwner($creator, fn () => app(PostConversionLeg::class)->execute(
            offerId: (string) $offer->getKey(),
            affiliateId: app(CreatorIdentity::class)->for($creator),
            revenueMinor: 50000,
            currency: 'MYR',
            externalReference: 'EVENT-PURCHASE',
            linkId: (string) $link->getKey(),
            siteId: (string) $site->getKey(),
            eventType: 'purchase',
            externalCommission: new ExternalCommissionOutcome((string) $site->getKey(), 'EVENT-PURCHASE', 'purchase', 1500, 'MYR', 'test-EVENT-PURCHASE'),
        ));

        $subscription = OwnerContext::withOwner($creator, fn () => app(PostConversionLeg::class)->execute(
            offerId: (string) $offer->getKey(),
            affiliateId: app(CreatorIdentity::class)->for($creator),
            revenueMinor: 50000,
            currency: 'MYR',
            externalReference: 'EVENT-SUBSCRIPTION',
            linkId: (string) $link->getKey(),
            siteId: (string) $site->getKey(),
            eventType: 'subscription',
            externalCommission: new ExternalCommissionOutcome((string) $site->getKey(), 'EVENT-SUBSCRIPTION', 'subscription', 4000, 'MYR', 'test-EVENT-SUBSCRIPTION'),
        ));

        expect($purchase->commission_minor)->toBe(1500)
            ->and($subscription->commission_minor)->toBe(4000);
    });
});

describe('invitations custom agreements and promo coupons', function (): void {
    test('merchant creates and revokes a private offer invitation', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $creator = User::factory()->create(['email' => 'invited-creator@example.com']);
        app(CreatorIdentity::class)->for($creator);
        $site = powerSite($merchant);
        $offer = powerMerchantOffer($site, ['visibility' => 'private', 'requires_approval' => true]);

        $component = Livewire::actingAs($merchant)
            ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
            ->set('invite_email', 'invited-creator@example.com')
            ->set('invite_auto_approve', true)
            ->set('invite_expires_days', '14')
            ->call('createInvitation')
            ->assertSee('Invitation created')
            ->assertSee('invited-creator@example.com');

        $invitation = AffiliateOfferInvitation::query()->where('offer_id', $offer->getKey())->firstOrFail();

        expect($invitation->affiliate_id)->toBe(app(CreatorIdentity::class)->for($creator))
            ->and($invitation->auto_approve)->toBeTrue()
            ->and($invitation->expires_at)->not->toBeNull()
            ->and($invitation->isActive())->toBeTrue();

        $component->call('revokeInvitation', (string) $invitation->getKey())
            ->assertSee('Invitation revoked');

        expect($invitation->fresh()->revoked_at)->not->toBeNull();
    });

    test('inviting an unknown affiliate email aborts with 422', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $site = powerSite($merchant);
        $offer = powerMerchantOffer($site, ['visibility' => 'unlisted']);

        Livewire::actingAs($merchant)
            ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
            ->set('invite_email', 'ghost@example.com')
            ->call('createInvitation')
            ->assertSee('Affiliate email not found.');

        expect(AffiliateOfferInvitation::query()->where('offer_id', $offer->getKey())->count())->toBe(0);
    });

    test('merchant proposes and withdraws custom agreement terms', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $creator = User::factory()->create(['email' => 'deal-creator@example.com']);
        app(CreatorIdentity::class)->for($creator);
        $site = powerSite($merchant);
        $offer = powerMerchantOffer($site);

        $component = Livewire::actingAs($merchant)
            ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
            ->set('agreement_affiliate_email', 'deal-creator@example.com')
            ->set('agreement_rate_base_bp', '2500')
            ->set('agreement_network_fee_bp', '200')
            ->set('agreement_notes', 'Bespoke negotiated rate')
            ->call('proposeAgreement')
            ->assertSee('Agreement terms proposed')
            ->assertSee('25.00%');

        $agreement = AffiliateOfferAgreement::query()->where('offer_id', $offer->getKey())->firstOrFail();

        expect($agreement->affiliate_id)->toBe(app(CreatorIdentity::class)->for($creator))
            ->and($agreement->rate_base_bp)->toBe(2500)
            ->and($agreement->network_fee_bp)->toBe(200)
            ->and($agreement->notes)->toBe('Bespoke negotiated rate')
            ->and($agreement->status)->toBe(AgreementStatus::Proposed);

        $component->call('withdrawAgreement', (string) $agreement->getKey())->assertSee('Agreement proposal withdrawn');

        expect($agreement->fresh()->status)->toBe(AgreementStatus::Rejected);
    });

    test('merchant assigns and revokes a promo coupon', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $creator = User::factory()->create(['email' => 'coupon-creator@example.com']);
        app(CreatorIdentity::class)->for($creator);
        $site = powerSite($merchant);
        $offer = powerMerchantOffer($site);

        $component = Livewire::actingAs($merchant)
            ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
            ->set('coupon_affiliate_email', 'coupon-creator@example.com')
            ->set('coupon_code', 'rizqsave')
            ->set('coupon_ends_at', CarbonImmutable::now()->addMonth()->format('Y-m-d'))
            ->call('createCoupon')
            ->assertSee('Promo coupon assigned')
            ->assertSee('RIZQSAVE');

        $coupon = AffiliateOfferCoupon::query()->where('offer_id', $offer->getKey())->firstOrFail();

        expect($coupon->affiliate_id)->toBe(app(CreatorIdentity::class)->for($creator))
            ->and($coupon->code)->toBe('RIZQSAVE')
            ->and($coupon->is_active)->toBeTrue()
            ->and($coupon->ends_at)->not->toBeNull();

        $component->call('revokeCoupon', (string) $coupon->getKey())->assertSee('Promo coupon revoked');

        expect($coupon->fresh()->is_active)->toBeFalse();
    });

    test('merchant lists invitations agreements and coupons with affiliate details', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $creator = User::factory()->create([
            'name' => 'Nadia Creator',
            'email' => 'nadia@example.com',
        ]);
        $site = powerSite($merchant);
        $offer = powerMerchantOffer($site);

        AffiliateOfferInvitation::factory()
            ->forOffer($offer)
            ->forAffiliateId(app(CreatorIdentity::class)->for($creator))
            ->pending()
            ->create();
        AffiliateOfferAgreementFactory::new()
            ->forOffer($offer)
            ->accepted()
            ->create(['affiliate_id' => app(CreatorIdentity::class)->for($creator), 'rate_base_bp' => 1800]);
        AffiliateOfferCoupon::factory()
            ->forOffer($offer)
            ->forAffiliateId(app(CreatorIdentity::class)->for($creator))
            ->withCode('NADIA10')
            ->create();

        Livewire::actingAs($merchant)
            ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
            ->assertSee('Invitations')
            ->assertSee('Nadia Creator')
            ->assertSee('nadia@example.com')
            ->assertSee('active')
            ->assertSee('18.00%')
            ->assertSee('NADIA10');
    });
});

describe('cross-merchant isolation', function (): void {
    test('foreign merchant cannot verify rotate settle or read another merchant site', function (): void {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $intruder = User::factory()->create();

        $site = powerSite($owner, [
            'status' => 'pending',
            'verified_at' => null,
            'verification_token' => 'affiliatenetwork-verify-owned',
        ]);

        Livewire::actingAs($intruder)
            ->test(MerchantSitePage::class, ['site' => (string) $site->getKey()])
            ->assertNotFound();

        $service = app(AffiliateMerchantService::class);

        foreach ([
            fn () => $service->verificationInstructions($intruder, (string) $site->getKey(), 'dns'),
            fn () => $service->verifySite($intruder, (string) $site->getKey(), 'dns'),
            fn () => $service->rotateCatalogToken($intruder, (string) $site->getKey()),
            fn () => $service->updateSettlementSettings($intruder, (string) $site->getKey(), ['default_locking_days' => 30]),
            fn () => $service->statementsForSite($intruder, $site),
            fn () => $service->paginateOffersForSite($intruder, $site),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Cross-merchant site access should be forbidden.');
            } catch (HttpException $exception) {
                expect($exception->getStatusCode())->toBeIn([403, 404]);
            }
        }
    });

    test('foreign merchant cannot touch offers controls invitations agreements or coupons', function (): void {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $intruder = User::factory()->create();
        $creator = User::factory()->create(['email' => 'shared-creator@example.com']);
        app(CreatorIdentity::class)->for($creator);

        $site = powerSite($owner);
        $offer = powerMerchantOffer($site);
        $invitation = AffiliateOfferInvitation::factory()
            ->forOffer($offer)
            ->forAffiliateId(app(CreatorIdentity::class)->for($creator))
            ->pending()
            ->create();
        $agreement = AffiliateOfferAgreementFactory::new()
            ->forOffer($offer)
            ->accepted()
            ->create(['affiliate_id' => app(CreatorIdentity::class)->for($creator), 'rate_base_bp' => 2000]);
        $coupon = AffiliateOfferCoupon::factory()
            ->forOffer($offer)
            ->forAffiliateId(app(CreatorIdentity::class)->for($creator))
            ->withCode('FOREIGN10')
            ->create();

        Livewire::actingAs($intruder)
            ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
            ->assertNotFound();

        $service = app(AffiliateMerchantService::class);

        foreach ([
            fn () => $service->offerFor($intruder, (string) $offer->getKey()),
            fn () => $service->updateOffer($intruder, (string) $offer->getKey(), ['allow_deep_linking' => false]),
            fn () => $service->offerDetailsFor($intruder, (string) $offer->getKey()),
            fn () => $service->inviteToOffer($intruder, (string) $offer->getKey(), 'shared-creator@example.com'),
            fn () => $service->revokeInvitation($intruder, (string) $offer->getKey(), (string) $invitation->getKey()),
            fn () => $service->proposeAgreement($intruder, (string) $offer->getKey(), 'shared-creator@example.com', ['rate_base_bp' => 9000]),
            fn () => $service->withdrawAgreement($intruder, (string) $offer->getKey(), (string) $agreement->getKey()),
            fn () => $service->terminateAgreement($intruder, (string) $offer->getKey(), (string) $agreement->getKey()),
            fn () => $service->assignCoupon($intruder, (string) $offer->getKey(), 'shared-creator@example.com', 'HACKED10'),
            fn () => $service->revokeCoupon($intruder, (string) $offer->getKey(), (string) $coupon->getKey()),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Cross-merchant offer access should be forbidden.');
            } catch (HttpException $exception) {
                expect($exception->getStatusCode())->toBe(404);
            }
        }

        expect($invitation->fresh()->revoked_at)->toBeNull()
            ->and($agreement->fresh()->status)->toBe(AgreementStatus::Accepted)
            ->and($coupon->fresh()->is_active)->toBeTrue();
    });

    test('an offer action cannot target an invitation agreement or coupon from another offer', function (): void {
        $merchant = User::factory()->create();
        $this->actingAs($merchant);
        $creator = User::factory()->create(['email' => 'scope-creator@example.com']);
        app(CreatorIdentity::class)->for($creator);
        $site = powerSite($merchant);

        $offer = powerMerchantOffer($site, ['name' => 'Scoped Offer']);
        $other = powerMerchantOffer($site, ['name' => 'Other Offer']);

        $foreignInvitation = AffiliateOfferInvitation::factory()
            ->forOffer($other)
            ->forAffiliateId(app(CreatorIdentity::class)->for($creator))
            ->pending()
            ->create();
        $foreignAgreement = AffiliateOfferAgreementFactory::new()
            ->forOffer($other)
            ->accepted()
            ->create(['affiliate_id' => app(CreatorIdentity::class)->for($creator)]);
        $foreignCoupon = AffiliateOfferCoupon::factory()
            ->forOffer($other)
            ->forAffiliateId(app(CreatorIdentity::class)->for($creator))
            ->withCode('OTHER10')
            ->create();

        $service = app(AffiliateMerchantService::class);

        foreach ([
            fn () => $service->revokeInvitation($merchant, (string) $offer->getKey(), (string) $foreignInvitation->getKey()),
            fn () => $service->withdrawAgreement($merchant, (string) $offer->getKey(), (string) $foreignAgreement->getKey()),
            fn () => $service->terminateAgreement($merchant, (string) $offer->getKey(), (string) $foreignAgreement->getKey()),
            fn () => $service->revokeCoupon($merchant, (string) $offer->getKey(), (string) $foreignCoupon->getKey()),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Acting on another offer record should 404.');
            } catch (HttpException $exception) {
                expect($exception->getStatusCode())->toBe(404);
            }
        }

        expect($foreignInvitation->fresh()->revoked_at)->toBeNull()
            ->and($foreignAgreement->fresh()->status)->toBe(AgreementStatus::Accepted)
            ->and($foreignCoupon->fresh()->is_active)->toBeTrue();
    });
});

test('clearing settlement fields removes the existing caps but leaves the funding currency untouched', function (): void {
    $merchant = User::factory()->create();
    $this->actingAs($merchant);
    $site = powerSite($merchant, ['monthly_spend_cap_minor' => 250000, 'exposure_limit_minor' => 400000, 'budget_currency' => 'USD']);

    Livewire::actingAs($merchant)
        ->test(MerchantSitePage::class, ['site' => (string) $site->getKey()])
        ->set('settlement_spend_cap_minor', '')
        ->set('settlement_exposure_limit_minor', '')
        ->call('saveSettlementSettings')
        ->assertSee('Settlement and budget settings saved.');

    expect($site->refresh()->monthly_spend_cap_minor)->toBeNull()
        ->and($site->exposure_limit_minor)->toBeNull()
        ->and($site->budget_currency)->toBe('USD');
});

test('an offer review cannot mutate another offer application even for the same merchant', function (): void {
    $merchant = User::factory()->create();
    $this->actingAs($merchant);
    $creator = User::factory()->create();
    $site = powerSite($merchant);
    $offer = powerMerchantOffer($site);
    $other = powerMerchantOffer($site);
    $application = AffiliateOfferApplication::factory()
        ->forOffer($other)->forAffiliateId(app(CreatorIdentity::class)->for($creator))->pending()->create();

    expect(fn () => app(AffiliateMerchantService::class)->reviewApplication(
        $merchant, (string) $offer->getKey(), (string) $application->getKey(), true,
    ))->toThrow(HttpException::class);

    expect($application->refresh()->status)->toBe(ApplicationStatus::Pending);
});
