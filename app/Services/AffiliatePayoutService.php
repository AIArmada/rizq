<?php

declare(strict_types=1);

namespace App\Services;

use AIArmada\Affiliates\Actions\Payouts\ClaimScheduledPayout;
use AIArmada\Affiliates\Models\Affiliate;
use AIArmada\Affiliates\Models\AffiliatePayout;
use RuntimeException;

final class AffiliatePayoutService
{
    public function __construct(
        private readonly ClaimScheduledPayout $claimScheduledPayout,
    ) {}

    public function request(Affiliate $affiliate): AffiliatePayout
    {
        $balance = $affiliate->balance()->first();
        $minimum = (int) ($balance?->minimum_payout_minor ?? config('affiliates.payouts.minimum_amount', 5000));
        $available = (int) ($balance?->available_minor ?? 0);

        if ($available < $minimum) {
            throw new RuntimeException('You need at least '.number_format($minimum / 100, 2).' available before requesting a payout.');
        }

        $operation = $this->claimScheduledPayout->handle((string) $affiliate->getKey(), $minimum);

        if ($operation === null || $operation->affiliate_payout_id === null) {
            throw new RuntimeException('There are no approved conversions ready for payout.');
        }

        $payout = AffiliatePayout::query()->find($operation->affiliate_payout_id);

        if (! $payout instanceof AffiliatePayout) {
            throw new RuntimeException('The payout reservation could not be loaded.');
        }

        $payout->update([
            'metadata' => array_merge($payout->metadata ?? [], ['requested_from' => 'rizq_dashboard']),
        ]);

        return $payout->refresh();
    }
}
