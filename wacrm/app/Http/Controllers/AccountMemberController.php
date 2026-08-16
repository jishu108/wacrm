<?php

namespace App\Http\Controllers;

use App\Enums\AccountRole;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccountMemberController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $account = $request->user()->account;

        $this->authorize('viewAny', [User::class, $account]);

        $members = $account->members()
            ->orderBy('created_at')
            ->get(['id', 'full_name', 'email', 'avatar_url', 'account_role', 'created_at']);

        return response()->json(['data' => $members]);
    }

    public function setRole(Request $request, User $member, AccountService $accounts): JsonResponse
    {
        $account = $request->user()->account;

        $this->authorize('setRole', [User::class, $account]);

        $validated = $request->validate([
            'role' => ['required', Rule::enum(AccountRole::class), Rule::notIn([AccountRole::Owner->value])],
        ]);

        if ($member->account_id !== $account->id) {
            abort(403, 'Target user is not a member of your account.');
        }

        $accounts->setMemberRole($member, AccountRole::from($validated['role']), $request->user());

        return response()->json(['data' => $member->refresh()->only(['id', 'account_role'])]);
    }

    public function remove(Request $request, User $member, AccountService $accounts): JsonResponse
    {
        $account = $request->user()->account;

        $this->authorize('remove', [User::class, $account]);

        if ($member->account_id !== $account->id) {
            abort(403, 'Target user is not a member of your account.');
        }

        $accounts->removeMember($member, $request->user());

        return response()->json(['data' => ['removed' => true]]);
    }

    public function transferOwnership(Request $request, AccountService $accounts): JsonResponse
    {
        $account = $request->user()->account;

        $this->authorize('transferOwnership', $account);

        $validated = $request->validate([
            'new_owner_user_id' => ['required', 'exists:users,id'],
        ]);

        $newOwner = User::findOrFail($validated['new_owner_user_id']);

        $accounts->transferOwnership($account, $newOwner);

        return response()->json(['data' => $account->refresh()->only(['id', 'owner_user_id'])]);
    }
}
