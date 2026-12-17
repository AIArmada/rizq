<?php

declare(strict_types=1);

namespace App\Services;

use AIArmada\AffiliateNetwork\Contracts\CommercialAgreementAuthorizer as CommercialAgreementAuthorizerContract;
use AIArmada\AffiliateNetwork\Data\AgreementStatus;
use AIArmada\AffiliateNetwork\Features\Catalog\Models\AffiliateOffer;
use AIArmada\AffiliateNetwork\Features\Enrollment\Models\AffiliateOfferAgreement;
use AIArmada\AffiliateNetwork\Features\Sites\Models\AffiliateSite;
use AIArmada\Affiliates\Features\Identity\Models\Affiliate;
use AIArmada\CommerceSupport\Support\OwnerScopeConfigFactory;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Rizq authority for native commercial agreements.
 *
 * Actor references are built by Rizq services from the authenticated
 * session: `merchant:{userId}` for the site-owning merchant,
 * `creator:{affiliateId}` for the affiliate counterparty, and
 * `admin:{userId}` for Rizq operators (Filament). A reference is only
 * honored when it names the currently authenticated, verified user —
 * for creators, the affiliate profile owned by that user — and every
 * party is resolved from stored records. Possessing a well-formed
 * string is never sufficient. Operators may propose and manage terms,
 * but an `admin:` reference never satisfies acceptance: acceptance must
 * come from the actual verified counterparty principal (the affiliate
 * owner for merchant-side proposals, the site-owning merchant for
 * creator-side proposals), never from an operator asserting it.
 */
final class CommercialAgreementAuthorizer implements CommercialAgreementAuthorizerContract
{
    public static function merchantReference(User $user): string
    {
        return 'merchant:'.(string) $user->getKey();
    }

    public static function creatorReference(string $affiliateId): string
    {
        return 'creator:'.$affiliateId;
    }

    public static function adminReference(User $user): string
    {
        return 'admin:'.(string) $user->getKey();
    }

    public function assertCanPropose(string $offerId, string $affiliateId, ?string $actorReference): void
    {
        if (! $this->isCanonicalUuid($offerId) || ! $this->isCanonicalUuid($affiliateId)) {
            throw new AuthorizationException('Commercial agreement proposal requires a valid offer and affiliate.');
        }

        if ($this->eligibleAffiliateOwnerId($affiliateId) === null) {
            throw new AuthorizationException('Commercial agreement proposal requires an existing verified affiliate.');
        }

        if (! AffiliateOffer::query()->withoutOwnerScope()->whereKey($offerId)->exists()) {
            throw new AuthorizationException('Commercial agreement proposal requires an existing offer.');
        }

        if ($this->isAdminActor($actorReference) || $this->isMerchantActorForOffer($actorReference, $offerId)) {
            return;
        }

        throw new AuthorizationException('Only the offer merchant or a Rizq operator may propose commercial agreement terms.');
    }

    public function assertCanAccept(string $agreementId, ?string $proposedBy, ?string $actorReference): void
    {
        $agreement = $this->agreement($agreementId);

        if ($agreement === null) {
            throw new AuthorizationException('Commercial agreement not found for acceptance.');
        }

        $actorPrincipal = $this->principalUserId($actorReference);
        $proposerPrincipal = $this->principalUserId($proposedBy);

        if ($actorPrincipal === null || $proposerPrincipal === null || $actorPrincipal === $proposerPrincipal) {
            throw new AuthorizationException('Commercial agreement acceptance requires the counterparty actor.');
        }

        if ($this->isCreatorActorForAffiliate($actorReference, (string) $agreement->affiliate_id)
            && $this->proposedByMerchantSide($proposedBy)) {
            return;
        }

        if ($this->isMerchantActorForOffer($actorReference, (string) $agreement->offer_id)
            && $this->isCreatorReference($proposedBy)) {
            return;
        }

        throw new AuthorizationException('Only the counterparty to a proposed commercial agreement may accept it.');
    }

    public function assertCanManage(string $agreementId, ?string $actorReference): void
    {
        $agreement = $this->agreement($agreementId);

        if ($agreement === null) {
            throw new AuthorizationException('Commercial agreement not found for management.');
        }

        if ($this->isAdminActor($actorReference)
            || $this->isMerchantActorForOffer($actorReference, (string) $agreement->offer_id)) {
            return;
        }

        if ($agreement->status === AgreementStatus::Proposed
            && $this->proposedByMerchantSide($agreement->proposed_by)
            && $this->isCreatorActorForAffiliate($actorReference, (string) $agreement->affiliate_id)) {
            return;
        }

        throw new AuthorizationException('Only the offer merchant or a Rizq operator may manage this commercial agreement.');
    }

    private function agreement(string $agreementId): ?AffiliateOfferAgreement
    {
        if (! $this->isCanonicalUuid($agreementId)) {
            return null;
        }

        return AffiliateOfferAgreement::query()
            ->withoutOwnerScope()
            ->whereKey($agreementId)
            ->first();
    }

    private function currentUser(): ?User
    {
        $user = Auth::user();

        return $user instanceof User && $user->hasVerifiedEmail() ? $user : null;
    }

    private function isAdminActor(?string $actorReference): bool
    {
        $user = $this->actorUser($actorReference, 'admin');

        return $user instanceof User && $user->is_admin;
    }

    private function isMerchantActorForOffer(?string $actorReference, string $offerId): bool
    {
        $user = $this->actorUser($actorReference, 'merchant');

        if (! $user instanceof User || ! $this->isCanonicalUuid($offerId)) {
            return false;
        }

        $offer = AffiliateOffer::query()->withoutOwnerScope()->whereKey($offerId)->first();

        if (! $offer instanceof AffiliateOffer) {
            return false;
        }

        $site = AffiliateSite::query()->withoutOwnerScope()->whereKey($offer->site_id)->first();

        if (! $site instanceof AffiliateSite) {
            return false;
        }

        $config = OwnerScopeConfigFactory::forModelClass(AffiliateSite::class);

        return $site->getAttribute($config->ownerTypeColumn) === $user->getMorphClass()
            && (string) $site->getAttribute($config->ownerIdColumn) === (string) $user->getKey();
    }

    private function isCreatorActorForAffiliate(?string $actorReference, string $affiliateId): bool
    {
        $currentUser = $this->currentUser();

        return $currentUser instanceof User
            && $this->creatorAffiliateId($actorReference) === $affiliateId
            && $this->affiliateOwnerId($affiliateId) === (string) $currentUser->getKey();
    }

    private function creatorAffiliateId(?string $actorReference): ?string
    {
        if ($actorReference === null || ! str_starts_with($actorReference, 'creator:')) {
            return null;
        }

        $affiliateId = mb_substr($actorReference, mb_strlen('creator:'));

        return $this->isCanonicalUuid($affiliateId) ? $affiliateId : null;
    }

    private function isCreatorReference(?string $reference): bool
    {
        return $this->creatorAffiliateId($reference) !== null;
    }

    private function proposedByMerchantSide(?string $proposedBy): bool
    {
        return is_string($proposedBy)
            && ($this->actorIdFromReference($proposedBy, 'merchant') !== null
                || $this->actorIdFromReference($proposedBy, 'admin') !== null);
    }

    private function principalUserId(?string $actorReference): ?string
    {
        if ($actorReference === null || $actorReference === '') {
            return null;
        }

        $merchantOrAdminId = $this->actorIdFromReference($actorReference, 'merchant')
            ?? $this->actorIdFromReference($actorReference, 'admin');

        if ($merchantOrAdminId !== null) {
            return $merchantOrAdminId;
        }

        $affiliateId = $this->creatorAffiliateId($actorReference);

        return $affiliateId === null ? null : $this->affiliateOwnerId($affiliateId);
    }

    private function eligibleAffiliateOwnerId(string $affiliateId): ?string
    {
        $ownerId = $this->affiliateOwnerId($affiliateId);

        if ($ownerId === null) {
            return null;
        }

        $owner = User::query()->whereKey($ownerId)->first();

        return $owner instanceof User && $owner->hasVerifiedEmail() ? $ownerId : null;
    }

    private function affiliateOwnerId(string $affiliateId): ?string
    {
        if (! $this->isCanonicalUuid($affiliateId)) {
            return null;
        }

        $affiliate = Affiliate::query()->withoutGlobalScopes()->whereKey($affiliateId)->first();

        if (! $affiliate instanceof Affiliate || ($affiliate->owner_type ?? null) !== (new User)->getMorphClass()) {
            return null;
        }

        $ownerId = $affiliate->owner_id;

        return is_string($ownerId) && $this->isCanonicalUuid($ownerId) ? $ownerId : null;
    }

    private function actorUser(?string $actorReference, string $prefix): ?User
    {
        $currentUser = $this->currentUser();
        $actorId = $this->actorIdFromReference($actorReference, $prefix);

        if (! $currentUser instanceof User || $actorId === null || $actorId !== (string) $currentUser->getKey()) {
            return null;
        }

        return $currentUser;
    }

    private function actorIdFromReference(?string $actorReference, string $prefix): ?string
    {
        if ($actorReference === null || ! str_starts_with($actorReference, $prefix.':')) {
            return null;
        }

        $actorId = mb_substr($actorReference, mb_strlen($prefix.':'));

        return $this->isCanonicalUuid($actorId) ? $actorId : null;
    }

    private function isCanonicalUuid(string $value): bool
    {
        return $value === mb_strtolower($value) && Str::isUuid($value);
    }
}
