<?php

namespace App\Livewire\Procurement;

use Livewire\Attributes\Layout;

#[Layout('layouts.app')]
class PurchaseOrdersPortal extends OrderManagementPortal
{
    public string $orderType = 'PO';
}
