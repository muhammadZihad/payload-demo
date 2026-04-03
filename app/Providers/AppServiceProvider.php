<?php

namespace App\Providers;

use App\Contracts\PayloadGateway;
use App\Services\Payload\DemoPayloadGateway;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PayloadGateway::class, DemoPayloadGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
