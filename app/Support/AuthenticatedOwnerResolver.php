<?php

declare(strict_types=1);

namespace App\Support;

use AIArmada\CommerceSupport\Contracts\OwnerResolverInterface;
use AIArmada\CommerceSupport\Data\RecordReference;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

final class AuthenticatedOwnerResolver implements OwnerResolverInterface
{
    public function resolve(): ?RecordReference
    {
        $user = Auth::user();

        return $user instanceof User && $user->hasVerifiedEmail()
            ? new RecordReference($user->getMorphClass(), (string) $user->getKey())
            : null;
    }
}
