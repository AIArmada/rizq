<?php

declare(strict_types=1);

namespace Database\Seeders;

use AIArmada\AffiliateNetwork\Enums\OfferStatus;
use AIArmada\AffiliateNetwork\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Models\AffiliateOfferCreative;
use AIArmada\AffiliateNetwork\Models\AffiliateSite;
use AIArmada\AffiliateNetwork\Services\OfferImportService;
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
        $site = AffiliateSite::query()->firstOrCreate(['domain' => 'cellmaxx.test'], [
            'name' => 'CellMaxx',
            'owner_type' => $merchant->getMorphClass(),
            'owner_id' => $merchant->getKey(),
            'description' => 'The reference merchant for the Rizq creator network.',
            'status' => AffiliateSite::STATUS_VERIFIED,
            'verification_method' => 'file',
            'verified_at' => now(),
        ]);
        $site->update([
            'catalog_url' => $baseUrl.'/api/affiliates',
            'catalog_token_encrypted' => encrypt($token),
        ]);

        $result = app(OfferImportService::class)->syncAll($site);

        if ($result['failed'] > 0 || $result['programs'] === 0) {
            throw new RuntimeException('CellMaxx catalog sync failed. Check merchant HTTPS, credentials, and the active program.');
        }

        $offer = $site->offers()->where('subject_key', 'CELLMAXX-5G-PRO')->firstOrFail();
        $offer->update([
            'status' => OfferStatus::Published,
            'requires_approval' => false,
            'is_featured' => true,
            'description' => 'Share the CellMaxx 5G Signal Booster Pro. Earn 15% on each RM 899 demo order, with a 30 day tracking window.',
            'terms' => 'Demo program. No real charges or payouts. Share accurate product information and disclose your affiliate relationship.',
            'network_fee_bp' => 200,
        ]);
        $banner = AffiliateOfferCreative::query()->firstOrCreate([
            'offer_id' => $offer->getKey(), 'name' => 'CellMaxx product image',
        ], [
            'type' => AffiliateOfferCreative::TYPE_BANNER,
            'is_active' => true,
        ]);

        if ($banner->getFirstMedia('creative_asset') === null) {
            $banner->addMedia(public_path('images/cellmaxx-booster.png'))
                ->preservingOriginal()
                ->toMediaCollection('creative_asset');
        }

        AffiliateOffer::query()->whereIn('slug', ['notion-for-builders', 'loom-for-remote-teams', 'wise-business'])
            ->update(['status' => OfferStatus::Archived]);

        $this->command?->info('CellMaxx catalog connected. Creator: '.$creator->email.'; merchant: '.$merchant->email.'; operator: '.$operator->email.'.');
    }
}
