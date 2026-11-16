<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        DB::prohibitDestructiveCommands(true);
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(5)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));
        RateLimiter::for('recovery', function (Request $request): array {
            $account = $request->filled('email') ? 'email:'.mb_strtolower(trim((string) $request->input('email'))) : 'owner:'.$request->input('owner_reference');

            return [Limit::perMinutes(15, 3)->by($account.'|'.$request->ip()), Limit::perMinutes(15, 3)->by('account|'.$account)];
        });
        RateLimiter::for('tickets', fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->user()?->id));
    }
}
