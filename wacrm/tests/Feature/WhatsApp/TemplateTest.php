<?php

use App\Enums\AccountRole;
use App\Enums\MessageTemplateStatus;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\WhatsAppConfig;
use App\Services\WhatsApp\MetaApiService;

beforeEach(function () {
    config(['services.meta.app_secret' => 'test-secret']);

    $this->owner = User::factory()->create();
    $this->account = $this->owner->account;
});

function templateBody(array $overrides = []): array
{
    return array_merge([
        'name' => 'hello_world',
        'category' => 'Utility',
        'language' => 'en_US',
        'body_text' => 'Hi {{1}}',
        'sample_values' => ['body' => ['Bob']],
    ], $overrides);
}

test('admin can create a template as DRAFT', function () {
    $this->actingAs($this->owner)
        ->postJson('/templates', templateBody())
        ->assertCreated()
        ->assertJsonPath('data.status', 'DRAFT');

    expect(MessageTemplate::query()->count())->toBe(1);
});

test('a template with an invalid name is rejected', function () {
    $this->actingAs($this->owner)
        ->postJson('/templates', templateBody(['name' => 'Invalid Name!']))
        ->assertUnprocessable();
});

test('a template with non-contiguous variables is rejected', function () {
    $this->actingAs($this->owner)
        ->postJson('/templates', templateBody([
            'body_text' => 'Hi {{1}} and {{3}}',
            'sample_values' => [],
        ]))
        ->assertUnprocessable();
});

test('agent cannot create templates', function () {
    $agent = User::factory()->memberOf($this->account, AccountRole::Agent)->create();

    $this->actingAs($agent)
        ->postJson('/templates', templateBody())
        ->assertForbidden();
});

test('admin can submit a template to Meta', function () {
    WhatsAppConfig::factory()->create(['account_id' => $this->account->id, 'waba_id' => 'waba123']);
    $template = MessageTemplate::factory()->create([
        'account_id' => $this->account->id,
        'status' => MessageTemplateStatus::Draft,
        'body_text' => 'Hi {{1}}',
        'sample_values' => ['body' => ['Bob']],
    ]);

    $this->mock(MetaApiService::class, function ($mock) {
        $mock->shouldReceive('submitMessageTemplate')->once()
            ->andReturn(['id' => 'meta123', 'status' => 'PENDING', 'category' => 'UTILITY']);
    });

    $this->actingAs($this->owner)
        ->postJson("/templates/{$template->id}/submit")
        ->assertOk()
        ->assertJsonPath('data.status', 'PENDING')
        ->assertJsonPath('data.meta_template_id', 'meta123');
});

test('template status webhook updates the local status', function () {
    $template = MessageTemplate::factory()->create([
        'account_id' => $this->account->id,
        'meta_template_id' => 'meta123',
        'status' => MessageTemplateStatus::Pending,
    ]);

    $body = [
        'entry' => [[
            'id' => '1',
            'changes' => [[
                'field' => 'message_template_status_update',
                'value' => [
                    'event' => 'APPROVED',
                    'message_template_id' => 'meta123',
                    'message_template_name' => 'hello_world',
                    'message_template_language' => 'en_US',
                ],
            ]],
        ]],
    ];

    $signature = 'sha256='.hash_hmac('sha256', json_encode($body), 'test-secret');

    $this->withHeaders(['X-Hub-Signature-256' => $signature])
        ->postJson('/api/whatsapp/webhook', $body)
        ->assertOk();

    expect($template->refresh()->status)->toBe(MessageTemplateStatus::Approved);
});
