<?php

declare(strict_types=1);

namespace App\Services;

use AIArmada\Affiliates\Models\Affiliate;
use AIArmada\Affiliates\Models\AffiliateLink;
use AIArmada\Affiliates\Models\AffiliateProgram;
use AIArmada\Affiliates\Support\Links\AffiliateLinkGenerator;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class AffiliateLinkService
{
    public function __construct(
        private readonly AffiliateLinkGenerator $generator,
    ) {}

    public function create(
        Affiliate $affiliate,
        string $destinationUrl,
        ?string $programId = null,
        ?string $campaign = null,
        string $origin = 'rizq_dashboard',
    ): AffiliateLink {
        abort_unless($affiliate->isActive(), 403, 'Only active affiliates can create links.');

        $program = $programId === null || $programId === ''
            ? null
            : AffiliateProgram::query()
                ->active()
                ->public()
                ->whereKey($programId)
                ->first();

        if ($programId !== null && ! $program instanceof AffiliateProgram) {
            throw new NotFoundHttpException('The selected program is not available.');
        }

        return AffiliateLink::query()->create([
            'affiliate_id' => $affiliate->getKey(),
            'program_id' => $program?->getKey(),
            'destination_url' => $destinationUrl,
            'tracking_url' => $this->generator->generate($affiliate->code, $destinationUrl),
            'campaign' => $campaign !== null && trim($campaign) !== '' ? trim($campaign) : null,
            'subject_type' => $program instanceof AffiliateProgram ? 'program' : null,
            'subject_key' => $program?->slug,
            'subject_title_snapshot' => $program?->name,
            'origin' => $origin,
            'subject_metadata' => $program instanceof AffiliateProgram
                ? ['program_name' => Str::limit($program->name, 120, '')]
                : null,
        ]);
    }
}
