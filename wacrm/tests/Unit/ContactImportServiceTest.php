<?php

use App\Services\ContactImportService;
use App\Services\TagService;

beforeEach(function () {
    $this->service = new ContactImportService(app(TagService::class));
});

test('parse extracts rows with tags and company columns', function () {
    $csv = "phone,name,email,company,tags\n+15551110000,Alice,alice@example.com,Acme,\"vip; lead\"\n";

    $result = $this->service->parse($csv);

    expect($result['hasTagsColumn'])->toBeTrue()
        ->and($result['hasCompanyColumn'])->toBeTrue()
        ->and($result['rows'])->toHaveCount(1)
        ->and($result['rows'][0]['name'])->toBe('Alice')
        ->and($result['rows'][0]['company'])->toBe('Acme')
        ->and($result['rows'][0]['tagNames'])->toBe(['vip', 'lead']);
});

test('parse requires a phone column', function () {
    $result = $this->service->parse("name,email\nAlice,alice@example.com\n");

    expect($result['rows'])->toHaveCount(0);
});

test('dedupeByPhone keeps first occurrence of each normalized phone', function () {
    $rows = [
        ['phone' => '+15551110000'],
        ['phone' => '15551110000'],
        ['phone' => '+15551110001'],
    ];

    [$unique, $duplicates] = $this->service->dedupeByPhone($rows);

    expect($unique)->toHaveCount(2)
        ->and($duplicates)->toBe(1);
});

test('dedupeByPhone drops empty normalized phones', function () {
    [$unique, $duplicates] = $this->service->dedupeByPhone([
        ['phone' => '---'],
        ['phone' => '+15551110000'],
    ]);

    expect($unique)->toHaveCount(1)
        ->and($duplicates)->toBe(1);
});
