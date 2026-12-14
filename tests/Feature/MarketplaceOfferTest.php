<?php

use AIArmada\AffiliateNetwork\Data\ApplicationStatus;
use AIArmada\AffiliateNetwork\Data\ExternalCommissionOutcome;
use AIArmada\CommerceSupport\Support\OwnerContext;
use App\Services\CreatorIdentity;
use AIArmada\AffiliateNetwork\Features\Attribution\Actions\CreateOfferLink;
use AIArmada\AffiliateNetwork\Features\Attribution\Models\AffiliateOfferLink;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOfferCreative;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferApplication;
use AIArmada\AffiliateNetwork\Features\Ledger\Actions\PostConversionLeg;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use App\Livewire\AffiliateDashboardPage;
use App\Livewire\MarketplaceOfferPage;
use App\Livewire\MarketplacePage;
use App\Models\User;
use App\Services\AffiliateMarketplaceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function offerPageSite(array $attributes = []): AffiliateSite
{
    $merchant = isset($attributes['owner_id'])
        ? User::query()->findOrFail($attributes['owner_id'])
        : User::factory()->create();

    return OwnerContext::withOwner($merchant, fn (): AffiliateSite => AffiliateSite::factory()->verified()->create([
        'domain' => 'offerpage-'.Str::random(8).'.example',
        ...$attributes,
    ]));
}

function offerPageOffer(AffiliateSite $site, array $attributes = []): AffiliateOffer
{
    return OwnerContext::withOwner(OwnerContext::fromTypeAndIdOrFail($site->owner_type, $site->owner_id), fn (): AffiliateOffer => AffiliateOffer::factory()->published()->forSite($site)->create([
        'visibility' => 'public',
        ...$attributes,
    ]));
}

test('guests are redirected to login', function (): void {
    $offer = offerPageOffer(offerPageSite());

    $this->get(route('marketplace.offers.show', $offer))->assertRedirect(route('login'));
});

test('offer page shows details, merchant link, and terms', function (): void {
    $user = User::factory()->create();
    $site = offerPageSite(['name' => 'CellMaxx Store']);
    $offer = offerPageOffer($site, ['name' => '5G Booster Deal', 'terms' => 'Share with context.']);

    $this->actingAs($user)->get(route('marketplace.offers.show', $offer))
        ->assertOk()
        ->assertSee('5G Booster Deal')
        ->assertSee('CellMaxx Store')
        ->assertSee(route('merchants.show', $site), false)
        ->assertSee('Share with context.')
        ->assertSee('day tracking')
        ->assertSee('Preview landing page');
});

test('draft, private, and unverified-site offers return 404', function (): void {
    $user = User::factory()->create();
    $site = offerPageSite();
    $draft = OwnerContext::withOwner(OwnerContext::fromTypeAndIdOrFail($site->owner_type, $site->owner_id), fn (): AffiliateOffer => AffiliateOffer::factory()->draft()->forSite($site)->create(['visibility' => 'public']));
    $private = offerPageOffer($site, ['visibility' => 'private']);
    $unverifiedSite = OwnerContext::withOwner(User::factory()->create(), fn (): AffiliateSite => AffiliateSite::factory()->pending()->create([
        'domain' => 'offerpage-pending-'.Str::random(8).'.example',
    ]));
    $unverified = offerPageOffer($unverifiedSite);

    $this->actingAs($user)->get(route('marketplace.offers.show', $draft))->assertNotFound();
    $this->actingAs($user)->get(route('marketplace.offers.show', $private))->assertNotFound();
    $this->actingAs($user)->get(route('marketplace.offers.show', $unverified))->assertNotFound();
});

test('creative gallery shows active assets with copy actions', function (): void {
    Storage::fake('public');

    $user = User::factory()->create();
    $offer = offerPageOffer(offerPageSite());
    $hero = OwnerContext::withOwner(OwnerContext::fromTypeAndIdOrFail($offer->site()->withoutOwnerScope()->firstOrFail()->owner_type, $offer->site()->withoutOwnerScope()->firstOrFail()->owner_id), function () use ($offer): AffiliateOfferCreative {
        $hero = AffiliateOfferCreative::factory()->forOffer($offer)->create([
            'type' => 'banner',
            'name' => 'Hero banner',
            'width' => 1200,
            'height' => 628,
            'is_active' => true,
        ]);
        $hero->addMedia(UploadedFile::fake()->image('hero.png', 1200, 628))->toMediaCollection('creative_asset');
        AffiliateOfferCreative::factory()->forOffer($offer)->create([
            'type' => 'text',
            'name' => 'Post copy',
            'description' => 'Share this with your audience today.',
            'is_active' => true,
        ]);
        AffiliateOfferCreative::factory()->forOffer($offer)->create([
            'type' => 'banner',
            'name' => 'Retired banner',
            'is_active' => false,
        ]);

        return $hero;
    });

    $this->actingAs($user)->get(route('marketplace.offers.show', $offer))
        ->assertOk()
        ->assertSee('Hero banner')
        ->assertSee($hero->getAssetUrl(), false)
        ->assertSee('Copy image URL')
        ->assertSee('Share this with your audience today.')
        ->assertSee('Copy text')
        ->assertDontSee('Retired banner');
});

test('gallery renders mirrored and new creative types with embed codes', function (): void {
    Storage::fake('public');

    $user = User::factory()->create();
    $offer = offerPageOffer(offerPageSite(), ['requires_approval' => false]);
    OwnerContext::withOwner(OwnerContext::fromTypeAndIdOrFail($offer->site()->withoutOwnerScope()->firstOrFail()->owner_type, $offer->site()->withoutOwnerScope()->firstOrFail()->owner_id), function () use ($offer): void {
        AffiliateOfferCreative::factory()->forOffer($offer)->create([
            'type' => 'banner', 'name' => 'Mirrored banner', 'external_creative_id' => 'm-1',
            'source_asset_url' => 'https://cdn.example.com/m.png', 'is_active' => true,
        ]);
        $shot = AffiliateOfferCreative::factory()->forOffer($offer)->create([
            'type' => 'image', 'name' => 'Product shot', 'is_active' => true,
        ]);
        $shot->addMedia(UploadedFile::fake()->image('shot.png'))->toMediaCollection('creative_asset');
        $doc = AffiliateOfferCreative::factory()->forOffer($offer)->create([
            'type' => 'document', 'name' => 'Spec sheet', 'is_active' => true,
        ]);
        $pdfPath = tempnam(sys_get_temp_dir(), 'spec').'.pdf';
        file_put_contents($pdfPath, "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 1 1]>>endobj\ntrailer<</Root 1 0 R>>");
        $doc->addMedia($pdfPath)->toMediaCollection('creative_asset');
    });

    Livewire::actingAs($user)
        ->test(MarketplaceOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->assertSee('Mirrored banner')
        ->assertSee('https://cdn.example.com/m.png')
        ->assertSee('Product shot')
        ->assertSee('Spec sheet')
        ->assertSee('Open document')
        ->call('applyToOffer', (string) $offer->getKey())
        ->assertSee('Copy embed code');
});

test('applying from the offer page unlocks the link studio once approved', function (): void {
    config(['affiliate-network.applications.auto_approve' => false]);

    $user = User::factory()->create();
    $offer = offerPageOffer(offerPageSite());

    Livewire::actingAs($user)
        ->test(MarketplaceOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->assertSee('Apply to promote')
        ->call('applyToOffer', (string) $offer->getKey())
        ->assertSee('Pending review');

    expect(AffiliateOfferApplication::query()->withoutOwnerScope()->where('offer_id', $offer->getKey())->where('affiliate_id', app(CreatorIdentity::class)->for($user))->firstOrFail()->status)
        ->toBe(ApplicationStatus::Pending);
});

test('approved offer page mints links with a campaign sub id', function (): void {
    $user = User::factory()->create();
    $offer = offerPageOffer(offerPageSite(), ['requires_approval' => false]);

    Livewire::actingAs($user)
        ->test(MarketplaceOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->call('applyToOffer', (string) $offer->getKey())
        ->assertSee('Campaign sub ID')
        ->set('linkCampaign', 'launch-post')
        ->call('createOfferLink', (string) $offer->getKey())
        ->assertSee('Your new tracked link')
        ->assertSee('/go/')
        ->assertSee('Campaign: launch-post');
});

test('marketplace cards link to the offer page', function (): void {
    $user = User::factory()->create();
    $offer = offerPageOffer(offerPageSite());

    Livewire::actingAs($user)
        ->test(MarketplacePage::class)
        ->assertSee(route('marketplace.offers.show', $offer), false);
});

test('dashboard offers link to the offer page', function (): void {
    $user = User::factory()->create();
    $offer = offerPageOffer(offerPageSite());

    Livewire::actingAs($user)
        ->test(AffiliateDashboardPage::class)
        ->assertSee(route('marketplace.offers.show', $offer), false);
});

test('conversion receipts link to live offers', function (): void {
    $user = User::factory()->create();
    $offer = offerPageOffer(offerPageSite(), ['requires_approval' => false]);
    $this->actingAs($user);
    $affiliateId = app(CreatorIdentity::class)->for($user);
    $link = app(CreateOfferLink::class)->execute((string) $offer->getKey(), $affiliateId);

    app(PostConversionLeg::class)->execute(
        offerId: (string) $offer->getKey(),
        affiliateId: $affiliateId,
        revenueMinor: 10000,
        currency: 'MYR',
        externalReference: 'RIZQ-LINK-1',
        linkId: (string) $link->getKey(),
        siteId: (string) $offer->site_id,
        externalCommission: new ExternalCommissionOutcome((string) $offer->site_id, 'RIZQ-LINK-1', 'purchase', 1000, 'MYR', 'test-link-1'),
    );

    $this->actingAs($user)->get(route('affiliate.dashboard'))
        ->assertOk()
        ->assertSee(route('marketplace.offers.show', $offer), false);
});

test('link studio bakes utm tags into the tracking link', function (): void {
    $user = User::factory()->create();
    $offer = offerPageOffer(offerPageSite(['domain' => 'merchant.example']), ['requires_approval' => false, 'landing_url' => 'https://merchant.example/deal']);

    Livewire::actingAs($user)
        ->test(MarketplaceOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->call('applyToOffer', (string) $offer->getKey())
        ->set('utm_source', 'tiktok')
        ->set('utm_medium', 'social')
        ->call('createOfferLink', (string) $offer->getKey())
        ->assertSee('Your new tracked link');

    expect(AffiliateOfferLink::query()->where('offer_id', $offer->getKey())->count())->toBe(2);

    $link = AffiliateOfferLink::query()->where('offer_id', $offer->getKey())->whereHas('link', fn ($query) => $query->where('parameters->utm_source', 'tiktok'))->firstOrFail();
    $trackingUrl = app(AffiliateMarketplaceService::class)->offerTrackingUrl($link);

    expect($trackingUrl)->not->toContain('utm_');

    $target = $this->get($trackingUrl)->assertRedirect()->headers->get('Location');

    expect($target)->toContain('utm_source=tiktok')->and($target)->toContain('utm_medium=social');
});

test('tracking links forward incoming utm tags to the merchant', function (): void {
    $user = User::factory()->create();
    $offer = offerPageOffer(offerPageSite(['domain' => 'merchant.example']), ['requires_approval' => false, 'landing_url' => 'https://merchant.example/deal']);
    $this->actingAs($user);
    $affiliateId = app(CreatorIdentity::class)->for($user);
    $marketplace = app(AffiliateMarketplaceService::class);
    $marketplace->applyToOffer($affiliateId, (string) $offer->getKey());
    $link = $marketplace->createOfferLink($affiliateId, (string) $offer->getKey());

    $target = $this->get($marketplace->offerTrackingUrl($link).'?utm_source=newsletter&utm_content=top')
        ->assertRedirect()->headers->get('Location');

    expect($target)->toContain('utm_source=newsletter')->and($target)->toContain('utm_content=top');
});

test('tracking links forward custom utm tags to the merchant', function (): void {
    $user = User::factory()->create();
    $offer = offerPageOffer(offerPageSite(['domain' => 'merchant.example']), ['requires_approval' => false, 'landing_url' => 'https://merchant.example/deal']);
    $this->actingAs($user);
    $affiliateId = app(CreatorIdentity::class)->for($user);
    $marketplace = app(AffiliateMarketplaceService::class);
    $marketplace->applyToOffer($affiliateId, (string) $offer->getKey());
    $link = $marketplace->createOfferLink($affiliateId, (string) $offer->getKey());

    $target = $this->get($marketplace->offerTrackingUrl($link).'?utm_creative=hero-video&utm_audience=lookalike')
        ->assertRedirect()->headers->get('Location');

    expect($target)->toContain('utm_creative=hero-video')->and($target)->toContain('utm_audience=lookalike');
});

test('baked utm tags win over incoming ones', function (): void {
    $user = User::factory()->create();
    $offer = offerPageOffer(offerPageSite(['domain' => 'merchant.example']), ['requires_approval' => false, 'landing_url' => 'https://merchant.example/deal']);
    $this->actingAs($user);
    $affiliateId = app(CreatorIdentity::class)->for($user);
    $marketplace = app(AffiliateMarketplaceService::class);
    $marketplace->applyToOffer($affiliateId, (string) $offer->getKey());
    $link = $marketplace->createOfferLink(
        $affiliateId,
        (string) $offer->getKey(),
        null,
        $marketplace->buildUtmParameters(['utm_source' => 'tiktok'])
    );

    $target = $this->get($marketplace->offerTrackingUrl($link).'?utm_source=evil')
        ->assertRedirect()->headers->get('Location');

    expect($target)->toContain('utm_source=tiktok')->and($target)->not->toContain('utm_source=evil');
});

test('link studio mints branded links with the chosen handle and label', function (): void {
    $user = User::factory()->create(['handle' => 'saifreviews']);
    $offer = offerPageOffer(offerPageSite(['domain' => 'merchant.example']), ['requires_approval' => false, 'landing_url' => 'https://merchant.example/deal']);

    Livewire::actingAs($user)
        ->test(MarketplaceOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->call('applyToOffer', (string) $offer->getKey())
        ->assertSee('/go/saifreviews/', false)
        ->set('linkStyle', 'branded')
        ->set('linkLabel', 'Summer Sale')
        ->call('createOfferLink', (string) $offer->getKey())
        ->assertSee('Your new tracked link');

    expect(AffiliateOfferLink::query()->where('offer_id', $offer->getKey())->count())->toBe(2);

    $link = AffiliateOfferLink::query()->where('offer_id', $offer->getKey())->whereHas('link', fn ($query) => $query->whereNotNull('slug_prefix'))->firstOrFail();
    $trackingUrl = app(AffiliateMarketplaceService::class)->offerTrackingUrl($link);

    expect($link->link->slug_prefix)->toBe('saifreviews')
        ->and($trackingUrl)->toMatch('#/go/saifreviews/summer-sale-[A-Za-z0-9_-]+$#');

    $this->get($trackingUrl)->assertRedirect('https://merchant.example/deal?anl='.$link->link->slug);
});

test('branded links fall back to the automatic handle', function (): void {
    $user = User::factory()->create();
    $offer = offerPageOffer(offerPageSite(), ['requires_approval' => false]);

    Livewire::actingAs($user)
        ->test(MarketplaceOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->call('applyToOffer', (string) $offer->getKey())
        ->set('linkStyle', 'branded')
        ->call('createOfferLink', (string) $offer->getKey())
        ->assertSee('Your new tracked link');

    $link = AffiliateOfferLink::query()->where('offer_id', $offer->getKey())->whereHas('link', fn ($query) => $query->whereNotNull('slug_prefix'))->firstOrFail();

    $affiliateId = app(CreatorIdentity::class)->for($user);
    $handle = OwnerContext::withOwner($user, fn (): string => app(AffiliateMarketplaceService::class)->affiliateHandle($affiliateId));

    expect($handle)->not->toBeEmpty()
        ->and($link->link->slug_prefix)->toBe($handle);
});

test('unknown link styles fall back to short links', function (): void {
    $user = User::factory()->create(['handle' => 'saifreviews']);
    $offer = offerPageOffer(offerPageSite(), ['requires_approval' => false]);

    Livewire::actingAs($user)
        ->test(MarketplaceOfferPage::class, ['offer' => (string) $offer->getKey()])
        ->call('applyToOffer', (string) $offer->getKey())
        ->set('linkStyle', 'evil')
        ->call('createOfferLink', (string) $offer->getKey())
        ->assertSee('Your new tracked link');

    $link = AffiliateOfferLink::query()->where('offer_id', $offer->getKey())->firstOrFail();
    $trackingUrl = app(AffiliateMarketplaceService::class)->offerTrackingUrl($link);

    expect($link->link->slug_prefix)->toBeNull()
        ->and($trackingUrl)->toMatch('#/go/[A-Za-z0-9_-]+$#');
});

test('merchant offer page previews the public offer once live', function (): void {
    $merchant = User::factory()->create();
    $site = offerPageSite(['owner_type' => $merchant->getMorphClass(), 'owner_id' => $merchant->getKey()]);
    $live = offerPageOffer($site);
    $draft = OwnerContext::withOwner(OwnerContext::fromTypeAndIdOrFail($site->owner_type, $site->owner_id), fn (): AffiliateOffer => AffiliateOffer::factory()->draft()->forSite($site)->create(['visibility' => 'public']));

    $this->actingAs($merchant)->get(route('merchant.offers.show', $live))
        ->assertOk()
        ->assertSee('View public offer')
        ->assertSee(route('marketplace.offers.show', $live), false);

    $this->actingAs($merchant)->get(route('merchant.offers.show', $draft))
        ->assertOk()
        ->assertDontSee('View public offer');
});
