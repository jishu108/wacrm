<?php

namespace App\Policies;

use App\Enums\AccountRole;
use App\Models\Account;
use App\Models\User;

class AccountPolicy
{
    public function view(User $user, Account $account): bool
    {
        return $user->account_id === $account->id;
    }

    public function update(User $user, Account $account): bool
    {
        return $user->account_id === $account->id
            && $user->role()?->canManageSettings();
    }

    public function transferOwnership(User $user, Account $account): bool
    {
        return $account->owner_user_id === $user->id
            && $user->role() === AccountRole::Owner;
    }
}
