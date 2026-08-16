<?php

namespace App\Providers;

use App\Enums\AccountRole;
use App\Models\Account;
use App\Models\AccountInvitation;
use App\Models\User;
use App\Policies\AccountPolicy;
use App\Policies\InvitationPolicy;
use App\Policies\MemberPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // Single-database tenancy scopes every primary model by account_id.
        BelongsToTenant::$tenantIdColumn = 'account_id';

        Gate::policy(Account::class, AccountPolicy::class);
        Gate::policy(AccountInvitation::class, InvitationPolicy::class);
        Gate::policy(User::class, MemberPolicy::class);

        Gate::define('hasMinRole', function ($user, string $role) {
            $required = AccountRole::from($role);

            return $user?->role()?->hasMinRole($required) ?? false;
        });
    }
}
