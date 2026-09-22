<?php

use AIArmada\Affiliates\Actions\Conversions\ApplyConversionAccounting;
use AIArmada\Affiliates\Enums\CommissionType;
use AIArmada\Affiliates\Enums\ProgramStatus;
use AIArmada\Affiliates\Enums\ProgramVisibility;
use AIArmada\Affiliates\Models\AffiliateConversion;
use AIArmada\Affiliates\Models\AffiliateProgram;
use AIArmada\Affiliates\States\ApprovedConversion;
use AIArmada\Affiliates\States\PendingPayout;
use AIArmada\Affiliates\Support\Links\AffiliateLinkGenerator;
use App\Models\User;
use App\Services\AffiliateAccountService;
use App\Services\AffiliateLinkService;
use App\Services\AffiliatePayoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('new members receive a wallet and referral parentage', function (): void {
    $accounts = app(AffiliateAccountService::class);
    $parent = $accounts->ensureForUser(User::factory()->create(['name' => 'Parent Creator']));
    $child = $accounts->ensureForUser(User::factory()->create(['name' => 'Child Creator']), $parent->code);

    expect($child->parent_affiliate_id)->toBe($parent->getKey())
        ->and($child->balance)->not->toBeNull()
        ->and($child->balance->currency)->toBe('MYR');

    $this->assertDatabaseHas('users', [
        'affiliate_id' => $child->getKey(),
    ]);
});

test('program links are signed and remain attributable to the selected program', function (): void {
    $affiliate = app(AffiliateAccountService::class)->ensureForUser(User::factory()->create());
    $program = AffiliateProgram::query()->create([
        'name' => 'Test Creator Program',
        'slug' => 'test-creator-program',
        'description' => 'A program for testing referral attribution.',
        'status' => ProgramStatus::Active,
        'visibility' => ProgramVisibility::Public,
        'requires_approval' => false,
        'default_commission_rate_basis_points' => 1500,
        'commission_type' => CommissionType::Percentage,
        'currency' => 'MYR',
        'cookie_lifetime_days' => 30,
    ]);

    $link = app(AffiliateLinkService::class)->create(
        $affiliate,
        'https://example.com/offer',
        $program->getKey(),
        'test-campaign',
    );

    expect($link->program_id)->toBe($program->getKey())
        ->and($link->subject_key)->toBe($program->slug)
        ->and(app(AffiliateLinkGenerator::class)->verify($link->tracking_url))->toBeTrue();
});

test('approved conversions increase available and lifetime earnings', function (): void {
    $affiliate = app(AffiliateAccountService::class)->ensureForUser(User::factory()->create());
    $conversion = AffiliateConversion::query()->create([
        'affiliate_id' => $affiliate->getKey(),
        'affiliate_code' => $affiliate->code,
        'external_reference' => 'TEST-'.fake()->unique()->numerify('#####'),
        'idempotency_key' => 'test-'.fake()->unique()->numerify('#####'),
        'conversion_type' => 'purchase',
        'subtotal_minor' => 25000,
        'value_minor' => 25000,
        'commission_minor' => 3750,
        'commission_currency' => 'MYR',
        'status' => ApprovedConversion::class,
        'origin' => 'test',
        'channel' => 'feature-test',
        'occurred_at' => now(),
        'approved_at' => now(),
    ]);

    app(ApplyConversionAccounting::class)->handle($conversion);

    expect($affiliate->balance->fresh()->available_minor)->toBe(3750)
        ->and($affiliate->balance->fresh()->lifetime_earnings_minor)->toBe(3750);
});

test('payout requests reserve the funded conversion amount', function (): void {
    $affiliate = app(AffiliateAccountService::class)->ensureForUser(User::factory()->create());
    $conversion = AffiliateConversion::query()->create([
        'affiliate_id' => $affiliate->getKey(),
        'affiliate_code' => $affiliate->code,
        'external_reference' => 'PAYOUT-'.fake()->unique()->numerify('#####'),
        'idempotency_key' => 'payout-'.fake()->unique()->numerify('#####'),
        'conversion_type' => 'purchase',
        'subtotal_minor' => 25000,
        'value_minor' => 25000,
        'commission_minor' => 6000,
        'commission_currency' => 'MYR',
        'status' => ApprovedConversion::class,
        'origin' => 'test',
        'channel' => 'feature-test',
        'occurred_at' => now(),
        'approved_at' => now(),
    ]);
    app(ApplyConversionAccounting::class)->handle($conversion);

    $payout = app(AffiliatePayoutService::class)->request($affiliate);

    expect($payout->status->getValue())->toBe(PendingPayout::value())
        ->and($payout->total_minor)->toBe(6000)
        ->and($conversion->fresh()->affiliate_payout_id)->toBe($payout->getKey())
        ->and($affiliate->balance->fresh()->available_minor)->toBe(0);
});
