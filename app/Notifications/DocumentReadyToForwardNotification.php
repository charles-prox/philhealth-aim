<?php

namespace App\Notifications;

use App\Models\ProcurementFolder;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class DocumentReadyToForwardNotification extends Notification
{
    use Queueable;

    public function __construct(
        public ProcurementFolder $folder,
        public string $nextRecipient,
        public string $stage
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
        $ref = $this->folder->pr_number ?: $this->folder->tracking_number;

        return [
            'category' => 'ready_to_forward',
            'icon' => 'send',
            'tone' => 'teal',
            'folder_id' => $this->folder->id,
            'pr_number' => $ref,
            'tracking_number' => $this->folder->tracking_number,
            'stage' => $this->stage,
            'next_recipient' => $this->nextRecipient,
            'title' => "PR Ready to Forward ({$ref})",
            'message' => "PR {$ref} is ready to be forwarded to {$this->nextRecipient}. Open Transmittals → Forward Documents to generate a Transmittal Slip.",
            'action_url' => route('transmittals.index', ['tab' => 'forward']),
        ];
    }
}
