<?php

namespace App\Notifications;

use App\Models\Transmittal;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TransmittalReceivedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Transmittal $transmittal,
        public string $receiverName,
        public int $receivedCount,
        public int $remainingCount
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
        $isPartial = $this->remainingCount > 0;

        return [
            'category' => 'transmittal_received',
            'icon' => $isPartial ? 'move_to_inbox' : 'check_circle',
            'tone' => $isPartial ? 'amber' : 'emerald',
            'transmittal_id' => $this->transmittal->id,
            'transmittal_number' => $this->transmittal->transmittal_number,
            'received_count' => $this->receivedCount,
            'remaining_count' => $this->remainingCount,
            'title' => $isPartial
                ? "Transmittal Partially Received ({$this->transmittal->transmittal_number})"
                : "Transmittal Received ({$this->transmittal->transmittal_number})",
            'message' => $isPartial
                ? "{$this->receiverName} received {$this->receivedCount} document(s) under {$this->transmittal->transmittal_number}. {$this->remainingCount} document(s) remain pending delivery."
                : "{$this->receiverName} confirmed receipt of all documents under {$this->transmittal->transmittal_number}.",
            'action_url' => route('transmittals.index', ['tab' => 'outgoing']),
        ];
    }
}
