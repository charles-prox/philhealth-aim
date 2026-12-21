<?php

namespace App\Console\Commands;

use App\Services\DeliveryAndIarService;
use Illuminate\Console\Command;

class CheckPoDeliveryAlertsCommand extends Command
{
    protected $signature = 'aim:check-delivery-alerts';

    protected $description = 'Checks served POs/JOs due within 3 days (or overdue) and notifies Procurement Officer, System Admin, and GSU Head.';

    public function handle(DeliveryAndIarService $service): int
    {
        $count = $service->checkAndSendDeliveryAlerts();
        $this->info("PO Delivery Alert scan complete: {$count} PO(s) alerted.");

        return self::SUCCESS;
    }
}
