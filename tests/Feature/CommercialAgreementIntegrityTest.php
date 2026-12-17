<?php

declare(strict_types=1);

use AIArmada\AffiliateNetwork\Contracts\CommercialAgreementAuthorizer as CommercialAgreementAuthorizerContract;
use AIArmada\AffiliateNetwork\Data\AgreementStatus;
use AIArmada\AffiliateNetwork\Data\ExternalCommissionOutcome;
use AIArmada\AffiliateNetwork\Data\PayoutOperator;
use AIArmada\AffiliateNetwork\Database\Factories\AffiliateOfferAgreementFactory;
use AIArmada\AffiliateNetwork\Exceptions\CapExceededException;
use AIArmada\AffiliateNetwork\Features\Attribution\Actions\CreateOfferLink;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\AcceptOfferAgreement;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\ApplyToOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\ProposeOfferAgreement;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\TerminateOfferAgreement;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferAgreement;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferInvitation;
use AIArmada\AffiliateNetwork\Features\Ledger\Actions\PostConversionLeg;
use AIArmada\AffiliateNetwork\Features\Ledger\Actions\RecordCreatorPayment;
use AIArmada\AffiliateNetwork\Features\Ledger\Actions\RecordMerchantFundingDeposit;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\IntegrationHealthSignal;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\MerchantFundingReservation;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\NetworkConversionLeg;
use AIArmada\AffiliateNetwork\Features\Ledger\Queries\CreatorCommercialSummaryQuery;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\Affiliates\Features\Identity\Models\Affiliate;
use AIArmada\CommerceSupport\Support\OwnerContext;
use App\Livewire\AffiliateDashboardPage;
use App\Livewire\MarketplaceOfferPage;
use App\Livewire\MerchantOfferPage;
use App\Livewire\MerchantSitePage;
use App\Models\User;
use App\Services\AffiliateDashboardService;
use App\Services\AffiliateMarketplaceService;
use App\Services\AffiliateMerchantService;
use App\Services\CommercialAgreementAuthorizer;
use App\Services\CreatorIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * @param  array<string, mixed>  $attributes
 */
function integritySite(User $owner, array $attributes = []): AffiliateSite
{
    return OwnerContext::withOwner($owner, fn (): AffiliateSite => AffiliateSite::factory()->verified()->create(array_merge([
        'owner_type' => $owner->getMorphClass(),
        'owner_id' => $owner->getKey(),
    ], $attributes)));
}

/**
 * @param  array<string, mixed>  $attributes
 */
function integrityOffer(AffiliateSite $site, array $attributes = []): AffiliateOffer
{
    $owner = OwnerContext::fromTypeAndIdOrFail($site->owner_type, $site->owner_id);

    return OwnerContext::withOwner($owner, fn (): AffiliateOffer => AffiliateOffer::factory()->published()->forSite($site)->create(array_merge([
        'payout_operator' => PayoutOperator::HostManual,
        'requires_approval' => false,
        'currency' => 'MYR',
        'rate_base_bp' => 1000,
        'rate_fixed_minor' => null,
        'volume_tiers' => null,
        'network_fee_bp' => 0,
        'locking_days' => 0,
    ], $attributes)));
}

function integrityCreatorId(User $creator): string
{
    return app(CreatorIdentity::class)->for($creator);
}

function integrityLink(AffiliateOffer $offer, User $creator): AffiliateOfferLink
{
    $affiliateId = integrityCreatorId($creator);

    return OwnerContext::withOwner($creator, function () use ($offer, $affiliateId): AffiliateOfferLink {
        app(ApplyToOffer::class)->execute((string) $offer->getKey(), $affiliateId, 'Integrity access.');

        return app(CreateOfferLink::class)->execute((string) $offer->getKey(), $affiliateId);
    });
}

function integrityLeg(AffiliateOfferLink $link, User $creator, int $commissionMinor, string $reference): NetworkConversionLeg
{
    return OwnerContext::withOwner($creator, fn (): NetworkConversionLeg => app(PostConversionLeg::class)->execute(
        offerId: (string) $link->offer_id,
        affiliateId: (string) $link->affiliate_id,
        revenueMinor: 100000,
        currency: 'MYR',
        externalReference: $reference,
        linkId: (string) $link->getKey(),
        siteId: (string) $link->site_id,
        externalCommission: new ExternalCommissionOutcome((string) $link->site_id, $reference, 'purchase', $commissionMinor, 'MYR', 'integrity-'.$reference),
    ));
}

test('the container binds the Rizq principal-bound agreement authorizer', function (): void {
    expect(app(CommercialAgreementAuthorizerContract::class))->toBeInstanceOf(CommercialAgreementAuthorizer::class);
});

test('merchant proposal takes effect only after creator acceptance and snapshots onto the conversion', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'agreement-creator@example.com']);
    $site = integritySite($merchant);
    $offer = integrityOffer($site);
    $link = integrityLink($offer, $creator);
    $creatorAffiliateId = integrityCreatorId($creator);

    $this->actingAs($merchant);
    $agreement = app(AffiliateMerchantService::class)->proposeAgreement($merchant, (string) $offer->getKey(), 'agreement-creator@example.com', [
        'rate_base_bp' => 1500,
        'network_fee_bp' => 200,
        'payment_terms_days' => 14,
    ]);

    expect($agreement->status)->toBe(AgreementStatus::Proposed)
        ->and($agreement->version)->toBe(1);

    $this->actingAs($creator);
    $marketplace = app(AffiliateMarketplaceService::class);

    expect($marketplace->agreementForOffer($creatorAffiliateId, (string) $offer->getKey()))->toBeNull()
        ->and($marketplace->pendingAgreementForOffer($creatorAffiliateId, (string) $offer->getKey())?->getKey())->toBe($agreement->getKey());

    $accepted = $marketplace->acceptAgreement($creatorAffiliateId, (string) $agreement->getKey());

    expect($accepted->status)->toBe(AgreementStatus::Accepted)
        ->and($accepted->accepted_by)->toBe('creator:'.$creatorAffiliateId);

    $terms = $marketplace->agreementForOffer($creatorAffiliateId, (string) $offer->getKey());

    expect($terms)->not->toBeNull()
        ->and($terms->agreementId)->toBe((string) $agreement->getKey())
        ->and($terms->rateBaseBp)->toBe(1500)
        ->and($terms->networkFeeBp)->toBe(200)
        ->and($terms->paymentTermsDays)->toBe(14);

    $leg = integrityLeg($link, $creator, 10000, 'AGREEMENT-SNAPSHOT-1');

    expect($leg->agreement_id)->toBe((string) $agreement->getKey())
        ->and($leg->agreement_version)->toBe(1)
        ->and((int) $leg->fee_minor)->toBe(200)
        ->and((int) $leg->payout_minor)->toBe(9800);

    $reservation = MerchantFundingReservation::query()->withoutOwnerScope()->where('leg_id', $leg->getKey())->first();

    expect($reservation)->not->toBeNull()
        ->and((int) $reservation->amount_minor)->toBe(10000)
        ->and($reservation->status)->toBe('reserved');
});

test('creator can decline a proposal leaving standard terms inert', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'declining-creator@example.com']);
    $site = integritySite($merchant);
    $offer = integrityOffer($site);
    integrityLink($offer, $creator);
    $creatorAffiliateId = integrityCreatorId($creator);

    $this->actingAs($merchant);
    $agreement = app(AffiliateMerchantService::class)->proposeAgreement($merchant, (string) $offer->getKey(), 'declining-creator@example.com', [
        'network_fee_bp' => 300,
    ]);

    $this->actingAs($creator);
    $rejected = app(AffiliateMarketplaceService::class)->rejectAgreement($creatorAffiliateId, (string) $agreement->getKey());

    expect($rejected->status)->toBe(AgreementStatus::Rejected)
        ->and($rejected->rejected_by)->toBe('creator:'.$creatorAffiliateId)
        ->and(app(AffiliateMarketplaceService::class)->agreementForOffer($creatorAffiliateId, (string) $offer->getKey()))->toBeNull()
        ->and(app(AffiliateMarketplaceService::class)->pendingAgreementForOffer($creatorAffiliateId, (string) $offer->getKey()))->toBeNull();
});

test('merchant can withdraw a proposal and terminate and renew accepted terms', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'lifecycle-creator@example.com']);
    $site = integritySite($merchant);
    $offer = integrityOffer($site);
    integrityLink($offer, $creator);
    $creatorAffiliateId = integrityCreatorId($creator);
    $merchants = app(AffiliateMerchantService::class);

    $this->actingAs($merchant);
    $withdrawn = $merchants->proposeAgreement($merchant, (string) $offer->getKey(), 'lifecycle-creator@example.com', ['network_fee_bp' => 100]);
    $merchants->withdrawAgreement($merchant, (string) $offer->getKey(), (string) $withdrawn->getKey());

    expect($withdrawn->fresh()->status)->toBe(AgreementStatus::Rejected);

    $accepted = $merchants->proposeAgreement($merchant, (string) $offer->getKey(), 'lifecycle-creator@example.com', ['network_fee_bp' => 150]);

    $this->actingAs($creator);
    app(AffiliateMarketplaceService::class)->acceptAgreement($creatorAffiliateId, (string) $accepted->getKey());

    $this->actingAs($merchant);
    $merchants->terminateAgreement($merchant, (string) $offer->getKey(), (string) $accepted->getKey(), 'Campaign ended.');

    expect($accepted->fresh()->status)->toBe(AgreementStatus::Terminated)
        ->and($accepted->fresh()->termination_reason)->toBe('Campaign ended.');

    $renewed = $merchants->renewAgreement($merchant, (string) $offer->getKey(), (string) $accepted->getKey());

    expect($renewed->status)->toBe(AgreementStatus::Proposed)
        ->and($renewed->version)->toBe(3)
        ->and($renewed->renewed_from_id)->toBe((string) $accepted->getKey());

    $this->actingAs($creator);
    app(AffiliateMarketplaceService::class)->acceptAgreement($creatorAffiliateId, (string) $renewed->getKey());

    expect($renewed->fresh()->status)->toBe(AgreementStatus::Accepted)
        ->and($accepted->fresh()->status)->toBe(AgreementStatus::Terminated);
});

test('managed program proposals reject commission overrides but accept fee terms', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'managed-creator@example.com']);
    $site = integritySite($merchant);
    $offer = integrityOffer($site, ['managed_program_id' => (string) Str::uuid()]);
    $creatorAffiliateId = integrityCreatorId($creator);
    $merchants = app(AffiliateMerchantService::class);

    $this->actingAs($merchant);

    expect(fn () => $merchants->proposeAgreement($merchant, (string) $offer->getKey(), 'managed-creator@example.com', ['rate_base_bp' => 9000]))
        ->toThrow(ValidationException::class);
    expect(fn () => $merchants->proposeAgreement($merchant, (string) $offer->getKey(), 'managed-creator@example.com', ['currency' => 'USD']))
        ->toThrow(ValidationException::class);
    expect(AffiliateOfferAgreement::query()->withoutOwnerScope()->where('offer_id', $offer->getKey())->count())->toBe(0);

    $agreement = $merchants->proposeAgreement($merchant, (string) $offer->getKey(), 'managed-creator@example.com', [
        'network_fee_bp' => 250,
        'payment_terms_days' => 7,
    ]);

    expect($agreement->status)->toBe(AgreementStatus::Proposed)
        ->and($agreement->rate_base_bp)->toBeNull();

    $this->actingAs($creator);
    app(AffiliateMarketplaceService::class)->acceptAgreement($creatorAffiliateId, (string) $agreement->getKey());

    $terms = app(AffiliateMarketplaceService::class)->agreementForOffer($creatorAffiliateId, (string) $offer->getKey());

    expect($terms)->not->toBeNull()
        ->and($terms->rateBaseBp)->toBeNull()
        ->and($terms->networkFeeBp)->toBe(250);

    $this->actingAs($merchant);
    $renewed = $merchants->renewAgreement($merchant, (string) $offer->getKey(), (string) $agreement->getKey());

    expect($renewed->status)->toBe(AgreementStatus::Proposed)
        ->and($renewed->version)->toBe(2)
        ->and($renewed->rate_base_bp)->toBeNull()
        ->and($renewed->rate_fixed_minor)->toBeNull()
        ->and($renewed->currency)->toBe('MYR')
        ->and($renewed->network_fee_bp)->toBe(250)
        ->and($renewed->renewed_from_id)->toBe((string) $agreement->getKey());
});

test('foreign creator and merchant identifiers cannot act on agreements or read another creator terms', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'owner-creator@example.com']);
    $intruderCreator = User::factory()->create();
    $intruderMerchant = User::factory()->create();
    $site = integritySite($merchant);
    $offer = integrityOffer($site);
    integrityLink($offer, $creator);
    $creatorAffiliateId = integrityCreatorId($creator);
    $intruderAffiliateId = integrityCreatorId($intruderCreator);

    $this->actingAs($merchant);
    $agreement = app(AffiliateMerchantService::class)->proposeAgreement($merchant, (string) $offer->getKey(), 'owner-creator@example.com', ['network_fee_bp' => 100]);

    $this->actingAs($intruderCreator);
    $marketplace = app(AffiliateMarketplaceService::class);

    foreach ([
        fn () => $marketplace->acceptAgreement($intruderAffiliateId, (string) $agreement->getKey()),
        fn () => $marketplace->rejectAgreement($intruderAffiliateId, (string) $agreement->getKey()),
        fn () => $marketplace->agreementForOffer($creatorAffiliateId, (string) $offer->getKey()),
        fn () => $marketplace->pendingAgreementForOffer($creatorAffiliateId, (string) $offer->getKey()),
        fn () => app(AffiliateDashboardService::class)->summary($creatorAffiliateId),
        fn () => app(AffiliateDashboardService::class)->paginateAgreements($creatorAffiliateId),
    ] as $attempt) {
        try {
            $attempt();
            $this->fail('Foreign creator access should be forbidden.');
        } catch (HttpException $exception) {
            expect($exception->getStatusCode())->toBeIn([403, 404]);
        }
    }

    expect($agreement->fresh()->status)->toBe(AgreementStatus::Proposed);

    $this->actingAs($intruderMerchant);
    $merchants = app(AffiliateMerchantService::class);

    foreach ([
        fn () => $merchants->proposeAgreement($intruderMerchant, (string) $offer->getKey(), 'owner-creator@example.com', ['network_fee_bp' => 900]),
        fn () => $merchants->withdrawAgreement($intruderMerchant, (string) $offer->getKey(), (string) $agreement->getKey()),
        fn () => $merchants->terminateAgreement($intruderMerchant, (string) $offer->getKey(), (string) $agreement->getKey()),
        fn () => $merchants->renewAgreement($intruderMerchant, (string) $offer->getKey(), (string) $agreement->getKey()),
    ] as $attempt) {
        try {
            $attempt();
            $this->fail('Foreign merchant access should be forbidden.');
        } catch (HttpException $exception) {
            expect($exception->getStatusCode())->toBe(404);
        }
    }

    expect($agreement->fresh()->status)->toBe(AgreementStatus::Proposed)
        ->and(AffiliateOfferAgreement::query()->withoutOwnerScope()->where('offer_id', $offer->getKey())->count())->toBe(1);
});

test('forged actor references fail closed at the authorizer boundary', function (): void {
    $merchant = User::factory()->create();
    $otherMerchant = User::factory()->create();
    $creator = User::factory()->create();
    $site = integritySite($merchant);
    $offer = integrityOffer($site);
    $creatorAffiliateId = integrityCreatorId($creator);
    $propose = app(ProposeOfferAgreement::class);

    $this->actingAs($merchant);

    expect(fn () => OwnerContext::withOwner($merchant, fn () => $propose->execute((string) $offer->getKey(), $creatorAffiliateId, ['network_fee_bp' => 100], null, 'merchant:'.(string) $otherMerchant->getKey())))
        ->toThrow(AuthorizationException::class);
    expect(fn () => OwnerContext::withOwner($merchant, fn () => $propose->execute((string) $offer->getKey(), $creatorAffiliateId, ['network_fee_bp' => 100], null, 'admin:'.(string) $merchant->getKey())))
        ->toThrow(AuthorizationException::class);
    expect(fn () => OwnerContext::withOwner($merchant, fn () => $propose->execute((string) $offer->getKey(), $creatorAffiliateId, ['network_fee_bp' => 100], null, 'merchant:'.Str::upper((string) $merchant->getKey()))))
        ->toThrow(AuthorizationException::class);
    expect(fn () => OwnerContext::withOwner($merchant, fn () => $propose->execute((string) $offer->getKey(), $creatorAffiliateId, ['network_fee_bp' => 100], null, 'merchant:not-a-uuid')))
        ->toThrow(AuthorizationException::class);
    expect(fn () => OwnerContext::withOwner($merchant, fn () => $propose->execute((string) $offer->getKey(), $creatorAffiliateId, ['network_fee_bp' => 100], null, 'creator:'.$creatorAffiliateId)))
        ->toThrow(AuthorizationException::class);

    $unverified = User::factory()->create(['email_verified_at' => null]);
    $this->actingAs($unverified);

    expect(fn () => $propose->execute((string) $offer->getKey(), $creatorAffiliateId, ['network_fee_bp' => 100], null, 'merchant:'.(string) $unverified->getKey()))
        ->toThrow(AuthorizationException::class);
});

test('unauthenticated agreement proposals fail closed', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create();
    $site = integritySite($merchant);
    $offer = integrityOffer($site);

    expect(fn () => app(ProposeOfferAgreement::class)->execute((string) $offer->getKey(), integrityCreatorId($creator), ['network_fee_bp' => 100], null, 'merchant:'.(string) $merchant->getKey()))
        ->toThrow(AuthorizationException::class);
});

test('cross-role self acceptance and creator termination are denied', function (): void {
    $adminMerchant = User::factory()->create(['is_admin' => true, 'email' => 'admin-merchant@example.com']);
    $creator = User::factory()->create(['email' => 'counterparty-creator@example.com']);
    $site = integritySite($adminMerchant);
    $offer = integrityOffer($site);
    integrityLink($offer, $creator);
    $creatorAffiliateId = integrityCreatorId($creator);

    $this->actingAs($adminMerchant);
    $agreement = app(AffiliateMerchantService::class)->proposeAgreement($adminMerchant, (string) $offer->getKey(), 'counterparty-creator@example.com', ['network_fee_bp' => 100]);

    expect(fn () => OwnerContext::withOwner($adminMerchant, fn () => app(AcceptOfferAgreement::class)->execute((string) $agreement->getKey(), 'admin:'.(string) $adminMerchant->getKey())))
        ->toThrow(AuthorizationException::class);

    $this->actingAs($creator);
    app(AffiliateMarketplaceService::class)->acceptAgreement($creatorAffiliateId, (string) $agreement->getKey());

    expect(fn () => OwnerContext::withOwner($adminMerchant, fn () => app(TerminateOfferAgreement::class)->execute((string) $agreement->getKey(), 'creator attempt', 'creator:'.$creatorAffiliateId)))
        ->toThrow(AuthorizationException::class);

    expect($agreement->fresh()->status)->toBe(AgreementStatus::Accepted);
});

test('a different operator cannot accept on behalf of the counterparty but may propose for an eligible creator', function (): void {
    $merchant = User::factory()->create();
    $operator = User::factory()->create(['is_admin' => true, 'email' => 'operator@example.com']);
    $creator = User::factory()->create(['email' => 'operator-creator@example.com']);
    $site = integritySite($merchant);
    $offer = integrityOffer($site);
    integrityLink($offer, $creator);
    $creatorAffiliateId = integrityCreatorId($creator);

    $this->actingAs($merchant);
    $agreement = app(AffiliateMerchantService::class)->proposeAgreement($merchant, (string) $offer->getKey(), 'operator-creator@example.com', ['network_fee_bp' => 100]);

    $this->actingAs($operator);

    expect(fn () => OwnerContext::withOwner($merchant, fn () => app(AcceptOfferAgreement::class)->execute((string) $agreement->getKey(), 'admin:'.(string) $operator->getKey())))
        ->toThrow(AuthorizationException::class);
    expect(fn () => app(CommercialAgreementAuthorizerContract::class)->assertCanAccept((string) $agreement->getKey(), $agreement->proposed_by, 'admin:'.(string) $operator->getKey()))
        ->toThrow(AuthorizationException::class);

    expect($agreement->fresh()->status)->toBe(AgreementStatus::Proposed);

    $operatorAgreement = OwnerContext::withOwner($merchant, fn (): AffiliateOfferAgreement => app(ProposeOfferAgreement::class)->execute(
        (string) $offer->getKey(),
        $creatorAffiliateId,
        ['network_fee_bp' => 125],
        null,
        'admin:'.(string) $operator->getKey(),
    ));

    expect($operatorAgreement->status)->toBe(AgreementStatus::Proposed)
        ->and($operatorAgreement->proposed_by)->toBe('admin:'.(string) $operator->getKey());

    expect(fn () => OwnerContext::withOwner($merchant, fn () => app(ProposeOfferAgreement::class)->execute(
        (string) $offer->getKey(),
        (string) Str::uuid(),
        ['network_fee_bp' => 125],
        null,
        'admin:'.(string) $operator->getKey(),
    )))->toThrow(AuthorizationException::class);

    expect(AffiliateOfferAgreement::query()->withoutOwnerScope()->where('offer_id', $offer->getKey())->count())->toBe(2);

    $this->actingAs($creator);
    app(AffiliateMarketplaceService::class)->acceptAgreement($creatorAffiliateId, (string) $operatorAgreement->getKey());

    expect($operatorAgreement->fresh()->status)->toBe(AgreementStatus::Accepted);
});

test('mounted offer page cannot accept an agreement for another offer or a malformed agreement id', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'mounted-creator@example.com']);
    $site = integritySite($merchant);
    $offer = integrityOffer($site, ['name' => 'Mounted Offer']);
    $otherOffer = integrityOffer($site, ['name' => 'Other Offer']);
    integrityLink($offer, $creator);
    integrityLink($otherOffer, $creator);

    $this->actingAs($merchant);
    $agreement = app(AffiliateMerchantService::class)->proposeAgreement($merchant, (string) $offer->getKey(), 'mounted-creator@example.com', ['network_fee_bp' => 100]);
    $otherAgreement = app(AffiliateMerchantService::class)->proposeAgreement($merchant, (string) $otherOffer->getKey(), 'mounted-creator@example.com', ['network_fee_bp' => 100]);

    $this->actingAs($creator);
    $component = Livewire::actingAs($creator)
        ->test(MarketplaceOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->call('acceptAgreement', (string) $otherAgreement->getKey())
        ->assertSee('not available')
        ->call('acceptAgreement', 'not-a-uuid')
        ->assertSee('not available')
        ->call('acceptAgreement', Str::upper((string) $otherAgreement->getKey()))
        ->assertSee('not available');

    expect($otherAgreement->fresh()->status)->toBe(AgreementStatus::Proposed)
        ->and($agreement->fresh()->status)->toBe(AgreementStatus::Proposed);

    $component->call('acceptAgreement', (string) $agreement->getKey())
        ->assertSee('Agreement accepted');

    expect($agreement->fresh()->status)->toBe(AgreementStatus::Accepted);
});

test('private invite offers resolve agreement reads and acceptance through the invitation token', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'invite-creator@example.com']);
    $site = integritySite($merchant);
    $offer = integrityOffer($site, ['name' => 'Invite Only Offer', 'visibility' => 'private']);
    $creatorAffiliateId = integrityCreatorId($creator);

    $invitation = OwnerContext::withOwner($merchant, fn (): AffiliateOfferInvitation => AffiliateOfferInvitation::factory()
        ->forOffer($offer)
        ->create(['affiliate_id' => null, 'auto_approve' => true]));

    $this->actingAs($merchant);
    $agreement = app(AffiliateMerchantService::class)->proposeAgreement($merchant, (string) $offer->getKey(), 'invite-creator@example.com', ['network_fee_bp' => 100]);

    $this->actingAs($creator);
    $marketplace = app(AffiliateMarketplaceService::class);

    expect(fn () => $marketplace->pendingAgreementForOffer($creatorAffiliateId, (string) $offer->getKey()))
        ->toThrow(HttpException::class);

    expect($marketplace->pendingAgreementForOffer($creatorAffiliateId, (string) $offer->getKey(), (string) $invitation->token)?->getKey())->toBe($agreement->getKey())
        ->and($marketplace->agreementForOffer($creatorAffiliateId, (string) $offer->getKey(), (string) $invitation->token))->toBeNull();

    Livewire::withQueryParams(['invite' => (string) $invitation->token])
        ->actingAs($creator)
        ->test(MarketplaceOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->assertSee('Private terms proposed for you')
        ->call('acceptAgreement', (string) $agreement->getKey())
        ->assertSee('Agreement accepted');

    expect($agreement->fresh()->status)->toBe(AgreementStatus::Accepted);
});

test('future-effective accepted terms are not presented as active', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'future-creator@example.com']);
    $site = integritySite($merchant);
    $offer = integrityOffer($site, ['name' => 'Future Terms Offer']);
    integrityLink($offer, $creator);
    $creatorAffiliateId = integrityCreatorId($creator);

    $startsAt = CarbonImmutable::now()->addDay();

    $this->actingAs($merchant);
    $agreement = app(AffiliateMerchantService::class)->proposeAgreement($merchant, (string) $offer->getKey(), 'future-creator@example.com', [
        'network_fee_bp' => 100,
        'starts_at' => $startsAt->toIso8601String(),
    ]);

    $this->actingAs($creator);
    app(AffiliateMarketplaceService::class)->acceptAgreement($creatorAffiliateId, (string) $agreement->getKey());

    expect($agreement->fresh()->status)->toBe(AgreementStatus::Accepted)
        ->and(app(AffiliateMarketplaceService::class)->agreementForOffer($creatorAffiliateId, (string) $offer->getKey()))->toBeNull();

    $this->actingAs($creator)->get('/affiliate')
        ->assertOk()
        ->assertSee('Agreed terms start')
        ->assertDontSee('Active agreed terms');
});

test('creator cannot accept terms proposed by their own principal reference', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create();
    $site = integritySite($merchant);
    $offer = integrityOffer($site);
    $creatorAffiliateId = integrityCreatorId($creator);

    $agreement = OwnerContext::withOwner($merchant, fn (): AffiliateOfferAgreement => AffiliateOfferAgreementFactory::new()
        ->forOffer($offer)
        ->create([
            'affiliate_id' => $creatorAffiliateId,
            'proposed_by' => 'creator:'.$creatorAffiliateId,
            'status' => AgreementStatus::Proposed,
        ]));

    $this->actingAs($creator);

    expect(fn () => app(AffiliateMarketplaceService::class)->acceptAgreement($creatorAffiliateId, (string) $agreement->getKey()))
        ->toThrow(AuthorizationException::class);

    expect($agreement->fresh()->status)->toBe(AgreementStatus::Proposed);
});

test('offer page stays bound to the locked offer and only the counterparty creator can accept', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'page-creator@example.com']);
    $otherCreator = User::factory()->create(['email' => 'page-other@example.com']);
    $site = integritySite($merchant);
    $offer = integrityOffer($site, ['name' => 'Locked integrity offer']);
    $foreignOffer = integrityOffer($site, ['name' => 'Foreign integrity offer']);
    integrityLink($offer, $creator);
    integrityCreatorId($otherCreator);
    $creatorAffiliateId = integrityCreatorId($creator);

    $this->actingAs($merchant);
    $agreement = app(AffiliateMerchantService::class)->proposeAgreement($merchant, (string) $offer->getKey(), 'page-creator@example.com', ['network_fee_bp' => 100]);
    $foreignAgreement = app(AffiliateMerchantService::class)->proposeAgreement($merchant, (string) $foreignOffer->getKey(), 'page-other@example.com', ['network_fee_bp' => 100]);

    $this->actingAs($creator);
    $component = Livewire::actingAs($creator)
        ->test(MarketplaceOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->assertSee('Private terms proposed for you')
        ->call('acceptAgreement', (string) $foreignAgreement->getKey())
        ->assertSee('not available');

    expect($foreignAgreement->fresh()->status)->toBe(AgreementStatus::Proposed)
        ->and($agreement->fresh()->status)->toBe(AgreementStatus::Proposed);

    $component->call('acceptAgreement', (string) $agreement->getKey())
        ->assertSee('Agreement accepted');

    expect($agreement->fresh()->status)->toBe(AgreementStatus::Accepted);

    $this->actingAs($otherCreator);
    Livewire::actingAs($otherCreator)
        ->test(MarketplaceOfferPage::class, ['offer' => (string) $foreignOffer->getKey()])
        ->call('applyToOffer', (string) $offer->getKey());

    expect(AffiliateOfferApplication::query()->withoutOwnerScope()->where('offer_id', $foreignOffer->getKey())->where('affiliate_id', integrityCreatorId($otherCreator))->exists())->toBeTrue()
        ->and(AffiliateOfferApplication::query()->withoutOwnerScope()->where('offer_id', $offer->getKey())->where('affiliate_id', integrityCreatorId($otherCreator))->exists())->toBeFalse();
});

test('merchant agreement dates are interpreted in the display timezone and bounds are enforced', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'timezone-creator@example.com']);
    $site = integritySite($merchant);
    $offer = integrityOffer($site);
    integrityCreatorId($creator);
    $this->actingAs($merchant);

    $startsAt = CarbonImmutable::now(config('app.display_timezone'))->addDay()->setTime(9, 0);
    $endsAt = $startsAt->setTime(18, 0);

    Livewire::actingAs($merchant)
        ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->set('agreement_affiliate_email', 'timezone-creator@example.com')
        ->set('agreement_starts_at', $startsAt->format('Y-m-d\TH:i'))
        ->set('agreement_ends_at', $endsAt->format('Y-m-d\TH:i'))
        ->call('proposeAgreement')
        ->assertSee('Agreement terms proposed');

    $agreement = AffiliateOfferAgreement::query()->withoutOwnerScope()->where('offer_id', $offer->getKey())->firstOrFail();

    expect($agreement->starts_at)->not->toBeNull()
        ->and($agreement->starts_at->utc()->format('Y-m-d H:i'))->toBe($startsAt->copy()->utc()->format('Y-m-d H:i'))
        ->and($agreement->ends_at)->not->toBeNull()
        ->and($agreement->ends_at->utc()->format('Y-m-d H:i'))->toBe($endsAt->copy()->utc()->format('Y-m-d H:i'));

    Livewire::actingAs($merchant)
        ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->set('agreement_affiliate_email', 'timezone-creator@example.com')
        ->set('agreement_starts_at', $endsAt->format('Y-m-d\TH:i'))
        ->set('agreement_ends_at', $startsAt->format('Y-m-d\TH:i'))
        ->call('proposeAgreement')
        ->assertSee('Agreement expiry must be after its effective start');

    expect(AffiliateOfferAgreement::query()->withoutOwnerScope()->where('offer_id', $offer->getKey())->count())->toBe(1);
});

test('merchant page rejects forged managed commission overrides visibly', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'managed-page@example.com']);
    $site = integritySite($merchant);
    $offer = integrityOffer($site, ['managed_program_id' => (string) Str::uuid()]);
    integrityCreatorId($creator);
    $this->actingAs($merchant);

    Livewire::actingAs($merchant)
        ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->assertSee('Managed program offer')
        ->set('agreement_affiliate_email', 'managed-page@example.com')
        ->set('agreement_rate_base_bp', '9000')
        ->call('proposeAgreement')
        ->assertSee('Managed commission terms');

    expect(AffiliateOfferAgreement::query()->withoutOwnerScope()->where('offer_id', $offer->getKey())->count())->toBe(0);
});

test('funding reservations gate conversions, roll back on failure, and stay single on replay', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create();
    $site = integritySite($merchant, ['prepaid_balance_minor' => 100, 'budget_currency' => 'MYR']);
    $offer = integrityOffer($site);
    $link = integrityLink($offer, $creator);

    expect(fn () => integrityLeg($link, $creator, 10000, 'FUNDING-SHORT-1'))->toThrow(CapExceededException::class);

    expect(NetworkConversionLeg::query()->withoutGlobalScopes()->where('external_reference', 'FUNDING-SHORT-1')->exists())->toBeFalse()
        ->and(MerchantFundingReservation::query()->withoutOwnerScope()->where('site_id', $site->getKey())->count())->toBe(0)
        ->and((int) $site->fresh()->prepaid_balance_minor)->toBe(100);

    $exposureSite = integritySite($merchant, ['exposure_limit_minor' => 500]);
    $exposureOffer = integrityOffer($exposureSite);
    $exposureLink = integrityLink($exposureOffer, $creator);

    expect(fn () => integrityLeg($exposureLink, $creator, 10000, 'FUNDING-EXPOSURE-1'))->toThrow(CapExceededException::class);

    expect(NetworkConversionLeg::query()->withoutGlobalScopes()->where('external_reference', 'FUNDING-EXPOSURE-1')->exists())->toBeFalse()
        ->and(MerchantFundingReservation::query()->withoutOwnerScope()->where('site_id', $exposureSite->getKey())->count())->toBe(0);

    $fundedSite = integritySite($merchant);
    $fundedOffer = integrityOffer($fundedSite);
    $fundedLink = integrityLink($fundedOffer, $creator);

    $leg = integrityLeg($fundedLink, $creator, 10000, 'FUNDING-OK-1');
    $replayed = integrityLeg($fundedLink, $creator, 10000, 'FUNDING-OK-1');

    expect($replayed->getKey())->toBe($leg->getKey())
        ->and(MerchantFundingReservation::query()->withoutOwnerScope()->where('leg_id', $leg->getKey())->count())->toBe(1)
        ->and(NetworkConversionLeg::query()->withoutGlobalScopes()->where('external_reference', 'FUNDING-OK-1')->count())->toBe(1);
});

test('creator earnings evidence comes from the native statement and payments stay fail-closed without a verifier', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create();
    $site = integritySite($merchant);
    $offer = integrityOffer($site);
    $link = integrityLink($offer, $creator);
    $creatorAffiliateId = integrityCreatorId($creator);
    $leg = integrityLeg($link, $creator, 10000, 'EVIDENCE-1');

    $this->actingAs($creator);
    $dashboard = app(AffiliateDashboardService::class);
    $statement = OwnerContext::withOwner($creator, fn () => app(CreatorCommercialSummaryQuery::class)->statementForPeriod(
        $creatorAffiliateId,
        'MYR',
        CarbonImmutable::now()->subDay()->startOfDay(),
        CarbonImmutable::now()->addDay()->startOfDay(),
    ));

    expect($statement->earnedMinor)->toBe(10000)
        ->and($statement->verifiedPaidInPeriodMinor)->toBe(0)
        ->and($statement->closingOutstandingMinor)->toBe(10000)
        ->and($statement->obligations)->toHaveCount(1);

    $summary = $dashboard->summary($creatorAffiliateId);

    expect($summary['verified_paid_earnings'])->toBe('RM 0.00')
        ->and($summary['earnings_outstanding'])->toBe('RM 100.00')
        ->and($summary['paid_evidence_unknown'])->toBeFalse();

    $this->actingAs($merchant);

    expect(fn () => OwnerContext::withOwner($merchant, fn () => app(RecordCreatorPayment::class)->execute((string) $leg->getKey(), 'MANUAL-REFERENCE')))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => OwnerContext::withOwner($merchant, fn () => app(RecordMerchantFundingDeposit::class)->execute((string) $site->getKey(), 'MANUAL-DEPOSIT')))
        ->toThrow(InvalidArgumentException::class);
});

test('merchant health check records native signals without financial effects', function (): void {
    $merchant = User::factory()->create();
    $site = integritySite($merchant);
    $this->actingAs($merchant);

    Livewire::actingAs($merchant)
        ->test(MerchantSitePage::class, ['site' => (string) $site->getKey()])
        ->assertSee('Integration health')
        ->assertSee('Never run')
        ->call('runHealthCheck')
        ->assertSee('Integration health check passed');

    $health = app(AffiliateMerchantService::class)->integrationHealthForSite($merchant, $site);

    expect($health['last_check_status'])->toBe('passed')
        ->and($health['last_test_event_at'])->not->toBeNull()
        ->and(NetworkConversionLeg::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(IntegrationHealthSignal::query()->withoutOwnerScope()->where('site_id', $site->getKey())->count())->toBeGreaterThan(0);

    $intruder = User::factory()->create();
    $this->actingAs($intruder);

    foreach ([
        fn () => app(AffiliateMerchantService::class)->fundingForSite($intruder, $site),
        fn () => app(AffiliateMerchantService::class)->integrationHealthForSite($intruder, $site),
        fn () => app(AffiliateMerchantService::class)->runIntegrationHealth($intruder, $site),
    ] as $attempt) {
        try {
            $attempt();
            $this->fail('Foreign merchant health access should be forbidden.');
        } catch (HttpException $exception) {
            expect($exception->getStatusCode())->toBe(404);
        }
    }
});

test('merchant agreement actions reject malformed and non-canonical agreement ids before lookup', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'malformed-merchant@example.com']);
    $site = integritySite($merchant);
    $offer = integrityOffer($site);
    integrityLink($offer, $creator);

    $this->actingAs($merchant);
    $agreement = app(AffiliateMerchantService::class)->proposeAgreement($merchant, (string) $offer->getKey(), 'malformed-merchant@example.com', ['network_fee_bp' => 100]);
    $service = app(AffiliateMerchantService::class);

    foreach (['not-a-uuid', Str::upper((string) $agreement->getKey())] as $malformedId) {
        foreach ([
            fn () => $service->withdrawAgreement($merchant, (string) $offer->getKey(), $malformedId),
            fn () => $service->terminateAgreement($merchant, (string) $offer->getKey(), $malformedId),
            fn () => $service->renewAgreement($merchant, (string) $offer->getKey(), $malformedId),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Malformed agreement id should be rejected as not found.');
            } catch (HttpException $exception) {
                expect($exception->getStatusCode())->toBe(404);
            }
        }
    }

    Livewire::actingAs($merchant)
        ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->call('withdrawAgreement', 'not-a-uuid')
        ->assertSee('not available')
        ->call('terminateAgreement', Str::upper((string) $agreement->getKey()))
        ->assertSee('not available');

    expect($agreement->fresh()->status)->toBe(AgreementStatus::Proposed);
});

test('principal guards reject malformed affiliate ids before resolver lookup even for admins', function (): void {
    $admin = User::factory()->create(['is_admin' => true]);
    $merchant = User::factory()->create();
    $creator = User::factory()->create();
    $site = integritySite($merchant);
    $offer = integrityOffer($site);
    $creatorAffiliateId = integrityCreatorId($creator);

    $this->actingAs($admin);
    $dashboard = app(AffiliateDashboardService::class);
    $marketplace = app(AffiliateMarketplaceService::class);

    foreach ([
        fn () => $dashboard->summary('not-a-uuid'),
        fn () => $dashboard->clicksTrend(Str::upper($creatorAffiliateId)),
        fn () => $marketplace->pendingAgreementForOffer('not-a-uuid', (string) $offer->getKey()),
        fn () => $marketplace->agreementForOffer(Str::upper($creatorAffiliateId), (string) $offer->getKey()),
    ] as $attempt) {
        try {
            $attempt();
            $this->fail('Malformed affiliate id should be rejected before any resolver lookup.');
        } catch (HttpException $exception) {
            expect($exception->getStatusCode())->toBe(403);
        }
    }
});

test('dashboard principal cache does not survive an auth principal change on the same instance', function (): void {
    $creatorA = User::factory()->create();
    $creatorB = User::factory()->create();
    $affiliateIdA = integrityCreatorId($creatorA);
    integrityCreatorId($creatorB);

    $dashboard = app(AffiliateDashboardService::class);

    $this->actingAs($creatorA);
    expect(OwnerContext::withOwner($creatorA, fn (): array => $dashboard->summary($affiliateIdA))['clicks'])->toBe(0);

    $this->actingAs($creatorB);

    try {
        OwnerContext::withOwner($creatorB, fn (): array => $dashboard->summary($affiliateIdA));
        $this->fail('A different session principal must not reuse the cached resolution.');
    } catch (HttpException $exception) {
        expect($exception->getStatusCode())->toBe(403);
    }

    $this->actingAs($creatorA);
    expect(OwnerContext::withOwner($creatorA, fn (): array => $dashboard->summary($affiliateIdA))['clicks'])->toBe(0);
});

test('funding and health service paths require the trusted session principal', function (): void {
    $merchant = User::factory()->create();
    $otherVerified = User::factory()->create();
    $site = integritySite($merchant);
    $service = app(AffiliateMerchantService::class);

    $this->actingAs($merchant);

    foreach ([
        fn () => $service->fundingForSite($otherVerified, $site),
        fn () => $service->integrationHealthForSite($otherVerified, $site),
        fn () => $service->runIntegrationHealth($otherVerified, $site),
    ] as $attempt) {
        try {
            $attempt();
            $this->fail('A caller-supplied user record must not substitute for the session principal.');
        } catch (HttpException $exception) {
            expect($exception->getStatusCode())->toBe(403);
        }
    }

    expect($service->fundingForSite($merchant, $site)['summaries'])->toBeArray();

    auth()->logout();

    try {
        $service->fundingForSite($merchant, $site);
        $this->fail('Unauthenticated funding reads should be forbidden.');
    } catch (HttpException $exception) {
        expect($exception->getStatusCode())->toBe(403);
    }
});

test('dashboard targeted review accepts private and unlisted proposals without granting offer access', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'targeted-creator@example.com']);
    $stranger = User::factory()->create();
    $site = integritySite($merchant);
    $privateOffer = integrityOffer($site, ['name' => 'Private Targeted Offer', 'visibility' => 'private']);
    $unlistedOffer = integrityOffer($site, ['name' => 'Unlisted Targeted Offer', 'visibility' => 'unlisted']);
    $creatorAffiliateId = integrityCreatorId($creator);
    $merchants = app(AffiliateMerchantService::class);

    $this->actingAs($merchant);
    $privateAgreement = $merchants->proposeAgreement($merchant, (string) $privateOffer->getKey(), 'targeted-creator@example.com', ['rate_base_bp' => 1800, 'network_fee_bp' => 100]);
    $unlistedAgreement = $merchants->proposeAgreement($merchant, (string) $unlistedOffer->getKey(), 'targeted-creator@example.com', ['network_fee_bp' => 150]);

    Livewire::actingAs($stranger)
        ->test(AffiliateDashboardPage::class)
        ->call('acceptAgreement', (string) $privateAgreement->getKey())
        ->assertSee('not available');

    expect($privateAgreement->fresh()->status)->toBe(AgreementStatus::Proposed);

    $this->actingAs($creator)->get(route('marketplace.offers.show', $privateOffer->getKey()))->assertNotFound();

    Livewire::actingAs($creator)
        ->test(AffiliateDashboardPage::class)
        ->assertSee('Private Targeted Offer')
        ->assertSee('Unlisted Targeted Offer')
        ->assertSee('Awaiting your decision')
        ->call('acceptAgreement', (string) $privateAgreement->getKey())
        ->assertSee('Agreement accepted')
        ->call('acceptAgreement', (string) $unlistedAgreement->getKey())
        ->assertSee('Agreement accepted');

    expect($privateAgreement->fresh()->status)->toBe(AgreementStatus::Accepted)
        ->and($unlistedAgreement->fresh()->status)->toBe(AgreementStatus::Accepted);

    $this->actingAs($creator)->get(route('marketplace.offers.show', $privateOffer->getKey()))->assertNotFound();

    expect(AffiliateOfferApplication::query()->withoutOwnerScope()->where('affiliate_id', $creatorAffiliateId)->count())->toBe(0)
        ->and(AffiliateOfferLink::query()->withoutOwnerScope()->where('affiliate_id', $creatorAffiliateId)->count())->toBe(0);
});

test('acceptance and decline messages reflect effective timing and surviving prior terms', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'wording-creator@example.com']);
    $site = integritySite($merchant);
    $futureOffer = integrityOffer($site, ['name' => 'Future Wording Offer']);
    $renewalOffer = integrityOffer($site, ['name' => 'Renewal Wording Offer']);
    integrityLink($futureOffer, $creator);
    integrityLink($renewalOffer, $creator);
    $creatorAffiliateId = integrityCreatorId($creator);
    $merchants = app(AffiliateMerchantService::class);
    $marketplace = app(AffiliateMarketplaceService::class);

    $this->actingAs($merchant);
    $futureAgreement = $merchants->proposeAgreement($merchant, (string) $futureOffer->getKey(), 'wording-creator@example.com', [
        'network_fee_bp' => 100,
        'starts_at' => CarbonImmutable::now()->addDay()->toIso8601String(),
    ]);
    $priorAgreement = $merchants->proposeAgreement($merchant, (string) $renewalOffer->getKey(), 'wording-creator@example.com', ['network_fee_bp' => 150]);

    $this->actingAs($creator);
    app(AffiliateMarketplaceService::class)->acceptTargetedAgreement($creatorAffiliateId, (string) $priorAgreement->getKey());

    $this->actingAs($merchant);
    $renewalAgreement = $merchants->renewAgreement($merchant, (string) $renewalOffer->getKey(), (string) $priorAgreement->getKey());

    $this->actingAs($creator);
    Livewire::actingAs($creator)
        ->test(AffiliateDashboardPage::class)
        ->call('acceptAgreement', (string) $futureAgreement->getKey())
        ->assertSee('take effect on')
        ->assertDontSee('now apply')
        ->call('rejectAgreement', (string) $renewalAgreement->getKey())
        ->assertSee('Your current terms for this offer are unchanged')
        ->assertDontSee('standard offer rate');

    expect($futureAgreement->fresh()->status)->toBe(AgreementStatus::Accepted)
        ->and($priorAgreement->fresh()->status)->toBe(AgreementStatus::Accepted)
        ->and($renewalAgreement->fresh()->status)->toBe(AgreementStatus::Rejected);

    $terms = $marketplace->agreementForOffer($creatorAffiliateId, (string) $renewalOffer->getKey());

    expect($terms)->not->toBeNull()
        ->and($terms->agreementId)->toBe((string) $priorAgreement->getKey())
        ->and($terms->networkFeeBp)->toBe(150);
});

test('full native agreement terms are visible before acceptance on dashboard marketplace and merchant history', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'full-terms-creator@example.com']);
    $site = integritySite($merchant);
    $offer = integrityOffer($site, ['name' => 'Full Terms Offer']);
    integrityLink($offer, $creator);

    $startsAt = CarbonImmutable::now()->addDay()->startOfDay();
    $endsAt = $startsAt->addDays(30);

    $this->actingAs($merchant);
    $agreement = app(AffiliateMerchantService::class)->proposeAgreement($merchant, (string) $offer->getKey(), 'full-terms-creator@example.com', [
        'rate_base_bp' => 1500,
        'rate_fixed_minor' => 500,
        'network_fee_bp' => 200,
        'currency' => 'MYR',
        'volume_tiers' => [
            ['min_volume_minor' => 100000, 'rate_bp' => 2000],
            ['min_volume_minor' => 500000, 'rate_bp' => 2500, 'currency' => 'MYR'],
        ],
        'settlement_operator' => 'affiliate-ledger',
        'settlement_responsibility' => 'network',
        'payment_terms_days' => 0,
        'starts_at' => $startsAt->toIso8601String(),
        'ends_at' => $endsAt->toIso8601String(),
        'notes' => 'Launch terms',
    ]);

    expect($agreement->status)->toBe(AgreementStatus::Proposed)
        ->and($agreement->rate_base_bp)->toBe(1500)
        ->and($agreement->rate_fixed_minor)->toBe(500)
        ->and($agreement->volume_tiers)->toHaveCount(2);

    $materialTerms = [
        'Base rate:', '15.00%', 'Fixed rate:', 'RM 5.00', 'Volume tier:',
        'RM 1,000.00', '20.00%', 'RM 5,000.00', '25.00%', 'Currency:', 'MYR',
        'Network fee:', '2.00%', 'Settlement operator:', 'Affiliate ledger',
        'Network pays you', 'Payment terms:', '0 days',
        'Effective from:', $startsAt->copy()->setTimezone(config('app.display_timezone'))->format('j M Y, H:i T'),
        'Expires:', $endsAt->copy()->setTimezone(config('app.display_timezone'))->format('j M Y, H:i T'),
        'Notes:', 'Launch terms',
    ];

    $this->actingAs($creator)->get('/affiliate')
        ->assertOk()
        ->assertSee('Full Terms Offer');

    foreach ($materialTerms as $term) {
        $this->actingAs($creator)->get('/affiliate')->assertSee($term);
    }

    Livewire::actingAs($creator)
        ->test(MarketplaceOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->assertSee('Private terms proposed for you');

    foreach (['Base rate:', '15.00%', 'Fixed rate:', 'RM 5.00', 'Volume tier:', 'Affiliate ledger', 'Network pays you', '0 days', 'Launch terms'] as $term) {
        Livewire::actingAs($creator)
            ->test(MarketplaceOfferPage::class, ['offer' => (string) $offer->getKey()])
            ->assertSee($term);
    }

    Livewire::actingAs($merchant)
        ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->assertSee('Base rate:')
        ->assertSee('Volume tier:')
        ->assertSee('Affiliate ledger')
        ->assertSee('Network settles')
        ->assertSee('0 days');

    expect($agreement->fresh()->status)->toBe(AgreementStatus::Proposed);

    $this->actingAs($creator);
    Livewire::actingAs($creator)
        ->test(AffiliateDashboardPage::class)
        ->call('acceptAgreement', (string) $agreement->getKey())
        ->assertSee('take effect on');

    expect($agreement->fresh()->status)->toBe(AgreementStatus::Accepted);
});

test('managed agreement terms explicitly show program-managed rates with no overrides', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'managed-terms-creator@example.com']);
    $site = integritySite($merchant);
    $offer = integrityOffer($site, ['name' => 'Managed Terms Offer', 'managed_program_id' => (string) Str::uuid()]);
    integrityCreatorId($creator);

    $this->actingAs($merchant);
    $agreement = app(AffiliateMerchantService::class)->proposeAgreement($merchant, (string) $offer->getKey(), 'managed-terms-creator@example.com', [
        'network_fee_bp' => 250,
        'payment_terms_days' => 7,
    ]);

    expect($agreement->rate_base_bp)->toBeNull()
        ->and($agreement->rate_fixed_minor)->toBeNull()
        ->and($agreement->volume_tiers)->toBeNull();

    $this->actingAs($creator)->get('/affiliate')
        ->assertOk()
        ->assertSee('Managed Terms Offer')
        ->assertSee('managed by the affiliate program')
        ->assertSee('2.50%')
        ->assertSee('7 days')
        ->assertDontSee('inherits the offer rate');

    Livewire::actingAs($merchant)
        ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->assertSee('managed by the affiliate program')
        ->assertDontSee('inherits the offer rate');
});

test('expired proposals are labelled expired hide accept decline safely and stale accepts fail specifically', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'expired-creator@example.com']);
    $boundaryCreator = User::factory()->create();
    $site = integritySite($merchant);
    $publicOffer = integrityOffer($site, ['name' => 'Expiring Public Offer']);
    $privateOffer = integrityOffer($site, ['name' => 'Expiring Private Offer', 'visibility' => 'private']);
    integrityLink($publicOffer, $creator);
    $creatorAffiliateId = integrityCreatorId($creator);
    $boundaryAffiliateId = integrityCreatorId($boundaryCreator);
    $merchants = app(AffiliateMerchantService::class);
    $dashboardService = app(AffiliateDashboardService::class);

    $boundaryStart = CarbonImmutable::now()->addDay()->setTime(9, 0);
    $boundaryExpired = OwnerContext::withOwner($merchant, fn (): AffiliateOfferAgreement => AffiliateOfferAgreementFactory::new()
        ->forOffer($publicOffer)
        ->create(['affiliate_id' => $boundaryAffiliateId, 'starts_at' => $boundaryStart, 'ends_at' => $boundaryStart]));
    $boundaryValid = OwnerContext::withOwner($merchant, fn (): AffiliateOfferAgreement => AffiliateOfferAgreementFactory::new()
        ->forOffer($publicOffer)
        ->create(['affiliate_id' => $boundaryAffiliateId, 'version' => 2, 'starts_at' => $boundaryStart, 'ends_at' => $boundaryStart->addSecond()]));

    expect($dashboardService->agreementAcceptanceExpired($boundaryExpired))->toBeTrue()
        ->and($dashboardService->agreementAcceptanceExpired($boundaryValid))->toBeFalse();

    $expiresSoon = CarbonImmutable::now()->addHours(2)->toIso8601String();

    $this->actingAs($merchant);
    $publicAgreement = $merchants->proposeAgreement($merchant, (string) $publicOffer->getKey(), 'expired-creator@example.com', ['network_fee_bp' => 100, 'ends_at' => $expiresSoon]);
    $publicRenewal = $merchants->proposeAgreement($merchant, (string) $publicOffer->getKey(), 'expired-creator@example.com', ['network_fee_bp' => 150, 'ends_at' => $expiresSoon]);
    $privateAgreement = $merchants->proposeAgreement($merchant, (string) $privateOffer->getKey(), 'expired-creator@example.com', ['network_fee_bp' => 100, 'ends_at' => $expiresSoon]);

    $this->travel(3)->hours();

    $this->actingAs($creator)->get('/affiliate')
        ->assertOk()
        ->assertSee('Expired proposal')
        ->assertSee('can no longer be accepted')
        ->assertDontSee('Accept terms')
        ->assertDontSee('on acceptance');

    Livewire::actingAs($creator)
        ->test(AffiliateDashboardPage::class)
        ->call('acceptAgreement', (string) $publicAgreement->getKey())
        ->assertSee('have expired and can no longer be accepted');

    expect($publicAgreement->fresh()->status)->toBe(AgreementStatus::Proposed);

    Livewire::actingAs($creator)
        ->test(MarketplaceOfferPage::class, ['offer' => (string) $publicOffer->getKey()])
        ->assertSee('can no longer be accepted')
        ->assertDontSee('Accept these terms')
        ->assertDontSee('on acceptance')
        ->call('rejectAgreement', (string) $publicRenewal->getKey())
        ->assertSee('Your current terms for this offer are unchanged');

    expect($publicRenewal->fresh()->status)->toBe(AgreementStatus::Rejected);

    Livewire::actingAs($creator)
        ->test(AffiliateDashboardPage::class)
        ->call('rejectAgreement', (string) $privateAgreement->getKey())
        ->assertSee('Your current terms for this offer are unchanged');

    expect($privateAgreement->fresh()->status)->toBe(AgreementStatus::Rejected);

    $this->actingAs($creator)->get(route('marketplace.offers.show', $privateOffer->getKey()))->assertNotFound();

    expect($creatorAffiliateId)->not->toBeEmpty();
});

test('merchant proposal feedback reflects future starts and already-expired terms', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'merchant-message-creator@example.com']);
    $site = integritySite($merchant);
    $offer = integrityOffer($site);
    integrityCreatorId($creator);
    $this->actingAs($merchant);

    $startsAt = CarbonImmutable::now(config('app.display_timezone'))->addDay()->setTime(9, 0);
    $endsAt = $startsAt->addDays(30)->setTime(18, 0);

    Livewire::actingAs($merchant)
        ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->set('agreement_affiliate_email', 'merchant-message-creator@example.com')
        ->set('agreement_starts_at', $startsAt->format('Y-m-d\TH:i'))
        ->set('agreement_ends_at', $endsAt->format('Y-m-d\TH:i'))
        ->call('proposeAgreement')
        ->assertSee('Agreement terms proposed. They take effect no earlier than')
        ->assertSee($startsAt->format('j M Y, H:i T'));

    $pastStart = CarbonImmutable::now(config('app.display_timezone'))->subDay()->setTime(9, 0);
    $pastEnd = $pastStart->setTime(18, 0);

    Livewire::actingAs($merchant)
        ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->set('agreement_affiliate_email', 'merchant-message-creator@example.com')
        ->set('agreement_starts_at', $pastStart->format('Y-m-d\TH:i'))
        ->set('agreement_ends_at', $pastEnd->format('Y-m-d\TH:i'))
        ->call('proposeAgreement')
        ->assertSee('Agreement terms proposed. These terms have already expired and cannot be accepted.')
        ->assertDontSee('on acceptance');

    expect(AffiliateOfferAgreement::query()->withoutOwnerScope()->where('offer_id', $offer->getKey())->where('status', AgreementStatus::Proposed)->count())->toBe(2);
});

test('future successor supersedes predecessor only at its effective start and stale terminate is guarded', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'successor-creator@example.com']);
    $site = integritySite($merchant);
    $offer = integrityOffer($site, ['name' => 'Successor Offer']);
    integrityLink($offer, $creator);
    $creatorAffiliateId = integrityCreatorId($creator);
    $merchants = app(AffiliateMerchantService::class);
    $marketplace = app(AffiliateMarketplaceService::class);

    $this->actingAs($merchant);
    $priors = $merchants->proposeAgreement($merchant, (string) $offer->getKey(), 'successor-creator@example.com', ['network_fee_bp' => 100]);

    $this->actingAs($creator);
    $marketplace->acceptTargetedAgreement($creatorAffiliateId, (string) $priors->getKey());

    $successorStart = CarbonImmutable::now()->addDays(2)->startOfDay();

    $this->actingAs($merchant);
    $successor = $merchants->renewAgreement($merchant, (string) $offer->getKey(), (string) $priors->getKey(), [
        'starts_at' => $successorStart->toIso8601String(),
    ]);

    $this->actingAs($creator);
    $marketplace->acceptTargetedAgreement($creatorAffiliateId, (string) $successor->getKey());

    expect($priors->fresh()->status->value)->toBe('accepted')
        ->and($priors->fresh()->superseded_by_id)->toBe((string) $successor->getKey())
        ->and($successor->fresh()->status)->toBe(AgreementStatus::Accepted);

    $priorEffective = $priors->fresh()->effectiveStart();
    expect($priorEffective)->not->toBeNull();

    $this->actingAs($creator)->get('/affiliate')
        ->assertOk()
        ->assertSee('Active agreed terms')
        ->assertSee('Agreed terms start')
        ->assertSee($priorEffective->setTimezone(config('app.display_timezone'))->format('j M Y, H:i T'))
        ->assertDontSee('Superseded');

    $details = $merchants->offerDetailsFor($merchant, (string) $offer->getKey());
    $priorCard = $details['agreements']->getCollection()->firstWhere('id', $priors->getKey());
    $successorCard = $details['agreements']->getCollection()->firstWhere('id', $successor->getKey());

    expect($priorCard->getAttribute('presentation_label'))->toBe('Active agreed terms')
        ->and($priorCard->getAttribute('superseded_in_effect'))->toBeFalse()
        ->and($successorCard->getAttribute('presentation_label'))->toStartWith('Agreed terms start');

    Livewire::actingAs($merchant)
        ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->assertSee("terminateAgreement('{$priors->getKey()}')", false);

    $this->travelTo($successorStart);

    $this->actingAs($creator)->get('/affiliate')
        ->assertOk()
        ->assertSee('Superseded')
        ->assertSee('Active agreed terms');

    $details = $merchants->offerDetailsFor($merchant, (string) $offer->getKey());
    $priorCard = $details['agreements']->getCollection()->firstWhere('id', $priors->getKey());

    expect($priorCard->getAttribute('presentation_label'))->toBe('Superseded')
        ->and($priorCard->getAttribute('superseded_in_effect'))->toBeTrue();

    try {
        $merchants->terminateAgreement($merchant, (string) $offer->getKey(), (string) $priors->getKey());
        $this->fail('Terminating a superseded-in-effect agreement should be rejected specifically.');
    } catch (ValidationException $exception) {
        expect($exception->validator->errors()->first('agreement'))->toBe('This agreement has been superseded by a later version and can no longer be terminated.');
    }

    expect($priors->fresh()->status)->toBe(AgreementStatus::Accepted);

    Livewire::actingAs($merchant)
        ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->assertSee('Superseded')
        ->assertDontSee("terminateAgreement('{$priors->getKey()}')", false);
});

test('cancelled-before-start successor leaves predecessor active while expired successor does not resurrect it', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'cancelled-successor-creator@example.com']);
    $site = integritySite($merchant);
    $cancelledOffer = integrityOffer($site, ['name' => 'Cancelled Successor Offer']);
    $expiredOffer = integrityOffer($site, ['name' => 'Expired Successor Offer']);
    integrityLink($cancelledOffer, $creator);
    integrityLink($expiredOffer, $creator);
    $creatorAffiliateId = integrityCreatorId($creator);
    $merchants = app(AffiliateMerchantService::class);
    $marketplace = app(AffiliateMarketplaceService::class);

    $this->actingAs($merchant);
    $cancelledPrior = $merchants->proposeAgreement($merchant, (string) $cancelledOffer->getKey(), 'cancelled-successor-creator@example.com', ['network_fee_bp' => 100]);
    $expiredPrior = $merchants->proposeAgreement($merchant, (string) $expiredOffer->getKey(), 'cancelled-successor-creator@example.com', [
        'network_fee_bp' => 100,
        'starts_at' => CarbonImmutable::now()->subDay()->toIso8601String(),
    ]);

    $this->actingAs($creator);
    $marketplace->acceptTargetedAgreement($creatorAffiliateId, (string) $cancelledPrior->getKey());
    $marketplace->acceptTargetedAgreement($creatorAffiliateId, (string) $expiredPrior->getKey());

    $cancelledStart = CarbonImmutable::now()->addDays(2)->startOfDay();
    $expiredStart = CarbonImmutable::now()->addDay()->startOfDay();

    $this->actingAs($merchant);
    $cancelledSuccessor = $merchants->renewAgreement($merchant, (string) $cancelledOffer->getKey(), (string) $cancelledPrior->getKey(), [
        'starts_at' => $cancelledStart->toIso8601String(),
    ]);
    $expiredSuccessor = $merchants->renewAgreement($merchant, (string) $expiredOffer->getKey(), (string) $expiredPrior->getKey(), [
        'starts_at' => $expiredStart->toIso8601String(),
        'ends_at' => $expiredStart->addDay()->toIso8601String(),
    ]);

    $this->actingAs($creator);
    $marketplace->acceptTargetedAgreement($creatorAffiliateId, (string) $cancelledSuccessor->getKey());
    $marketplace->acceptTargetedAgreement($creatorAffiliateId, (string) $expiredSuccessor->getKey());

    $this->actingAs($merchant);
    $merchants->terminateAgreement($merchant, (string) $cancelledOffer->getKey(), (string) $cancelledSuccessor->getKey(), 'Campaign cancelled before launch.');

    expect($cancelledSuccessor->fresh()->status)->toBe(AgreementStatus::Terminated)
        ->and($cancelledSuccessor->fresh()->wasCancelledBeforeStart())->toBeTrue();

    $expiredPriorEffective = $expiredPrior->fresh()->effectiveStart();
    expect($expiredPriorEffective)->not->toBeNull();

    $this->travel(3)->days();

    $this->actingAs($creator)->get('/affiliate')
        ->assertOk()
        ->assertSee('Active agreed terms')
        ->assertSee('Superseded')
        ->assertSee('Agreed terms ended')
        ->assertSee($expiredPriorEffective->setTimezone(config('app.display_timezone'))->format('j M Y, H:i T'));

    $cancelledDetails = $merchants->offerDetailsFor($merchant, (string) $cancelledOffer->getKey());
    $expiredDetails = $merchants->offerDetailsFor($merchant, (string) $expiredOffer->getKey());
    $cancelledPriorCard = $cancelledDetails['agreements']->getCollection()->firstWhere('id', $cancelledPrior->getKey());
    $expiredPriorCard = $expiredDetails['agreements']->getCollection()->firstWhere('id', $expiredPrior->getKey());
    $expiredSuccessorCard = $expiredDetails['agreements']->getCollection()->firstWhere('id', $expiredSuccessor->getKey());

    expect($cancelledPriorCard->getAttribute('presentation_label'))->toBe('Active agreed terms')
        ->and($cancelledPriorCard->getAttribute('superseded_in_effect'))->toBeFalse()
        ->and($expiredPriorCard->getAttribute('presentation_label'))->toBe('Superseded')
        ->and($expiredPriorCard->getAttribute('superseded_in_effect'))->toBeTrue()
        ->and($expiredSuccessorCard->getAttribute('presentation_label'))->toStartWith('Agreed terms ended');

    try {
        $merchants->terminateAgreement($merchant, (string) $expiredOffer->getKey(), (string) $expiredPrior->getKey());
        $this->fail('Terminating a predecessor superseded by an ended successor should be rejected specifically.');
    } catch (ValidationException $exception) {
        expect($exception->validator->errors()->first('agreement'))->toBe('This agreement has been superseded by a later version and can no longer be terminated.');
    }

    expect($expiredPrior->fresh()->status)->toBe(AgreementStatus::Accepted);

    $this->actingAs($merchant);
    $merchants->terminateAgreement($merchant, (string) $cancelledOffer->getKey(), (string) $cancelledPrior->getKey(), 'Campaign ended.');

    expect($cancelledPrior->fresh()->status)->toBe(AgreementStatus::Terminated);
});

test('stored superseded agreements keep historical label and reject stale termination specifically', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'stored-superseded-creator@example.com']);
    $site = integritySite($merchant);
    $offer = integrityOffer($site, ['name' => 'Stored Superseded Offer']);
    integrityLink($offer, $creator);
    $creatorAffiliateId = integrityCreatorId($creator);
    $merchants = app(AffiliateMerchantService::class);
    $marketplace = app(AffiliateMarketplaceService::class);

    $this->actingAs($merchant);
    $prior = $merchants->proposeAgreement($merchant, (string) $offer->getKey(), 'stored-superseded-creator@example.com', ['network_fee_bp' => 100]);

    $this->actingAs($creator);
    $marketplace->acceptTargetedAgreement($creatorAffiliateId, (string) $prior->getKey());

    $this->actingAs($merchant);
    $successor = $merchants->proposeAgreement($merchant, (string) $offer->getKey(), 'stored-superseded-creator@example.com', ['network_fee_bp' => 150]);

    $this->actingAs($creator);
    $marketplace->acceptTargetedAgreement($creatorAffiliateId, (string) $successor->getKey());

    expect($prior->fresh()->status)->toBe(AgreementStatus::Superseded)
        ->and($prior->fresh()->superseded_by_id)->toBe((string) $successor->getKey())
        ->and($successor->fresh()->status)->toBe(AgreementStatus::Accepted);

    $details = $merchants->offerDetailsFor($merchant, (string) $offer->getKey());
    $priorCard = $details['agreements']->getCollection()->firstWhere('id', $prior->getKey());
    $successorCard = $details['agreements']->getCollection()->firstWhere('id', $successor->getKey());

    expect($priorCard->getAttribute('presentation_label'))->toBe('Superseded')
        ->and($successorCard->getAttribute('presentation_label'))->toBe('Active agreed terms');

    Livewire::actingAs($merchant)
        ->test(MerchantOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->assertSee('Superseded')
        ->assertDontSee("terminateAgreement('{$prior->getKey()}')", false);

    try {
        $merchants->terminateAgreement($merchant, (string) $offer->getKey(), (string) $prior->getKey());
        $this->fail('Terminating a stored superseded agreement should be rejected specifically.');
    } catch (ValidationException $exception) {
        expect($exception->validator->errors()->first('agreement'))->toBe('This agreement has been superseded by a later version and can no longer be terminated.');
    }

    expect($prior->fresh()->status)->toBe(AgreementStatus::Superseded);
});

test('dashboard agreement decoration keeps stable query counts as offer pairs grow', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'query-count-creator@example.com']);
    $site = integritySite($merchant);
    $creatorAffiliateId = integrityCreatorId($creator);
    $merchants = app(AffiliateMerchantService::class);
    $marketplace = app(AffiliateMarketplaceService::class);

    $makePair = function (string $name) use ($merchant, $creator, $site, $merchants, $marketplace, $creatorAffiliateId): void {
        $offer = integrityOffer($site, ['name' => $name]);

        $this->actingAs($merchant);
        $versionOne = $merchants->proposeAgreement($merchant, (string) $offer->getKey(), 'query-count-creator@example.com', ['network_fee_bp' => 100]);

        $this->actingAs($creator);
        $marketplace->acceptTargetedAgreement($creatorAffiliateId, (string) $versionOne->getKey());

        $this->actingAs($merchant);
        $merchants->renewAgreement($merchant, (string) $offer->getKey(), (string) $versionOne->getKey());
        $this->actingAs($creator);
    };

    $makePair('Query Count Offer One');
    $makePair('Query Count Offer Two');

    $dashboard = app(AffiliateDashboardService::class);
    $this->actingAs($creator);
    OwnerContext::withOwner($creator, fn () => $dashboard->paginateAgreements($creatorAffiliateId));

    $measure = function () use ($creator, $creatorAffiliateId, $dashboard): array {
        DB::enableQueryLog();

        try {
            DB::flushQueryLog();
            $page = OwnerContext::withOwner($creator, fn () => $dashboard->paginateAgreements($creatorAffiliateId));
            expect($page->getCollection())->not->toBeEmpty()
                ->and($page->getCollection()->every(fn ($agreement): bool => is_string($agreement->getAttribute('presentation_label')) && $agreement->getAttribute('presentation_label') !== ''))->toBeTrue();

            return [count(DB::getQueryLog()), $page->total(), $page->getCollection()->pluck('offer_id')->unique()->count()];
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    };

    [$twoPairQueries, $twoPairTotal, $twoPairOffers] = $measure();

    expect([$twoPairTotal, $twoPairOffers])->toBe([4, 2]);

    $makePair('Query Count Offer Three');
    $makePair('Query Count Offer Four');

    $this->actingAs($creator);
    [$fourPairQueries, $fourPairTotal, $fourPairOffers] = $measure();

    expect($fourPairQueries)->toBe($twoPairQueries)
        ->and([$fourPairTotal, $fourPairOffers])->toBe([8, 4]);
});

test('merchant agreement decoration keeps stable query counts as affiliate pairs grow', function (): void {
    $merchant = User::factory()->create();
    $site = integritySite($merchant);
    $offer = integrityOffer($site, ['name' => 'Merchant Count Offer']);
    $merchants = app(AffiliateMerchantService::class);
    $marketplace = app(AffiliateMarketplaceService::class);

    $makeAffiliatePair = function (User $creator, string $email) use ($merchant, $offer, $merchants, $marketplace): void {
        $affiliateId = integrityCreatorId($creator);

        $this->actingAs($merchant);
        $versionOne = $merchants->proposeAgreement($merchant, (string) $offer->getKey(), $email, ['network_fee_bp' => 100]);

        $this->actingAs($creator);
        $marketplace->acceptTargetedAgreement($affiliateId, (string) $versionOne->getKey());

        $this->actingAs($merchant);
        $merchants->renewAgreement($merchant, (string) $offer->getKey(), (string) $versionOne->getKey());
    };

    $makeAffiliatePair(User::factory()->create(['email' => 'merchant-count-one@example.com']), 'merchant-count-one@example.com');
    $makeAffiliatePair(User::factory()->create(['email' => 'merchant-count-two@example.com']), 'merchant-count-two@example.com');

    $this->actingAs($merchant);
    $merchants->offerDetailsFor($merchant, (string) $offer->getKey());

    // Full offerDetailsFor query count on the same warmed service
    // instance must stay stable while distinct affiliate pairs grow:
    // agreement presentation decoration and the affiliate directory
    // are both batched (one grouped versions query, one affiliates
    // whereKey query, one verified-users whereIn query).
    $measure = function () use ($merchant, $offer, $merchants): array {
        DB::enableQueryLog();

        try {
            DB::flushQueryLog();
            $details = $merchants->offerDetailsFor($merchant, (string) $offer->getKey());
            $collection = $details['agreements']->getCollection();
            expect($collection)->not->toBeEmpty()
                ->and($collection->every(fn ($agreement): bool => is_string($agreement->getAttribute('presentation_label')) && $agreement->getAttribute('presentation_label') !== ''))->toBeTrue();

            return [count(DB::getQueryLog()), $details['agreements']->total(), $collection->pluck('affiliate_id')->unique()->count()];
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    };

    [$twoPairQueries, $twoPairTotal, $twoPairAffiliates] = $measure();

    expect([$twoPairTotal, $twoPairAffiliates])->toBe([4, 2]);

    $makeAffiliatePair(User::factory()->create(['email' => 'merchant-count-three@example.com']), 'merchant-count-three@example.com');
    $makeAffiliatePair(User::factory()->create(['email' => 'merchant-count-four@example.com']), 'merchant-count-four@example.com');

    $this->actingAs($merchant);
    [$fourPairQueries, $fourPairTotal, $fourPairAffiliates] = $measure();

    expect($fourPairQueries)->toBe($twoPairQueries)
        ->and([$fourPairTotal, $fourPairAffiliates])->toBe([8, 4]);
});

test('affiliate directory batches lookups and excludes foreign unverified malformed and unknown records', function (): void {
    $merchant = User::factory()->create();
    $creator = User::factory()->create(['email' => 'directory-creator@example.com']);
    $foreignCreator = User::factory()->create();
    $unverifiedCreator = User::factory()->create();
    $sharedOwnerForeignCreator = User::factory()->create();
    $creatorAffiliateId = integrityCreatorId($creator);
    $foreignAffiliateId = integrityCreatorId($foreignCreator);
    $unverifiedAffiliateId = integrityCreatorId($unverifiedCreator);
    $sharedOwnerAffiliateId = integrityCreatorId($sharedOwnerForeignCreator);

    DB::table(config('affiliates.database.tables.affiliates', 'affiliates'))->where('id', $foreignAffiliateId)->update(['owner_type' => 'foreign-owner']);
    DB::table(config('affiliates.database.tables.affiliates', 'affiliates'))->where('id', $sharedOwnerAffiliateId)->update(['owner_type' => 'foreign-owner', 'owner_id' => (string) $creator->getKey()]);
    User::query()->whereKey($unverifiedCreator->getKey())->update(['email_verified_at' => null]);

    $this->actingAs($merchant);
    $directory = app(AffiliateMerchantService::class)->affiliateDirectory([
        $creatorAffiliateId,
        $foreignAffiliateId,
        $sharedOwnerAffiliateId,
        $unverifiedAffiliateId,
        'not-a-uuid',
        Str::upper($creatorAffiliateId),
        (string) Str::uuid(),
        null,
    ]);

    expect(array_keys($directory))->toBe([$creatorAffiliateId])
        ->and($directory[$creatorAffiliateId])->toBeInstanceOf(User::class)
        ->and($directory[$creatorAffiliateId]->email)->toBe('directory-creator@example.com');
});

test('signed merchant test events are isolated from financial obligations', function (): void {
    $merchant = User::factory()->create();
    $site = integritySite($merchant, [
        'domain' => 'integrity-events.example',
        'catalog_token_encrypted' => encrypt('integrity-token'),
    ]);

    $payload = [
        'site' => 'integrity-events.example',
        'kind' => 'conversion',
        'external_reference' => 'INTEGRITY-TEST-1',
        'revenue_minor' => 10000,
        'commission_minor' => 1000,
        'currency' => 'MYR',
    ];

    $this->postJson('/api/affiliate-network/integration/test-events', $payload, ['Authorization' => 'Bearer wrong'])
        ->assertUnauthorized();

    $this->postJson('/api/affiliate-network/integration/test-events', $payload, ['Authorization' => 'Bearer integrity-token'])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('test', true)
        ->assertJsonPath('no_financial_effect', true)
        ->assertJsonPath('duplicate', false);

    $this->postJson('/api/affiliate-network/integration/test-events', $payload, ['Authorization' => 'Bearer integrity-token'])
        ->assertOk()
        ->assertJsonPath('duplicate', true);

    expect(NetworkConversionLeg::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(IntegrationHealthSignal::query()->withoutOwnerScope()->where('site_id', $site->getKey())->count())->toBe(1);
});
