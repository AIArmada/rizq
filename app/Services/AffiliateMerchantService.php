<?php

declare(strict_types=1);

namespace App\Services;

use AIArmada\AffiliateNetwork\Data\AgreementStatus;
use AIArmada\AffiliateNetwork\Data\ApplicationStatus;
use AIArmada\AffiliateNetwork\Features\Attribution\Actions\AssignOfferCoupon;
use AIArmada\AffiliateNetwork\Features\Attribution\Actions\RevokeOfferCoupon;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferCoupon;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Actions\SubmitOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Actions\UpdateOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Queries\OfferMetricsQuery;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\ApproveApplication;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\InviteAffiliateToOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\ProposeOfferAgreement;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\RejectApplication;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\RejectOfferAgreement;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\RenewOfferAgreement;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\RevokeOfferInvitation;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\TerminateOfferAgreement;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferAgreement;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferInvitation;
use AIArmada\AffiliateNetwork\Features\Ledger\Actions\RunSiteIntegrationHealth;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\IntegrationHealthSignal;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\MerchantFundingMovement;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\MerchantFundingReservation;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\MerchantStatement;
use AIArmada\AffiliateNetwork\Features\Ledger\Queries\IntegrationHealthQuery;
use AIArmada\AffiliateNetwork\Features\Ledger\Queries\MerchantFundingSummaryQuery;
use AIArmada\AffiliateNetwork\Features\Sites\Actions\RegisterSite;
use AIArmada\AffiliateNetwork\Features\Sites\Actions\RotateCatalogToken;
use AIArmada\AffiliateNetwork\Features\Sites\Actions\UpdateSite;
use AIArmada\AffiliateNetwork\Features\Sites\Actions\VerifySiteByStrategy;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\Affiliates\Features\Identity\Api\AffiliateReferenceReader;
use AIArmada\Affiliates\Features\Identity\Models\Affiliate;
use AIArmada\CommerceSupport\Support\OwnerContext;
use AIArmada\CommerceSupport\Support\OwnerScopeConfigFactory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Merchant self-service portal backend.
 *
 * Every read and write is scoped to sites owned by the given user, and
 * every marketplace-visible transition re-checks site verification: an
 * unverified merchant can register and watch their status, nothing more.
 */
final class AffiliateMerchantService
{
    /**
     * Offer fields merchants can change on a published offer.
     *
     * @var list<string>
     */
    private const array LIVE_OFFER_FIELDS = [
        'requires_approval',
        'allow_deep_linking',
        'fallback_url',
        'daily_conversion_cap',
        'monthly_conversion_cap',
        'total_conversion_cap',
        'per_affiliate_conversion_cap',
        'monthly_payout_cap_minor',
        'total_payout_cap_minor',
    ];

    /**
     * Extra offer fields merchants can change while the offer is still a draft.
     *
     * @var list<string>
     */
    private const array DRAFT_OFFER_FIELDS = [
        'name',
        'description',
        'terms',
        'landing_url',
        'rate_base_bp',
        'rate_fixed_minor',
        'currency',
        'cookie_days',
        'visibility',
        'locking_days',
        'restrictions',
        'active_promotions',
        'event_rates',
    ];

    public function __construct(
        private readonly RegisterSite $registerSite,
        private readonly UpdateSite $updateSite,
        private readonly SubmitOffer $submitOffer,
        private readonly UpdateOffer $updateOffer,
        private readonly ApproveApplication $approveApplication,
        private readonly RejectApplication $rejectApplication,
        private readonly VerifySiteByStrategy $verifySiteByStrategy,
        private readonly RotateCatalogToken $rotateCatalogToken,
        private readonly OfferMetricsQuery $offerMetrics,
        private readonly InviteAffiliateToOffer $inviteAffiliateToOffer,
        private readonly RevokeOfferInvitation $revokeOfferInvitation,
        private readonly ProposeOfferAgreement $proposeOfferAgreement,
        private readonly RejectOfferAgreement $rejectOfferAgreement,
        private readonly TerminateOfferAgreement $terminateOfferAgreement,
        private readonly RenewOfferAgreement $renewOfferAgreement,
        private readonly RunSiteIntegrationHealth $runSiteIntegrationHealth,
        private readonly IntegrationHealthQuery $integrationHealth,
        private readonly MerchantFundingSummaryQuery $fundingSummaries,
        private readonly AssignOfferCoupon $assignOfferCoupon,
        private readonly RevokeOfferCoupon $revokeOfferCoupon,
    ) {}

    public function paginateSitesFor(User $user): LengthAwarePaginator
    {
        $config = OwnerScopeConfigFactory::forModelClass(AffiliateSite::class);

        return $this->asMerchant($user, fn (): LengthAwarePaginator => AffiliateSite::query()
            ->where($config->ownerTypeColumn, $user->getMorphClass())
            ->where($config->ownerIdColumn, $user->getKey())
            ->orderByDesc('created_at')
            ->orderBy('id')
            ->paginate(24));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function registerSite(User $user, array $data): AffiliateSite
    {
        return $this->asMerchant($user, fn (): AffiliateSite => $this->registerSite->execute($user, $data));
    }

    public function siteFor(User $user, string $siteId): AffiliateSite
    {
        return $this->asMerchant($user, function () use ($user, $siteId): AffiliateSite {
            $site = AffiliateSite::query()->whereKey($siteId)->first();

            abort_unless($site instanceof AffiliateSite, 404);
            abort_unless($this->owns($user, $site), 403, 'This site belongs to another merchant.');

            return $site;
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function verificationInstructions(User $user, string $siteId, string $method): array
    {
        return $this->asMerchant($user, fn (): array => $this->verifySiteByStrategy->getInstructions(
            $this->siteFor($user, $siteId),
            $method,
        ));
    }

    public function verifySite(User $user, string $siteId, string $method): AffiliateSite
    {
        return $this->asMerchant($user, fn (): AffiliateSite => $this->verifySiteByStrategy->execute(
            $this->siteFor($user, $siteId),
            $method,
        ));
    }

    public function paginateOffersForSite(User $user, AffiliateSite $site): LengthAwarePaginator
    {
        abort_unless($this->owns($user, $site), 403);

        return $this->asMerchant($user, fn (): LengthAwarePaginator => AffiliateOffer::query()
            ->where('site_id', $site->getKey())
            ->withCount(['applications', 'links' => fn ($query) => $query->withoutOwnerScope()])
            ->orderByDesc('created_at')
            ->orderBy('id')
            ->paginate(24, pageName: 'offersPage'));
    }

    public function offerFor(User $user, string $offerId): AffiliateOffer
    {
        return $this->asMerchant($user, function () use ($user, $offerId): AffiliateOffer {
            $offer = AffiliateOffer::query()->whereKey($offerId)->first();

            abort_unless($offer instanceof AffiliateOffer, 404);

            $site = $this->siteFor($user, (string) $offer->site_id);
            $offer->setRelation('site', $site);

            return $offer;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submitOffer(User $user, string $siteId, array $data): AffiliateOffer
    {
        return $this->asMerchant($user, fn (): AffiliateOffer => $this->submitOffer->execute(
            $this->siteFor($user, $siteId)->toRecord(),
            $data
        ));
    }

    /**
     * Merchants may always adjust the operational controls that protect their
     * budget; every term that defines the offer is limited to drafts so live
     * terms cannot change after affiliates join.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateOffer(User $user, string $offerId, array $data): AffiliateOffer
    {
        return $this->asMerchant($user, function () use ($user, $offerId, $data): AffiliateOffer {
            $offer = $this->offerFor($user, $offerId);

            $allowed = self::LIVE_OFFER_FIELDS;

            if ($offer->isDraft()) {
                $allowed = array_merge($allowed, self::DRAFT_OFFER_FIELDS);
            }

            return $this->updateOffer->execute($offer, Arr::only($data, $allowed));
        });
    }

    public function reviewApplication(User $user, string $offerId, string $applicationId, bool $approve, ?string $reason = null): AffiliateOfferApplication
    {
        return $this->asMerchant($user, function () use ($user, $offerId, $applicationId, $approve, $reason): AffiliateOfferApplication {
            $offer = $this->offerFor($user, $offerId);
            $application = AffiliateOfferApplication::query()->where('offer_id', $offer->getKey())->whereKey($applicationId)->first();

            abort_unless($application instanceof AffiliateOfferApplication, 404);

            $reviewedBy = $user->name ?? $user->email;

            if (! $approve && ($reason === null || mb_trim($reason) === '')) {
                abort(422, 'A rejection reason is required.');
            }

            return $approve
                ? $this->approveApplication->execute($application, $reviewedBy)
                : $this->rejectApplication->execute($application, mb_trim((string) $reason), $reviewedBy);
        });
    }

    public function offerDetailsFor(User $user, string $offerId): array
    {
        return $this->asMerchant($user, function () use ($user, $offerId): array {
            $offer = $this->offerFor($user, $offerId);
            $totals = AffiliateOfferLink::query()->withoutOwnerScope()
                ->where('offer_id', $offerId)
                ->selectRaw('coalesce(sum(clicks), 0) as clicks, coalesce(sum(conversions), 0) as conversions, coalesce(sum(revenue), 0) as revenue_minor, count(*) as links')
                ->first();

            $counts = AffiliateOfferApplication::query()->where('offer_id', $offerId)
                ->selectRaw('count(*) as total, sum(case when status = ? then 1 else 0 end) as pending', [ApplicationStatus::Pending->value])
                ->first();

            $pendingCount = (int) ($counts->pending ?? 0);
            $applications = AffiliateOfferApplication::query()->where('offer_id', $offerId)
                ->where('status', ApplicationStatus::Pending)->orderBy('created_at')->orderBy('id')
                ->paginate(24, pageName: 'applicationsPage', total: $pendingCount);
            $invitations = AffiliateOfferInvitation::query()->where('offer_id', $offerId)
                ->latest()->orderBy('id')->paginate(24, pageName: 'invitationsPage');
            $agreements = AffiliateOfferAgreement::query()->where('offer_id', $offerId)
                ->latest()->orderBy('id')->paginate(24, pageName: 'agreementsPage');

            $this->decorateMerchantAgreementPresentation($agreements->getCollection(), (string) $offer->getKey());
            $coupons = AffiliateOfferCoupon::query()->where('offer_id', $offerId)
                ->latest()->orderBy('id')->paginate(24, pageName: 'couponsPage');

            return [
                'offer' => $offer,
                'stats' => [
                    'clicks' => (int) ($totals->clicks ?? 0),
                    'conversions' => (int) ($totals->conversions ?? 0),
                    'revenue_minor' => (int) ($totals->revenue_minor ?? 0),
                    'links' => (int) ($totals->links ?? 0),
                    'applications' => (int) ($counts->total ?? 0),
                    'pending_applications' => $pendingCount,
                ],
                'metrics' => $this->offerMetrics->forOffer($offer->toRecord(), 30),
                'applications' => $applications,
                'invitations' => $invitations,
                'agreements' => $agreements,
                'coupons' => $coupons,
                'affiliates' => $this->affiliateDirectory(
                    $invitations->getCollection()->pluck('affiliate_id')
                        ->merge($agreements->getCollection()->pluck('affiliate_id'))
                        ->merge($coupons->getCollection()->pluck('affiliate_id'))
                        ->all(),
                ),
                'siteIsVerified' => $offer->site->isVerified(),
            ];
        });
    }

    /**
     * @return array{postback_url: string, void_url: string, adjust_url: string, test_event_url: string, site_identifier: string, token_set: bool, catalog_url: ?string}
     */
    public function integrationFor(AffiliateSite $site): array
    {
        $prefix = mb_trim((string) config('affiliate-network.postbacks.prefix', 'api/affiliate-network'), '/');
        $base = rtrim((string) config('app.url'), '/').'/'.$prefix;

        return [
            'postback_url' => $base.'/conversions',
            'void_url' => $base.'/conversions/void',
            'adjust_url' => $base.'/conversions/adjust',
            'test_event_url' => $base.'/integration/test-events',
            'site_identifier' => $site->domain,
            'token_set' => ! empty($site->catalog_token_encrypted),
            'catalog_url' => $site->catalog_url,
        ];
    }

    /**
     * Read-only native funding evidence for one owned site. Deposits are
     * never recorded here: they require an independently verified payment
     * provider, which Rizq does not configure.
     *
     * @return array{summaries: list<array<string, mixed>>, movements: Collection<int, MerchantFundingMovement>, reservations: Collection<int, MerchantFundingReservation>}
     */
    public function fundingForSite(User $user, AffiliateSite $site): array
    {
        $this->assertSessionPrincipal($user);

        return $this->asMerchant($user, function () use ($user, $site): array {
            $owned = $this->siteFor($user, (string) $site->getKey());
            $siteKey = (string) $owned->getKey();

            $summaries = collect($this->fundingSummaries->execute())
                ->filter(fn (array $summary, string $key): bool => str_starts_with($key, $siteKey.'|'))
                ->values()
                ->all();

            return [
                'summaries' => $summaries,
                'movements' => MerchantFundingMovement::query()
                    ->where('site_id', $siteKey)
                    ->latest('occurred_at')->orderBy('id')
                    ->limit(10)->get(),
                'reservations' => MerchantFundingReservation::query()
                    ->where('site_id', $siteKey)
                    ->latest('reserved_at')->orderBy('id')
                    ->limit(10)->get(),
            ];
        });
    }

    /**
     * @return array{site_id: string, last_check_at: ?string, last_check_status: ?string, last_success_at: ?string, last_self_test_at: ?string, last_test_event_at: ?string, last_genuine_activity_at: ?string, last_activity_at: ?string, recent_failure_count: int, inactive: bool, inactive_reason: ?string}
     */
    public function integrationHealthForSite(User $user, AffiliateSite $site): array
    {
        $this->assertSessionPrincipal($user);

        return $this->asMerchant($user, function () use ($user, $site): array {
            $owned = $this->siteFor($user, (string) $site->getKey());

            return $this->integrationHealth->forSite((string) $owned->getKey());
        });
    }

    public function runIntegrationHealth(User $user, AffiliateSite $site): IntegrationHealthSignal
    {
        $this->assertSessionPrincipal($user);

        return $this->asMerchant($user, function () use ($user, $site): IntegrationHealthSignal {
            $owned = $this->siteFor($user, (string) $site->getKey());

            abort_unless($owned->isVerified(), 422, 'Integration health checks require a verified site.');

            return $this->runSiteIntegrationHealth->execute((string) $owned->getKey());
        });
    }

    public function rotateCatalogToken(User $user, string $siteId): string
    {
        return $this->asMerchant($user, fn (): string => $this->rotateCatalogToken->execute(
            $this->siteFor($user, $siteId),
        ));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateIntegration(User $user, string $siteId, array $data): AffiliateSite
    {
        return $this->asMerchant($user, function () use ($user, $siteId, $data): AffiliateSite {
            $site = $this->siteFor($user, $siteId);

            $payload = [
                'name' => $site->name,
                'domain' => $site->domain,
                'description' => $site->description,
                'status' => $site->status,
                'catalog_url' => isset($data['catalog_url']) && is_string($data['catalog_url']) && mb_trim($data['catalog_url']) !== ''
                    ? mb_trim($data['catalog_url'])
                    : null,
            ];

            if (isset($data['catalog_token']) && is_string($data['catalog_token']) && mb_trim($data['catalog_token']) !== '') {
                $payload['catalog_token'] = mb_trim($data['catalog_token']);
            }

            return $this->updateSite->execute($site, $payload);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSettlementSettings(User $user, string $siteId, array $data): AffiliateSite
    {
        return $this->asMerchant($user, function () use ($user, $siteId, $data): AffiliateSite {
            $site = $this->siteFor($user, $siteId);

            $payload = [
                'name' => $site->name,
                'domain' => $site->domain,
                'description' => $site->description,
                'status' => $site->status,
                'catalog_url' => $site->catalog_url,
                'default_locking_days' => $data['default_locking_days'] ?? $site->default_locking_days,
                'require_settled_for_payout' => $data['require_settled_for_payout'] ?? $site->require_settled_for_payout,
                'monthly_spend_cap_minor' => array_key_exists('monthly_spend_cap_minor', $data) ? $data['monthly_spend_cap_minor'] : $site->monthly_spend_cap_minor,
                'exposure_limit_minor' => array_key_exists('exposure_limit_minor', $data) ? $data['exposure_limit_minor'] : $site->exposure_limit_minor,
            ];

            return $this->updateSite->execute($site, $payload);
        });
    }

    public function statementsForSite(User $user, AffiliateSite $site): LengthAwarePaginator
    {
        return $this->asMerchant($user, function () use ($user, $site): LengthAwarePaginator {
            $owned = $this->siteFor($user, (string) $site->getKey());

            return MerchantStatement::query()
                ->where('site_id', $owned->getKey())
                ->orderByDesc('period_end')
                ->orderByDesc('created_at')
                ->orderBy('id')
                ->paginate(24, pageName: 'statementsPage');
        });
    }

    public function inviteToOffer(
        User $user,
        string $offerId,
        ?string $affiliateEmail = null,
        bool $autoApprove = true,
        ?CarbonImmutable $expiresAt = null,
    ): AffiliateOfferInvitation {
        return $this->asMerchant($user, function () use ($user, $offerId, $affiliateEmail, $autoApprove, $expiresAt): AffiliateOfferInvitation {
            $offer = $this->offerFor($user, $offerId);

            $affiliateId = null;
            $email = $affiliateEmail !== null ? mb_strtolower(mb_trim($affiliateEmail)) : '';

            if ($email !== '') {
                $affiliateId = $this->findCreatorForVerifiedEmail($email);

                abort_if($affiliateId === null, 422, 'Affiliate email not found.');
            }

            return $this->inviteAffiliateToOffer->execute(
                offerId: (string) $offer->getKey(),
                affiliateId: $affiliateId,
                invitedBy: (string) $user->getKey(),
                expiresAt: $expiresAt,
                autoApprove: $autoApprove,
            );
        });
    }

    public function revokeInvitation(User $user, string $offerId, string $invitationId): AffiliateOfferInvitation
    {
        return $this->asMerchant($user, function () use ($user, $offerId, $invitationId): AffiliateOfferInvitation {
            $offer = $this->offerFor($user, $offerId);

            $invitation = AffiliateOfferInvitation::query()
                ->where('offer_id', $offer->getKey())
                ->whereKey($invitationId)
                ->first();

            abort_unless($invitation instanceof AffiliateOfferInvitation, 404);

            return $this->revokeOfferInvitation->execute($invitation);
        });
    }

    /**
     * Propose versioned commercial terms for one creator. The proposal has
     * no financial effect until the creator accepts it; managed-program
     * commission terms stay configured in Affiliates.
     *
     * @param  array<string, mixed>  $data
     */
    public function proposeAgreement(User $user, string $offerId, string $affiliateEmail, array $data): AffiliateOfferAgreement
    {
        return $this->asMerchant($user, function () use ($user, $offerId, $affiliateEmail, $data): AffiliateOfferAgreement {
            $offer = $this->offerFor($user, $offerId);

            $affiliateId = $this->findCreatorForVerifiedEmail(mb_strtolower(mb_trim($affiliateEmail)));

            abort_if($affiliateId === null, 422, 'Affiliate email not found.');

            return $this->proposeOfferAgreement->execute(
                (string) $offer->getKey(),
                $affiliateId,
                $data,
                null,
                CommercialAgreementAuthorizer::merchantReference($user),
            );
        });
    }

    public function withdrawAgreement(User $user, string $offerId, string $agreementId): AffiliateOfferAgreement
    {
        return $this->asMerchant($user, function () use ($user, $offerId, $agreementId): AffiliateOfferAgreement {
            $offer = $this->offerFor($user, $offerId);

            return $this->rejectOfferAgreement->execute(
                (string) $this->agreementForOffer($offer, $agreementId)->getKey(),
                CommercialAgreementAuthorizer::merchantReference($user),
            );
        });
    }

    public function terminateAgreement(User $user, string $offerId, string $agreementId, ?string $reason = null): AffiliateOfferAgreement
    {
        return $this->asMerchant($user, function () use ($user, $offerId, $agreementId, $reason): AffiliateOfferAgreement {
            $offer = $this->offerFor($user, $offerId);
            $agreement = $this->agreementForOffer($offer, $agreementId);

            $this->assertAgreementTerminable($agreement);

            try {
                return $this->terminateOfferAgreement->execute(
                    (string) $agreement->getKey(),
                    $reason,
                    CommercialAgreementAuthorizer::merchantReference($user),
                );
            } catch (InvalidArgumentException $exception) {
                if (in_array($exception->getMessage(), ['Superseded commercial agreements cannot be terminated.', 'Only accepted commercial agreements can be terminated.'], true)) {
                    $fresh = AffiliateOfferAgreement::query()
                        ->withoutOwnerScope()
                        ->whereKey($agreement->getKey())
                        ->first();

                    if ($fresh instanceof AffiliateOfferAgreement) {
                        $this->assertAgreementTerminable($fresh);
                    }
                }

                throw $exception;
            }
        });
    }

    /**
     * Batch successor facts per affiliate pair (one grouped query)
     * and label each version from native successor predicates
     * against one captured as-of. Stored status is never rewritten;
     * the presentation distinguishes scheduled, active,
     * superseded-in-effect, terminated, and rejected versions.
     *
     * @param  Collection<int, AffiliateOfferAgreement>  $agreements
     */
    private function decorateMerchantAgreementPresentation(Collection $agreements, string $offerId): void
    {
        if ($agreements->isEmpty()) {
            return;
        }

        $affiliateIds = $agreements->pluck('affiliate_id')->filter(fn (mixed $id): bool => is_string($id) && $id !== '')->unique()->values();
        $versionsByAffiliate = AffiliateOfferAgreement::query()
            ->withoutOwnerScope()
            ->where('offer_id', $offerId)
            ->whereIn('affiliate_id', $affiliateIds->all())
            ->get()
            ->groupBy(fn (AffiliateOfferAgreement $version): string => (string) $version->affiliate_id);

        $presentation = app(AffiliateDashboardService::class);
        $asOf = CarbonImmutable::now();

        foreach ($agreements as $agreement) {
            $pairVersions = $versionsByAffiliate->get((string) $agreement->affiliate_id, collect());
            $agreement->setAttribute('presentation_label', $presentation->agreementPresentationLabel($agreement, $pairVersions, $asOf));
            $agreement->setAttribute('superseded_in_effect', $presentation->agreementSupersededInEffect($agreement, $pairVersions, $asOf));
        }
    }

    private function assertAgreementTerminable(AffiliateOfferAgreement $agreement): void
    {
        if ($agreement->status === AgreementStatus::Superseded) {
            throw ValidationException::withMessages(['agreement' => 'This agreement has been superseded by a later version and can no longer be terminated.']);
        }

        if ($agreement->status !== AgreementStatus::Accepted) {
            return;
        }

        $pairVersions = AffiliateOfferAgreement::query()
            ->withoutOwnerScope()
            ->where('offer_id', $agreement->offer_id)
            ->where('affiliate_id', $agreement->affiliate_id)
            ->get();

        if (app(AffiliateDashboardService::class)->agreementSupersededInEffect($agreement, $pairVersions)) {
            throw ValidationException::withMessages(['agreement' => 'This agreement has been superseded by a later version and can no longer be terminated.']);
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function renewAgreement(User $user, string $offerId, string $agreementId, array $overrides = []): AffiliateOfferAgreement
    {
        return $this->asMerchant($user, function () use ($user, $offerId, $agreementId, $overrides): AffiliateOfferAgreement {
            $offer = $this->offerFor($user, $offerId);

            return $this->renewOfferAgreement->execute(
                (string) $this->agreementForOffer($offer, $agreementId)->getKey(),
                $overrides,
                CommercialAgreementAuthorizer::merchantReference($user),
            );
        });
    }

    private function agreementForOffer(AffiliateOffer $offer, string $agreementId): AffiliateOfferAgreement
    {
        abort_unless($agreementId === mb_strtolower($agreementId) && Str::isUuid($agreementId), 404);

        $agreement = AffiliateOfferAgreement::query()
            ->where('offer_id', $offer->getKey())
            ->whereKey($agreementId)
            ->first();

        abort_unless($agreement instanceof AffiliateOfferAgreement, 404);

        return $agreement;
    }

    public function assignCoupon(
        User $user,
        string $offerId,
        string $affiliateEmail,
        string $code,
        ?CarbonImmutable $endsAt = null,
    ): AffiliateOfferCoupon {
        return $this->asMerchant($user, function () use ($user, $offerId, $affiliateEmail, $code, $endsAt): AffiliateOfferCoupon {
            $offer = $this->offerFor($user, $offerId);

            $affiliateId = $this->findCreatorForVerifiedEmail(mb_strtolower(mb_trim($affiliateEmail)));

            abort_if($affiliateId === null, 422, 'Affiliate email not found.');

            return $this->assignOfferCoupon->execute(
                (string) $offer->getKey(),
                $affiliateId,
                $code,
                null,
                $endsAt,
            );
        });
    }

    public function revokeCoupon(User $user, string $offerId, string $couponId): void
    {
        $this->asMerchant($user, function () use ($user, $offerId, $couponId): bool {
            $offer = $this->offerFor($user, $offerId);

            $coupon = AffiliateOfferCoupon::query()
                ->where('offer_id', $offer->getKey())
                ->whereKey($couponId)
                ->first();

            abort_unless($coupon instanceof AffiliateOfferCoupon, 404);

            $this->revokeOfferCoupon->execute((string) $coupon->getKey());

            return true;
        });
    }

    private function owns(User $user, AffiliateSite $site): bool
    {
        $config = OwnerScopeConfigFactory::forModelClass(AffiliateSite::class);

        return $site->getAttribute($config->ownerTypeColumn) === $user->getMorphClass()
            && (string) $site->getAttribute($config->ownerIdColumn) === (string) $user->getKey();
    }

    /**
     * Public display records for the affiliate ids referenced by offer
     * invitations, agreements, and coupons. The network stores affiliates as
     * opaque ids; this app resolves them against its user directory.
     *
     * @param  iterable<string|null>  $affiliateIds
     * @return array<string, User>
     */
    public function affiliateDirectory(iterable $affiliateIds): array
    {
        $ids = collect($affiliateIds)
            ->filter(fn (mixed $id): bool => is_string($id) && $id === mb_strtolower($id) && Str::isUuid($id))
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return [];
        }

        $morphClass = (new User)->getMorphClass();

        $affiliates = Affiliate::query()
            ->withoutOwnerScope()
            ->whereKey($ids)
            ->get(['id', 'owner_type', 'owner_id']);

        $eligibleAffiliates = $affiliates
            ->filter(fn (Affiliate $affiliate): bool => $affiliate->owner_type === $morphClass
                && is_string($affiliate->owner_id)
                && $affiliate->owner_id === mb_strtolower($affiliate->owner_id)
                && Str::isUuid($affiliate->owner_id))
            ->values();

        $ownerIds = $eligibleAffiliates
            ->pluck('owner_id')
            ->unique()
            ->values()
            ->all();

        if ($ownerIds === []) {
            return [];
        }

        $usersById = User::query()
            ->whereIn('id', $ownerIds)
            ->whereNotNull('email_verified_at')
            ->get()
            ->keyBy(fn (User $user): string => (string) $user->getKey());

        $directory = [];

        foreach ($eligibleAffiliates as $affiliate) {
            $owner = $usersById->get((string) $affiliate->owner_id);

            if ($owner instanceof User) {
                $directory[(string) $affiliate->getKey()] = $owner;
            }
        }

        return $directory;
    }

    private function findCreatorForVerifiedEmail(string $email): ?string
    {
        $user = User::query()->whereRaw('lower(email) = ?', [$email])->whereNotNull('email_verified_at')->first();

        if (! $user instanceof User) {
            return null;
        }

        return OwnerContext::withOwner($user, fn (): ?string => app(AffiliateReferenceReader::class)
            ->forOwner($user->getMorphClass(), (string) $user->getKey())?->id);
    }

    private function asMerchant(User $user, Closure $callback): mixed
    {
        abort_unless($user->hasVerifiedEmail(), 403);

        return OwnerContext::withOwner($user, $callback);
    }

    /**
     * Funding and integration-health reads/writes act on the signed-in
     * merchant's own evidence, so the supplied user must be the trusted
     * session principal itself — never a caller-fetched user record.
     * Every production callsite passes `Auth::user()` (MerchantSitePage);
     * there is no unsessioned internal callsite for these paths.
     */
    private function assertSessionPrincipal(User $user): void
    {
        $authUser = Auth::user();

        abort_unless($authUser instanceof User
            && $authUser->hasVerifiedEmail()
            && (string) $authUser->getKey() === (string) $user->getKey()
            && $authUser->getMorphClass() === $user->getMorphClass(), 403);
    }
}
