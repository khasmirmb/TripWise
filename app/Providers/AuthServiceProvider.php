<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        // The back office as a whole: any account that has a role
        Gate::define('office', fn (User $user) => $user->role() !== null);

        foreach (array_keys(User::ABILITIES) as $ability) {
            Gate::define($ability, fn (User $user) => $user->may($ability));
        }

        // The Payments page: the counter for who takes money, the ledger for who follows it
        Gate::define('cashier', fn (User $user) => $user->may('collect') || $user->may('payments'));
    }
}
