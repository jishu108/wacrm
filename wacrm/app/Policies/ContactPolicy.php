<?php

namespace App\Policies;

use App\Models\Contact;
use App\Models\User;

class ContactPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->role() !== null;
    }

    public function view(User $actor, Contact $contact): bool
    {
        return $actor->account_id === $contact->account_id;
    }

    public function create(User $actor): bool
    {
        return $actor->role()?->canWrite() ?? false;
    }

    public function update(User $actor, Contact $contact): bool
    {
        return $actor->account_id === $contact->account_id
            && ($actor->role()?->canWrite() ?? false);
    }

    public function delete(User $actor, Contact $contact): bool
    {
        return $actor->account_id === $contact->account_id
            && ($actor->role()?->canWrite() ?? false);
    }
}
