<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    // '/' sends staff/admin to their dashboard. '/home' sits behind the guest
    // middleware, which redirects here, so pointing at it looped forever.
    public const HOME = '/';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Named, so each limit counts on its own: plain throttle:x,y shares one counter per visitor
        RateLimiter::for('lookup', fn (Request $request) => Limit::perMinute(30)->by('lookup|' . $request->ip()));
        RateLimiter::for('checkout', fn (Request $request) => [
            Limit::perMinute(10)->by('checkout|' . $request->ip()),
            Limit::perHour(30)->by('checkout-hour|' . $request->ip()),
        ]);
        // One open seat map asks 30 times a minute; a family or an office shares one address
        RateLimiter::for('seats-live', fn (Request $request) => Limit::perMinute(600)->by('seats-live|' . $request->ip()));
        // Reading an ID keeps the server busy for seconds
        RateLimiter::for('id-check', fn (Request $request) => [
            Limit::perMinute(10)->by('id-check|' . $request->ip()),
            Limit::perDay(100)->by('id-check-day|' . $request->ip()),
        ]);

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}
