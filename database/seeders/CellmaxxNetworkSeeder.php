<?php

declare(strict_types=1);

namespace Database\Seeders;

use AIArmada\AffiliateNetwork\Data\CreativeType;
use AIArmada\AffiliateNetwork\Data\OfferStatus;
use AIArmada\AffiliateNetwork\Data\SiteStatus;
use AIArmada\AffiliateNetwork\Features\Catalog\Actions\ArchiveOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Actions\PublishOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Actions\UpdateOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Actions\CreateCreative;
use AIArmada\AffiliateNetwork\Features\Catalog\Actions\SyncSiteOffers;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\AffiliateNetwork\Features\Sites\Actions\RegisterSite;
use AIArmada\AffiliateNetwork\Features\Sites\Actions\UpdateSite;
use AIArmada\CommerceSupport\Support\OwnerContext;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

final class CellmaxxNetworkSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Reference accounts are only available in local and testing environments.');
        }

        $token = (string) config('demo.cellmaxx_token');

        if ($token === '') {
            throw new RuntimeException('Configure RIZQ_CELLMAXX_TOKEN before connecting the reference merchant.');
        }

        $operator = User::query()->firstOrCreate(['email' => 'admin@rizq.test'], [
            'name' => 'Rizq Operator', 'password' => config('demo.password'), 'is_admin' => true,
        ]);
        $creator = User::query()->firstOrCreate(['email' => 'creator@rizq.test'], [
            'name' => 'Rizq Demo Creator', 'password' => config('demo.password'),
        ]);
        $merchant = User::query()->firstOrCreate(['email' => 'merchant@cellmaxx.test'], [
            'name' => 'CellMaxx Merchant', 'password' => config('demo.password'),
        ]);

        $baseUrl = rtrim((string) config('demo.cellmaxx_url'), '/');
        $site = AffiliateSite::query()->withoutOwnerScope()->where('domain', 'cellmaxx.test')->first();

        if ($site instanceof AffiliateSite && ($site->owner_type !== $merchant->getMorphClass() || (string) $site->owner_id !== (string) $merchant->getKey())) {
            throw new RuntimeException('The reference merchant domain is already owned by another account.');
        }

        $site ??= app(RegisterSite::class)->execute($merchant, [
            'name' => 'CellMaxx',
            'domain' => 'cellmaxx.test',
            'description' => 'The reference merchant for the Rizq creator network.',
        ]);
        $site = OwnerContext::withOwner($merchant, fn () => app(UpdateSite::class)->execute($site, [
            'name' => 'CellMaxx',
            'domain' => 'cellmaxx.test',
            'status' => SiteStatus::Verified,
            'verification_method' => 'file',
            'catalog_url' => $baseUrl.'/api/affiliates',
            'catalog_token' => $token,
        ]));

        $result = OwnerContext::withOwner($merchant, fn () => app(SyncSiteOffers::class)->execute($site->toRecord()));

        if ($result['failed'] > 0 || $result['programs'] === 0) {
            throw new RuntimeException('CellMaxx catalog sync failed. Check merchant HTTPS, credentials, and the active program.');
        }

        OwnerContext::withOwner($merchant, function () use ($site): void {
            $offer = $site->offers()->where('subject_key', 'CELLMAXX-5G-PRO')->firstOrFail();
            $offer = app(UpdateOffer::class)->execute($offer, [
                'requires_approval' => false,
                'is_featured' => true,
                'description' => 'Share the CellMaxx 5G Signal Booster Pro. Earn 15% on each RM 899 demo order, with a 30 day tracking window.',
                'terms' => 'Demo program. No real charges or payouts. Share accurate product information and disclose your affiliate relationship.',
                'network_fee_bp' => 200,
            ], fromCatalogSync: true);
            app(PublishOffer::class)->execute($offer);

            $banner = $offer->creatives()->where('name', 'CellMaxx product image')->first()
                ?? app(CreateCreative::class)->execute($offer, [
                    'name' => 'CellMaxx product image',
                    'type' => CreativeType::Banner,
                    'is_active' => true,
                    'sort_order' => 0,
                ]);

            if ($banner->getFirstMedia('creative_asset') === null) {
                $banner->addMedia(public_path('images/cellmaxx-booster.png'))
                    ->preservingOriginal()
                    ->toMediaCollection('creative_asset');
            }
        });

        OwnerContext::withOwner(null, function (): void {
            AffiliateOffer::query()
                ->whereHas('site', fn ($query) => $query->where('domain', 'rakan.tools')->whereNull('owner_type')->whereNull('owner_id'))
                ->whereIn('slug', ['notion-for-builders', 'loom-for-remote-teams', 'wise-business'])
                ->where('status', '!=', OfferStatus::Archived)
                ->eachById(fn (AffiliateOffer $demoOffer) => app(ArchiveOffer::class)->execute($demoOffer));
        });

        $this->command?->info('CellMaxx catalog connected. Creator: '.$creator->email.'; merchant: '.$merchant->email.'; operator: '.$operator->email.'.');
    }
}
