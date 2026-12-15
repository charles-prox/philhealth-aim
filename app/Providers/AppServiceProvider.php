<?php

namespace App\Providers;

use App\Mail\Transport\MicrosoftGraphTransport;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        date_default_timezone_set(config('app.timezone', 'Asia/Manila'));

        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) {
            if ($event->connection->getDriverName() === 'pgsql') {
                $tz = config('app.timezone', 'Asia/Manila');
                $event->connection->statement("SET TIME ZONE '{$tz}'");
            }
        });

        Mail::extend('microsoft_graph', function (array $config = []) {
            return new MicrosoftGraphTransport(
                tenantId: (string) ($config['tenant_id'] ?? ''),
                clientId: (string) ($config['client_id'] ?? ''),
                clientSecret: (string) ($config['client_secret'] ?? ''),
                senderEmail: (string) ($config['sender_email'] ?? config('mail.from.address', '')),
                saveToSentItems: (bool) ($config['save_to_sent_items'] ?? false),
            );
        });
    }
}
