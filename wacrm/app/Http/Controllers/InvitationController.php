<?php

namespace App\Http\Controllers;

use App\Enums\AccountRole;
use App\Models\AccountInvitation;
use App\Services\InvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InvitationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $account = $request->user()->account;

        $this->authorize('viewAny', [AccountInvitation::class, $account]);

        $invitations = $account->invitations()
            ->with('createdBy:id,full_name,email')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (AccountInvitation $invitation) => [
                'id' => $invitation->id,
                'role' => $invitation->role->value,
                'label' => $invitation->label,
                'expires_at' => $invitation->expires_at,
                'accepted_at' => $invitation->accepted_at,
                'created_by' => $invitation->createdBy?->full_name,
            ]);

        return response()->json(['data' => $invitations]);
    }

    public function store(Request $request, InvitationService $invitations): JsonResponse
    {
        $account = $request->user()->account;

        $this->authorize('create', [AccountInvitation::class, $account]);

        $validated = $request->validate([
            'role' => ['required', Rule::enum(AccountRole::class), Rule::notIn([AccountRole::Owner->value])],
            'label' => ['nullable', 'string', 'max:255'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        [$invitation, $plainToken] = $invitations->create(
            $account,
            AccountRole::from($validated['role']),
            $request->user(),
            $validated['label'] ?? null,
            $validated['expires_in_days'] ?? 7,
        );

        return response()->json([
            'data' => [
                'id' => $invitation->id,
                'role' => $invitation->role->value,
                'expires_at' => $invitation->expires_at,
                // Returned exactly once.
                'token' => $plainToken,
                'join_url' => route('join.show', $plainToken),
            ],
        ], 201);
    }

    public function destroy(Request $request, AccountInvitation $invitation): JsonResponse
    {
        $this->authorize('delete', $invitation);

        $invitation->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}
