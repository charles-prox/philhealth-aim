<?php

namespace App\Notifications;

use App\Models\Transmittal;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class IncomingTransmittalNotification extends Notification
{
    use Queueable;

    public function __construct(public Transmittal $transmittal) {}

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
        $this->transmittal->loadMissing('folders');
        $folders = $this->transmittal->folders;
        $count = $folders->count();

        $refs = $folders->take(3)
            ->map(fn ($f) => $f->pr_number ?: $f->tracking_number)
            ->filter()
            ->implode(', ');

        if ($count > 3) {
            $refs .= ' +' . ($count - 3) . ' more';
        }

        $docSummary = $count === 1
            ? "1 document ({$refs})"
            : "{$count} documents" . ($refs !== '' ? " ({$refs})" : '');

        return [
            'category' => 'incoming_transmittal',
            'icon' => 'move_to_inbox',
            'tone' => 'amber',
            'transmittal_id' => $this->transmittal->id,
            'transmittal_number' => $this->transmittal->transmittal_number,
            'from_office' => $this->transmittal->from_office,
            'to_office' => $this->transmittal->to_office,
            'stage' => $this->transmittal->stage,
            'document_count' => $count,
            'title' => "Incoming Transmittal ({$this->transmittal->transmittal_number})",
            'message' => "Forwarded from {$this->transmittal->from_office}: {$docSummary} awaiting your receipt on the Transmittals page.",
            'action_url' => route('transmittals.index', ['tab' => 'incoming']),
        ];
    }
}
