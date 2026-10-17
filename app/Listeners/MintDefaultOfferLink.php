<?php

declare(strict_types=1);

namespace App\Listeners;

use AIArmada\AffiliateNetwork\Enums\ApplicationStatus;
use AIArmada\AffiliateNetwork\Events\ApplicationApproved;
use App\Services\AffiliateMarketplaceService;

final class MintDefaultOfferLink
{
    public function handle(ApplicationApproved $event): void
    {
        $application = $event->application;

        if ($application->status !== ApplicationStatus::Approved) {
            return;
        }

        app(AffiliateMarketplaceService::class)->ensureDefaultLink(
            (string) $application->affiliate_id,
            (string) $application->offer_id
        );
    }
}
