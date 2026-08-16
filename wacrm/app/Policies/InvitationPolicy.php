<?php

namespace App\Policies;

use App\Models\AccountInvitation;
use App\Models\User;

class InvitationPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->role()?->canManageSettings() ?? false;
    }

    public function create(User $actor): bool
    {
        return $actor->role()?->canManageSettings() ?? false;
    }

    public function delete(User $actor, AccountInvitation $invitation): bool
    {
        return $actor->account_id === $invitation->account_id
            && ($actor->role()?->canManageSettings() ?? false);
    }
}
