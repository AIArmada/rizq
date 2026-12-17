<?php

use AIArmada\AffiliateNetwork\Features\Attribution\Actions\CreateOfferLink;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\Links\Models\LinkClick;
use AIArmada\CommerceSupport\Support\OwnerContext;
use App\Services\CreatorIdentity;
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

function performanceSite(?User $merchant = null): AffiliateSite
{
    $merchant ??= User::factory()->create();

    return OwnerContext::withOwner($merchant, fn (): AffiliateSite => AffiliateSite::factory()->verified()->forOwner($merchant)->create());
}

function performanceAsMerchant(AffiliateSite $site, Closure $action): mixed
{
    return OwnerContext::withOwner(OwnerContext::fromTypeAndIdOrFail($site->owner_type, $site->owner_id), $action);
}

function performanceOffer(AffiliateSite $site, array $attributes = []): AffiliateOffer
{
    return performanceAsMerchant($site, fn (): AffiliateOffer => AffiliateOffer::factory()->published()->forSite($site)->create($attributes));
}

function performanceIdentity(User $creator): string
{
    return app(CreatorIdentity::class)->for($creator);
}

function performanceLink(AffiliateOffer $offer, User $creator): AffiliateOfferLink
{
    $affiliateId = performanceIdentity($creator);

    return OwnerContext::withOwner($creator, fn (): AffiliateOfferLink => app(CreateOfferLink::class)->execute((string) $offer->getKey(), $affiliateId));
}

test('commerce provisions its dependency tables without a duplicate host migration', function (): void {
    foreach (['activity_log', 'tags', 'taggables', 'audits', 'media'] as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }
});

test('merchant profile paginates offers without fetching the global catalog', function (): void {
    $user = User::factory()->create();
    $site = performanceSite();
    $other = performanceSite();

    foreach (range(1, 25) as $index) {
        performanceOffer($site, [
            'name' => sprintf('Paginated offer %02d', $index),
            'visibility' => 'public',
            'is_featured' => false,
            'rate_base_bp' => $index * 10,
        ]);
    }

    performanceOffer($other, [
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
    $site = performanceSite();
    $offer = performanceOffer($site, [
        'visibility' => 'public', 'requires_approval' => false,
    ]);
    $first = performanceLink($offer, $creator);
    $second = performanceLink($offer, $creator);
    OwnerContext::withOwner($creator, function () use ($first, $second): void {
        $first->forceFill(['created_at' => now()->subDays(2)])->save();
        $second->forceFill(['created_at' => now()->subDay()])->save();
    });
    performanceLink($offer, $other);

    $marketplace = app(AffiliateMarketplaceService::class);
    $affiliateId = performanceIdentity($creator);
    OwnerContext::withOwner($creator, function () use ($marketplace, $affiliateId, $offer, $first): void {
        expect($marketplace->defaultLinkUrls($affiliateId, [(string) $offer->getKey()]))
            ->toBe([(string) $offer->getKey() => $marketplace->offerTrackingUrl($first)]);
    });
});

test('click trend excludes bots other creators and clicks outside the window', function (): void {
    $this->travelTo(now()->startOfDay()->addHours(12));
    $creator = User::factory()->create();
    $other = User::factory()->create();
    $site = performanceSite();
    $offer = performanceOffer($site, [
        'visibility' => 'public', 'requires_approval' => false,
    ]);
    $own = performanceLink($offer, $creator);
    $foreign = performanceLink($offer, $other);

    $click = function (AffiliateOfferLink $link, User $owner, $at, bool $bot = false): void {
        OwnerContext::withOwner($owner, fn () => LinkClick::query()->create([
            'link_id' => $link->link_id,
            'subject_type' => $link->getMorphClass(),
            'subject_id' => $link->getKey(),
            'occurred_at' => $at,
            'is_bot' => $bot,
        ]));
    };

    $click($own, $creator, now()->subDay());
    $click($own, $creator, now()->startOfDay());
    $click($own, $creator, now(), true);
    $click($foreign, $other, now());
    $click($own, $creator, now()->subDays(7));
    $click($own, $creator, now()->addDay());

    $affiliateId = performanceIdentity($creator);
    $this->actingAs($creator);
    $trend = OwnerContext::withOwner($creator, fn (): array => app(AffiliateDashboardService::class)->clicksTrend($affiliateId));

    expect(array_column($trend, 'value'))->toBe([0, 0, 0, 0, 0, 1, 1]);
});

test('merchant offer details paginate pending applications and preserve ownership', function (): void {
    $merchant = User::factory()->create();
    $intruder = User::factory()->create();
    $site = performanceSite($merchant);
    $offer = performanceOffer($site);

    foreach (range(1, 28) as $index) {
        $affiliateId = performanceIdentity(User::factory()->create());
        OwnerContext::withOwner($merchant, fn () => AffiliateOfferApplication::factory()->forOffer($offer)->forAffiliateId($affiliateId)
            ->state(['status' => $index <= 25 ? \AIArmada\AffiliateNetwork\Data\ApplicationStatus::Pending : \AIArmada\AffiliateNetwork\Data\ApplicationStatus::Approved])->create());
    }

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
    $site = performanceSite();
    $offer = performanceOffer($site, ['visibility' => 'public']);

    $inactive = performanceAsMerchant($site, fn () => \AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOfferCreative::factory()->forOffer($offer)->create([
        'type' => 'banner', 'is_active' => false, 'sort_order' => 0,
    ]));
    $active = performanceAsMerchant($site, fn () => \AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOfferCreative::factory()->forOffer($offer)->create([
        'type' => 'banner', 'is_active' => true, 'sort_order' => 1,
    ]));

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

    $site = performanceSite($user);

    expect((string) $site->owner_id)->toBe($id)
        ->and($user->fresh()->getKey())->toBe($id);
});

test('fresh offer timestamps are immediately active across database engines', function (): void {
    $site = performanceSite();
    $offer = performanceOffer($site);

    expect(performanceAsMerchant($site, fn (): bool => $offer->fresh()->toRecord()->isActiveAt(\Carbon\CarbonImmutable::now())))->toBeTrue();
});

test('click trend groups clicks by the configured local day rather than UTC midnight', function (): void {
    config(['app.display_timezone' => 'Asia/Kuala_Lumpur']);
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-03 12:00:00', 'UTC'));
    $creator = User::factory()->create();
    $offer = performanceOffer(performanceSite(), ['requires_approval' => false]);
    $link = performanceLink($offer, $creator);

    foreach (['2026-12-02 15:59:59', '2026-12-02 16:00:00'] as $time) {
        OwnerContext::withOwner($creator, fn () => LinkClick::query()->create([
            'link_id' => $link->link_id,
            'subject_type' => $link->getMorphClass(),
            'subject_id' => $link->getKey(),
            'occurred_at' => \Carbon\CarbonImmutable::parse($time, 'UTC'),
            'is_bot' => false,
        ]));
    }

    $affiliateId = performanceIdentity($creator);
    $this->actingAs($creator);
    $trend = OwnerContext::withOwner($creator, fn (): array => app(AffiliateDashboardService::class)->clicksTrend($affiliateId, 2));
    expect(array_column($trend, 'value'))->toBe([1, 1]);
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
    $site = performanceSite();
    $ids = [];
    foreach (range(1, 12) as $index) {
        $offer = performanceOffer($site, ['requires_approval' => false]);
        $id = (string) $offer->getKey();
        performanceLink($offer, $creator);
        performanceLink($offer, $creator);
        $ids[] = $id;
    }

    $marketplace = app(AffiliateMarketplaceService::class);
    $dashboard = app(AffiliateDashboardService::class);
    $affiliateId = performanceIdentity($creator);
    $this->actingAs($creator);
    OwnerContext::withOwner($creator, function () use ($affiliateId, $marketplace, $dashboard, $ids): void {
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
                ->and($singleQueries)->toBeLessThanOrEqual(5);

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
});

test('public merchant listing query count remains bounded with a larger catalog', function (): void {
    $site = performanceSite();
    $category = performanceAsMerchant($site, fn () => \AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOfferCategory::factory()->create());
    $create = function () use ($site, $category): void {
        $offer = performanceOffer($site, [
            'visibility' => 'public',
            'category_id' => $category->getKey(),
        ]);
        performanceAsMerchant($site, fn () => \AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOfferCreative::factory()->forOffer($offer)->create([
            'type' => 'banner',
            'is_active' => true,
        ]));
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
