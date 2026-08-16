<?php

use App\Enums\AccountRole;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->account = $this->owner->account;
});

test('admin can create and list custom fields', function () {
    $this->actingAs($this->owner)
        ->postJson('/custom-fields', ['field_name' => 'Birthday', 'field_type' => 'date'])
        ->assertCreated()
        ->assertJsonPath('data.field_name', 'Birthday');

    $this->actingAs($this->owner)
        ->getJson('/custom-fields')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

test('custom field values can be set on a contact', function () {
    $contact = Contact::factory()->create(['account_id' => $this->account->id]);
    $field = CustomField::factory()->create(['account_id' => $this->account->id, 'field_name' => 'Notes']);

    $this->actingAs($this->owner)
        ->putJson("/contacts/{$contact->id}/custom-values", [
            'values' => [
                ['custom_field_id' => $field->id, 'value' => 'Preferred customer'],
            ],
        ])
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.value', 'Preferred customer');

    expect($contact->customValues()->count())->toBe(1)
        ->and($contact->customValues()->first()->value)->toBe('Preferred customer');
});

test('agent cannot manage custom fields', function () {
    $agent = User::factory()->memberOf($this->account, AccountRole::Agent)->create();

    $this->actingAs($agent)
        ->postJson('/custom-fields', ['field_name' => 'Blocked'])
        ->assertForbidden();
});
