<?php

namespace App\Providers;

use App\Enums\AccountRole;
use App\Models\Account;
use App\Models\AccountInvitation;
use App\Models\Contact;
use App\Models\ContactNote;
use App\Models\CustomField;
use App\Models\Tag;
use App\Models\User;
use App\Policies\AccountPolicy;
use App\Policies\ContactNotePolicy;
use App\Policies\ContactPolicy;
use App\Policies\CustomFieldPolicy;
use App\Policies\InvitationPolicy;
use App\Policies\MemberPolicy;
use App\Policies\TagPolicy;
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
        Gate::policy(Contact::class, ContactPolicy::class);
        Gate::policy(Tag::class, TagPolicy::class);
        Gate::policy(CustomField::class, CustomFieldPolicy::class);
        Gate::policy(ContactNote::class, ContactNotePolicy::class);

        Gate::define('hasMinRole', function ($user, string $role) {
            $required = AccountRole::from($role);

            return $user?->role()?->hasMinRole($required) ?? false;
        });
    }
}
