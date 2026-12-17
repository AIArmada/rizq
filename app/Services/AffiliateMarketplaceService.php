<?php

declare(strict_types=1);

namespace App\Services;

use AIArmada\AffiliateNetwork\Contracts\AffiliateIdentityResolver;
use AIArmada\AffiliateNetwork\Data\AgreementStatus;
use AIArmada\AffiliateNetwork\Data\ApplicationStatus;
use AIArmada\AffiliateNetwork\Data\CreativeType;
use AIArmada\AffiliateNetwork\Data\NetworkAffiliate;
use AIArmada\AffiliateNetwork\Data\OfferDiscoveryFilter;
use AIArmada\AffiliateNetwork\Data\OfferPerformanceMetrics;
use AIArmada\AffiliateNetwork\Data\OfferStatus;
use AIArmada\AffiliateNetwork\Data\OfferVisibility;
use AIArmada\AffiliateNetwork\Data\SiteStatus;
use AIArmada\AffiliateNetwork\Features\Attribution\Actions\CreateOfferLink;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferCoupon;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Api\OfferRecord;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOfferCategory;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOfferCreative;
use AIArmada\AffiliateNetwork\Features\Catalog\Queries\EvaluateActivePromotion;
use AIArmada\AffiliateNetwork\Features\Catalog\Queries\OfferDiscoveryQuery;
use AIArmada\AffiliateNetwork\Features\Catalog\Queries\OfferMetricsQuery;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\AcceptOfferAgreement;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\AcceptOfferInvitation;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\ApplyToOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\RejectOfferAgreement;
use AIArmada\AffiliateNetwork\Features\Enrollment\Api\AgreementTerms;
use AIArmada\AffiliateNetwork\Features\Enrollment\Api\EnrollmentApi;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferAgreement;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferInvitation;
use AIArmada\AffiliateNetwork\Features\Sites\Api\SitesApi;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\CommerceSupport\Support\LikeSearch;
use AIArmada\CommerceSupport\Support\OwnerContext;
use AIArmada\CommerceSupport\Support\PublicHandle;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

final class AffiliateMarketplaceService
{
    public function __construct(
        private readonly ApplyToOffer $applyToOffer,
        private readonly CreateOfferLink $createOfferLink,
        private readonly AcceptOfferInvitation $acceptOfferInvitation,
        private readonly AcceptOfferAgreement $acceptOfferAgreement,
        private readonly RejectOfferAgreement $rejectOfferAgreement,
        private readonly OfferDiscoveryQuery $discovery,
        private readonly OfferMetricsQuery $metrics,
        private readonly EvaluateActivePromotion $promotions,
        private readonly EnrollmentApi $enrollment,
    ) {}

    public function publicOfferQuery(?string $search = null): Builder
    {
        return AffiliateOffer::query()
            ->withoutOwnerScope()
            ->where('status', OfferStatus::Published)
            ->where('visibility', OfferVisibility::Public)
            ->whereSiteVerified()
            ->when($search !== null && mb_trim($search) !== '', fn ($query) => $query->where(function ($inner) use ($search): void {
                $pattern = LikeSearch::contains(mb_trim($search));
                LikeSearch::whereLike($inner, 'name', $pattern);
                LikeSearch::orWhereLike($inner, 'description', $pattern);
            }));
    }

    public function publicOffers(?string $search, int $limit): Collection
    {
        return $this->publicOfferQuery($search)
            ->orderByDesc('is_featured')->orderByDesc('rate_base_bp')->orderBy('id')
            ->limit(max(1, min(24, $limit)))->get();
    }

    private function orderedPublicOffers(?string $search = null): Builder
    {
        return $this->publicOfferQuery($search)
            ->with(['site' => fn ($query) => $query->withoutOwnerScope()->where('status', SiteStatus::Verified)->whereNotNull('verified_at'), 'category' => fn ($query) => $query->withoutOwnerScope()->where('is_active', true), 'creatives' => fn ($query) => $query->withoutOwnerScope()->where('is_active', true)->where('type', CreativeType::Banner)->orderBy('sort_order')->orderBy('id')->with('media')])
            ->orderByDesc('is_featured')
            ->orderByDesc('rate_base_bp')
            ->orderBy('id');
    }

    /**
     * @return array{offers: EloquentCollection<int, AffiliateOffer>, nextCursor: ?string}
     */
    public function discoverOffers(OfferDiscoveryFilter $filter): array
    {
        $page = $this->discovery->execute($filter);
        $records = $page->offers;

        if ($records === []) {
            return ['offers' => new EloquentCollection, 'nextCursor' => $page->nextCursor];
        }

        $ids = array_map(static fn (OfferRecord $record): string => $record->id, $records);

        $offers = $this->publicOfferQuery()
            ->whereIn('id', $ids)
            ->with(['site' => fn ($query) => $query->withoutOwnerScope()->where('status', SiteStatus::Verified)->whereNotNull('verified_at'), 'category' => fn ($query) => $query->withoutOwnerScope()->where('is_active', true), 'creatives' => fn ($query) => $query->withoutOwnerScope()->where('is_active', true)->where('type', CreativeType::Banner)->orderBy('sort_order')->orderBy('id')->with('media')])
            ->get()
            ->keyBy(static fn (AffiliateOffer $offer): string => (string) $offer->getKey());

        return ['offers' => new EloquentCollection(collect($records)
            ->map(static fn (OfferRecord $record): ?AffiliateOffer => $offers->get($record->id))
            ->filter(static fn (?AffiliateOffer $offer): bool => $offer instanceof AffiliateOffer)
            ->values()
            ->all()), 'nextCursor' => $page->nextCursor];
    }

    /**
     * @return Collection<int, AffiliateOfferCategory>
     */
    public function categories(): Collection
    {
        return AffiliateOfferCategory::query()
            ->withoutOwnerScope()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return list<string>
     */
    public function currencies(): array
    {
        return AffiliateOffer::query()
            ->withoutOwnerScope()
            ->where('status', OfferStatus::Published)
            ->where('visibility', OfferVisibility::Public)
            ->whereSiteVerified()
            ->whereNotNull('currency')
            ->where('currency', '!=', '')
            ->distinct()
            ->orderBy('currency')
            ->pluck('currency')
            ->map(static fn (mixed $currency): string => (string) $currency)
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, AffiliateOffer>  $offers
     * @return array<string, OfferPerformanceMetrics>
     */
    public function offerMetrics(Collection $offers, int $windowDays = 30): array
    {
        $records = $offers
            ->map(static fn (AffiliateOffer $offer): OfferRecord => $offer->toRecord())
            ->values()
            ->all();

        return $this->metrics->batch($records, $windowDays);
    }

    public function offerMetric(AffiliateOffer $offer, int $windowDays = 30): OfferPerformanceMetrics
    {
        return $this->metrics->forOffer($offer->toRecord(), $windowDays);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function activePromotion(AffiliateOffer $offer): ?array
    {
        return $this->promotions->evaluate($offer->toRecord(), CarbonImmutable::now());
    }

    /**
     * @return Collection<int, AffiliateOfferCoupon>
     */
    public function couponsForOffer(string $affiliateId, string $offerId): Collection
    {
        $this->assertCreatorAccess($affiliateId);
        $now = CarbonImmutable::now();

        return AffiliateOfferCoupon::query()
            ->withoutOwnerScope()
            ->where('affiliate_id', $affiliateId)
            ->where('offer_id', $offerId)
            ->where('is_active', true)
            ->where(function ($query) use ($now): void {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            })
            ->latest()
            ->orderBy('id')
            ->limit(24)
            ->get();
    }

    public function agreementForOffer(string $affiliateId, string $offerId, ?string $invitationToken = null): ?AgreementTerms
    {
        $this->assertAffiliatePrincipal($affiliateId);

        $offer = $this->accessibleOffer($offerId, $affiliateId, $invitationToken);

        return $this->withOfferOwner($offer, fn (): ?AgreementTerms => $this->enrollment->activeAgreementFor((string) $offer->getKey(), $affiliateId));
    }

    public function pendingAgreementForOffer(string $affiliateId, string $offerId, ?string $invitationToken = null): ?AffiliateOfferAgreement
    {
        $this->assertAffiliatePrincipal($affiliateId);

        $offer = $this->accessibleOffer($offerId, $affiliateId, $invitationToken);

        return AffiliateOfferAgreement::query()
            ->withoutOwnerScope()
            ->where('offer_id', $offer->getKey())
            ->where('affiliate_id', $affiliateId)
            ->where('status', AgreementStatus::Proposed)
            ->orderByDesc('version')
            ->first();
    }

    public function acceptAgreement(string $affiliateId, string $agreementId, ?string $invitationToken = null, ?string $expectedOfferId = null): AffiliateOfferAgreement
    {
        $agreement = $this->creatorAgreement($affiliateId, $agreementId, $expectedOfferId);
        $offer = $this->accessibleOffer((string) $agreement->offer_id, $affiliateId, $invitationToken);

        return $this->executeAgreementAcceptance($affiliateId, $agreement, $offer);
    }

    public function rejectAgreement(string $affiliateId, string $agreementId, ?string $invitationToken = null, ?string $expectedOfferId = null): AffiliateOfferAgreement
    {
        $agreement = $this->creatorAgreement($affiliateId, $agreementId, $expectedOfferId);
        $offer = $this->accessibleOffer((string) $agreement->offer_id, $affiliateId, $invitationToken);

        return $this->withOfferOwner($offer, fn (): AffiliateOfferAgreement => $this->rejectOfferAgreement->execute(
            (string) $agreement->getKey(),
            CommercialAgreementAuthorizer::creatorReference($affiliateId),
        ));
    }

    /**
     * Targeted dashboard review of an agreement addressed to this exact
     * affiliate. Commercial agreement and offer enrollment are separate
     * native concepts: a merchant may target terms to a creator who has
     * no invitation, application, or offer access yet. This path
     * deliberately does not resolve `accessibleOffer()` — it grants no
     * private/unlisted offer visibility, application, or link creation,
     * only the counterparty accept/reject of the targeted agreement
     * under the native authorizer and the site owner's context.
     */
    public function acceptTargetedAgreement(string $affiliateId, string $agreementId): AffiliateOfferAgreement
    {
        $agreement = $this->creatorAgreement($affiliateId, $agreementId);
        $offer = $this->targetedAgreementOffer($agreement);

        return $this->executeAgreementAcceptance($affiliateId, $agreement, $offer);
    }

    /**
     * Native acceptance stays the ultimate authority under its
     * transaction. The pre-flight expiry check and the exact-message
     * race conversion only turn the native expired rejection into a
     * safe, specific validation message after principal/target lookup;
     * every other failure propagates untouched.
     */
    private function executeAgreementAcceptance(string $affiliateId, AffiliateOfferAgreement $agreement, AffiliateOffer $offer): AffiliateOfferAgreement
    {
        $this->assertAgreementAcceptable($agreement);

        try {
            return $this->withOfferOwner($offer, fn (): AffiliateOfferAgreement => $this->acceptOfferAgreement->execute(
                (string) $agreement->getKey(),
                CommercialAgreementAuthorizer::creatorReference($affiliateId),
            ));
        } catch (InvalidArgumentException $exception) {
            if ($exception->getMessage() === 'Expired commercial agreements cannot be accepted.') {
                $fresh = AffiliateOfferAgreement::query()
                    ->withoutOwnerScope()
                    ->whereKey($agreement->getKey())
                    ->first();

                if ($fresh instanceof AffiliateOfferAgreement) {
                    $this->assertAgreementAcceptable($fresh);
                }
            }

            throw $exception;
        }
    }

    private function assertAgreementAcceptable(AffiliateOfferAgreement $agreement): void
    {
        if (app(AffiliateDashboardService::class)->agreementAcceptanceExpired($agreement)) {
            throw ValidationException::withMessages(['agreement' => 'These proposed terms have expired and can no longer be accepted.']);
        }
    }

    public function rejectTargetedAgreement(string $affiliateId, string $agreementId): AffiliateOfferAgreement
    {
        $agreement = $this->creatorAgreement($affiliateId, $agreementId);
        $offer = $this->targetedAgreementOffer($agreement);

        return $this->withOfferOwner($offer, fn (): AffiliateOfferAgreement => $this->rejectOfferAgreement->execute(
            (string) $agreement->getKey(),
            CommercialAgreementAuthorizer::creatorReference($affiliateId),
        ));
    }

    public function agreementAcceptanceMessage(AffiliateOfferAgreement $agreement): string
    {
        if ($agreement->isEffectiveAt(CarbonImmutable::now())) {
            return 'Agreement accepted. Your agreed terms now apply to this offer.';
        }

        $startsAt = $agreement->effectiveStart();

        if ($startsAt !== null) {
            return 'Agreement accepted. Your agreed terms take effect on '.$startsAt->setTimezone(config('app.display_timezone'))->format('j M Y, H:i T').'.';
        }

        return 'Agreement accepted.';
    }

    private function targetedAgreementOffer(AffiliateOfferAgreement $agreement): AffiliateOffer
    {
        $offer = AffiliateOffer::query()->withoutOwnerScope()->whereKey($agreement->offer_id)->first();

        abort_unless($offer instanceof AffiliateOffer, 404);

        return $offer;
    }

    private function creatorAgreement(string $affiliateId, string $agreementId, ?string $expectedOfferId = null): AffiliateOfferAgreement
    {
        abort_unless($agreementId === mb_strtolower($agreementId) && Str::isUuid($agreementId), 404);

        $this->assertAffiliatePrincipal($affiliateId);
        $this->assertCreatorAccess($affiliateId);

        $agreement = AffiliateOfferAgreement::query()
            ->withoutOwnerScope()
            ->where('affiliate_id', $affiliateId)
            ->whereKey($agreementId)
            ->first();

        abort_unless($agreement instanceof AffiliateOfferAgreement, 404);
        abort_unless($expectedOfferId === null || (string) $agreement->offer_id === $expectedOfferId, 404);

        return $agreement;
    }

    private function withOfferOwner(AffiliateOffer $offer, Closure $callback): mixed
    {
        $site = app(SitesApi::class)->findByIdUnscoped((string) $offer->site_id);

        abort_unless($site !== null, 404);

        $owner = OwnerContext::fromTypeAndIdOrFail($site->ownerType, $site->ownerId);

        return OwnerContext::withOwner($owner, $callback);
    }

    public function findActiveInvitation(string $token, string $affiliateId): ?AffiliateOfferInvitation
    {
        $this->assertCreatorAccess($affiliateId);

        if ($token === '') {
            return null;
        }

        $invitation = AffiliateOfferInvitation::query()
            ->withoutOwnerScope()
            ->where('token', $token)
            ->first();

        if (! $invitation instanceof AffiliateOfferInvitation || ! $invitation->isActive()) {
            return null;
        }

        if ($invitation->affiliate_id !== null && (string) $invitation->affiliate_id !== $affiliateId) {
            return null;
        }

        $invitation->load(['offer' => fn ($query) => $query->withoutOwnerScope()->where('status', OfferStatus::Published)->whereSiteVerified()->with(['site' => fn ($site) => $site->withoutOwnerScope()->where('status', SiteStatus::Verified)->whereNotNull('verified_at')])]);

        return $invitation->offer instanceof AffiliateOffer ? $invitation : null;
    }

    public function acceptInvitation(string $token, string $affiliateId): AffiliateOfferApplication
    {
        $this->assertCreatorAccess($affiliateId);

        try {
            return $this->acceptOfferInvitation->execute($token, $affiliateId);
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'Invitation is no longer valid.') {
                throw $exception;
            }

            $existing = AffiliateOfferInvitation::query()
                ->withoutOwnerScope()
                ->where('token', $token)
                ->first();

            abort_if(
                $existing instanceof AffiliateOfferInvitation
                    && $existing->isActive()
                    && $existing->affiliate_id !== null
                    && (string) $existing->affiliate_id !== $affiliateId,
                403,
                'This invitation belongs to another creator.',
            );

            abort(404, $exception->getMessage());
        }
    }

    public function accessibleOffer(string $offerId, string $affiliateId, ?string $invitationToken = null): AffiliateOffer
    {
        $this->assertCreatorAccess($affiliateId);
        $offer = AffiliateOffer::query()
            ->withoutOwnerScope()
            ->whereKey($offerId)
            ->where('status', OfferStatus::Published)
            ->whereSiteVerified()
            ->first();

        abort_unless($offer instanceof AffiliateOffer, 404);

        if ($offer->visibility === OfferVisibility::Public) {
            return $offer;
        }

        $hasApplication = AffiliateOfferApplication::query()
            ->withoutOwnerScope()
            ->where('offer_id', $offer->getKey())
            ->where('affiliate_id', $affiliateId)
            ->exists();

        if ($hasApplication) {
            return $offer;
        }

        $invitation = $this->findActiveInvitation((string) $invitationToken, $affiliateId);

        if ($invitation instanceof AffiliateOfferInvitation && (string) $invitation->offer_id === (string) $offer->getKey()) {
            return $offer;
        }

        abort(404);
    }

    public function paginatePublicSites(?string $search = null): LengthAwarePaginator
    {
        return AffiliateSite::query()
            ->withoutOwnerScope()
            ->where('status', SiteStatus::Verified)
            ->whereNotNull('verified_at')
            ->when($search !== null && mb_trim($search) !== '', fn ($query) => $query->where(function ($inner) use ($search): void {
                $pattern = LikeSearch::contains(mb_trim($search));
                LikeSearch::whereLike($inner, 'name', $pattern);
                LikeSearch::orWhereLike($inner, 'description', $pattern);
                LikeSearch::orWhereLike($inner, 'domain', $pattern);
            }))
            ->withCount(['offers' => fn ($query) => $query
                ->withoutOwnerScope()
                ->where('status', OfferStatus::Published)
                ->where('visibility', OfferVisibility::Public)])
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(24);
    }

    public function publicSite(string $siteId): AffiliateSite
    {
        return AffiliateSite::query()
            ->withoutOwnerScope()
            ->whereKey($siteId)
            ->where('status', SiteStatus::Verified)
            ->whereNotNull('verified_at')
            ->firstOrFail();
    }

    public function paginatePublicOffersForSite(AffiliateSite $site): LengthAwarePaginator
    {
        return $this->orderedPublicOffers()->where('site_id', $site->getKey())->paginate(24);
    }

    /**
     * @param  iterable<string>  $offerIds
     * @return array<string, ApplicationStatus> Application status keyed by offer id.
     */
    public function applicationStatuses(string $affiliateId, iterable $offerIds): array
    {
        $ids = $offerIds instanceof Collection ? $offerIds->all() : [...$offerIds];

        if ($ids === []) {
            return [];
        }

        return array_filter($this->enrollment->creatorApplicationStatusMap($affiliateId, $ids));
    }

    public function applyToOffer(string $affiliateId, string $offerId, ?string $reason = null, ?string $invitationToken = null): AffiliateOfferApplication
    {
        $offer = $this->accessibleOffer($offerId, $affiliateId, $invitationToken);

        try {
            return $this->applyToOffer->execute((string) $offer->getKey(), $affiliateId, $reason, $invitationToken);
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'Invitation is no longer valid.') {
                abort(404, $exception->getMessage());
            }

            throw $exception;
        }
    }

    public function ensureDefaultLink(string $affiliateId, string $offerId): AffiliateOfferLink
    {
        $resolver = app(AffiliateIdentityResolver::class);
        $affiliate = $resolver->find($affiliateId);
        abort_unless($affiliate instanceof NetworkAffiliate, 404);
        $owner = OwnerContext::fromTypeAndIdOrFail($affiliate->ownerType, $affiliate->ownerId);
        abort_unless($owner instanceof User && $owner->hasVerifiedEmail(), 403);

        return OwnerContext::withOwner($owner, function () use ($affiliateId, $offerId, $resolver, $owner): AffiliateOfferLink {
            $connection = $owner->getConnection();

            return $connection->transaction(function () use ($affiliateId, $offerId, $resolver, $connection): AffiliateOfferLink {
                $resolver->lockForWrite($affiliateId, spl_object_id($connection));
                $offer = $this->accessibleOffer($offerId, $affiliateId);
                abort_unless($this->enrollment->isApprovedForOfferUnscoped($offerId, $affiliateId), 403);

                $existing = $this->activeCreatorLinks($affiliateId)
                    ->where('offer_id', $offer->getKey())
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->first();

                return $existing ?? $this->createOfferLink->execute((string) $offer->getKey(), $affiliateId, [
                    'link_style' => 'short',
                    'metadata' => ['created_from' => 'auto_default'],
                ]);
            });
        });
    }

    /**
     * @param  iterable<string>  $offerIds
     * @return array<string, string> Tracking URL keyed by offer id.
     */
    public function defaultLinkUrls(string $affiliateId, iterable $offerIds): array
    {
        $ids = $offerIds instanceof \Traversable ? iterator_to_array($offerIds) : array_values((array) $offerIds);

        if ($ids === []) {
            return [];
        }

        $urls = [];

        $ranked = $this->activeCreatorLinks($affiliateId)
            ->whereIn('offer_id', $ids)
            ->select('id')
            ->selectRaw('row_number() over (partition by offer_id order by created_at, id) as link_rank')
            ->toBase();

        $firstIds = $ranked->getConnection()->query()
            ->fromSub($ranked, 'ranked_links')
            ->where('link_rank', 1)
            ->select('id');

        foreach (AffiliateOfferLink::query()->withoutOwnerScope()->whereIn('id', $firstIds)->with(['link' => fn ($query) => $query->withoutOwnerScope()])->get() as $link) {
            $urls[(string) $link->offer_id] = $this->offerTrackingUrl($link);
        }

        return $urls;
    }

    private function activeCreatorLinks(string $affiliateId): Builder
    {
        $this->assertCreatorAccess($affiliateId);

        return AffiliateOfferLink::query()
            ->withoutOwnerScope()
            ->where('affiliate_id', $affiliateId)
            ->where('is_active', true)
            ->whereHas('link', fn ($query) => $query->withoutOwnerScope()
                ->whereNull('deactivated_at')
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
                ->where(fn ($query) => $query->whereNull('max_clicks')->orWhereColumn('counted_clicks', '<', 'max_clicks')));
    }

    private function assertCreatorAccess(string $affiliateId): void
    {
        abort_unless(app(AffiliateIdentityResolver::class)->findAccessible($affiliateId) instanceof NetworkAffiliate, 403);
    }

    private function assertAffiliatePrincipal(string $affiliateId): void
    {
        abort_unless($affiliateId === mb_strtolower($affiliateId) && Str::isUuid($affiliateId), 403);

        $user = Auth::user();

        abort_unless($user instanceof User && $user->hasVerifiedEmail(), 403);

        if ($user->is_admin) {
            return;
        }

        $affiliate = app(AffiliateIdentityResolver::class)->find($affiliateId);

        abort_unless($affiliate instanceof NetworkAffiliate
            && $affiliate->ownerType === $user->getMorphClass()
            && (string) $affiliate->ownerId === (string) $user->getKey(), 403);
    }

    public function generateUniqueHandle(string $name): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $handle = PublicHandle::generate($name);

            if (! User::query()->where('handle', $handle)->exists()) {
                return $handle;
            }
        }

        return 'creator-'.Str::lower(Str::random(24));
    }

    public function affiliateHandle(string $affiliateId): string
    {
        $affiliate = app(AffiliateIdentityResolver::class)->findAccessible($affiliateId);

        abort_unless($affiliate instanceof NetworkAffiliate, 404, 'Affiliate not found.');

        return $affiliate->handle;
    }

    public function createOfferLink(string $affiliateId, string $offerId, ?string $subId = null, ?string $customParameters = null, ?string $linkStyle = null, ?string $linkLabel = null, ?string $subId2 = null, ?string $subId3 = null): AffiliateOfferLink
    {
        $offer = $this->accessibleOffer($offerId, $affiliateId);
        abort_unless($this->enrollment->isApprovedForOfferUnscoped((string) $offer->getKey(), $affiliateId), 403, 'Apply and get approved before creating a link.');

        $options = [
            'sub_id' => $subId,
            'sub_id_2' => $subId2,
            'sub_id_3' => $subId3,
            'custom_parameters' => $customParameters,
            'link_label' => $linkLabel,
            'metadata' => ['created_from' => 'rizq_dashboard'],
        ];

        if (in_array($linkStyle, ['short', 'branded'], true)) {
            $options['link_style'] = $linkStyle;
        }

        return $this->createOfferLink->execute((string) $offer->getKey(), $affiliateId, $options);
    }

    /**
     * @param  array<string, string>  $utms
     */
    public function buildUtmParameters(array $utms): ?string
    {
        $allowed = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

        $filtered = [];

        foreach ($allowed as $key) {
            $value = mb_trim((string) ($utms[$key] ?? ''));

            if ($value !== '') {
                $filtered[$key] = $value;
            }
        }

        return $filtered === [] ? null : http_build_query($filtered);
    }

    public function offerTrackingUrl(AffiliateOfferLink $link): string
    {
        $link->loadMissing(['link' => fn ($query) => $query->withoutOwnerScope()]);
        $tracked = $link->link;

        if ($tracked === null) {
            throw new RuntimeException('Offer link has no tracked link.');
        }

        return $tracked->cloakedUrl();
    }

    public function creativeEmbedCode(AffiliateOfferCreative $creative, string $trackingUrl): ?string
    {
        $url = htmlspecialchars($trackingUrl, ENT_QUOTES, 'UTF-8');
        $name = htmlspecialchars((string) $creative->name, ENT_QUOTES, 'UTF-8');

        return match ($creative->type) {
            CreativeType::Banner, CreativeType::Image => $creative->getAssetUrl() === null
                ? $this->anchorEmbed($url, $name)
                : sprintf(
                    '<a href="%s" rel="sponsored"><img src="%s" alt="%s"></a>',
                    $url,
                    htmlspecialchars((string) $creative->getAssetUrl(), ENT_QUOTES, 'UTF-8'),
                    $name,
                ),
            CreativeType::Html, CreativeType::Email => $this->htmlEmbed($creative->html_code, $url),
            default => $this->anchorEmbed($url, $name),
        };
    }

    private function htmlEmbed(?string $html, string $trackingUrl): ?string
    {
        if ($html === null || mb_trim($html) === '') {
            return null;
        }

        return str_replace('{{tracking_url}}', $trackingUrl, $html);
    }

    private function anchorEmbed(string $trackingUrl, string $label): string
    {
        return sprintf('<a href="%s" rel="sponsored">%s</a>', $trackingUrl, $label);
    }
}
