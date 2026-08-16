<?php

use App\Enums\AccountRole;
use App\Models\Account;

test('registration screen can be rendered', function () {
    $response = $this->get('/register');

    $response->assertStatus(200);
});

test('new users can register', function () {
    $response = $this->post('/register', [
        'full_name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));

    $user = auth()->user();

    expect($user->full_name)->toBe('Test User')
        ->and($user->account)->not->toBeNull()
        ->and($user->account_role)->toBe(AccountRole::Owner)
        ->and($user->account->owner_user_id)->toBe($user->id);
});

test('registering creates a single account per user', function () {
    $this->post('/register', [
        'full_name' => 'Account Owner',
        'email' => 'owner@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $user = auth()->user();

    expect(Account::where('owner_user_id', $user->id)->count())->toBe(1);
});
