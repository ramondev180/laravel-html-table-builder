<?php

namespace Ramondev\HtmlTableBuilder;

use Illuminate\Support\ServiceProvider;

class HTMLTableBuilderProvider extends ServiceProvider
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
        $this->loadViewsFrom(
            __DIR__ . '/views',
            'views'
        );
    }
}
