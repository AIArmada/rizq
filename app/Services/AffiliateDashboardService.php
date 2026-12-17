<?php

declare(strict_types=1);

namespace App\Services;

use AIArmada\AffiliateNetwork\Contracts\AffiliateIdentityResolver;
use AIArmada\AffiliateNetwork\Data\AgreementStatus;
use AIArmada\AffiliateNetwork\Data\ApplicationStatus;
use AIArmada\AffiliateNetwork\Data\LegStatus;
use AIArmada\AffiliateNetwork\Data\NetworkAffiliate;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferCoupon;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Api\AgreementTerms;
use AIArmada\AffiliateNetwork\Features\Enrollment\Api\EnrollmentApi;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferAgreement;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\NetworkConversionLeg;
use AIArmada\AffiliateNetwork\Features\Ledger\Queries\CreatorCommercialSummaryQuery;
use AIArmada\AffiliateNetwork\Features\Postbacks\Actions\ConfigureCreatorPostback;
use AIArmada\AffiliateNetwork\Features\Postbacks\Actions\DeleteCreatorPostback;
use AIArmada\AffiliateNetwork\Features\Postbacks\Models\CreatorPostbackDelivery;
use AIArmada\AffiliateNetwork\Features\Postbacks\Models\CreatorPostbackEndpoint;
use AIArmada\AffiliateNetwork\Features\Sites\Api\SitesApi;
use AIArmada\Affiliates\Features\Conversions\Api\BalanceReader;
use AIArmada\CommerceSupport\Support\MoneyFormatter;
use AIArmada\CommerceSupport\Support\OwnerContext;
use AIArmada\Links\Models\LinkClick;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

final class AffiliateDashboardService
{
    /**
     * Principal resolutions cached for this service instance only, so
     * repeated guarded reads on a page resolve the affiliate owner once
     * instead of per call. The cache is flushed whenever the
     * authenticated principal changes (including through an admin
     * interlude) and instances are resolved transiently per Livewire
     * HTTP request in production; an instance must never be retained
     * across sessions or long-lived worker jobs.
     *
     * @var array<string, true>
     */
    private array $verifiedPrincipals = [];

    private ?string $verifiedPrincipalUserKey = null;

    public function __construct(
        private readonly ConfigureCreatorPostback $configureCreatorPostback,
        private readonly DeleteCreatorPostback $deleteCreatorPostback,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(string $affiliateId): array
    {
        $this->assertAffiliatePrincipal($affiliateId);

        $totals = AffiliateOfferLink::query()->withoutOwnerScope()
            ->where('affiliate_id', $affiliateId)
            ->selectRaw('coalesce(sum(clicks), 0) as clicks, coalesce(sum(conversions), 0) as conversions, count(*) as links')
            ->first();

        $clicks = (int) ($totals->clicks ?? 0);
        $conversions = (int) ($totals->conversions ?? 0);
        $balances = app(BalanceReader::class)->forAffiliate($affiliateId);
        $commercial = app(CreatorCommercialSummaryQuery::class)->for($affiliateId);
        $earnings = [];
        $holding = [];
        $available = [];
        $pending = [];
        $unfulfilled = [];
        $recorded = [];
        $hostPaid = [];
        $verifiedPaid = [];
        $outstanding = [];
        $paidEvidenceUnknown = false;
        $reversed = [];

        foreach ($balances as $balance) {
            $currency = $balance->currency;
            $earnings[$currency] = ($earnings[$currency] ?? 0) + $balance->lifetimeEarningsMinor;
            $holding[$currency] = ($holding[$currency] ?? 0) + $balance->holdingMinor;
            $available[$currency] = ($available[$currency] ?? 0) + $balance->availableMinor;
        }

        foreach ($commercial as $currency => $summary) {
            $pending[$currency] = $summary->pendingMinor;
            $unfulfilled[$currency] = $summary->unfulfilledMinor;
            $recorded[$currency] = $summary->recordedFulfillmentMinor;
            $hostPaid[$currency] = $summary->verifiedHostPaidMinor;
            $verifiedPaid[$currency] = $summary->verifiedPaidMinor;
            $outstanding[$currency] = $summary->outstandingMinor;
            $paidEvidenceUnknown = $paidEvidenceUnknown || $summary->paidEvidenceUnknown;
            $reversed[$currency] = $summary->reversedMinor;
        }

        $revenue = NetworkConversionLeg::query()->withoutOwnerScope()->where('affiliate_id', $affiliateId)->where('status', LegStatus::Posted)
            ->selectRaw('revenue_currency, coalesce(sum(revenue_minor), 0) as total')->groupBy('revenue_currency')
            ->pluck('total', 'revenue_currency')->map(fn ($minor): int => (int) $minor)->all();

        return [
            'clicks' => $clicks,
            'conversions' => $conversions,
            'revenue' => $this->formatCurrencies($revenue),
            'links' => (int) ($totals->links ?? 0),
            'conversion_rate' => $clicks > 0 ? round(($conversions / $clicks) * 100, 1) : 0.0,
            'earnings' => $this->formatCurrencies($earnings),
            'earnings_by_currency' => $earnings,
            'holding_earnings' => $this->formatCurrencies($holding),
            'available_earnings' => $this->formatCurrencies($available),
            'commercial_pending' => $this->formatCurrencies($pending),
            'commercial_unfulfilled' => $this->formatCurrencies($unfulfilled),
            'commercial_recorded' => $this->formatCurrencies($recorded),
            'verified_host_paid' => $this->formatCurrencies($hostPaid),
            'verified_paid_earnings' => $this->formatCurrencies($verifiedPaid),
            'earnings_outstanding' => $this->formatCurrencies($outstanding),
            'paid_evidence_unknown' => $paidEvidenceUnknown,
            'commercial_summaries' => $commercial,
            'reversed_earnings' => $this->formatCurrencies($reversed),
            'balance_summaries' => $balances,
        ];
    }

    /** @return Collection<int, NetworkConversionLeg> */
    public function conversions(string $affiliateId): Collection
    {
        $this->assertAffiliatePrincipal($affiliateId);

        return NetworkConversionLeg::query()->withoutOwnerScope()->where('affiliate_id', $affiliateId)
            ->with(['offer' => fn ($query) => $query->withoutOwnerScope()])->latest()->orderBy('id')->limit(20)->get();
    }

    public function paginateCoupons(string $affiliateId): LengthAwarePaginator
    {
        $this->assertAffiliatePrincipal($affiliateId);
        $this->assertCreatorAccess($affiliateId);
        $now = CarbonImmutable::now();

        return AffiliateOfferCoupon::query()
            ->withoutOwnerScope()
            ->where('affiliate_id', $affiliateId)
            ->where('is_active', true)
            ->where(function ($query) use ($now): void {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            })
            ->with(['offer' => fn ($query) => $query->withoutOwnerScope()->select(['id', 'name'])])
            ->latest()->orderBy('id')
            ->paginate(12, pageName: 'couponsPage');
    }

    public function paginateAgreements(string $affiliateId): LengthAwarePaginator
    {
        $this->assertAffiliatePrincipal($affiliateId);
        $this->assertCreatorAccess($affiliateId);

        $agreements = AffiliateOfferAgreement::query()
            ->withoutOwnerScope()
            ->where('affiliate_id', $affiliateId)
            ->whereIn('status', [AgreementStatus::Proposed, AgreementStatus::Accepted])
            ->with(['offer' => fn ($query) => $query->withoutOwnerScope()->select(['id', 'name', 'managed_program_id', 'site_id'])])
            ->latest()->orderBy('id')
            ->paginate(12, pageName: 'agreementsPage');

        $this->decorateAgreementPresentation($agreements->getCollection(), $affiliateId);

        return $agreements;
    }

    public function paginatePostbackEndpoints(string $affiliateId): LengthAwarePaginator
    {
        $this->assertAffiliatePrincipal($affiliateId);

        return CreatorPostbackEndpoint::query()
            ->where('affiliate_id', $affiliateId)
            ->latest()
            ->orderBy('id')
            ->paginate(24);
    }

    /**
     * Offer labels for the offers referenced by creator postback endpoints.
     *
     * @param  Collection<int, CreatorPostbackEndpoint>  $endpoints
     * @return array<string, AffiliateOffer>
     */
    public function postbackEndpointOffers(string $affiliateId, Collection $endpoints): array
    {
        $this->assertAffiliatePrincipal($affiliateId);

        $offerIds = $endpoints->pluck('offer_id')->filter()->unique()->values();

        if ($offerIds->isEmpty()) {
            return [];
        }

        return AffiliateOffer::query()
            ->withoutOwnerScope()
            ->whereIn('id', $offerIds->all())
            ->whereIn('id', $this->approvedOfferIdsQuery($affiliateId))
            ->get()
            ->keyBy(fn (AffiliateOffer $offer): string => (string) $offer->getKey())
            ->all();
    }

    /**
     * @return Collection<int, CreatorPostbackDelivery>
     */
    public function postbackDeliveries(string $affiliateId, int $limit = 20): Collection
    {
        $this->assertAffiliatePrincipal($affiliateId);

        $endpointIds = CreatorPostbackEndpoint::query()
            ->where('affiliate_id', $affiliateId)
            ->select('id');

        return CreatorPostbackDelivery::query()
            ->whereIn('endpoint_id', $endpointIds)
            ->latest()
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createPostbackEndpoint(string $affiliateId, array $data): CreatorPostbackEndpoint
    {
        $this->assertAffiliatePrincipal($affiliateId);

        $offerId = $data['offer_id'] ?? null;

        abort_if($offerId !== null && (! is_string($offerId) || ! app(EnrollmentApi::class)->isApprovedForOfferUnscoped($offerId, $affiliateId)), 422, 'Choose an offer you are approved to promote.');

        return $this->configureCreatorPostback->execute($affiliateId, $data);
    }

    public function deletePostbackEndpoint(string $affiliateId, string $endpointId): void
    {
        $this->assertAffiliatePrincipal($affiliateId);
        $this->assertCreatorAccess($affiliateId);

        $endpoint = CreatorPostbackEndpoint::query()
            ->where('affiliate_id', $affiliateId)
            ->whereKey($endpointId)
            ->first();

        abort_unless($endpoint instanceof CreatorPostbackEndpoint, 404);

        $this->deleteCreatorPostback->execute($endpointId);
    }

    public function approvedPostbackOffers(string $affiliateId): Collection
    {
        $this->assertAffiliatePrincipal($affiliateId);

        return AffiliateOffer::query()->withoutOwnerScope()
            ->whereIn('id', $this->approvedOfferIdsQuery($affiliateId))
            ->orderBy('name')->orderBy('id')->get(['id', 'name']);
    }

    private function approvedOfferIdsQuery(string $affiliateId): Builder
    {
        $this->assertCreatorAccess($affiliateId);

        return AffiliateOfferApplication::query()->withoutOwnerScope()
            ->where('affiliate_id', $affiliateId)
            ->where('status', ApplicationStatus::Approved)
            ->select('offer_id');
    }

    private function assertCreatorAccess(string $affiliateId): void
    {
        abort_unless(app(AffiliateIdentityResolver::class)->findAccessible($affiliateId) instanceof NetworkAffiliate, 403);
    }

    /**
     * Presentation mirror of the native acceptance time window only:
     * native `AcceptOfferAgreement` remains the ultimate authority
     * inside its transaction. A proposal whose `ends_at` is at or
     * before the later of now and its `starts_at` can no longer be
     * accepted, so surfaces must not present it as actionable.
     */
    public function agreementAcceptanceExpired(AffiliateOfferAgreement $agreement): bool
    {
        if ($agreement->status !== AgreementStatus::Proposed || $agreement->ends_at === null) {
            return false;
        }

        $now = CarbonImmutable::now();
        $effectiveStart = $agreement->starts_at !== null && $agreement->starts_at->gt($now) ? $agreement->starts_at : $now;

        return $agreement->ends_at->lte($effectiveStart);
    }

    /**
     * Whether any later accepted version of the same offer/affiliate
     * pair is already in effect. Mirrors the native resolution and
     * termination predicates over successor facts only: every later
     * accepted version counts (not just the immediate successor),
     * cancelled-before-start versions are skipped, and an ended
     * successor still supersedes (it never resurrects its predecessor).
     *
     * @param  iterable<AffiliateOfferAgreement>  $pairVersions
     */
    public function agreementSupersededInEffect(AffiliateOfferAgreement $agreement, iterable $pairVersions): bool
    {
        if ($agreement->accepted_at === null) {
            return false;
        }

        $now = CarbonImmutable::now();

        foreach ($pairVersions as $candidate) {
            if (! $candidate instanceof AffiliateOfferAgreement
                || (int) $candidate->version <= (int) $agreement->version
                || $candidate->accepted_at === null) {
                continue;
            }

            $start = $candidate->effectiveStart();

            if ($start === null || $start->gt($now) || $candidate->wasCancelledBeforeStart()) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * Presentation label derived from the authoritative native
     * `activeAgreementFor` read plus batched successor facts for the
     * same offer/affiliate pair. Stored status is never rewritten;
     * scheduled, active, superseded, terminated, rejected, and ended
     * presentations stay distinct.
     *
     * @param  iterable<AffiliateOfferAgreement>  $pairVersions
     */
    public function agreementPresentationLabel(AffiliateOfferAgreement $agreement, ?AgreementTerms $activeTerms, iterable $pairVersions): string
    {
        if ($agreement->status === AgreementStatus::Proposed) {
            return $this->agreementAcceptanceExpired($agreement) ? 'Expired proposal' : 'Awaiting your decision';
        }

        if ($agreement->status === AgreementStatus::Rejected) {
            return 'Rejected';
        }

        if ($agreement->status === AgreementStatus::Terminated) {
            return 'Terminated';
        }

        $effectiveStart = $agreement->effectiveStart();

        if ($effectiveStart !== null && $effectiveStart->isFuture()) {
            return 'Agreed terms start '.$effectiveStart->setTimezone(config('app.display_timezone'))->format('j M Y, H:i T');
        }

        if ($this->agreementSupersededInEffect($agreement, $pairVersions)) {
            return 'Superseded';
        }

        if ($agreement->isEffectiveAt(CarbonImmutable::now())) {
            return 'Active agreed terms';
        }

        return 'Agreed terms ended '.($agreement->ends_at?->setTimezone(config('app.display_timezone'))->format('j M Y, H:i T') ?? '');
    }

    public function agreementStatusLabel(AffiliateOfferAgreement $agreement): string
    {
        return $this->agreementPresentationLabel($agreement, null, []);
    }

    /**
     * Batch-load successor facts and the authoritative active terms
     * per distinct offer so a page of agreements labels each version
     * without per-row queries or history rewrites.
     *
     * @param  Collection<int, AffiliateOfferAgreement>  $agreements
     */
    private function decorateAgreementPresentation(Collection $agreements, string $affiliateId): void
    {
        if ($agreements->isEmpty()) {
            return;
        }

        $offerIds = $agreements->pluck('offer_id')->unique()->values();
        $versionsByOffer = AffiliateOfferAgreement::query()
            ->withoutOwnerScope()
            ->where('affiliate_id', $affiliateId)
            ->whereIn('offer_id', $offerIds->all())
            ->get()
            ->groupBy(fn (AffiliateOfferAgreement $version): string => (string) $version->offer_id);

        $activeByOffer = [];

        foreach ($offerIds as $offerId) {
            $offer = $agreements->first(fn (AffiliateOfferAgreement $item): bool => (string) $item->offer_id === (string) $offerId)?->offer;
            $siteId = $offer?->site_id;

            if ($siteId === null) {
                continue;
            }

            $site = app(SitesApi::class)->findByIdUnscoped((string) $siteId);

            if ($site === null) {
                continue;
            }

            $owner = OwnerContext::fromTypeAndIdOrFail($site->ownerType, $site->ownerId);
            $activeByOffer[(string) $offerId] = OwnerContext::withOwner($owner, fn (): ?AgreementTerms => app(EnrollmentApi::class)->activeAgreementFor((string) $offerId, $affiliateId));
        }

        foreach ($agreements as $agreement) {
            $pairVersions = $versionsByOffer->get((string) $agreement->offer_id, collect());
            $agreement->setAttribute('presentation_label', $this->agreementPresentationLabel($agreement, $activeByOffer[(string) $agreement->offer_id] ?? null, $pairVersions));
            $agreement->setAttribute('superseded_in_effect', $this->agreementSupersededInEffect($agreement, $pairVersions));
        }
    }

    private function assertAffiliatePrincipal(string $affiliateId): void
    {
        abort_unless($affiliateId === mb_strtolower($affiliateId) && Str::isUuid($affiliateId), 403);

        $user = Auth::user();

        abort_unless($user instanceof User && $user->hasVerifiedEmail(), 403);

        if ($user->is_admin) {
            $this->verifiedPrincipals = [];
            $this->verifiedPrincipalUserKey = null;

            return;
        }

        $userKey = (string) $user->getKey();

        if ($this->verifiedPrincipalUserKey !== $userKey) {
            $this->verifiedPrincipals = [];
            $this->verifiedPrincipalUserKey = $userKey;
        }

        $principalKey = $userKey.'|'.$affiliateId;

        if (isset($this->verifiedPrincipals[$principalKey])) {
            return;
        }

        $affiliate = app(AffiliateIdentityResolver::class)->find($affiliateId);

        abort_unless($affiliate instanceof NetworkAffiliate
            && $affiliate->ownerType === $user->getMorphClass()
            && (string) $affiliate->ownerId === (string) $user->getKey(), 403);

        $this->verifiedPrincipals[$principalKey] = true;
    }

    /** @param array<string, int> $amounts */
    private function formatCurrencies(array $amounts): string
    {
        if ($amounts === []) {
            return $this->money(0);
        }

        ksort($amounts);

        return collect($amounts)->map(fn (int $minor, string $currency): string => $this->money($minor, $currency ?: 'MYR'))->implode(' · ');
    }

    /**
     * @return Collection<int, AffiliateOfferLink>
     */
    public function links(string $affiliateId, int $limit = 8): Collection
    {
        $this->assertAffiliatePrincipal($affiliateId);

        return AffiliateOfferLink::query()->withoutOwnerScope()
            ->where('affiliate_id', $affiliateId)
            ->whereNotNull('link_id')
            ->with(['offer' => fn ($query) => $query->withoutOwnerScope(), 'link' => fn ($query) => $query->withoutOwnerScope()])
            ->latest()
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->map(fn (AffiliateOfferLink $link): AffiliateOfferLink => $this->decorateLink($link))
            ->values();
    }

    /**
     * @return Collection<int, AffiliateOfferLink>
     */
    public function linksForOffer(string $affiliateId, string $offerId, int $limit = 8): Collection
    {
        $this->assertAffiliatePrincipal($affiliateId);

        return AffiliateOfferLink::query()->withoutOwnerScope()
            ->where('affiliate_id', $affiliateId)
            ->where('offer_id', $offerId)
            ->whereNotNull('link_id')
            ->with(['offer' => fn ($query) => $query->withoutOwnerScope(), 'link' => fn ($query) => $query->withoutOwnerScope()])
            ->latest()
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->map(fn (AffiliateOfferLink $link): AffiliateOfferLink => $this->decorateLink($link))
            ->values();
    }

    /**
     * @return array<int, array{label: string, value: int}>
     */
    public function clicksTrend(string $affiliateId, int $days = 7): array
    {
        $this->assertAffiliatePrincipal($affiliateId);

        $days = max(1, min(30, $days));
        $start = CarbonImmutable::now(config('app.display_timezone'))->subDays($days - 1)->startOfDay();
        $linkIds = AffiliateOfferLink::query()->withoutOwnerScope()->where('affiliate_id', $affiliateId)
            ->whereNotNull('link_id')->select('link_id');
        $query = LinkClick::query()->withoutOwnerScope()->whereIn('link_id', $linkIds)
            ->where('is_bot', false)
            ->where('occurred_at', '>=', $start->utc())
            ->where('occurred_at', '<', $start->addDays($days)->utc())
            ->toBase();

        $dates = [];

        for ($offset = 0; $offset < $days; $offset++) {
            $date = $start->copy()->addDays($offset);
            $dates[] = $date;
            $query->selectRaw(
                'sum(case when occurred_at >= ? and occurred_at < ? then 1 else 0 end) as day_'.$offset,
                [$date->utc(), $date->addDay()->utc()],
            );
        }

        $totals = $query->first();

        return array_map(static fn ($date, int $offset): array => [
            'label' => $date->format('D'),
            'value' => (int) ($totals->{'day_'.$offset} ?? 0),
        ], $dates, array_keys($dates));
    }

    public function money(int $minor, string $currency = 'MYR'): string
    {
        return rtrim(MoneyFormatter::symbol($currency)).' '.MoneyFormatter::decimalFromMinor($minor, $currency);
    }

    private function decorateLink(AffiliateOfferLink $link): AffiliateOfferLink
    {
        $link->setAttribute('display_name', $link->offer?->name ?? 'Marketplace offer');
        $link->setAttribute('display_url', app(AffiliateMarketplaceService::class)->offerTrackingUrl($link));

        return $link;
    }
}
