<?php

namespace Database\Seeders;

use AIArmada\AffiliateNetwork\Data\OfferStatus;
use AIArmada\AffiliateNetwork\Data\OfferVisibility;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOfferCreative;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\AffiliateNetwork\Data\SiteStatus;
use AIArmada\AffiliateNetwork\Data\CreativeType;
use AIArmada\AffiliateNetwork\Features\Sites\Actions\CreateSite;
use AIArmada\AffiliateNetwork\Features\Sites\Actions\UpdateSite;
use AIArmada\AffiliateNetwork\Features\Catalog\Actions\CreateOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Actions\UpdateOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Actions\CreateCreative;
use App\Services\AffiliateMarketplaceService;
use AIArmada\AffiliateNetwork\Features\Ledger\Actions\RecordNetworkConversion;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Demo data is available only in local and testing environments.');
        }

        if (config('demo.cellmaxx_token')) {
            $this->call(CellmaxxNetworkSeeder::class);

            return;
        }

        $admin = User::query()->updateOrCreate(
            ['email' => 'admin@rizq.test'],
            [
                'name' => 'Rizq Operator',
                'password' => Hash::make((string) config('demo.password')),
                'email_verified_at' => now(),
                'is_admin' => true,
            ],
        );

        $nadiya = User::query()->updateOrCreate(
            ['email' => 'nadiya@rizq.test'],
            ['name' => 'Nadiya Rahman', 'password' => Hash::make((string) config('demo.password')), 'email_verified_at' => now()],
        );
        $farid = User::query()->updateOrCreate(
            ['email' => 'farid@rizq.test'],
            ['name' => 'Farid Iskandar', 'password' => Hash::make((string) config('demo.password')), 'email_verified_at' => now()],
        );
        $sara = User::query()->updateOrCreate(
            ['email' => 'sara@rizq.test'],
            ['name' => 'Sara Lim', 'password' => Hash::make((string) config('demo.password')), 'email_verified_at' => now()],
        );

        $offers = collect([
            ['slug' => 'notion-for-builders', 'name' => 'Notion for Builders', 'description' => 'A calmer way to organise research, launches, and the work between ideas.', 'rate_base_bp' => 1800, 'landing_url' => 'https://www.notion.so/', 'network_fee_bp' => 200, 'volume_tiers' => [['min_volume_minor' => 500000, 'rate_bp' => 2200]]],
            ['slug' => 'loom-for-remote-teams', 'name' => 'Loom for Remote Teams', 'description' => 'Replace another meeting with a clear, human video message.', 'rate_base_bp' => 2200, 'landing_url' => 'https://www.loom.com/'],
            ['slug' => 'wise-business', 'name' => 'Wise Business', 'description' => 'Move money across borders with less friction and a clearer fee.', 'rate_base_bp' => 1200, 'landing_url' => 'https://wise.com/'],
        ])->map(function (array $data): AffiliateOffer {
            $domain = parse_url($data['landing_url'], PHP_URL_HOST);
            $siteData = [
                'domain' => $domain,
                'name' => $data['name'].' Demo Merchant',
                'description' => 'Local demonstration merchant.',
                'status' => SiteStatus::Verified,
                'verification_method' => 'dns',
            ];
            $existingSite = AffiliateSite::query()->where('domain', $domain)->first();
            $site = $existingSite === null
                ? app(CreateSite::class)->execute($siteData)
                : app(UpdateSite::class)->execute($existingSite, $siteData);
            $attributes = array_merge($data, [
                'status' => OfferStatus::Published,
                'visibility' => OfferVisibility::Public,
                'currency' => 'MYR',
                'cookie_days' => 30,
                'requires_approval' => false,
                'is_featured' => $data['slug'] === 'notion-for-builders',
                'terms' => 'Share with context and follow the merchant brand guidelines.',
            ]);

            $existingOffer = AffiliateOffer::query()->where('slug', $data['slug'])->where('site_id', $site->getKey())->first();
            $offer = $existingOffer === null
                ? app(CreateOffer::class)->execute($site->toRecord(), $attributes)
                : app(UpdateOffer::class)->execute($existingOffer, $attributes);

            if (! AffiliateOfferCreative::query()->where('offer_id', $offer->getKey())->where('name', 'Default text creative')->exists()) {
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

        $marketplace = app(AffiliateMarketplaceService::class);
        $conversions = app(RecordNetworkConversion::class);
        $nadiyaId = (string) $nadiya->getKey();

        foreach ($offers as $offer) {
            $offerId = (string) $offer->getKey();
            $marketplace->applyToOffer($nadiyaId, $offerId, 'Seeded demo access.');
            $networkLink = $marketplace->ensureDefaultLink($nadiyaId, $offerId);

            foreach ([89900, 45900] as $index => $revenue) {
                $conversions->execute(
                    $offerId,
                    $nadiyaId,
                    $revenue,
                    'MYR',
                    'SEED-'.$offer->slug.'-'.($index + 1),
                    linkId: (string) $networkLink->getKey(),
                );
            }
        }

        $this->command?->info('Rizq demo data ready.');
    }
}
