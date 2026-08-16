<?php

namespace App\Http\Middleware;

use App\Enums\AccountRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class EnsureMinRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();
        $required = AccountRole::from($role);

        if ($user === null || $user->role() === null || ! $user->role()->hasMinRole($required)) {
            throw new AccessDeniedHttpException('This action requires the '.$required->value.' role or higher.');
        }

        return $next($request);
    }
}
