<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Services\AffiliateDashboardService;
use App\Services\AffiliateMarketplaceService;
use App\Services\CreatorIdentity;
use App\Support\ActionFailure;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

final class MarketplaceOfferPage extends Component
{
    #[Locked]
    public string $offerId = '';

    #[Url(as: 'invite', except: '')]
    public string $inviteToken = '';

    public string $linkCampaign = '';

    public string $linkSub2 = '';

    public string $linkSub3 = '';

    public string $linkStyle = 'short';

    public string $linkLabel = '';

    public string $utm_source = '';

    public string $utm_medium = '';

    public string $utm_campaign = '';

    public string $utm_term = '';

    public string $utm_content = '';

    public ?string $message = null;

    public ?string $error = null;

    public ?string $createdLink = null;

    public function mount(string $offer, AffiliateMarketplaceService $marketplace): void
    {
        $this->offerId = (string) $marketplace->accessibleOffer($offer, $this->affiliateId(), $this->invitationToken())->getKey();
    }

    public function applyToOffer(): void
    {
        $this->resetFeedback();

        try {
            $marketplace = app(AffiliateMarketplaceService::class);
            $application = $marketplace->applyToOffer($this->affiliateId(), $this->offerId, 'I want to promote this offer.', $this->invitationToken());
            $this->message = $application->isApproved() ? 'Offer approved. It is ready for a deep link.' : 'Application sent for review.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function createOfferLink(): void
    {
        $this->resetFeedback();

        try {
            $marketplace = app(AffiliateMarketplaceService::class);
            $link = $marketplace->createOfferLink(
                $this->affiliateId(),
                $this->offerId,
                $this->linkCampaign ?: null,
                $marketplace->buildUtmParameters([
                    'utm_source' => $this->utm_source,
                    'utm_medium' => $this->utm_medium,
                    'utm_campaign' => $this->utm_campaign,
                    'utm_term' => $this->utm_term,
                    'utm_content' => $this->utm_content,
                ]),
                $this->linkStyle === 'branded' ? 'branded' : null,
                $this->linkStyle === 'branded' && $this->linkLabel !== '' ? mb_substr($this->linkLabel, 0, 60) : null,
                $this->linkSub2 !== '' ? mb_substr($this->linkSub2, 0, 120) : null,
                $this->linkSub3 !== '' ? mb_substr($this->linkSub3, 0, 120) : null,
            );
            $this->createdLink = $marketplace->offerTrackingUrl($link);
            $this->message = 'Deep link created. Copy it into your next post.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function acceptAgreement(string $agreementId): void
    {
        $this->resetFeedback();

        try {
            $marketplace = app(AffiliateMarketplaceService::class);
            $agreement = $marketplace->acceptAgreement($this->affiliateId(), $agreementId, $this->invitationToken(), $this->offerId);
            $this->message = $marketplace->agreementAcceptanceMessage($agreement);
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function rejectAgreement(string $agreementId): void
    {
        $this->resetFeedback();

        try {
            app(AffiliateMarketplaceService::class)->rejectAgreement($this->affiliateId(), $agreementId, $this->invitationToken(), $this->offerId);
            $this->message = 'Proposed terms declined. Your current terms for this offer are unchanged.';
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    private function resetFeedback(): void
    {
        $this->message = null;
        $this->error = null;
        $this->createdLink = null;
    }

    public function render(): mixed
    {
        $marketplace = app(AffiliateMarketplaceService::class);
        $affiliateId = $this->affiliateId();
        $offer = $marketplace->accessibleOffer($this->offerId, $affiliateId, $this->invitationToken())
            ->load(['site' => fn ($query) => $query->withoutOwnerScope(), 'category' => fn ($query) => $query->withoutOwnerScope()->where('is_active', true), 'creatives' => fn ($query) => $query->withoutOwnerScope()->where('is_active', true)->with('media')]);

        return view('livewire.marketplace-offer-page', [
            'offer' => $offer,
            'handle' => $marketplace->affiliateHandle($affiliateId),
            'applicationStatus' => $marketplace->applicationStatuses($affiliateId, [$offer->getKey()])[$offer->getKey()] ?? null,
            'links' => app(AffiliateDashboardService::class)->linksForOffer($affiliateId, (string) $offer->getKey()),
            'metrics' => $marketplace->offerMetric($offer),
            'promotion' => $marketplace->activePromotion($offer),
            'agreement' => $marketplace->agreementForOffer($affiliateId, (string) $offer->getKey(), $this->invitationToken()),
            'pendingAgreement' => $marketplace->pendingAgreementForOffer($affiliateId, (string) $offer->getKey(), $this->invitationToken()),
            'coupons' => $marketplace->couponsForOffer($affiliateId, (string) $offer->getKey()),
            'lockingDays' => $offer->locking_days > 0 ? $offer->locking_days : (int) ($offer->site?->default_locking_days ?? config('affiliate-network.locking.default_days', 0)),
        ])->layout('layouts.app');
    }

    private function invitationToken(): ?string
    {
        return $this->inviteToken !== '' ? $this->inviteToken : null;
    }

    private function affiliateId(): string
    {
        return app(CreatorIdentity::class)->current();
    }
}
