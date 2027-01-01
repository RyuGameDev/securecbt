<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Paginator::useBootstrapFive();
        foreach (User::ROLES as $role) {
            Gate::define($role, fn (User $user) => $user->has($role));
        }
        RateLimiter::for('login', function (Request $r) {
            $username = is_string($r->username) ? strtolower(substr($r->username, 0, 64)) : '';
            $key = hash('sha256', $username);

            return [
                Limit::perMinute(8)->by('login-'.$key.'|'.$r->ip()),
                Limit::perMinute(24)->by('user-'.$key),
                Limit::perMinute(1800)->by('network-'.$r->ip()),
            ];
        });
    }
}
