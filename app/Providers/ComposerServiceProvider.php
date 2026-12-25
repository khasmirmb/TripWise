<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;
use App\Models\Social;

class ComposerServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Only the views that show them: '*' would run the query for every partial and component
        View::composer(['partials.footer', 'partials.socials', 'contact-us', 'admin.settings.setting'], function ($view) {
            $socials = Social::pluck('url', 'name')->toArray();
            $view->with('socials', $socials);
        });
    }
}
