<?php

use AIArmada\AffiliateNetwork\Features\Attribution\Actions\CreateOfferLink;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\Links\Models\LinkClick;
use App\Livewire\MerchantProfilePage;
use App\Models\User;
use App\Services\AffiliateDashboardService;
use App\Services\AffiliateMarketplaceService;
use App\Services\AffiliateMerchantService;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('commerce provisions its dependency tables without a duplicate host migration', function (): void {
    foreach (['activity_log', 'tags', 'taggables', 'audits', 'media'] as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }
});

test('merchant profile paginates offers without fetching the global catalog', function (): void {
    $user = User::factory()->create();
    $site = AffiliateSite::factory()->verified()->create();
    $other = AffiliateSite::factory()->verified()->create();

    foreach (range(1, 25) as $index) {
        AffiliateOffer::factory()->published()->forSite($site)->create([
            'name' => sprintf('Paginated offer %02d', $index),
            'visibility' => 'public',
            'is_featured' => false,
            'rate_base_bp' => $index * 10,
        ]);
    }

    AffiliateOffer::factory()->published()->forSite($other)->create([
        'name' => 'Unrelated merchant offer',
        'is_featured' => true,
    ]);

    $marketplace = app(AffiliateMarketplaceService::class);
    $first = $marketplace->paginatePublicOffersForSite($site);

    expect($first->total())->toBe(25)
        ->and($first->count())->toBe(24)
        ->and($first->items()[0]->name)->toBe('Paginated offer 25')
        ->and($marketplace->publicOffers(null, 3)->count())->toBe(3);

    Livewire::actingAs($user)->test(MerchantProfilePage::class, ['site' => (string) $site->getKey()])
        ->assertSee('Paginated offer 25')
        ->assertDontSee('Paginated offer 01')
        ->assertDontSee('Unrelated merchant offer')
        ->call('setPage', 2)
        ->assertSee('Paginated offer 01')
        ->assertDontSee('Unrelated merchant offer');
});

test('default link lookup selects the earliest link per offer and never another creator link', function (): void {
    $creator = User::factory()->create();
    $other = User::factory()->create();
    $site = AffiliateSite::factory()->verified()->create();
    $offer = AffiliateOffer::factory()->published()->forSite($site)->create([
        'visibility' => 'public', 'requires_approval' => false,
    ]);
    $action = app(CreateOfferLink::class);
    $first = $action->execute((string) $offer->getKey(), (string) $creator->getKey());
    $second = $action->execute((string) $offer->getKey(), (string) $creator->getKey());
    $first->forceFill(['created_at' => now()->subDays(2)])->save();
    $second->forceFill(['created_at' => now()->subDay()])->save();
    $action->execute((string) $offer->getKey(), (string) $other->getKey());

    $marketplace = app(AffiliateMarketplaceService::class);
    expect($marketplace->defaultLinkUrls((string) $creator->getKey(), [(string) $offer->getKey()]))
        ->toBe([(string) $offer->getKey() => $marketplace->offerTrackingUrl($first)]);
});

test('click trend excludes bots other creators and clicks outside the window', function (): void {
    $this->travelTo(now()->startOfDay()->addHours(12));
    $creator = User::factory()->create();
    $other = User::factory()->create();
    $site = AffiliateSite::factory()->verified()->create();
    $offer = AffiliateOffer::factory()->published()->forSite($site)->create([
        'visibility' => 'public', 'requires_approval' => false,
    ]);
    $action = app(CreateOfferLink::class);
    $own = $action->execute((string) $offer->getKey(), (string) $creator->getKey());
    $foreign = $action->execute((string) $offer->getKey(), (string) $other->getKey());

    $click = function (AffiliateOfferLink $link, $at, bool $bot = false): void {
        LinkClick::query()->create([
            'link_id' => $link->link_id,
            'subject_type' => $link->getMorphClass(),
            'subject_id' => $link->getKey(),
            'occurred_at' => $at,
            'is_bot' => $bot,
        ]);
    };

    $click($own, now()->subDay());
    $click($own, now()->startOfDay());
    $click($own, now(), true);
    $click($foreign, now());
    $click($own, now()->subDays(7));
    $click($own, now()->addDay());

    $trend = app(AffiliateDashboardService::class)->clicksTrend((string) $creator->getKey());

    expect(array_column($trend, 'value'))->toBe([0, 0, 0, 0, 0, 1, 1]);
});

test('merchant offer details paginate pending applications and preserve ownership', function (): void {
    $merchant = User::factory()->create();
    $intruder = User::factory()->create();
    $site = AffiliateSite::factory()->verified()->forOwner($merchant)->create();
    $offer = AffiliateOffer::factory()->published()->forSite($site)->create();

    AffiliateOfferApplication::factory()->forOffer($offer)->pending()->count(25)->create();
    AffiliateOfferApplication::factory()->forOffer($offer)->approved()->count(3)->create();

    $service = app(AffiliateMerchantService::class);
    $details = $service->offerDetailsFor($merchant, (string) $offer->getKey());

    expect($details['offer']->is($offer))->toBeTrue()
        ->and($details['stats']['applications'])->toBe(28)
        ->and($details['stats']['pending_applications'])->toBe(25)
        ->and($details['applications']->total())->toBe(25)
        ->and($details['applications']->count())->toBe(24);

    expect(fn () => $service->offerDetailsFor($intruder, (string) $offer->getKey()))
        ->toThrow(HttpException::class);
});

test('marketplace card artwork ignores inactive creatives', function (): void {
    $site = AffiliateSite::factory()->verified()->create();
    $offer = AffiliateOffer::factory()->published()->forSite($site)->create(['visibility' => 'public']);

    $inactive = \AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOfferCreative::factory()->forOffer($offer)->create([
        'type' => 'banner', 'is_active' => false, 'sort_order' => 0,
    ]);
    $active = \AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOfferCreative::factory()->forOffer($offer)->create([
        'type' => 'banner', 'is_active' => true, 'sort_order' => 1,
    ]);

    $result = app(AffiliateMarketplaceService::class)->paginatePublicOffersForSite($site)->items()[0];

    expect($result->creatives->modelKeys())->toBe([$active->getKey()])
        ->and($result->creatives->modelKeys())->not->toContain($inactive->getKey());
});

test('user identity uses the canonical UUID version seven required by commerce owner columns', function (): void {
    $user = User::factory()->create();
    $id = $user->getKey();

    expect($id)->toBeString()
        ->and(\Illuminate\Support\Str::isUuid($id))->toBeTrue()
        ->and(substr($id, 14, 1))->toBe('7');

    $site = AffiliateSite::factory()->forOwner($user)->verified()->create();

    expect((string) $site->owner_id)->toBe($id)
        ->and($user->fresh()->getKey())->toBe($id);
});

test('fresh offer timestamps are immediately active across database engines', function (): void {
    $site = AffiliateSite::factory()->verified()->create();
    $offer = AffiliateOffer::factory()->published()->forSite($site)->create();

    expect($offer->fresh()->toRecord()->isActiveAt(\Carbon\CarbonImmutable::now()))->toBeTrue();
});

test('click trend groups clicks by the configured local day rather than UTC midnight', function (): void {
    config(['app.display_timezone' => 'Asia/Kuala_Lumpur']);
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-03 12:00:00', 'UTC'));
    $creator = User::factory()->create();
    $offer = AffiliateOffer::factory()->published()->forSite(AffiliateSite::factory()->verified()->create())->create(['requires_approval' => false]);
    $link = app(\AIArmada\AffiliateNetwork\Features\Attribution\Actions\CreateOfferLink::class)->execute((string) $offer->getKey(), (string) $creator->getKey());

    foreach (['2026-12-02 15:59:59', '2026-12-02 16:00:00'] as $time) {
        LinkClick::query()->create([
            'link_id' => $link->link_id,
            'subject_type' => $link->getMorphClass(),
            'subject_id' => $link->getKey(),
            'occurred_at' => \Carbon\CarbonImmutable::parse($time, 'UTC'),
            'is_bot' => false,
        ]);
    }

    expect(array_column(app(AffiliateDashboardService::class)->clicksTrend((string) $creator->getKey(), 2), 'value'))->toBe([1, 1]);
});

test('filament date time formatting uses local display time while storage stays UTC', function (): void {
    expect(config('app.timezone'))->toBe('UTC')
        ->and(\Filament\Support\Facades\FilamentTimezone::get())->toBe(config('app.display_timezone'));

    $column = \Filament\Tables\Columns\TextColumn::make('created_at')->dateTime('Y-m-d H:i');
    expect($column->formatState('2026-12-02 16:00:00'))->toBe(
        \Carbon\CarbonImmutable::parse('2026-12-02 16:00:00', 'UTC')->setTimezone(config('app.display_timezone'))->format('Y-m-d H:i')
    );
});

test('batched tracking link lookup and analytics keep constant database round trips', function (): void {
    $creator = User::factory()->create();
    $site = AffiliateSite::factory()->verified()->create();
    $action = app(CreateOfferLink::class);
    $ids = [];
    foreach (range(1, 12) as $index) {
        $offer = AffiliateOffer::factory()->published()->forSite($site)->create(['requires_approval' => false]);
        $id = (string) $offer->getKey();
        $action->execute($id, (string) $creator->getKey());
        $action->execute($id, (string) $creator->getKey());
        $ids[] = $id;
    }

    $marketplace = app(AffiliateMarketplaceService::class);
    $dashboard = app(AffiliateDashboardService::class);
    $affiliateId = (string) $creator->getKey();
    $marketplace->defaultLinkUrls($affiliateId, [$ids[0]]);
    $dashboard->clicksTrend($affiliateId);

    DB::enableQueryLog();
    try {
        DB::flushQueryLog();
        expect($marketplace->defaultLinkUrls($affiliateId, [$ids[0]]))->toHaveCount(1);
        $singleQueries = count(DB::getQueryLog());

        DB::flushQueryLog();
        expect($marketplace->defaultLinkUrls($affiliateId, $ids))->toHaveCount(12);
        expect(count(DB::getQueryLog()))->toBe($singleQueries)
            ->and($singleQueries)->toBeLessThanOrEqual(3);

        DB::flushQueryLog();
        expect($dashboard->clicksTrend($affiliateId, 7))->toHaveCount(7);
        expect(count(DB::getQueryLog()))->toBe(1);

        DB::flushQueryLog();
        expect($dashboard->clicksTrend($affiliateId, 30))->toHaveCount(30);
        expect(count(DB::getQueryLog()))->toBe(1);
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
});

test('public merchant listing query count remains bounded with a larger catalog', function (): void {
    $site = AffiliateSite::factory()->verified()->create();
    $category = \AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOfferCategory::factory()->create();
    $create = function () use ($site, $category): void {
        $offer = AffiliateOffer::factory()->published()->forSite($site)->create([
            'visibility' => 'public',
            'category_id' => $category->getKey(),
        ]);
        \AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOfferCreative::factory()->forOffer($offer)->create([
            'type' => 'banner',
            'is_active' => true,
        ]);
    };
    $create();
    $marketplace = app(AffiliateMarketplaceService::class);
    $read = function (int $expected) use ($marketplace, $site): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $page = $marketplace->paginatePublicOffersForSite($site);
            expect($page->count())->toBe($expected);
            foreach ($page as $offer) {
                expect($offer->site->is($site))->toBeTrue()
                    ->and($offer->category)->not->toBeNull()
                    ->and($offer->creatives)->toHaveCount(1);
                $offer->creatives->first()->getAssetUrl();
            }
            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    };
    $marketplace->paginatePublicOffersForSite($site);
    $singleQueries = $read(1);
    foreach (range(1, 28) as $index) {
        $create();
    }

    expect($read(24))->toBe($singleQueries)
        ->and($singleQueries)->toBeLessThanOrEqual(7);
});
