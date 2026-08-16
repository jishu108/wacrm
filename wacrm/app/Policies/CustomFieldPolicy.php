<?php

namespace App\Policies;

use App\Models\CustomField;
use App\Models\User;

class CustomFieldPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->role() !== null;
    }

    public function create(User $actor): bool
    {
        return $actor->role()?->canManageSettings() ?? false;
    }

    public function update(User $actor, CustomField $field): bool
    {
        return $actor->account_id === $field->account_id
            && ($actor->role()?->canManageSettings() ?? false);
    }

    public function delete(User $actor, CustomField $field): bool
    {
        return $actor->account_id === $field->account_id
            && ($actor->role()?->canManageSettings() ?? false);
    }
}
