<?php

use App\Enums\AccountRole;

test('account role hierarchy ranks correctly', function () {
    expect(AccountRole::Owner->rank())->toBe(4)
        ->and(AccountRole::Admin->rank())->toBe(3)
        ->and(AccountRole::Agent->rank())->toBe(2)
        ->and(AccountRole::Viewer->rank())->toBe(1);
});

test('hasMinRole enforces the hierarchy', function () {
    expect(AccountRole::Owner->hasMinRole(AccountRole::Viewer))->toBeTrue()
        ->and(AccountRole::Admin->hasMinRole(AccountRole::Agent))->toBeTrue()
        ->and(AccountRole::Agent->hasMinRole(AccountRole::Admin))->toBeFalse()
        ->and(AccountRole::Viewer->hasMinRole(AccountRole::Agent))->toBeFalse()
        ->and(AccountRole::Owner->hasMinRole(AccountRole::Owner))->toBeTrue();
});

test('canWrite and canManageSettings gates', function () {
    expect(AccountRole::Viewer->canWrite())->toBeFalse()
        ->and(AccountRole::Agent->canWrite())->toBeTrue()
        ->and(AccountRole::Agent->canManageSettings())->toBeFalse()
        ->and(AccountRole::Admin->canManageSettings())->toBeTrue();
});
