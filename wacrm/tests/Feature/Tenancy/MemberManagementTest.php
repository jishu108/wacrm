<?php

use App\Enums\AccountRole;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->account = $this->owner->account;
});

test('members of an account can view the member list', function () {
    $agent = User::factory()->memberOf($this->account, AccountRole::Agent)->create();

    $this->actingAs($agent)
        ->getJson('/account/members')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

test('admin can change another member role', function () {
    $admin = User::factory()->memberOf($this->account, AccountRole::Admin)->create();
    $agent = User::factory()->memberOf($this->account, AccountRole::Agent)->create();

    $this->actingAs($admin)
        ->patchJson("/account/members/{$agent->id}", ['role' => 'viewer'])
        ->assertOk()
        ->assertJsonPath('data.account_role', 'viewer');

    expect($agent->refresh()->account_role)->toBe(AccountRole::Viewer);
});

test('agent cannot change roles', function () {
    $agent = User::factory()->memberOf($this->account, AccountRole::Agent)->create();
    $viewer = User::factory()->memberOf($this->account, AccountRole::Viewer)->create();

    $this->actingAs($agent)
        ->patchJson("/account/members/{$viewer->id}", ['role' => 'admin'])
        ->assertForbidden();
});

test('member role cannot be set to owner', function () {
    $admin = User::factory()->memberOf($this->account, AccountRole::Admin)->create();
    $agent = User::factory()->memberOf($this->account, AccountRole::Agent)->create();

    $this->actingAs($admin)
        ->patchJson("/account/members/{$agent->id}", ['role' => 'owner'])
        ->assertUnprocessable();
});

test('admin can remove a member who is relocated to a fresh personal account', function () {
    $admin = User::factory()->memberOf($this->account, AccountRole::Admin)->create();
    $member = User::factory()->memberOf($this->account, AccountRole::Agent)->create();

    $this->actingAs($admin)
        ->deleteJson("/account/members/{$member->id}")
        ->assertOk();

    $member->refresh();

    expect($member->account_id)->not->toBe($this->account->id)
        ->and($member->account_role)->toBe(AccountRole::Owner)
        ->and($member->account->owner_user_id)->toBe($member->id);
});

test('owner cannot be removed', function () {
    $admin = User::factory()->memberOf($this->account, AccountRole::Admin)->create();

    $this->actingAs($admin)
        ->deleteJson("/account/members/{$this->owner->id}")
        ->assertStatus(400);
});

test('owner can transfer ownership and is demoted to admin', function () {
    $newOwner = User::factory()->memberOf($this->account, AccountRole::Admin)->create();

    $this->actingAs($this->owner)
        ->postJson('/account/transfer-ownership', ['new_owner_user_id' => $newOwner->id])
        ->assertOk();

    $this->account->refresh();
    $this->owner->refresh();
    $newOwner->refresh();

    expect($this->account->owner_user_id)->toBe($newOwner->id)
        ->and($newOwner->account_role)->toBe(AccountRole::Owner)
        ->and($this->owner->account_role)->toBe(AccountRole::Admin);
});

test('non-owner cannot transfer ownership', function () {
    $admin = User::factory()->memberOf($this->account, AccountRole::Admin)->create();
    $target = User::factory()->memberOf($this->account, AccountRole::Agent)->create();

    $this->actingAs($admin)
        ->postJson('/account/transfer-ownership', ['new_owner_user_id' => $target->id])
        ->assertForbidden();
});

test('user without an account is blocked from account routes', function () {
    $orphan = User::create([
        'full_name' => 'Orphan User',
        'email' => 'orphan@example.com',
        'password' => 'password',
    ]);

    $this->actingAs($orphan)
        ->getJson('/account/members')
        ->assertForbidden();
});
