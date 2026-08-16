<?php

use App\Enums\AccountRole;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\User;
use App\Models\WhatsAppConfig;
use App\Services\WhatsApp\MetaApiService;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->account = $this->owner->account;
});

test('agent can send a text message', function () {
    WhatsAppConfig::factory()->create(['account_id' => $this->account->id, 'phone_number_id' => '123']);
    $contact = Contact::factory()->create(['account_id' => $this->account->id, 'phone' => '+15551234567']);
    $conversation = Conversation::factory()->create(['account_id' => $this->account->id, 'contact_id' => $contact->id]);

    $this->mock(MetaApiService::class, function ($mock) {
        $mock->shouldReceive('sendTextMessage')->once()->andReturn(['messageId' => 'wamid.sent1']);
    });

    $this->actingAs($this->owner)
        ->postJson('/whatsapp/send', [
            'conversation_id' => $conversation->id,
            'message_type' => 'text',
            'content_text' => 'Hello customer',
        ])
        ->assertOk()
        ->assertJsonPath('whatsapp_message_id', 'wamid.sent1');

    $message = $conversation->messages()->first();

    expect($message)->not->toBeNull()
        ->and($message->content_text)->toBe('Hello customer')
        ->and($message->sender_type->value)->toBe('agent')
        ->and($message->status->value)->toBe('sent');
});

test('text message requires content_text', function () {
    WhatsAppConfig::factory()->create(['account_id' => $this->account->id]);
    $contact = Contact::factory()->create(['account_id' => $this->account->id, 'phone' => '+15551234567']);
    $conversation = Conversation::factory()->create(['account_id' => $this->account->id, 'contact_id' => $contact->id]);

    $this->actingAs($this->owner)
        ->postJson('/whatsapp/send', [
            'conversation_id' => $conversation->id,
            'message_type' => 'text',
        ])
        ->assertStatus(400);
});

test('send fails when WhatsApp is not configured', function () {
    $contact = Contact::factory()->create(['account_id' => $this->account->id, 'phone' => '+15551234567']);
    $conversation = Conversation::factory()->create(['account_id' => $this->account->id, 'contact_id' => $contact->id]);

    $this->actingAs($this->owner)
        ->postJson('/whatsapp/send', [
            'conversation_id' => $conversation->id,
            'message_type' => 'text',
            'content_text' => 'Hello',
        ])
        ->assertStatus(400)
        ->assertJsonPath('error', fn ($msg) => str_contains($msg, 'not configured'));
});

test('viewer cannot send messages', function () {
    $viewer = User::factory()->memberOf($this->account, AccountRole::Viewer)->create();

    $this->actingAs($viewer)
        ->postJson('/whatsapp/send', [
            'contact_id' => 'any',
            'message_type' => 'text',
            'content_text' => 'Hello',
        ])
        ->assertForbidden();
});

test('send resolves a conversation from a contact_id', function () {
    WhatsAppConfig::factory()->create(['account_id' => $this->account->id, 'phone_number_id' => '123']);
    $contact = Contact::factory()->create(['account_id' => $this->account->id, 'phone' => '+15551234567']);

    $this->mock(MetaApiService::class, function ($mock) {
        $mock->shouldReceive('sendTextMessage')->once()->andReturn(['messageId' => 'wamid.sent2']);
    });

    $this->actingAs($this->owner)
        ->postJson('/whatsapp/send', [
            'contact_id' => $contact->id,
            'message_type' => 'text',
            'content_text' => 'First touch',
        ])
        ->assertOk();

    expect(Conversation::query()->where('contact_id', $contact->id)->count())->toBe(1);
});
