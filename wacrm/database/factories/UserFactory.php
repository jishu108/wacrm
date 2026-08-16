<?php

namespace Database\Factories;

use App\Enums\AccountRole;
use App\Models\Account;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'full_name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Every user must have an account; by default create a personal account
     * owned by the user. Skipped when an account is already assigned.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (User $user) {
            if ($user->account_id !== null) {
                return;
            }

            $account = Account::create([
                'name' => $user->full_name,
                'owner_user_id' => $user->id,
            ]);

            $user->forceFill([
                'account_id' => $account->id,
                'account_role' => AccountRole::Owner,
            ])->save();
        });
    }

    /**
     * Indicate that the user is a member of the given account.
     */
    public function memberOf(Account $account, AccountRole $role = AccountRole::Agent): static
    {
        return $this->state(fn (array $attributes) => [
            'account_id' => $account->id,
            'account_role' => $role,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
