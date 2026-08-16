<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Contact;
use App\Models\Tag;

class TagService
{
    public function findByName(Account $account, string $name): ?Tag
    {
        return $account->tags()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])
            ->first();
    }

    /**
     * Resolve tag names (case-insensitive) to tag ids for an account.
     * Creates missing tags when $canCreateTags is true (admin+).
     *
     * @param  array<int, string>  $names
     * @return array{byKey: array<string, string>, skipped: array<int, string>}
     */
    public function resolveMany(Account $account, array $names, bool $canCreateTags): array
    {
        $byKey = [];
        $skipped = [];

        foreach ($names as $name) {
            $name = trim($name);
            $key = mb_strtolower($name);

            if ($key === '' || isset($byKey[$key])) {
                continue;
            }

            $tag = $this->findByName($account, $name);

            if ($tag !== null) {
                $byKey[$key] = $tag->id;

                continue;
            }

            if ($canCreateTags) {
                $tag = $account->tags()->create([
                    'name' => $name,
                    'color' => '#3b82f6',
                ]);

                $byKey[$key] = $tag->id;
            } else {
                $skipped[] = $name;
            }
        }

        return ['byKey' => $byKey, 'skipped' => $skipped];
    }

    public function attach(Contact $contact, Tag $tag): void
    {
        $contact->tags()->syncWithoutDetaching([$tag->id]);
    }

    public function detach(Contact $contact, Tag $tag): void
    {
        $contact->tags()->detach($tag->id);
    }
}
