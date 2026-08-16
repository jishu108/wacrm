<?php

use App\Services\WhatsApp\TemplateValidatorService;
use InvalidArgumentException;

function validPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'hello_world',
        'language' => 'en_US',
        'category' => 'Utility',
        'body_text' => 'Hi {{1}}',
        'sample_values' => ['body' => ['Bob']],
    ], $overrides);
}

test('a valid template passes validation', function () {
    $result = TemplateValidatorService::validateTemplatePayload(validPayload());

    expect($result['body_var_count'])->toBe(1)
        ->and($result['header_var_count'])->toBe(0);
});

test('template name must be lowercase letters, digits and underscores', function () {
    TemplateValidatorService::validateTemplatePayload(validPayload(['name' => 'Invalid Name!']));
})->throws(InvalidArgumentException::class, 'Template name');

test('non-contiguous body variables are rejected', function () {
    TemplateValidatorService::validateTemplatePayload(validPayload([
        'body_text' => 'Hi {{1}} and {{3}}',
        'sample_values' => [],
    ]));
})->throws(InvalidArgumentException::class, 'contiguous');

test('footer cannot contain variables', function () {
    TemplateValidatorService::validateTemplatePayload(validPayload([
        'footer_text' => 'reply {{1}}',
    ]));
})->throws(InvalidArgumentException::class, 'Footer text cannot contain');

test('sample values must match variable count', function () {
    TemplateValidatorService::validateTemplatePayload(validPayload([
        'body_text' => 'Hi {{1}} and {{2}}',
        'sample_values' => ['body' => ['only-one']],
    ]));
})->throws(InvalidArgumentException::class, 'sample value');

test('buttons must not interleave quick replies with CTA', function () {
    TemplateValidatorService::validateTemplatePayload(validPayload([
        'buttons' => [
            ['type' => 'URL', 'text' => 'Site', 'url' => 'https://example.com'],
            ['type' => 'QUICK_REPLY', 'text' => 'Yes'],
        ],
    ]));
})->throws(InvalidArgumentException::class, 'QUICK_REPLY');

test('extractVariableIndices returns sorted unique indices', function () {
    expect(TemplateValidatorService::extractVariableIndices('Hi {{2}} and {{1}} and {{2}}'))
        ->toBe([1, 2]);
});
