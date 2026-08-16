<?php

use App\Enums\AccountRole;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->account = $this->owner->account;
});

test('tags can be listed', function () {
    Tag::factory()->count(3)->create(['account_id' => $this->account->id]);

    $this->actingAs($this->owner)
        ->getJson('/tags')
        ->assertOk()
        ->assertJsonCount(3, 'data');
});

test('admin can create a tag', function () {
    $this->actingAs($this->owner)
        ->postJson('/tags', ['name' => 'VIP', 'color' => '#ff0000'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'VIP');
});

test('agent cannot create tags', function () {
    $agent = User::factory()->memberOf($this->account, AccountRole::Agent)->create();

    $this->actingAs($agent)
        ->postJson('/tags', ['name' => 'Blocked'])
        ->assertForbidden();
});

test('a tag can be attached to a contact', function () {
    $contact = Contact::factory()->create(['account_id' => $this->account->id]);
    $tag = Tag::factory()->create(['account_id' => $this->account->id]);

    $this->actingAs($this->owner)
        ->postJson("/contacts/{$contact->id}/tags", ['tag_ids' => [$tag->id]])
        ->assertOk()
        ->assertJsonCount(1, 'data');

    expect($contact->tags()->count())->toBe(1);
});

test('a tag can be detached from a contact', function () {
    $contact = Contact::factory()->create(['account_id' => $this->account->id]);
    $tag = Tag::factory()->create(['account_id' => $this->account->id]);
    $contact->tags()->attach($tag);

    $this->actingAs($this->owner)
        ->deleteJson("/contacts/{$contact->id}/tags/{$tag->id}")
        ->assertOk()
        ->assertJsonCount(0, 'data');

    expect($contact->tags()->count())->toBe(0);
});
