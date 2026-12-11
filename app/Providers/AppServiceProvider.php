<?php

namespace App\Providers;

use App\Services\TicketCodes;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TicketCodes::class, fn ($app) => new TicketCodes((string) $app['config']['app.key']));
    }

    public function boot(): void
    {
        Gate::define('admin', fn (User $user) => $user->is_admin);

        // Ticket orders per buyer IP (ORDERS_PER_MINUTE in .env).
        RateLimiter::for('orders', fn (Request $request) => Limit::perMinute((int) config('app.orders_per_minute'))->by($request->ip()));
    }
}
