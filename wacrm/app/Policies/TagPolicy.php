<?php

namespace App\Policies;

use App\Models\Tag;
use App\Models\User;

class TagPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->role() !== null;
    }

    public function create(User $actor): bool
    {
        return $actor->role()?->canManageSettings() ?? false;
    }

    public function update(User $actor, Tag $tag): bool
    {
        return $actor->account_id === $tag->account_id
            && ($actor->role()?->canManageSettings() ?? false);
    }

    public function delete(User $actor, Tag $tag): bool
    {
        return $actor->account_id === $tag->account_id
            && ($actor->role()?->canManageSettings() ?? false);
    }
}
