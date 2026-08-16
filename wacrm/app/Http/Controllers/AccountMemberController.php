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
        $this->authorize('viewAny', User::class);

        $members = $this->account($request)->members()
            ->orderBy('created_at')
            ->get(['id', 'full_name', 'email', 'avatar_url', 'account_role', 'created_at']);

        return response()->json(['data' => $members]);
    }

    public function setRole(Request $request, User $member, AccountService $accounts): JsonResponse
    {
        $this->authorize('setRole', $member);

        $validated = $request->validate([
            'role' => ['required', Rule::enum(AccountRole::class), Rule::notIn([AccountRole::Owner->value])],
        ]);

        $accounts->setMemberRole($member, AccountRole::from($validated['role']), $this->user($request));

        return response()->json(['data' => $member->refresh()->only(['id', 'account_role'])]);
    }

    public function remove(Request $request, User $member, AccountService $accounts): JsonResponse
    {
        $this->authorize('remove', $member);

        $accounts->removeMember($member, $this->user($request));

        return response()->json(['data' => ['removed' => true]]);
    }

    public function transferOwnership(Request $request, AccountService $accounts): JsonResponse
    {
        $account = $this->account($request);

        $this->authorize('transferOwnership', $account);

        $validated = $request->validate([
            'new_owner_user_id' => ['required', 'exists:users,id'],
        ]);

        $newOwner = User::query()->whereKey($validated['new_owner_user_id'])->firstOrFail();

        $accounts->transferOwnership($account, $newOwner);

        return response()->json(['data' => $account->refresh()->only(['id', 'owner_user_id'])]);
    }
}
