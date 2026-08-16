<?php

use App\Enums\AccountRole;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->account = $this->owner->account;
});

test('contacts can be listed', function () {
    Contact::factory()->count(3)->create(['account_id' => $this->account->id]);

    $this->actingAs($this->owner)
        ->getJson('/contacts')
        ->assertOk()
        ->assertJsonCount(3, 'data');
});

test('a contact can be created with phone normalization', function () {
    $this->actingAs($this->owner)
        ->postJson('/contacts', ['phone' => '+1 555-123-4567', 'name' => 'John Doe'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'John Doe');

    $contact = Contact::query()->first();

    expect($contact->phone_normalized)->toBe('15551234567')
        ->and($contact->account_id)->toBe($this->account->id);
});

test('duplicate phone numbers are rejected', function () {
    Contact::factory()->create(['account_id' => $this->account->id, 'phone' => '+15551234567']);

    $this->actingAs($this->owner)
        ->postJson('/contacts', ['phone' => '15551234567', 'name' => 'Duplicate'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('phone');
});

test('a contact can be shown with tags and custom values', function () {
    $contact = Contact::factory()->create(['account_id' => $this->account->id]);
    $tag = Tag::factory()->create(['account_id' => $this->account->id]);
    $contact->tags()->attach($tag);

    $this->actingAs($this->owner)
        ->getJson("/contacts/{$contact->id}")
        ->assertOk()
        ->assertJsonPath('data.name', $contact->name)
        ->assertJsonCount(1, 'data.tags');
});

test('a contact can be updated', function () {
    $contact = Contact::factory()->create(['account_id' => $this->account->id]);

    $this->actingAs($this->owner)
        ->patchJson("/contacts/{$contact->id}", ['phone' => $contact->phone, 'name' => 'Updated Name'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Updated Name');
});

test('a contact can be deleted', function () {
    $contact = Contact::factory()->create(['account_id' => $this->account->id]);

    $this->actingAs($this->owner)
        ->deleteJson("/contacts/{$contact->id}")
        ->assertOk();

    expect(Contact::query()->count())->toBe(0);
});

test('contacts can be filtered by tag', function () {
    $tagged = Contact::factory()->create(['account_id' => $this->account->id]);
    $untagged = Contact::factory()->create(['account_id' => $this->account->id]);

    $tag = Tag::factory()->create(['account_id' => $this->account->id]);
    $tagged->tags()->attach($tag);

    $this->actingAs($this->owner)
        ->getJson("/contacts?tag_id={$tag->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $tagged->id);
});

test('contacts can be searched by name or phone', function () {
    Contact::factory()->create(['account_id' => $this->account->id, 'name' => 'Alice Wonder', 'phone' => '+11111111111']);
    Contact::factory()->create(['account_id' => $this->account->id, 'name' => 'Bob Builder', 'phone' => '+12222222222']);

    $this->actingAs($this->owner)
        ->getJson('/contacts?search=Alice')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Alice Wonder');

    $this->actingAs($this->owner)
        ->getJson('/contacts?search=22222')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Bob Builder');
});

test('contacts are paginated', function () {
    Contact::factory()->count(30)->create(['account_id' => $this->account->id]);

    $this->actingAs($this->owner)
        ->getJson('/contacts')
        ->assertOk()
        ->assertJsonCount(25, 'data');
});

test('a member of another account cannot see this account contacts', function () {
    Contact::factory()->count(2)->create(['account_id' => $this->account->id]);

    $other = User::factory()->create();

    $this->actingAs($other)
        ->getJson('/contacts')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

test('a member of another account cannot access a contact by id', function () {
    $contact = Contact::factory()->create(['account_id' => $this->account->id]);

    $other = User::factory()->create();

    $this->actingAs($other)
        ->getJson("/contacts/{$contact->id}")
        ->assertForbidden();
});

test('viewer cannot create contacts', function () {
    $viewer = User::factory()->memberOf($this->account, AccountRole::Viewer)->create();

    $this->actingAs($viewer)
        ->postJson('/contacts', ['phone' => '+15551234567', 'name' => 'Blocked'])
        ->assertForbidden();
});
