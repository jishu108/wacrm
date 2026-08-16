<?php

use App\Enums\MessageStatus;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\WhatsAppConfig;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    config(['services.meta.app_secret' => 'test-secret']);

    $this->owner = User::factory()->create();
    $this->account = $this->owner->account;
    $this->config = WhatsAppConfig::factory()->create([
        'account_id' => $this->account->id,
        'phone_number_id' => '123456789',
    ]);
});

function signBody(array $body): string
{
    return 'sha256='.hash_hmac('sha256', json_encode($body), 'test-secret');
}

function postWebhook(array $body, ?string $signature = null): TestResponse
{
    return test()->postJson('/api/whatsapp/webhook', $body, [
        'X-Hub-Signature-256' => $signature ?? signBody($body),
    ]);
}

test('webhook verification returns the challenge for a matching verify token', function () {
    $this->config->forceFill(['verify_token' => 'my-verify-token'])->save();

    $this->get('/api/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=my-verify-token&hub.challenge=challenge-123')
        ->assertOk()
        ->assertSee('challenge-123');
});

test('webhook verification rejects a mismatched token', function () {
    $this->config->forceFill(['verify_token' => 'my-verify-token'])->save();

    $this->get('/api/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=challenge-123')
        ->assertStatus(403);
});

test('webhook rejects an invalid signature', function () {
    postWebhook(['entry' => []], 'sha256=deadbeef')
        ->assertStatus(401);
});

test('inbound text message creates contact, conversation and message', function () {
    $body = [
        'entry' => [[
            'id' => '1',
            'changes' => [[
                'field' => 'messages',
                'value' => [
                    'messaging_product' => 'whatsapp',
                    'metadata' => ['display_phone_number' => '123', 'phone_number_id' => '123456789'],
                    'contacts' => [['profile' => ['name' => 'John Doe'], 'wa_id' => '15551234567']],
                    'messages' => [[
                        'id' => 'wamid.test123',
                        'from' => '15551234567',
                        'timestamp' => '1700000000',
                        'type' => 'text',
                        'text' => ['body' => 'Hello there'],
                    ]],
                ],
            ]],
        ]],
    ];

    postWebhook($body)
        ->assertOk()
        ->assertJson(['status' => 'received']);

    $contact = Contact::query()->where('phone_normalized', '15551234567')->first();

    expect($contact)->not->toBeNull()
        ->and($contact->name)->toBe('John Doe');

    $conversation = Conversation::query()->where('contact_id', $contact->id)->first();

    expect($conversation)->not->toBeNull()
        ->and($conversation->unread_count)->toBe(1)
        ->and($conversation->last_message_text)->toBe('Hello there')
        ->and($conversation->messages()->count())->toBe(1);

    $message = $conversation->messages()->first();

    expect($message->content_text)->toBe('Hello there')
        ->and($message->sender_type->value)->toBe('customer')
        ->and($message->status)->toBe(MessageStatus::Delivered);
});

test('duplicate inbound message is ignored (idempotent replay)', function () {
    $body = [
        'entry' => [[
            'id' => '1',
            'changes' => [[
                'field' => 'messages',
                'value' => [
                    'messaging_product' => 'whatsapp',
                    'metadata' => ['display_phone_number' => '123', 'phone_number_id' => '123456789'],
                    'contacts' => [['profile' => ['name' => 'John'], 'wa_id' => '15551234567']],
                    'messages' => [[
                        'id' => 'wamid.dup1',
                        'from' => '15551234567',
                        'timestamp' => '1700000000',
                        'type' => 'text',
                        'text' => ['body' => 'Hi'],
                    ]],
                ],
            ]],
        ]],
    ];

    postWebhook($body)->assertOk();
    postWebhook($body)->assertOk();

    expect(Message::query()->count())->toBe(1);
});

test('status webhook updates the message status', function () {
    $contact = Contact::factory()->create(['account_id' => $this->account->id, 'phone' => '+15551234567']);
    $conversation = Conversation::factory()->create(['account_id' => $this->account->id, 'contact_id' => $contact->id]);
    $message = Message::factory()->create([
        'conversation_id' => $conversation->id,
        'sender_type' => 'agent',
        'message_id' => 'wamid.status1',
        'status' => 'sent',
    ]);

    $body = [
        'entry' => [[
            'id' => '1',
            'changes' => [[
                'field' => 'messages',
                'value' => [
                    'messaging_product' => 'whatsapp',
                    'metadata' => ['display_phone_number' => '123', 'phone_number_id' => '123456789'],
                    'statuses' => [[
                        'id' => 'wamid.status1',
                        'status' => 'delivered',
                        'timestamp' => '1700000000',
                        'recipient_id' => '15551234567',
                    ]],
                ],
            ]],
        ]],
    ];

    postWebhook($body)->assertOk();

    expect($message->refresh()->status)->toBe(MessageStatus::Delivered);
});

test('webhook drops messages for unknown phone_number_id', function () {
    $body = [
        'entry' => [[
            'id' => '1',
            'changes' => [[
                'field' => 'messages',
                'value' => [
                    'messaging_product' => 'whatsapp',
                    'metadata' => ['display_phone_number' => '999', 'phone_number_id' => '999999999'],
                    'contacts' => [['profile' => ['name' => 'X'], 'wa_id' => '15551234567']],
                    'messages' => [[
                        'id' => 'wamid.unknown',
                        'from' => '15551234567',
                        'timestamp' => '1700000000',
                        'type' => 'text',
                        'text' => ['body' => 'Hi'],
                    ]],
                ],
            ]],
        ]],
    ];

    postWebhook($body)->assertOk();

    expect(Message::query()->count())->toBe(0);
});
