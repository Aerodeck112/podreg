<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Role-based abilities (App\Enums\Role::abilities). Usage: Gate::allows('crm.view'), $user->can('finance.confirm_payment').
        Gate::before(function (User $user, string $ability) {
            if (! str_contains($ability, '.')) {
                return null; // let model policies handle classic abilities
            }

            return $user->allows($ability);
        });
    }
}
