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
use AIArmada\Affiliates\Actions\Conversions\ApplyConversionAccounting;
use AIArmada\Affiliates\Enums\CommissionType;
use AIArmada\Affiliates\Enums\ProgramStatus;
use AIArmada\Affiliates\Enums\ProgramVisibility;
use AIArmada\Affiliates\Models\AffiliateConversion;
use AIArmada\Affiliates\Models\AffiliateProgram;
use AIArmada\Affiliates\Models\AffiliateProgramTier;
use AIArmada\Affiliates\Services\ProgramService;
use AIArmada\Affiliates\States\ApprovedConversion;
use App\Models\User;
use App\Services\AffiliateAccountService;
use App\Services\AffiliateLinkService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $accounts = app(AffiliateAccountService::class);

        $admin = User::query()->updateOrCreate(
            ['email' => 'admin@rizq.test'],
            [
                'name' => 'Rizq Operator',
                'password' => Hash::make(env('RIZQ_ADMIN_PASSWORD', 'password')),
                'email_verified_at' => now(),
                'is_admin' => true,
            ],
        );
        $accounts->ensureForUser($admin);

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

        $nadiyaAffiliate = $accounts->ensureForUser($nadiya);
        $faridAffiliate = $accounts->ensureForUser($farid, $nadiyaAffiliate->code);
        $saraAffiliate = $accounts->ensureForUser($sara, $nadiyaAffiliate->code);

        $program = AffiliateProgram::query()->updateOrCreate(
            ['slug' => 'rizq-creator-program'],
            [
                'name' => 'Rizq Creator Program',
                'description' => 'Earn 15% when your audience joins a tool, community, or service you genuinely recommend.',
                'status' => ProgramStatus::Active,
                'visibility' => ProgramVisibility::Public,
                'requires_approval' => false,
                'default_commission_rate_basis_points' => 1500,
                'commission_type' => CommissionType::Percentage,
                'currency' => 'MYR',
                'cookie_lifetime_days' => 45,
                'metadata' => ['tagline' => 'Share what works. Keep the upside.'],
            ],
        );

        AffiliateProgramTier::query()->updateOrCreate(
            ['program_id' => $program->getKey(), 'level' => 1],
            ['name' => 'Starter', 'commission_rate_basis_points' => 1500, 'min_conversions' => 0, 'min_revenue' => 0, 'benefits' => ['45-day attribution window']],
        );
        AffiliateProgramTier::query()->updateOrCreate(
            ['program_id' => $program->getKey(), 'level' => 2],
            ['name' => 'Momentum', 'commission_rate_basis_points' => 1800, 'min_conversions' => 10, 'min_revenue' => 250000, 'benefits' => ['18% commission', 'priority support']],
        );
        AffiliateProgramTier::query()->updateOrCreate(
            ['program_id' => $program->getKey(), 'level' => 3],
            ['name' => 'Signal', 'commission_rate_basis_points' => 2200, 'min_conversions' => 30, 'min_revenue' => 750000, 'benefits' => ['22% commission', 'early campaigns']],
        );

        foreach ([$nadiyaAffiliate, $faridAffiliate, $saraAffiliate] as $affiliate) {
            app(ProgramService::class)->joinProgram($affiliate, $program);
        }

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

        $tracking = app(AffiliateLinkService::class);
        $accounting = app(ApplyConversionAccounting::class);
        $offerLinks = app(OfferLinkService::class);

        $demoRows = [
            [$nadiyaAffiliate, 12, 186500, 27975],
            [$faridAffiliate, 7, 108000, 16200],
            [$saraAffiliate, 4, 62000, 9300],
        ];

        foreach ($demoRows as [$affiliate, $clicks, $revenue, $commission]) {
            $link = $affiliate->links()->where('custom_slug', Str::slug($affiliate->code).'-start')->first();

            if ($link === null) {
                $link = $tracking->create(
                    $affiliate,
                    config('app.url').'/#programs',
                    $program->getKey(),
                    'launch',
                    'seed',
                );
                $link->update(['custom_slug' => Str::slug($affiliate->code).'-start']);
            }
            $link->update(['clicks' => $clicks, 'conversions' => $clicks / 2]);

            for ($index = 1; $index <= min(3, (int) ($clicks / 3)); $index++) {
                $conversion = AffiliateConversion::query()->firstOrCreate(
                    ['idempotency_key' => 'seed-'.$affiliate->getKey().'-'.$index],
                    [
                        'affiliate_id' => $affiliate->getKey(),
                        'affiliate_code' => $affiliate->code,
                        'affiliate_program_id' => $program->getKey(),
                        'affiliate_link_id' => $link->getKey(),
                        'subject_type' => 'program',
                        'subject_key' => $program->slug,
                        'subject_title_snapshot' => $program->name,
                        'external_reference' => 'SEED-ORDER-'.$affiliate->getKey().'-'.$index,
                        'conversion_type' => 'purchase',
                        'subtotal_minor' => (int) ($revenue / 3),
                        'value_minor' => (int) ($revenue / 3),
                        'commission_minor' => (int) ($commission / 3),
                        'commission_currency' => 'MYR',
                        'status' => ApprovedConversion::class,
                        'origin' => 'seed',
                        'channel' => 'demo',
                        'occurred_at' => now()->subDays($index),
                        'approved_at' => now()->subDays($index),
                    ],
                );

                if ($conversion->wasRecentlyCreated) {
                    $accounting->handle($conversion);
                }
            }
        }

        foreach ($offers as $offer) {
            $application = app(OfferManagementService::class)->applyForOffer($offer, (string) $nadiyaAffiliate->getKey(), 'Seeded demo access.');

            if (! AffiliateOfferLink::query()->where('offer_id', $offer->getKey())->where('affiliate_id', $nadiyaAffiliate->getKey())->exists()) {
                $networkLink = $offerLinks->createLink($offer, (string) $nadiyaAffiliate->getKey(), ['sub_id' => 'seed']);
                $networkLink->update(['clicks' => random_int(42, 180), 'conversions' => random_int(2, 8), 'revenue' => random_int(25000, 90000)]);
            }
        }

        $this->command?->info('Rizq demo data ready. Admin: admin@rizq.test / '.env('RIZQ_ADMIN_PASSWORD', 'password'));
    }
}
