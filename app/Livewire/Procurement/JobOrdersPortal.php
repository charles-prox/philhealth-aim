<?php

namespace App\Livewire\Procurement;

use Livewire\Attributes\Layout;

#[Layout('layouts.app')]
class JobOrdersPortal extends OrderManagementPortal
{
    public string $orderType = 'JO';
}
