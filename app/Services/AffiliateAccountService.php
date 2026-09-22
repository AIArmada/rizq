<?php

declare(strict_types=1);

namespace App\Services;

use AIArmada\Affiliates\Actions\Affiliates\CreateAffiliate;
use AIArmada\Affiliates\Enums\CommissionType;
use AIArmada\Affiliates\Models\Affiliate;
use AIArmada\Affiliates\Models\AffiliateBalance;
use AIArmada\Affiliates\States\Active;
use AIArmada\Affiliates\States\AffiliateStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AffiliateAccountService
{
    public function __construct(
        private readonly CreateAffiliate $createAffiliate,
    ) {}

    public function forUser(User $user): ?Affiliate
    {
        return $user->affiliate()->with('balance')->first();
    }

    public function ensureForUser(User $user, ?string $parentCode = null): Affiliate
    {
        $existing = $this->forUser($user);

        if ($existing instanceof Affiliate) {
            return $existing;
        }

        return DB::transaction(function () use ($user, $parentCode): Affiliate {
            $parent = $this->resolveParent($parentCode);

            $affiliate = $this->createAffiliate->handle([
                'name' => $user->name,
                'status' => Active::class,
                'commission_type' => CommissionType::Percentage,
                'commission_rate' => (int) config('affiliates.registration.default_commission_rate', 1000),
                'currency' => config('affiliates.currency.default', 'MYR'),
                'parent_affiliate_id' => $parent?->getKey(),
                'contact_email' => $user->email,
                'metadata' => [
                    'platform' => 'rizq',
                    'user_id' => (string) $user->getKey(),
                    'joined_via' => $parent?->code ? 'referral' : 'organic',
                ],
            ]);

            AffiliateBalance::query()->firstOrCreate(
                ['affiliate_id' => $affiliate->getKey()],
                [
                    'currency' => $affiliate->currency,
                    'minimum_payout_minor' => (int) config('affiliates.payouts.minimum_amount', 5000),
                ],
            );

            $user->forceFill([
                'affiliate_id' => $affiliate->getKey(),
                'onboarding_completed_at' => now(),
            ])->save();

            if ($parent instanceof Affiliate) {
                $parent->increment('direct_downline_count');
                $parent->increment('total_downline_count');
            }

            return $affiliate->fresh('balance');
        });
    }

    public function referralUrl(Affiliate $affiliate): string
    {
        return url('/r/'.urlencode($affiliate->code));
    }

    private function resolveParent(?string $parentCode): ?Affiliate
    {
        if (! is_string($parentCode) || trim($parentCode) === '') {
            return null;
        }

        return Affiliate::query()
            ->whereRaw('LOWER(code) = ?', [mb_strtolower(trim($parentCode))])
            ->where('status', AffiliateStatus::normalize(Active::class))
            ->first();
    }
}
