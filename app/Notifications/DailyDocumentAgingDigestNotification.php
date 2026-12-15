<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DailyDocumentAgingDigestNotification extends Notification
{
    use Queueable;

    /**
     * @param  array<int, array{transmittal_number: string, from_office: string, doc_count: int, working_days: int}>  $pendingTransmittals
     * @param  array<int, array{ref: string, purpose: string, status: string, working_days: int}>  $staleOnDesk
     */
    public function __construct(
        public array $pendingTransmittals,
        public array $staleOnDesk,
        public int $readyToForwardCount = 0,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $pendingCount = count($this->pendingTransmittals);
        $staleCount = count($this->staleOnDesk);
        $greetingName = $notifiable->employee?->fullname ?? $notifiable->name ?? 'Officer';

        $parts = [];
        if ($pendingCount > 0) {
            $parts[] = "{$pendingCount} pending receipt";
        }
        if ($staleCount > 0) {
            $parts[] = "{$staleCount} stale on desk";
        }
        if ($this->readyToForwardCount > 0) {
            $parts[] = "{$this->readyToForwardCount} ready to forward";
        }

        $subjectSummary = implode(', ', $parts) ?: 'Action Required';

        $mail = (new MailMessage)
            ->subject("[PhilHealth AIM] Daily Procurement Reminder: {$subjectSummary}")
            ->greeting("Good morning, {$greetingName},")
            ->line('Here is your daily working-day summary of procurement documents needing your attention:');

        if ($pendingCount > 0) {
            $mail->line("**Pending Physical Receipt ({$pendingCount} transmittal" . ($pendingCount === 1 ? '' : 's') . '):**');
            foreach (array_slice($this->pendingTransmittals, 0, 8) as $item) {
                $dayWord = $item['working_days'] === 1 ? 'working day' : 'working days';
                $mail->line("• **{$item['transmittal_number']}** from {$item['from_office']} ({$item['doc_count']} doc(s)) — waiting **{$item['working_days']} {$dayWord}**");
            }
            if ($pendingCount > 8) {
                $mail->line('• ...and ' . ($pendingCount - 8) . ' more on your Incoming Transmittals tab.');
            }
        }

        if ($staleCount > 0) {
            $mail->line("**Stale Documents on Your Desk ({$staleCount}):**");
            foreach (array_slice($this->staleOnDesk, 0, 8) as $doc) {
                $dayWord = $doc['working_days'] === 1 ? 'working day' : 'working days';
                $mail->line("• **{$doc['ref']}** ({$doc['status']}) — **{$doc['working_days']} {$dayWord}** on desk: {$doc['purpose']}");
            }
            if ($staleCount > 8) {
                $mail->line('• ...and ' . ($staleCount - 8) . ' more on your desk.');
            }
        }

        if ($this->readyToForwardCount > 0) {
            $mail->line("**Ready to Forward:** You have **{$this->readyToForwardCount}** signed/processed document(s) waiting to be forwarded via Transmittal.");
        }

        return $mail
            ->action('Open Transmittals & Desk', route('transmittals.index', ['tab' => 'incoming']))
            ->line('Working-day aging excludes Saturdays and Sundays (Philippine Standard Time).');
    }
}
