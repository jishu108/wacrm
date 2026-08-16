<?php

namespace App\Http\Controllers;

use App\Services\InvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class JoinController extends Controller
{
    public function show(string $token, InvitationService $invitations): Response
    {
        return Inertia::render('Auth/Join', [
            'token' => $token,
            'invitation' => $invitations->peek($token),
        ]);
    }

    public function redeem(string $token, Request $request, InvitationService $invitations): RedirectResponse
    {
        $invitations->redeem($token, $request->user());

        return redirect(route('dashboard', absolute: false))
            ->with('status', 'You have joined the account.');
    }
}
