<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class DocumentReturnedNotification extends Notification
{
    use Queueable;

    public $data;

    /**
     * Create a new notification instance.
     */
    public function __construct(array $data)
    {
        $this->data = $data;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'category' => 'document_returned',
            'icon' => 'assignment_return',
            'tone' => 'red',
            'tracking_number' => $this->data['tracking_number'],
            'type' => $this->data['type'],
            'remarks' => $this->data['remarks'],
            'officer_name' => $this->data['officer_name'],
            'title' => 'Document Returned',
            'message' => 'Your document (' . $this->data['tracking_number'] . ') has been returned for ' . str_replace('_', ' ', $this->data['type']) . ' by ' . $this->data['officer_name'] . '.',
            'action_url' => route('procurement.portal'),
        ];
    }
}
