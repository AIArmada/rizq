<?php

declare(strict_types=1);

namespace App\Services;

use AIArmada\AffiliateNetwork\Models\AffiliateOfferLink;
use AIArmada\Affiliates\Models\Affiliate;
use AIArmada\Affiliates\Models\AffiliateConversion;
use AIArmada\Affiliates\Models\AffiliateLink;
use AIArmada\Affiliates\States\ApprovedConversion;
use AIArmada\Affiliates\States\PaidConversion;
use AIArmada\Affiliates\States\PendingConversion;
use Illuminate\Support\Collection;

final class AffiliateDashboardService
{
    /**
     * @return array<string, int|float|string>
     */
    public function summary(Affiliate $affiliate): array
    {
        $balance = $affiliate->balance;
        $conversions = $affiliate->conversions();
        $approved = (int) (clone $conversions)->where('status', ApprovedConversion::value())->sum('commission_minor');
        $pending = (int) (clone $conversions)->whereIn('status', [PendingConversion::value(), 'qualified'])->sum('commission_minor');
        $paid = (int) (clone $conversions)->where('status', PaidConversion::value())->sum('commission_minor');
        $coreClicks = (int) AffiliateLink::query()->where('affiliate_id', $affiliate->getKey())->sum('clicks');
        $networkClicks = (int) AffiliateOfferLink::query()->where('affiliate_id', $affiliate->getKey())->sum('clicks');
        $totalClicks = $coreClicks + $networkClicks;
        $conversionCount = (int) (clone $conversions)->count();
        $revenue = (int) (clone $conversions)->sum('value_minor');

        return [
            'available' => $this->money((int) ($balance?->available_minor ?? 0), $affiliate->currency),
            'holding' => $this->money((int) ($balance?->holding_minor ?? 0), $affiliate->currency),
            'lifetime' => $this->money((int) ($balance?->lifetime_earnings_minor ?? 0), $affiliate->currency),
            'approved' => $this->money($approved, $affiliate->currency),
            'pending' => $this->money($pending, $affiliate->currency),
            'paid' => $this->money($paid, $affiliate->currency),
            'clicks' => $totalClicks,
            'conversions' => $conversionCount,
            'revenue' => $this->money($revenue, $affiliate->currency),
            'conversion_rate' => $totalClicks > 0 ? round(($conversionCount / $totalClicks) * 100, 1) : 0.0,
            'payout_threshold' => $this->money((int) ($balance?->minimum_payout_minor ?? config('affiliates.payouts.minimum_amount', 5000)), $affiliate->currency),
        ];
    }

    /**
     * @return Collection<int, AffiliateConversion>
     */
    public function recentConversions(Affiliate $affiliate, int $limit = 6): Collection
    {
        return $affiliate->conversions()
            ->latest('occurred_at')
            ->limit($limit)
            ->get();
    }

    /**
     * @return Collection<int, AffiliateLink|AffiliateOfferLink>
     */
    public function links(Affiliate $affiliate, int $limit = 8): Collection
    {
        $core = AffiliateLink::query()
            ->where('affiliate_id', $affiliate->getKey())
            ->with('program')
            ->latest()
            ->limit($limit)
            ->get()
            ->map(function (AffiliateLink $link): AffiliateLink {
                $link->setAttribute('link_kind', 'program');
                $link->setAttribute('display_name', $link->subject_title_snapshot ?: $link->campaign ?: 'Rizq referral link');
                $link->setAttribute('display_url', $link->tracking_url);

                return $link;
            });

        $network = AffiliateOfferLink::query()
            ->where('affiliate_id', $affiliate->getKey())
            ->with('offer')
            ->latest()
            ->limit($limit)
            ->get()
            ->map(function (AffiliateOfferLink $link): AffiliateOfferLink {
                $link->setAttribute('link_kind', 'offer');
                $link->setAttribute('display_name', $link->offer?->name ?? 'Marketplace offer');
                $link->setAttribute('display_url', route('affiliate-network.redirect', ['code' => $link->code]));

                return $link;
            });

        return $core->concat($network)->sortByDesc('created_at')->take($limit)->values();
    }

    /**
     * @return array<int, array{label: string, value: int}>
     */
    public function earningsTrend(Affiliate $affiliate, int $days = 7): array
    {
        $start = now()->subDays($days - 1)->startOfDay();
        $totals = $affiliate->conversions()
            ->where('occurred_at', '>=', $start)
            ->get()
            ->groupBy(fn (AffiliateConversion $conversion): string => $conversion->occurred_at?->format('Y-m-d') ?? $conversion->created_at?->format('Y-m-d') ?? now()->format('Y-m-d'))
            ->map(fn (Collection $day): int => (int) $day->sum('commission_minor'));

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
