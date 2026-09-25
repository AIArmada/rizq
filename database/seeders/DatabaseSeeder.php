<?php

namespace Database\Seeders;

use AIArmada\AffiliateNetwork\Enums\OfferStatus;
use AIArmada\AffiliateNetwork\Enums\OfferVisibility;
use AIArmada\AffiliateNetwork\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Models\AffiliateOfferCreative;
use AIArmada\AffiliateNetwork\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Models\AffiliateSite;
use AIArmada\AffiliateNetwork\Services\OfferLinkService;
use AIArmada\AffiliateNetwork\Services\OfferManagementService;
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
        $admin = User::query()->updateOrCreate(
            ['email' => 'admin@rizq.test'],
            [
                'name' => 'Rizq Operator',
                'password' => Hash::make(env('RIZQ_ADMIN_PASSWORD', 'password')),
                'email_verified_at' => now(),
                'is_admin' => true,
            ],
        );

        $nadiya = User::query()->updateOrCreate(
            ['email' => 'nadiya@rizq.test'],
            ['name' => 'Nadiya Rahman', 'password' => Hash::make('password'), 'email_verified_at' => now()],
        );
        $farid = User::query()->updateOrCreate(
            ['email' => 'farid@rizq.test'],
            ['name' => 'Farid Iskandar', 'password' => Hash::make('password'), 'email_verified_at' => now()],
        );
        $sara = User::query()->updateOrCreate(
            ['email' => 'sara@rizq.test'],
            ['name' => 'Sara Lim', 'password' => Hash::make('password'), 'email_verified_at' => now()],
        );

        $site = AffiliateSite::query()->updateOrCreate(
            ['domain' => 'rakan.tools'],
            [
                'name' => 'Rakan Tools',
                'description' => 'Practical tools for people building useful things online.',
                'status' => AffiliateSite::STATUS_VERIFIED,
                'verification_method' => 'dns',
                'verified_at' => now(),
            ],
        );

        $offers = collect([
            ['slug' => 'notion-for-builders', 'name' => 'Notion for Builders', 'description' => 'A calmer way to organise research, launches, and the work between ideas.', 'rate_base_bp' => 1800, 'landing_url' => 'https://www.notion.so/'],
            ['slug' => 'loom-for-remote-teams', 'name' => 'Loom for Remote Teams', 'description' => 'Replace another meeting with a clear, human video message.', 'rate_base_bp' => 2200, 'landing_url' => 'https://www.loom.com/'],
            ['slug' => 'wise-business', 'name' => 'Wise Business', 'description' => 'Move money across borders with less friction and a clearer fee.', 'rate_base_bp' => 1200, 'landing_url' => 'https://wise.com/'],
        ])->map(function (array $data) use ($site): AffiliateOffer {
            $offer = AffiliateOffer::query()->updateOrCreate(
                ['slug' => $data['slug']],
                array_merge($data, [
                    'site_id' => $site->getKey(),
                    'status' => OfferStatus::Published,
                    'visibility' => OfferVisibility::Public,
                    'currency' => 'MYR',
                    'cookie_days' => 30,
                    'requires_approval' => false,
                    'is_featured' => $data['slug'] === 'notion-for-builders',
                    'terms' => 'Share with context and follow the merchant brand guidelines.',
                ]),
            );

            AffiliateOfferCreative::query()->firstOrCreate(
                ['offer_id' => $offer->getKey(), 'name' => 'Default text creative'],
                ['type' => AffiliateOfferCreative::TYPE_TEXT, 'description' => 'Use this offer in a post, newsletter, or direct recommendation.', 'is_active' => true, 'sort_order' => 0],
            );

            return $offer;
        });

        $offerLinks = app(OfferLinkService::class);
        $nadiyaId = (string) $nadiya->getKey();

        foreach ($offers as $offer) {
            app(OfferManagementService::class)->applyForOffer($offer, $nadiyaId, 'Seeded demo access.');

            if (! AffiliateOfferLink::query()->where('offer_id', $offer->getKey())->where('affiliate_id', $nadiyaId)->exists()) {
                $networkLink = $offerLinks->createLink($offer, $nadiyaId, ['sub_id' => 'seed']);
                $networkLink->update(['clicks' => random_int(42, 180), 'conversions' => random_int(2, 8), 'revenue' => random_int(25000, 90000)]);
            }
        }

        $this->command?->info('Rizq demo data ready. Admin: admin@rizq.test / '.env('RIZQ_ADMIN_PASSWORD', 'password'));
    }
}
