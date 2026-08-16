<?php

namespace App\Services;

use App\Enums\AccountRole;
use App\Models\Account;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AccountService
{
    /**
     * Create a fresh personal account for a newly-registered user and
     * assign them the owner role. Mirrors the old Supabase signup trigger.
     */
    public function createAccountFor(User $user): Account
    {
        return DB::transaction(function () use ($user) {
            $account = Account::create([
                'name' => $user->full_name ?: ($user->email ?: 'My account'),
                'owner_user_id' => $user->id,
            ]);

            $user->forceFill([
                'account_id' => $account->id,
                'account_role' => AccountRole::Owner,
            ])->save();

            return $account;
        });
    }

    /**
     * Transfer ownership to another member. Demotes the current owner to
     * admin, promotes the target, and updates accounts.owner_user_id.
     */
    public function transferOwnership(Account $account, User $newOwner): void
    {
        if ($newOwner->account_id !== $account->id) {
            throw new BadRequestHttpException('Target user is not a member of your account.');
        }

        if ($newOwner->id === $account->owner_user_id) {
            throw new BadRequestHttpException('You are already the owner.');
        }

        DB::transaction(function () use ($account, $newOwner) {
            User::whereKey($account->owner_user_id)->update([
                'account_role' => AccountRole::Admin,
            ]);

            $newOwner->forceFill(['account_role' => AccountRole::Owner])->save();

            $account->owner_user_id = $newOwner->id;
            $account->save();
        });
    }

    /**
     * Change another member's role within the account. Owner changes are
     * handled exclusively by transferOwnership().
     */
    public function setMemberRole(User $target, AccountRole $role, ?User $actor = null): void
    {
        if ($actor && $target->id === $actor->id) {
            throw new BadRequestHttpException('Cannot change your own role.');
        }

        if ($target->account_role === AccountRole::Owner) {
            throw new BadRequestHttpException('Use transfer ownership to demote an owner.');
        }

        if ($role === AccountRole::Owner) {
            throw new BadRequestHttpException('Use transfer ownership to promote to owner.');
        }

        $target->forceFill(['account_role' => $role])->save();
    }

    /**
     * Remove a member by relocating them to a fresh personal account
     * (they keep their login but lose access to this account's data).
     */
    public function removeMember(User $target, ?User $actor = null): Account
    {
        if ($actor && $target->id === $actor->id) {
            throw new BadRequestHttpException('Cannot remove yourself; transfer ownership or leave the account instead.');
        }

        if ($target->account_role === AccountRole::Owner) {
            throw new BadRequestHttpException('Cannot remove the account owner; transfer ownership first.');
        }

        return DB::transaction(function () use ($target) {
            $account = Account::create([
                'name' => $target->full_name ?: ($target->email ?: 'My account'),
                'owner_user_id' => $target->id,
            ]);

            $target->forceFill([
                'account_id' => $account->id,
                'account_role' => AccountRole::Owner,
            ])->save();

            return $account;
        });
    }
}
