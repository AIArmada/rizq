<?php

declare(strict_types=1);

namespace App\Listeners;

use AIArmada\AffiliateNetwork\Data\ApplicationStatus;
use AIArmada\AffiliateNetwork\Events\ApplicationApproved;
use App\Services\AffiliateMarketplaceService;

final class MintDefaultOfferLink
{
    public function handle(ApplicationApproved $event): void
    {
        if ($event->status !== ApplicationStatus::Approved->value) {
            return;
        }

        app(AffiliateMarketplaceService::class)->ensureDefaultLink(
            $event->affiliateId,
            $event->offerId,
        );
    }
}
