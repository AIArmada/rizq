<?php

declare(strict_types=1);

namespace App\Services;

use AIArmada\AffiliateNetwork\Data\LegStatus;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Ledger\Models\NetworkConversionLeg;
use AIArmada\AffiliateNetwork\Features\Ledger\Queries\CreatorBalancesQuery;
use AIArmada\Links\Models\LinkClick;
use Illuminate\Support\Collection;

final class AffiliateDashboardService
{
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
        $earnings = array_map(static fn ($balance): int => $balance->payableMinor + $balance->paidMinor, app(CreatorBalancesQuery::class)->for($affiliateId));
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
        ];
    }

    /** @return Collection<int, NetworkConversionLeg> */
    public function conversions(string $affiliateId): Collection
    {
        return NetworkConversionLeg::query()->where('affiliate_id', $affiliateId)
            ->with('offer')->latest()->limit(20)->get();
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
            ->map(function (AffiliateOfferLink $link): AffiliateOfferLink {
                $link->setAttribute('link_kind', 'offer');
                $link->setAttribute('display_name', $link->offer?->name ?? 'Marketplace offer');
                $link->setAttribute('display_url', $link->link->cloakedUrl());

                return $link;
            })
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
            ->map(function (AffiliateOfferLink $link): AffiliateOfferLink {
                $link->setAttribute('link_kind', 'offer');
                $link->setAttribute('display_name', $link->offer?->name ?? 'Marketplace offer');
                $link->setAttribute('display_url', $link->link->cloakedUrl());

                return $link;
            })
            ->values();
    }

    /**
     * @return array<int, array{label: string, value: int}>
     */
    public function clicksTrend(string $affiliateId, int $days = 7): array
    {
        $linkIds = AffiliateOfferLink::query()
            ->where('affiliate_id', $affiliateId)
            ->select('id');

        $start = now()->subDays($days - 1)->startOfDay();

        $totals = LinkClick::query()
            ->where('subject_type', (new AffiliateOfferLink)->getMorphClass())
            ->whereIn('subject_id', $linkIds)
            ->where('is_bot', false)
            ->where('occurred_at', '>=', $start)
            ->select('occurred_at')
            ->toBase()
            ->cursor()
            ->countBy(fn (object $click): string => \Illuminate\Support\Carbon::parse($click->occurred_at)->format('Y-m-d'));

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
}
