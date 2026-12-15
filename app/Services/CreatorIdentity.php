<?php

declare(strict_types=1);

namespace App\Services;

use AIArmada\Affiliates\Features\Identity\Api\RegistrationApi;
use AIArmada\Affiliates\Features\Identity\Models\Affiliate;
use AIArmada\CommerceSupport\Data\RecordReference;
use AIArmada\CommerceSupport\Support\OwnerContext;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use LogicException;

final class CreatorIdentity
{
    public function current(): string
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $this->for($user);
    }

    public function for(User $user): string
    {
        abort_unless($user->hasVerifiedEmail(), 403);

        return OwnerContext::withOwner($user, function () use ($user): string {
            return $user->getConnection()->transaction(function () use ($user): string {
                $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
                abort_unless($locked->hasVerifiedEmail(), 403);

                $profiles = Affiliate::query()
                    ->where('owner_type', $locked->getMorphClass())
                    ->where('owner_id', $locked->getKey())
                    ->limit(2)->get();

                if ($profiles->count() > 1) {
                    throw new LogicException('Multiple affiliate profiles require explicit identity resolution.');
                }

                if ($profiles->isNotEmpty()) {
                    return (string) $profiles->first()->getKey();
                }

                $owner = new RecordReference($locked->getMorphClass(), (string) $locked->getKey());

                return app(RegistrationApi::class)->register([
                    'name' => $locked->name,
                    'handle' => $locked->handle,
                    'contact_email' => $locked->email,
                ], $owner, null, null, $owner)->id;
            });
        });
    }
}
