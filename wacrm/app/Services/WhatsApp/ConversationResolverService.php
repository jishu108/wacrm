<?php

namespace App\Services\WhatsApp;

use App\Models\Account;
use App\Models\Contact;
use App\Models\Conversation;
use App\Support\PhoneUtils;
use Illuminate\Database\QueryException;

class ConversationResolverService
{
    /**
     * Find-or-create the contact + conversation for a phone number.
     *
     * @return array{conversation: Conversation, contact: Contact, contact_created: bool, conversation_created: bool}
     */
    public function resolve(Account $account, string $phone, ?string $name = null): array
    {
        $sanitized = PhoneUtils::normalize($phone);

        $contact = $this->findContact($account, $sanitized);
        $contactCreated = false;

        if ($contact === null) {
            $contact = $this->createContact($account, $sanitized, $name ?? $sanitized);
            $contactCreated = true;
        } elseif ($name !== null && $name !== '' && $contact->name !== $name) {
            $contact->forceFill(['name' => $name])->save();
        }

        $conversation = $this->findConversation($account, $contact->id);
        $conversationCreated = false;

        if ($conversation === null) {
            $conversation = $this->createConversation($account, $contact->id);
            $conversationCreated = true;
        }

        return [
            'conversation' => $conversation,
            'contact' => $contact,
            'contact_created' => $contactCreated,
            'conversation_created' => $conversationCreated,
        ];
    }

    private function findContact(Account $account, string $normalized): ?Contact
    {
        $contact = $account->contacts()->where('phone_normalized', $normalized)->first();

        if ($contact !== null) {
            return $contact;
        }

        $suffix = strlen($normalized) >= 8 ? substr($normalized, -8) : $normalized;

        $candidates = $account->contacts()
            ->where('phone_normalized', 'like', "%{$suffix}")
            ->limit(50)
            ->get();

        return $candidates->first(fn (Contact $candidate) => PhoneUtils::phonesMatch($candidate->phone_normalized, $normalized));
    }

    private function createContact(Account $account, string $phone, string $name): Contact
    {
        try {
            return $account->contacts()->create([
                'phone' => $phone,
                'name' => $name,
            ]);
        } catch (QueryException $e) {
            $raced = $this->findContact($account, $phone);

            if ($raced !== null) {
                return $raced;
            }

            throw $e;
        }
    }

    private function findConversation(Account $account, string $contactId): ?Conversation
    {
        return Conversation::query()
            ->where('account_id', $account->id)
            ->where('contact_id', $contactId)
            ->orderBy('created_at')
            ->first();
    }

    private function createConversation(Account $account, string $contactId): Conversation
    {
        try {
            return Conversation::query()->create([
                'account_id' => $account->id,
                'contact_id' => $contactId,
            ]);
        } catch (QueryException $e) {
            $raced = $this->findConversation($account, $contactId);

            if ($raced !== null) {
                return $raced;
            }

            throw $e;
        }
    }
}
