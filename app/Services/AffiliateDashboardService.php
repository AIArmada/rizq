<?php

declare(strict_types=1);

namespace App\Services;

use AIArmada\AffiliateNetwork\Data\LegStatus;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferCoupon;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferDeal;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\NetworkConversionLeg;
use AIArmada\AffiliateNetwork\Features\Ledger\Queries\CreatorBalancesQuery;
use AIArmada\AffiliateNetwork\Features\Postbacks\Actions\ConfigureCreatorPostback;
use AIArmada\AffiliateNetwork\Features\Postbacks\Actions\DeleteCreatorPostback;
use AIArmada\AffiliateNetwork\Features\Postbacks\Models\CreatorPostbackDelivery;
use AIArmada\AffiliateNetwork\Features\Postbacks\Models\CreatorPostbackEndpoint;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class AffiliateDashboardService
{
    public function __construct(
        private readonly ConfigureCreatorPostback $configureCreatorPostback,
        private readonly DeleteCreatorPostback $deleteCreatorPostback,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(string $affiliateId): array
    {
        $totals = AffiliateOfferLink::query()
            ->where('affiliate_id', $affiliateId)
            ->selectRaw('coalesce(sum(clicks), 0) as clicks, coalesce(sum(conversions), 0) as conversions, count(*) as links')
            ->first();

        $clicks = (int) ($totals->clicks ?? 0);
        $conversions = (int) ($totals->conversions ?? 0);
        $summaries = app(CreatorBalancesQuery::class)->for($affiliateId);

        $earnings = [];
        $pendingEarnings = [];
        $payableEarnings = [];
        $paidEarnings = [];
        $reversedEarnings = [];

        foreach ($summaries as $currency => $summary) {
            $earned = $summary->netPayableMinor + $summary->paidMinor;

            if ($earned !== 0) {
                $earnings[$currency] = $earned;
            }

            if ($summary->pendingMinor !== 0) {
                $pendingEarnings[$currency] = $summary->pendingMinor;
            }

            if ($summary->payableMinor !== 0) {
                $payableEarnings[$currency] = $summary->payableMinor;
            }

            if ($summary->paidMinor !== 0) {
                $paidEarnings[$currency] = $summary->paidMinor;
            }

            if ($summary->reversedMinor !== 0) {
                $reversedEarnings[$currency] = $summary->reversedMinor;
            }
        }

        $revenue = NetworkConversionLeg::query()->where('affiliate_id', $affiliateId)->where('status', LegStatus::Posted)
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
            'pending_earnings' => $this->formatCurrencies($pendingEarnings),
            'payable_earnings' => $this->formatCurrencies($payableEarnings),
            'paid_earnings' => $this->formatCurrencies($paidEarnings),
            'reversed_earnings' => $this->formatCurrencies($reversedEarnings),
            'balance_summaries' => $summaries,
        ];
    }

    /** @return Collection<int, NetworkConversionLeg> */
    public function conversions(string $affiliateId): Collection
    {
        return NetworkConversionLeg::query()->where('affiliate_id', $affiliateId)
            ->with('offer')->latest()->limit(20)->get();
    }

    /**
     * @return Collection<int, AffiliateOfferCoupon>
     */
    public function coupons(string $affiliateId): Collection
    {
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
            ->with('offer')
            ->latest()
            ->get();
    }

    /**
     * @return Collection<int, AffiliateOfferDeal>
     */
    public function deals(string $affiliateId): Collection
    {
        $now = CarbonImmutable::now();

        return AffiliateOfferDeal::query()
            ->withoutOwnerScope()
            ->where('affiliate_id', $affiliateId)
            ->where('is_active', true)
            ->where(function ($query) use ($now): void {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            })
            ->with('offer')
            ->latest()
            ->get();
    }

    /**
     * @return Collection<int, CreatorPostbackEndpoint>
     */
    public function postbackEndpoints(string $affiliateId): Collection
    {
        return CreatorPostbackEndpoint::query()
            ->where('affiliate_id', $affiliateId)
            ->latest()
            ->get();
    }

    /**
     * Offer labels for the offers referenced by creator postback endpoints.
     *
     * @param  Collection<int, CreatorPostbackEndpoint>  $endpoints
     * @return array<string, AffiliateOffer>
     */
    public function postbackEndpointOffers(Collection $endpoints): array
    {
        $offerIds = $endpoints->pluck('offer_id')->filter()->unique()->values();

        if ($offerIds->isEmpty()) {
            return [];
        }

        return AffiliateOffer::query()
            ->withoutOwnerScope()
            ->whereIn('id', $offerIds->all())
            ->get()
            ->keyBy(fn (AffiliateOffer $offer): string => (string) $offer->getKey())
            ->all();
    }

    /**
     * @return Collection<int, CreatorPostbackDelivery>
     */
    public function postbackDeliveries(string $affiliateId, int $limit = 20): Collection
    {
        $endpointIds = CreatorPostbackEndpoint::query()
            ->where('affiliate_id', $affiliateId)
            ->pluck('id');

        if ($endpointIds->isEmpty()) {
            return collect();
        }

        return CreatorPostbackDelivery::query()
            ->whereIn('endpoint_id', $endpointIds->all())
            ->with('endpoint')
            ->latest()
            ->limit($limit)
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createPostbackEndpoint(string $affiliateId, array $data): CreatorPostbackEndpoint
    {
        return $this->configureCreatorPostback->execute($affiliateId, $data);
    }

    public function deletePostbackEndpoint(string $affiliateId, string $endpointId): void
    {
        $endpoint = CreatorPostbackEndpoint::query()->whereKey($endpointId)->first();

        abort_unless($endpoint instanceof CreatorPostbackEndpoint, 404);
        abort_unless((string) $endpoint->affiliate_id === $affiliateId, 403, 'Unauthorized postback endpoint.');

        $this->deleteCreatorPostback->execute($endpointId);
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
        return AffiliateOfferLink::query()
            ->where('affiliate_id', $affiliateId)
            ->with(['offer', 'link'])
            ->latest()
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
        return AffiliateOfferLink::query()
            ->where('affiliate_id', $affiliateId)
            ->where('offer_id', $offerId)
            ->with(['offer', 'link'])
            ->latest()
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
        $start = now()->subDays($days - 1)->startOfDay();

        $totals = AffiliateOfferLink::query()
            ->where('affiliate_id', $affiliateId)
            ->with(['link.clicks' => fn ($query) => $query
                ->where('is_bot', false)
                ->where('occurred_at', '>=', $start)])
            ->get()
            ->flatMap(fn (AffiliateOfferLink $link) => $link->link?->clicks ?? collect())
            ->groupBy(fn ($click): string => $click->occurred_at?->format('Y-m-d') ?? now()->format('Y-m-d'))
            ->map(fn (Collection $day): int => $day->count());

        return collect(range(0, $days - 1))
            ->map(function (int $offset) use ($start, $totals): array {
                $date = $start->copy()->addDays($offset);

                return [
                    'label' => $date->format('D'),
                    'value' => (int) $totals->get($date->format('Y-m-d'), 0),
                ];
            })
            ->all();
    }

    public function money(int $minor, string $currency = 'MYR'): string
    {
        $symbols = ['MYR' => 'RM', 'USD' => '$', 'SGD' => 'S$', 'EUR' => '€', 'GBP' => '£'];
        $symbol = $symbols[strtoupper($currency)] ?? strtoupper($currency);

        return $symbol.' '.number_format($minor / 100, 2);
    }

    private function decorateLink(AffiliateOfferLink $link): AffiliateOfferLink
    {
        $link->setAttribute('display_name', $link->offer?->name ?? 'Marketplace offer');
        $link->setAttribute('display_url', app(AffiliateMarketplaceService::class)->offerTrackingUrl($link));

        return $link;
    }
}
