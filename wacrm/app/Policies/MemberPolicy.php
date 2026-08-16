<?php

namespace App\Policies;

use App\Models\User;

class MemberPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->account_id !== null;
    }

    public function setRole(User $actor, User $target): bool
    {
        return $actor->account_id !== null
            && $actor->account_id === $target->account_id
            && $actor->role()?->canManageSettings();
    }

    public function remove(User $actor, User $target): bool
    {
        return $actor->account_id !== null
            && $actor->account_id === $target->account_id
            && $actor->role()?->canManageSettings();
    }
}
