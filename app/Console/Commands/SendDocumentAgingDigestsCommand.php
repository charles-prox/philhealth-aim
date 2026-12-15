<?php

namespace App\Console\Commands;

use App\Models\ApprovalTask;
use App\Models\ProcurementFolder;
use App\Models\Transmittal;
use App\Models\User;
use App\Notifications\DailyDocumentAgingDigestNotification;
use App\Services\DocumentAgingService;
use App\Services\TransmittalService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SendDocumentAgingDigestsCommand extends Command
{
    protected $signature = 'aim:send-aging-digests
                            {--stale-days= : Minimum working days on desk before flagging as stale}
                            {--pending-days= : Minimum working days awaiting receipt before reminding}
                            {--dry-run : Preview digest counts without sending emails}
                            {--force : Send even if MAIL_NOTIFICATIONS_ENABLED is false}';

    protected $description = 'Send daily working-day email reminders for stale documents on desk and pending-receipt transmittals';

    public function handle(TransmittalService $transmittalService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        if (!$dryRun && !$force && !config('mail.notifications_enabled', false)) {
            $this->info('Email notifications are disabled (MAIL_NOTIFICATIONS_ENABLED=false). Skipping digest run.');

            return self::SUCCESS;
        }

        $staleThreshold = $this->option('stale-days') !== null
            ? (int) $this->option('stale-days')
            : (int) config('mail.stale_days_threshold', 2);

        $pendingThreshold = $this->option('pending-days') !== null
            ? (int) $this->option('pending-days')
            : (int) config('mail.pending_receipt_days_threshold', 1);

        $users = User::with('employee')
            ->where('is_active', true)
            ->whereNotNull('email')
            ->get()
            ->filter(fn (User $u) => filter_var($u->email, FILTER_VALIDATE_EMAIL) !== false);

        $sentCount = 0;

        foreach ($users as $user) {
            // 1. Incoming transmittals pending receipt >= pendingThreshold working days
            $pendingTransmittals = Transmittal::with('items')
                ->incomingForUser($user)
                ->whereNull('received_at')
                ->whereIn('status', ['IN_TRANSIT', 'PARTIALLY_RECEIVED'])
                ->orderBy('forwarded_at')
                ->get()
                ->map(function (Transmittal $trm) {
                    $aging = DocumentAgingService::forPendingTransmittal($trm);
                    if (!$aging) {
                        return null;
                    }

                    return [
                        'transmittal_number' => $trm->transmittal_number,
                        'from_office' => $trm->from_office ?: 'Sending Office',
                        'doc_count' => $trm->items->whereNull('received_at')->count() ?: $trm->items->count(),
                        'working_days' => $aging['working_days'],
                    ];
                })
                ->filter(fn (?array $row) => $row !== null && $row['working_days'] >= $pendingThreshold)
                ->values()
                ->all();

            // 2. Stale documents currently on this user's desk >= staleThreshold working days
            $staleFolders = collect();

            if ($user->employee_id) {
                // Pending received ApprovalTasks assigned to this officer
                $taskFolderIds = ApprovalTask::where('target_employee_id', $user->employee_id)
                    ->where('status', 'PENDING')
                    ->whereNotNull('received_at')
                    ->where('document_type', ProcurementFolder::class)
                    ->pluck('document_id')
                    ->unique();

                if ($taskFolderIds->isNotEmpty()) {
                    $staleFolders = $staleFolders->merge(
                        ProcurementFolder::with(['transmittals', 'currentSignatory', 'office'])
                            ->whereIn('id', $taskFolderIds)
                            ->get()
                    );
                }
            }

            if ($user->hasRole('Procurement Officer')) {
                $staleFolders = $staleFolders->merge(
                    ProcurementFolder::with(['transmittals', 'gsuReceivedBy', 'office'])
                        ->where(function ($q) {
                            $q->where(fn ($g) => $g->where('status', 'SUBMITTED_TO_GSU')->whereNotNull('gsu_received_at'))
                                ->orWhereIn('status', ['READY_FOR_TRANSMITTAL', 'AWAITING_RFQS', 'AWARDED']);
                        })
                        ->get()
                );
            }

            if ($user->hasRole('CU Admin Officer')) {
                $staleFolders = $staleFolders->merge(
                    ProcurementFolder::with(['transmittals', 'cuReceivedBy', 'cuStampedBy', 'office'])
                        ->whereIn('status', ['CU_PROCESSING', 'CU_STAMPED'])
                        ->get()
                );
            }

            if ($user->hasRole('Regional Canvasser')) {
                $staleFolders = $staleFolders->merge(
                    ProcurementFolder::with(['transmittals', 'aocSignedBy', 'office'])
                        ->whereIn('status', ['FOR_CANVASSING', 'FOR_AOC', 'AOC_FOR_GSU_TRANSMITTAL'])
                        ->get()
                );
            }

            $staleOnDesk = $staleFolders
                ->unique('id')
                ->map(function (ProcurementFolder $folder) {
                    $aging = DocumentAgingService::forFolder($folder);
                    if (!$aging || $aging['mode'] !== 'ON_DESK') {
                        return null;
                    }

                    return [
                        'ref' => $folder->pr_number ?: $folder->tracking_number,
                        'purpose' => Str::limit((string) ($folder->overall_purpose ?: $folder->project_title ?: 'Purchase Request'), 70),
                        'status' => $folder->status_label,
                        'working_days' => $aging['working_days'],
                    ];
                })
                ->filter(fn (?array $row) => $row !== null && $row['working_days'] >= $staleThreshold)
                ->sortByDesc('working_days')
                ->values()
                ->all();

            // 3. Signed documents ready to forward
            $readyToForwardCount = $transmittalService->countWorkflowForwardableForUser($user);

            if (empty($pendingTransmittals) && empty($staleOnDesk)) {
                continue;
            }

            if ($dryRun) {
                $this->line("[DRY-RUN] {$user->email}: " . count($pendingTransmittals) . ' pending receipt, ' . count($staleOnDesk) . " stale on desk, {$readyToForwardCount} ready to forward.");
                $sentCount++;
                continue;
            }

            $user->notify(new DailyDocumentAgingDigestNotification(
                pendingTransmittals: $pendingTransmittals,
                staleOnDesk: $staleOnDesk,
                readyToForwardCount: $readyToForwardCount,
            ));

            $sentCount++;
        }

        $this->info($dryRun
            ? "Dry-run complete. {$sentCount} officer digest(s) would be sent."
            : "Sent {$sentCount} daily document aging digest email(s).");

        return self::SUCCESS;
    }
}
