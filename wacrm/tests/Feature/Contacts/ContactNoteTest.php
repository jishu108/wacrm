<?php

use App\Enums\AccountRole;
use App\Models\Contact;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->account = $this->owner->account;
});

test('notes can be added to a contact', function () {
    $contact = Contact::factory()->create(['account_id' => $this->account->id]);

    $this->actingAs($this->owner)
        ->postJson("/contacts/{$contact->id}/notes", ['note_text' => 'Called on Monday'])
        ->assertCreated()
        ->assertJsonPath('data.note_text', 'Called on Monday');

    expect($contact->notes()->count())->toBe(1);
});

test('notes can be listed for a contact', function () {
    $contact = Contact::factory()->create(['account_id' => $this->account->id]);
    $contact->notes()->create(['account_id' => $this->account->id, 'user_id' => $this->owner->id, 'note_text' => 'First']);

    $this->actingAs($this->owner)
        ->getJson("/contacts/{$contact->id}/notes")
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

test('viewer cannot add notes', function () {
    $contact = Contact::factory()->create(['account_id' => $this->account->id]);
    $viewer = User::factory()->memberOf($this->account, AccountRole::Viewer)->create();

    $this->actingAs($viewer)
        ->postJson("/contacts/{$contact->id}/notes", ['note_text' => 'Blocked'])
        ->assertForbidden();
});
