<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

abstract class Controller
{
    use AuthorizesRequests, ValidatesRequests;

    /**
     * Resolve the authenticated user (guaranteed by the auth middleware).
     */
    protected function user(Request $request): User
    {
        $user = $request->user();

        if ($user === null) {
            throw new AccessDeniedHttpException('Unauthenticated.');
        }

        return $user;
    }

    /**
     * Resolve the authenticated user's account (guaranteed by the account middleware).
     */
    protected function account(Request $request): Account
    {
        $account = $this->user($request)->account;

        if ($account === null) {
            throw new AccessDeniedHttpException('No account associated with this user.');
        }

        return $account;
    }
}
