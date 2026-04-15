<?php

namespace App\Providers;

use App\Contracts\PayloadGateway;
use App\Services\Payload\LivePayloadGateway;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PayloadGateway::class, LivePayloadGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
