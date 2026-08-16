<?php

namespace App\Services;

use App\Enums\AccountRole;
use App\Models\Account;
use App\Models\AccountInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class InvitationService
{
    /**
     * Domain tables that, when populated, would be orphaned if a user left
     * their account to join another. Populated as later phases land.
     */
    private const DOMAIN_TABLES = [
        'contacts',
        'conversations',
        'broadcasts',
        'automations',
        'flows',
        'pipelines',
        'message_templates',
        'tags',
        'custom_fields',
        'contact_notes',
        'whatsapp_config',
    ];

    /**
     * @return array{0: AccountInvitation, 1: string} [invitation, plaintext token]
     */
    public function create(Account $account, AccountRole $role, User $creator, ?string $label = null, int $expiresInDays = 7): array
    {
        $plainToken = Str::random(64);

        $invitation = $account->invitations()->create([
            'token_hash' => hash('sha256', $plainToken),
            'role' => $role,
            'created_by_user_id' => $creator->id,
            'label' => $label,
            'expires_at' => now()->addDays($expiresInDays),
        ]);

        return [$invitation, $plainToken];
    }

    /**
     * Anonymous peek used by the /join/{token} page.
     *
     * @return array<string, mixed>
     */
    public function peek(string $plainToken): array
    {
        $invitation = $this->findByToken($plainToken);

        if ($invitation === null) {
            return ['ok' => false, 'reason' => 'not_found'];
        }

        if ($invitation->isUsed()) {
            return ['ok' => false, 'reason' => 'used'];
        }

        if ($invitation->isExpired()) {
            return ['ok' => false, 'reason' => 'expired'];
        }

        return [
            'ok' => true,
            'account_name' => $invitation->account?->name,
            'role' => $invitation->role->value,
            'expires_at' => $invitation->expires_at->toISOString(),
        ];
    }

    /**
     * Redeem an invitation, moving the user into the inviting account.
     */
    public function redeem(string $plainToken, User $user): Account
    {
        return DB::transaction(function () use ($plainToken, $user) {
            $invitation = AccountInvitation::query()
                ->lockForUpdate()
                ->firstWhere('token_hash', hash('sha256', $plainToken));

            if ($invitation === null) {
                throw new BadRequestHttpException('Invitation not found.');
            }

            if ($invitation->isUsed()) {
                throw new BadRequestHttpException('Invitation has already been redeemed.');
            }

            if ($invitation->isExpired()) {
                throw new BadRequestHttpException('Invitation has expired.');
            }

            if ($user->account_id === $invitation->account_id) {
                throw new ConflictHttpException('You are already a member of this account.');
            }

            $oldAccount = Account::find($user->account_id);

            if ($oldAccount === null) {
                throw new BadRequestHttpException('You have no account to move from.');
            }

            if ($oldAccount->owner_user_id !== $user->id) {
                throw new ConflictHttpException('You are already in a shared account; sign up with a different email to join this one.');
            }

            if ($this->accountHasData($oldAccount->id)) {
                throw new ConflictHttpException('Your account already contains data; sign up with a different email to join this one.');
            }

            $user->forceFill([
                'account_id' => $invitation->account_id,
                'account_role' => $invitation->role,
            ])->save();

            $invitation->forceFill([
                'accepted_at' => now(),
                'accepted_by_user_id' => $user->id,
            ])->save();

            $oldAccount->delete();

            return Account::query()->whereKey($invitation->account_id)->firstOrFail();
        });
    }

    private function findByToken(string $plainToken): ?AccountInvitation
    {
        return AccountInvitation::query()
            ->with('account')
            ->firstWhere('token_hash', hash('sha256', $plainToken));
    }

    private function accountHasData(string $accountId): bool
    {
        foreach (self::DOMAIN_TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            if (DB::table($table)->where('account_id', $accountId)->exists()) {
                return true;
            }
        }

        return false;
    }
}
