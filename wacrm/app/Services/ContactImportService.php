<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Contact;
use App\Models\User;
use App\Support\PhoneUtils;

class ContactImportService
{
    public function __construct(private readonly TagService $tags) {}

    /**
     * Import contacts from CSV text into an account.
     *
     * @return array{created: int, updated: int, duplicates_skipped: int, skipped_tags: array<int, string>}
     */
    public function import(Account $account, User $user, string $csv, bool $canCreateTags = false): array
    {
        $parsed = $this->parse($csv);
        [$rows, $duplicates] = $this->dedupeByPhone($parsed['rows']);

        $allTagNames = [];
        foreach ($rows as $row) {
            foreach ($row['tagNames'] as $name) {
                $allTagNames[] = $name;
            }
        }

        $resolved = $this->tags->resolveMany($account, $allTagNames, $canCreateTags);

        $created = 0;
        $updated = 0;

        foreach ($rows as $row) {
            $normalized = PhoneUtils::normalize($row['phone']);

            $contact = $account->contacts()
                ->where('phone_normalized', $normalized)
                ->first();

            $data = [
                'phone' => $row['phone'],
                'name' => $row['name'] ?? null,
                'email' => $row['email'] ?? null,
                'company' => $row['company'] ?? null,
            ];

            if ($contact !== null) {
                $contact->fill($data)->save();
                $updated++;
            } else {
                $contact = $account->contacts()->create($data);
                $created++;
            }

            foreach ($row['tagNames'] as $name) {
                $tagId = $resolved['byKey'][mb_strtolower(trim($name))] ?? null;

                if ($tagId !== null) {
                    $contact->tags()->syncWithoutDetaching([$tagId]);
                }
            }
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'duplicates_skipped' => $duplicates,
            'skipped_tags' => $resolved['skipped'],
        ];
    }

    /**
     * Parse CSV text into contact rows.
     *
     * @return array{rows: array<int, array{phone: string, name: ?string, email: ?string, company: ?string, tagNames: array<int, string>}>, hasTagsColumn: bool, hasCompanyColumn: bool}
     */
    public function parse(string $text): array
    {
        $empty = ['rows' => [], 'hasTagsColumn' => false, 'hasCompanyColumn' => false];

        $text = trim($text);

        if ($text === '') {
            return $empty;
        }

        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];

        if (count($lines) < 2) {
            return $empty;
        }

        $headers = array_map(fn ($h) => mb_strtolower(trim((string) $h)), str_getcsv($lines[0], ',', '"', ''));

        $phoneIdx = array_search('phone', $headers, true);

        if ($phoneIdx === false) {
            return $empty;
        }

        $nameIdx = array_search('name', $headers, true);
        $emailIdx = array_search('email', $headers, true);
        $companyIdx = array_search('company', $headers, true);
        $tagsIdx = array_search('tags', $headers, true);

        $rows = [];

        for ($i = 1; $i < count($lines); $i++) {
            $line = trim($lines[$i]);

            if ($line === '') {
                continue;
            }

            $values = str_getcsv($line, ',', '"', '');

            $phone = trim($values[$phoneIdx] ?? '');

            if ($phone === '') {
                continue;
            }

            $rows[] = [
                'phone' => $phone,
                'name' => $nameIdx !== false ? ($this->clean($values[$nameIdx] ?? '') ?: null) : null,
                'email' => $emailIdx !== false ? ($this->clean($values[$emailIdx] ?? '') ?: null) : null,
                'company' => $companyIdx !== false ? ($this->clean($values[$companyIdx] ?? '') ?: null) : null,
                'tagNames' => $tagsIdx !== false ? $this->parseTagCell($values[$tagsIdx] ?? '') : [],
            ];
        }

        return [
            'rows' => $rows,
            'hasTagsColumn' => $tagsIdx !== false,
            'hasCompanyColumn' => $companyIdx !== false,
        ];
    }

    /**
     * De-duplicate rows by normalized phone, keeping the first occurrence.
     *
     * @template T of array{phone: string}
     *
     * @param  array<int, T>  $rows
     * @return array{0: array<int, T>, 1: int}
     */
    public function dedupeByPhone(array $rows): array
    {
        $seen = [];
        $unique = [];
        $duplicates = 0;

        foreach ($rows as $row) {
            $key = PhoneUtils::normalize($row['phone']);

            if ($key === '' || isset($seen[$key])) {
                $duplicates++;

                continue;
            }

            $seen[$key] = true;
            $unique[] = $row;
        }

        return [$unique, $duplicates];
    }

    /**
     * @return array<int, string>
     */
    private function parseTagCell(string $value): array
    {
        $names = [];
        $seen = [];

        foreach (preg_split('/[,;]/', $value) ?: [] as $part) {
            $name = trim($part);

            if ($name === '') {
                continue;
            }

            $key = mb_strtolower($name);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $names[] = $name;
        }

        return $names;
    }

    private function clean(string $value): string
    {
        return trim(str_replace(['"', "'"], '', $value));
    }
}
