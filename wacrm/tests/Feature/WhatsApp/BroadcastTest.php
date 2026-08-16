<?php

use App\Enums\BroadcastRecipientStatus;
use App\Enums\BroadcastStatus;
use App\Models\Broadcast;
use App\Models\Contact;
use App\Models\MessageTemplate;
use App\Models\Tag;
use App\Models\User;
use App\Models\WhatsAppConfig;
use App\Services\WhatsApp\MetaApiService;

beforeEach(function () {
    config(['services.meta.app_secret' => 'test-secret']);

    $this->owner = User::factory()->create();
    $this->account = $this->owner->account;
});

test('agent can create a broadcast with a planned audience', function () {
    WhatsAppConfig::factory()->create(['account_id' => $this->account->id, 'phone_number_id' => '123']);
    MessageTemplate::factory()->create(['account_id' => $this->account->id, 'name' => 'hello_world']);
    $contact = Contact::factory()->create(['account_id' => $this->account->id, 'phone' => '+15551234567']);

    $this->actingAs($this->owner)
        ->postJson('/broadcasts', [
            'template_name' => 'hello_world',
            'contact_ids' => [$contact->id],
            'template_params' => ['World'],
        ])
        ->assertCreated()
        ->assertJsonPath('data.total_recipients', 1)
        ->assertJsonPath('data.status', 'draft');

    expect(Broadcast::query()->first()->recipients()->count())->toBe(1);
});

test('broadcast can be planned by tag', function () {
    MessageTemplate::factory()->create(['account_id' => $this->account->id, 'name' => 'hello_world']);
    $contact = Contact::factory()->create(['account_id' => $this->account->id, 'phone' => '+15551234567']);
    $tag = Tag::factory()->create(['account_id' => $this->account->id]);
    $contact->tags()->attach($tag);

    $this->actingAs($this->owner)
        ->postJson('/broadcasts', [
            'template_name' => 'hello_world',
            'tag_id' => $tag->id,
        ])
        ->assertCreated()
        ->assertJsonPath('data.total_recipients', 1);
});

test('delivering a broadcast marks recipients sent and finalizes', function () {
    WhatsAppConfig::factory()->create(['account_id' => $this->account->id, 'phone_number_id' => '123']);
    MessageTemplate::factory()->create(['account_id' => $this->account->id, 'name' => 'hello_world', 'body_text' => 'Hi {{1}}']);
    $contact = Contact::factory()->create(['account_id' => $this->account->id, 'phone' => '+15551234567']);

    $broadcast = $this->account->broadcasts()->create([
        'name' => 'Campaign',
        'template_name' => 'hello_world',
        'template_language' => 'en_US',
        'status' => BroadcastStatus::Draft,
        'total_recipients' => 1,
    ]);

    $broadcast->recipients()->create([
        'contact_id' => $contact->id,
        'status' => BroadcastRecipientStatus::Pending,
        'template_params' => ['World'],
    ]);

    $this->mock(MetaApiService::class, function ($mock) {
        $mock->shouldReceive('sendTemplateMessage')->once()
            ->andReturn(['messageId' => 'wamid.bc1']);
    });

    $this->actingAs($this->owner)
        ->postJson("/broadcasts/{$broadcast->id}/send")
        ->assertOk();

    $broadcast->refresh();

    expect($broadcast->status)->toBe(BroadcastStatus::Sent)
        ->and($broadcast->sent_count)->toBe(1)
        ->and($broadcast->recipients()->first()->status)->toBe(BroadcastRecipientStatus::Sent);
});

test('delivering with no config fails all recipients', function () {
    MessageTemplate::factory()->create(['account_id' => $this->account->id, 'name' => 'hello_world']);
    $contact = Contact::factory()->create(['account_id' => $this->account->id, 'phone' => '+15551234567']);

    $broadcast = $this->account->broadcasts()->create([
        'name' => 'Campaign',
        'template_name' => 'hello_world',
        'template_language' => 'en_US',
        'status' => BroadcastStatus::Draft,
        'total_recipients' => 1,
    ]);

    $broadcast->recipients()->create([
        'contact_id' => $contact->id,
        'status' => BroadcastRecipientStatus::Pending,
    ]);

    $this->actingAs($this->owner)
        ->postJson("/broadcasts/{$broadcast->id}/send")
        ->assertOk();

    $broadcast->refresh();

    expect($broadcast->status)->toBe(BroadcastStatus::Failed)
        ->and($broadcast->failed_count)->toBe(1);
});

test('status webhook mirrors onto broadcast recipients and recomputes counts', function () {
    WhatsAppConfig::factory()->create(['account_id' => $this->account->id, 'phone_number_id' => '123']);
    $contact = Contact::factory()->create(['account_id' => $this->account->id, 'phone' => '+15551234567']);

    $broadcast = $this->account->broadcasts()->create([
        'name' => 'Campaign',
        'template_name' => 'hello_world',
        'template_language' => 'en_US',
        'status' => BroadcastStatus::Sending,
        'total_recipients' => 1,
    ]);

    $recipient = $broadcast->recipients()->create([
        'contact_id' => $contact->id,
        'status' => BroadcastRecipientStatus::Sent,
        'whatsapp_message_id' => 'wamid.bc1',
    ]);

    $body = [
        'entry' => [[
            'id' => '1',
            'changes' => [[
                'field' => 'messages',
                'value' => [
                    'messaging_product' => 'whatsapp',
                    'metadata' => ['display_phone_number' => '123', 'phone_number_id' => '123'],
                    'statuses' => [[
                        'id' => 'wamid.bc1',
                        'status' => 'delivered',
                        'timestamp' => '1700000000',
                        'recipient_id' => '15551234567',
                    ]],
                ],
            ]],
        ]],
    ];

    $signature = 'sha256='.hash_hmac('sha256', json_encode($body), 'test-secret');

    $this->withHeaders(['X-Hub-Signature-256' => $signature])
        ->postJson('/api/whatsapp/webhook', $body)
        ->assertOk();

    expect($recipient->refresh()->status)->toBe(BroadcastRecipientStatus::Delivered);

    $broadcast->refresh();

    expect($broadcast->delivered_count)->toBe(1);
});
