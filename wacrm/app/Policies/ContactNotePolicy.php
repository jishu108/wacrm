<?php

namespace App\Policies;

use App\Models\Contact;
use App\Models\ContactNote;
use App\Models\User;

class ContactNotePolicy
{
    public function viewAny(User $actor, Contact $contact): bool
    {
        return $actor->account_id === $contact->account_id;
    }

    public function create(User $actor, Contact $contact): bool
    {
        return $actor->account_id === $contact->account_id
            && ($actor->role()?->canWrite() ?? false);
    }

    public function update(User $actor, ContactNote $note): bool
    {
        return $actor->account_id === $note->account_id
            && ($actor->role()?->canWrite() ?? false);
    }

    public function delete(User $actor, ContactNote $note): bool
    {
        return $actor->account_id === $note->account_id
            && ($actor->role()?->canWrite() ?? false);
    }
}
