<?php

use App\Services\WhatsApp\Exceptions\SendMessageException;
use App\Services\WhatsApp\InteractiveMessageBuilder;

test('a valid buttons payload passes validation', function () {
    InteractiveMessageBuilder::validateOrThrow([
        'kind' => 'buttons',
        'body' => 'Choose an option',
        'buttons' => [
            ['id' => 'yes', 'title' => 'Yes'],
            ['id' => 'no', 'title' => 'No'],
        ],
    ]);

    expect(true)->toBeTrue();
});

test('a buttons payload without buttons throws', function () {
    InteractiveMessageBuilder::validateOrThrow([
        'kind' => 'buttons',
        'body' => 'Choose',
        'buttons' => [],
    ]);
})->throws(SendMessageException::class);

test('a null payload throws', function () {
    InteractiveMessageBuilder::validateOrThrow(null);
})->throws(SendMessageException::class);

test('duplicate button ids throw', function () {
    InteractiveMessageBuilder::validateOrThrow([
        'kind' => 'buttons',
        'body' => 'Choose',
        'buttons' => [
            ['id' => 'x', 'title' => 'One'],
            ['id' => 'x', 'title' => 'Two'],
        ],
    ]);
})->throws(SendMessageException::class, 'Duplicate button id');

test('preview text returns the body', function () {
    expect(InteractiveMessageBuilder::previewText(['kind' => 'buttons', 'body' => 'Pick one']))
        ->toBe('Pick one');
});
