<?php

use App\Enums\AccountRole;
use App\Models\Account;
use App\Models\User;
use App\Services\InvitationService;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->account = $this->owner->account;
    $this->invitations = app(InvitationService::class);
});

test('admin can create an invitation that returns the token exactly once', function () {
    $this->actingAs($this->owner);

    $response = $this->postJson('/account/invitations', ['role' => 'agent', 'label' => 'Support agent']);

    $response->assertCreated()
        ->assertJsonPath('data.role', 'agent')
        ->assertJsonPath('data.join_url', fn ($url) => str_contains($url, '/join/'));

    $token = $response->json('data.token');
    expect($token)->toBeString()->not->toBeEmpty();
});

test('invitation token is stored hashed, not plaintext', function () {
    $this->actingAs($this->owner);

    $response = $this->postJson('/account/invitations', ['role' => 'admin']);
    $token = $response->json('data.token');

    $invitation = $this->account->invitations()->first();

    expect($invitation->token_hash)->not->toBe($token)
        ->and($invitation->token_hash)->toBe(hash('sha256', $token));
});

test('peek reveals invitation details anonymously', function () {
    [$invitation, $token] = $this->invitations->create(
        $this->account,
        AccountRole::Agent,
        $this->owner,
        'Join us',
    );

    $this->get("/join/{$token}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Auth/Join')
            ->where('invitation.ok', true)
            ->where('invitation.role', 'agent')
            ->where('invitation.account_name', $this->account->name));
});

test('a new user can redeem an invitation and join the account', function () {
    [$invitation, $token] = $this->invitations->create(
        $this->account,
        AccountRole::Agent,
        $this->owner,
    );

    $invitee = User::factory()->create();
    $oldAccountId = $invitee->account_id;

    $this->actingAs($invitee)
        ->post("/join/{$token}")
        ->assertRedirect(route('dashboard', absolute: false));

    $invitee->refresh();

    expect($invitee->account_id)->toBe($this->account->id)
        ->and($invitee->account_role)->toBe(AccountRole::Agent)
        ->and(Account::find($oldAccountId))->toBeNull()
        ->and($invitation->refresh()->accepted_at)->not->toBeNull();
});

test('a used invitation cannot be redeemed twice', function () {
    [$invitation, $token] = $this->invitations->create(
        $this->account,
        AccountRole::Agent,
        $this->owner,
    );

    $first = User::factory()->create();
    $this->actingAs($first)->post("/join/{$token}");

    $second = User::factory()->create();
    $this->actingAs($second)
        ->post("/join/{$token}")
        ->assertStatus(400);
});

test('an expired invitation is rejected', function () {
    $invitation = $this->account->invitations()->create([
        'token_hash' => hash('sha256', 'expiredtoken'),
        'role' => AccountRole::Agent,
        'created_by_user_id' => $this->owner->id,
        'expires_at' => now()->subDay(),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/join/expiredtoken')
        ->assertStatus(400);
});

test('a user in a shared account cannot redeem a second invitation', function () {
    // Owner of another account invites; a non-owner member of a different account tries.
    $otherOwner = User::factory()->create();
    [$invitation, $token] = $this->invitations->create(
        $otherOwner->account,
        AccountRole::Agent,
        $otherOwner,
    );

    $member = User::factory()->memberOf($this->account)->create();

    $this->actingAs($member)
        ->post("/join/{$token}")
        ->assertStatus(409);
});

test('non-admin members cannot manage invitations', function () {
    $agent = User::factory()->memberOf($this->account, AccountRole::Agent)->create();
    $viewer = User::factory()->memberOf($this->account, AccountRole::Viewer)->create();

    $this->actingAs($agent)
        ->getJson('/account/invitations')
        ->assertForbidden();

    $this->actingAs($viewer)
        ->postJson('/account/invitations', ['role' => 'agent'])
        ->assertForbidden();
});
