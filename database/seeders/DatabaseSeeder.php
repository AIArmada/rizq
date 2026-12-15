<?php

declare(strict_types=1);

namespace Database\Seeders;

use AIArmada\AffiliateNetwork\Data\CreativeType;
use AIArmada\AffiliateNetwork\Data\ExternalCommissionOutcome;
use AIArmada\AffiliateNetwork\Data\PayoutOperator;
use AIArmada\AffiliateNetwork\Data\OfferStatus;
use AIArmada\AffiliateNetwork\Data\OfferVisibility;
use AIArmada\AffiliateNetwork\Data\SiteStatus;
use AIArmada\AffiliateNetwork\Features\Attribution\Actions\CreateOfferLink;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Actions\CreateOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Actions\UpdateOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Actions\CreateCreative;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Actions\ApplyToOffer;
use AIArmada\AffiliateNetwork\Features\Ledger\Actions\PostConversionLeg;
use AIArmada\AffiliateNetwork\Features\Ledger\Actions\ReconcileOfferLedger;
use AIArmada\AffiliateNetwork\Features\Sites\Actions\CreateSite;
use AIArmada\AffiliateNetwork\Features\Sites\Actions\UpdateSite;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\CommerceSupport\Support\OwnerContext;
use App\Models\User;
use App\Services\CreatorIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Demo accounts are only available in local and testing environments.');
        }

        if (config('demo.cellmaxx_token')) {
            $this->call(CellmaxxNetworkSeeder::class);

            return;
        }

        $existingSite = AffiliateSite::query()->withoutOwnerScope()->where('domain', 'rakan.tools')->first();

        if ($existingSite instanceof AffiliateSite && ($existingSite->owner_type !== null || $existingSite->owner_id !== null)) {
            throw new RuntimeException('The demo merchant domain is already owned by another account.');
        }

        $admin = User::query()->updateOrCreate(
            ['email' => 'admin@rizq.test'],
            [
                'name' => 'Rizq Operator',
                'password' => (string) config('demo.password'),
                'email_verified_at' => CarbonImmutable::now(),
                'is_admin' => true,
            ],
        );

        $nadiya = User::query()->updateOrCreate(
            ['email' => 'nadiya@rizq.test'],
            ['name' => 'Nadiya Rahman', 'password' => (string) config('demo.password'), 'email_verified_at' => CarbonImmutable::now()],
        );
        $farid = User::query()->updateOrCreate(
            ['email' => 'farid@rizq.test'],
            ['name' => 'Farid Iskandar', 'password' => (string) config('demo.password'), 'email_verified_at' => CarbonImmutable::now()],
        );
        $sara = User::query()->updateOrCreate(
            ['email' => 'sara@rizq.test'],
            ['name' => 'Sara Lim', 'password' => (string) config('demo.password'), 'email_verified_at' => CarbonImmutable::now()],
        );

        [$site, $offers] = OwnerContext::withOwner(null, function () use ($existingSite): array {
            $siteData = [
                'domain' => 'rakan.tools',
                'name' => 'Rakan Tools',
                'description' => 'Practical tools for people building useful things online.',
                'status' => SiteStatus::Verified,
                'verification_method' => 'dns',
            ];
            $site = $existingSite instanceof AffiliateSite
                ? app(UpdateSite::class)->execute($existingSite, $siteData)
                : app(CreateSite::class)->execute($siteData)->refresh();

            $offers = collect([
                ['slug' => 'notion-for-builders', 'name' => 'Notion for Builders', 'description' => 'A calmer way to organise research, launches, and the work between ideas.', 'rate_base_bp' => 1800, 'landing_url' => 'https://rakan.tools/offers/notion-for-builders', 'network_fee_bp' => 200, 'volume_tiers' => [['min_volume_minor' => 500000, 'rate_bp' => 2200]]],
                ['slug' => 'loom-for-remote-teams', 'name' => 'Loom for Remote Teams', 'description' => 'Replace another meeting with a clear, human video message.', 'rate_base_bp' => 2200, 'landing_url' => 'https://rakan.tools/offers/loom-for-remote-teams'],
                ['slug' => 'wise-business', 'name' => 'Wise Business', 'description' => 'Move money across borders with less friction and a clearer fee.', 'rate_base_bp' => 1200, 'landing_url' => 'https://rakan.tools/offers/wise-business'],
            ])->map(function (array $data) use ($site): AffiliateOffer {
                $payload = $data + [
                    'status' => OfferStatus::Published,
                    'payout_operator' => PayoutOperator::HostManual,
                    'visibility' => OfferVisibility::Public,
                    'currency' => 'MYR',
                    'cookie_days' => 30,
                    'requires_approval' => false,
                    'is_featured' => $data['slug'] === 'notion-for-builders',
                    'terms' => 'Share with context and follow the merchant brand guidelines.',
                ];
                $existing = AffiliateOffer::query()->where('site_id', $site->getKey())->where('slug', $data['slug'])->first();
                $offer = $existing instanceof AffiliateOffer
                    ? app(UpdateOffer::class)->execute($existing, $payload)
                    : app(CreateOffer::class)->execute($site->toRecord(), $payload)->refresh();

                if (! $offer->creatives()->where('name', 'Default text creative')->exists()) {
                    app(CreateCreative::class)->execute($offer, [
                        'name' => 'Default text creative',
                        'type' => CreativeType::Text,
                        'description' => 'Use this offer in a post, newsletter, or direct recommendation.',
                        'is_active' => true,
                        'sort_order' => 0,
                    ]);
                }

                return $offer;
            });

            return [$site, $offers];
        });

        $nadiyaId = app(CreatorIdentity::class)->for($nadiya);
        OwnerContext::withOwner($nadiya, function () use ($site, $offers, $nadiyaId): void {
            $applyToOffer = app(ApplyToOffer::class);
            $createOfferLink = app(CreateOfferLink::class);
            $postConversionLeg = app(PostConversionLeg::class);
            $reconcile = app(ReconcileOfferLedger::class);

            foreach ($offers as $offer) {
                $applyToOffer->execute((string) $offer->getKey(), $nadiyaId, 'Seeded demo access.');

                $networkLink = AffiliateOfferLink::query()
                    ->where('offer_id', $offer->getKey())
                    ->where('affiliate_id', $nadiyaId)
                    ->first();

                if (! $networkLink instanceof AffiliateOfferLink) {
                    $networkLink = $createOfferLink->execute((string) $offer->getKey(), $nadiyaId, ['sub_id' => 'seed']);
                }

                foreach ([89900, 45900] as $index => $revenue) {
                    $reference = 'SEED-'.$offer->slug.'-'.($index + 1);
                    $commission = (int) round($revenue * $offer->rate_base_bp / 10000);

                    $postConversionLeg->execute(
                        offerId: (string) $offer->getKey(),
                        affiliateId: $nadiyaId,
                        revenueMinor: $revenue,
                        currency: 'MYR',
                        externalReference: $reference,
                        linkId: (string) $networkLink->getKey(),
                        linkCode: $networkLink->trackedSlug(),
                        siteId: (string) $site->getKey(),
                        externalCommission: new ExternalCommissionOutcome((string) $site->getKey(), $reference, 'purchase', $commission, 'MYR', 'demo-'.$reference),
                    );
                }

                $reconcile->execute((string) $offer->getKey(), true);
            }

        });

        $this->command?->info('Rizq demo data ready.');
    }
}
