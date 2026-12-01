<?php

namespace App\Providers;

use App\Contracts\WhatsAppGateway;
use App\Services\WhatsApp\LogGateway;
use App\Services\WhatsApp\WahaGateway;
use Illuminate\Foundation\DevCommands;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(WhatsAppGateway::class, function (): WhatsAppGateway {
            return match (config('wa.driver')) {
                'waha' => new WahaGateway,
                default => new LogGateway,
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        if (is_file(base_path('wa-gateway/server.js'))) {
            DevCommands::node('gateway', 'wa-gateway');
        }
    }
}
