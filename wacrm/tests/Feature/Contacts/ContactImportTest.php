<?php

use App\Enums\AccountRole;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->account = $this->owner->account;
});

test('contacts can be imported from CSV', function () {
    $csv = "phone,name,email,company\n+15551110000,Alice,alice@example.com,Acme\n+15551110001,Bob,bob@example.com,Globex\n";

    $this->actingAs($this->owner)
        ->postJson('/contacts/import', ['csv' => $csv])
        ->assertOk()
        ->assertJsonPath('data.created', 2);

    expect(Contact::query()->count())->toBe(2);
});

test('import deduplicates against existing contacts by phone', function () {
    Contact::factory()->create(['account_id' => $this->account->id, 'phone' => '+15551110000']);

    $csv = "phone,name\n+15551110000,Alice Updated\n+15551110001,Bob\n";

    $this->actingAs($this->owner)
        ->postJson('/contacts/import', ['csv' => $csv])
        ->assertOk()
        ->assertJsonPath('data.updated', 1)
        ->assertJsonPath('data.created', 1);

    expect(Contact::query()->count())->toBe(2);
});

test('import skips in-file duplicate phones', function () {
    $csv = "phone,name\n+15551110000,First\n+15551110000,Second\n";

    $this->actingAs($this->owner)
        ->postJson('/contacts/import', ['csv' => $csv])
        ->assertOk()
        ->assertJsonPath('data.created', 1)
        ->assertJsonPath('data.duplicates_skipped', 1);
});

test('import resolves and creates tags for admin', function () {
    $csv = "phone,name,tags\n+15551110000,Alice,vip; lead\n+15551110001,Bob,vip\n";

    $this->actingAs($this->owner)
        ->postJson('/contacts/import', ['csv' => $csv])
        ->assertOk()
        ->assertJsonPath('data.created', 2);

    $alice = Contact::query()->where('phone_normalized', '15551110000')->first();

    expect($alice->tags()->count())->toBe(2)
        ->and(Tag::query()->count())->toBe(2);
});

test('import does not create missing tags for non-admin', function () {
    $agent = User::factory()->memberOf($this->account, AccountRole::Agent)->create();

    $csv = "phone,name,tags\n+15551110000,Alice,newtag\n";

    $this->actingAs($agent)
        ->postJson('/contacts/import', ['csv' => $csv])
        ->assertOk()
        ->assertJsonPath('data.skipped_tags', ['newtag']);

    expect(Tag::query()->count())->toBe(0);
});
