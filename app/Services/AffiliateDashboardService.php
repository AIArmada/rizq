<?php

declare(strict_types=1);

namespace App\Services;

use AIArmada\AffiliateNetwork\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Services\CreatorBalances;
use AIArmada\AffiliateNetwork\Services\OfferLinkService;
use AIArmada\Links\Models\LinkClick;
use Illuminate\Support\Collection;

final class AffiliateDashboardService
{
    /**
     * @return array<string, int|float|string>
     */
    public function summary(string $affiliateId): array
    {
        $totals = AffiliateOfferLink::query()
            ->where('affiliate_id', $affiliateId)
            ->selectRaw('coalesce(sum(clicks), 0) as clicks, coalesce(sum(conversions), 0) as conversions, coalesce(sum(revenue), 0) as revenue, count(*) as links')
            ->first();

        $clicks = (int) ($totals->clicks ?? 0);
        $conversions = (int) ($totals->conversions ?? 0);
        $earnings = app(CreatorBalances::class)->for($affiliateId);
        $primaryCurrency = array_key_first($earnings) ?? 'MYR';

        return [
            'clicks' => $clicks,
            'conversions' => $conversions,
            'revenue' => $this->money((int) ($totals->revenue ?? 0)),
            'links' => (int) ($totals->links ?? 0),
            'conversion_rate' => $clicks > 0 ? round(($conversions / $clicks) * 100, 1) : 0.0,
            'earnings' => $this->money((int) ($earnings[$primaryCurrency] ?? 0), $primaryCurrency),
            'earnings_by_currency' => $earnings,
        ];
    }

    /**
     * @return Collection<int, AffiliateOfferLink>
     */
    public function links(string $affiliateId, int $limit = 8): Collection
    {
        return AffiliateOfferLink::query()
            ->where('affiliate_id', $affiliateId)
            ->with('offer')
            ->latest()
            ->limit($limit)
            ->get()
            ->map(function (AffiliateOfferLink $link): AffiliateOfferLink {
                $link->setAttribute('link_kind', 'offer');
                $link->setAttribute('display_name', $link->offer?->name ?? 'Marketplace offer');
                $link->setAttribute('display_url', app(OfferLinkService::class)->generateTrackingUrl($link));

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
            ->pluck('id')
            ->all();

        $start = now()->subDays($days - 1)->startOfDay();

        $totals = LinkClick::query()
            ->where('subject_type', (new AffiliateOfferLink)->getMorphClass())
            ->whereIn('subject_id', $linkIds)
            ->where('is_bot', false)
            ->where('occurred_at', '>=', $start)
            ->get()
            ->groupBy(fn (LinkClick $click): string => $click->occurred_at?->format('Y-m-d') ?? now()->format('Y-m-d'))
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
}
