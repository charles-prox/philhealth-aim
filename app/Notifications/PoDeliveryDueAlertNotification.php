<?php

namespace App\Notifications;

use App\Models\PurchaseOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PoDeliveryDueAlertNotification extends Notification
{
    use Queueable;

    public function __construct(
        public PurchaseOrder $po,
        public int $daysRemaining
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $this->po->loadMissing(['folder', 'supplier']);
        $docType = strtoupper((string) ($this->po->order_type ?: 'PO'));
        $supplierName = $this->po->supplier?->name ?? 'Supplier';
        $contact = trim((string) ($this->po->supplier?->contact_number ?? ''));
        $callAdvice = 'Please call ' . $supplierName . ($contact !== '' ? " ({$contact})" : '') . ' to confirm delivery.';
        $dueText = $this->po->delivery_due_date?->format('M d, Y') ?? 'N/A';

        if ($this->daysRemaining < 0) {
            $overdueDays = abs($this->daysRemaining);
            $title = "{$docType} {$this->po->po_number} Delivery Overdue ({$overdueDays}d)";
            $message = "{$supplierName} is overdue by {$overdueDays} " . \Illuminate\Support\Str::plural('day', $overdueDays)
                . " (due {$dueText}). {$callAdvice}";
            $tone = 'red';
        } elseif ($this->daysRemaining === 0) {
            $title = "{$docType} {$this->po->po_number} Delivery Due TODAY";
            $message = "{$supplierName} is scheduled to complete delivery today ({$dueText}). {$callAdvice}";
            $tone = 'red';
        } else {
            $title = "{$docType} {$this->po->po_number} Delivery Due in {$this->daysRemaining} " . \Illuminate\Support\Str::plural('Day', $this->daysRemaining);
            $message = "{$supplierName} has {$this->daysRemaining} " . \Illuminate\Support\Str::plural('day', $this->daysRemaining)
                . " left before the max delivery deadline ({$dueText}). {$callAdvice}";
            $tone = 'amber';
        }

        return [
            'category' => 'po_delivery_alert',
            'icon' => 'local_shipping',
            'tone' => $tone,
            'purchase_order_id' => $this->po->id,
            'po_number' => $this->po->po_number,
            'folder_id' => $this->po->folder_id,
            'days_remaining' => $this->daysRemaining,
            'delivery_due_date' => $this->po->delivery_due_date?->toDateString(),
            'title' => $title,
            'message' => $message,
            'action_url' => route($docType === 'JO' ? 'procurement.job-orders' : 'procurement.purchase-orders', ['filter' => 'due_soon']),
        ];
    }
}
