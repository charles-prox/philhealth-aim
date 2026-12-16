<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\ProcurementFolder;
use App\Models\Transmittal;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class DocumentAgingService
{
    public const TERMINAL_STATUSES = [
        'DRAFT',
        'CANCELLED',
        'CANCELLED_BY_USER',
        'PO_CANCELLED',
        'PO_RELEASED',
        'FOR_PAYMENT_PROCESSING',
    ];

    /**
     * Count elapsed working days (Monday–Friday, excluding Saturdays, Sundays, and Holidays)
     * between two timestamps in the application timezone.
     */
    public static function workingDaysBetween(CarbonInterface $start, ?CarbonInterface $end = null): int
    {
        $tz = config('app.timezone', 'Asia/Manila');
        $cursor = Carbon::instance($start)->copy()->setTimezone($tz)->startOfDay();
        $target = ($end ? Carbon::instance($end)->copy() : now())->setTimezone($tz)->startOfDay();

        if ($target->lte($cursor)) {
            return 0;
        }

        $holidays = Holiday::holidayDatesSet();
        $days = 0;

        while ($cursor->lt($target)) {
            $cursor->addDay();
            if ($cursor->isWeekday() && !isset($holidays[$cursor->format('Y-m-d')])) {
                $days++;
            }
        }

        return $days;
    }

    public static function formatLongWorkingDays(int $workingDays): string
    {
        if ($workingDays <= 0) {
            return 'Today (0 working days)';
        }

        return $workingDays === 1 ? '1 working day' : "{$workingDays} working days";
    }

    public static function formatElapsedDuration(CarbonInterface $start, CarbonInterface $end): string
    {
        $workingDays = self::workingDaysBetween($start, $end);
        if ($workingDays >= 1) {
            return $workingDays === 1 ? '1 working day' : "{$workingDays} working days";
        }

        $minutes = max(0, (int) Carbon::instance($start)->diffInMinutes(Carbon::instance($end), false));
        if ($minutes < 60) {
            return $minutes <= 1 ? '< 1 min' : "{$minutes} mins";
        }

        $hours = intdiv($minutes, 60);
        $remMins = $minutes % 60;

        return $remMins > 0 ? "{$hours}h {$remMins}m" : "{$hours}h";
    }

    public static function toneForWorkingDays(int $workingDays, string $mode = 'ON_DESK'): string
    {
        if ($mode === 'PENDING_RECEIPT') {
            return match (true) {
                $workingDays >= 3 => 'red',
                $workingDays >= 1 => 'amber',
                default => 'slate',
            };
        }

        return match (true) {
            $workingDays >= 4 => 'red',
            $workingDays >= 2 => 'amber',
            default => 'slate',
        };
    }

    /**
     * Format an officer's full name + exact office/designation cleanly.
     */
    protected static function formatEmployeeHolder(?Employee $employee, ?string $fallbackOffice = null): string
    {
        if ($employee) {
            $office = $employee->office_division ?: $fallbackOffice;
            if ($office && $office !== '—' && !str_contains($employee->fullname, $office)) {
                return "{$employee->fullname} ({$office})";
            }

            return $employee->fullname;
        }

        return $fallbackOffice ?: 'Current Officer';
    }

    /**
     * Find the latest transmittal for a folder whose stage matches one of the allowed stages.
     * Prevents an older stage's transmittal (e.g. BUDGET_TO_APPROVING) from bleeding into a newer stage (e.g. AOC).
     *
     * @param  array<int, string>  $stages
     */
    protected static function findMatchingTransmittal(ProcurementFolder $folder, array $stages): ?Transmittal
    {
        if (!$folder->relationLoaded('transmittals') || $folder->transmittals->isEmpty()) {
            return null;
        }

        return $folder->transmittals->first(
            fn (Transmittal $trm) => in_array((string) $trm->stage, $stages, true)
        );
    }

    /**
     * Determine whether a folder's pivot item on a given transmittal has been received.
     *
     * @return array{received: bool, received_at: ?Carbon, received_by_id: ?int}
     */
    protected static function resolveTransmittalItemReceipt(Transmittal $trm, string $tz): array
    {
        $pivotReceivedAt = $trm->pivot?->received_at
            ? Carbon::parse($trm->pivot->received_at, $tz)
            : null;
        $pivotStatus = (string) ($trm->pivot?->receive_status ?? '');
        $isReceived = !is_null($pivotReceivedAt)
            || $pivotStatus === 'RECEIVED'
            || $trm->isFullyReceived();

        return [
            'received' => $isReceived,
            'received_at' => $pivotReceivedAt ?? ($trm->received_at ? Carbon::instance($trm->received_at)->copy()->setTimezone($tz) : null),
            'received_by_id' => $trm->pivot?->received_by_id ? (int) $trm->pivot->received_by_id : $trm->received_by_id,
        ];
    }

    /**
     * Compute accurate, stage-aware desk aging or pending-receipt aging for a ProcurementFolder.
     * Resolves the exact current officer (full name + office) using the folder's current stage
     * and only matches transmittals belonging to that stage.
     *
     * @return array{doc: null, label: string, icon: string, tone: string, tooltip_title: string, tooltip_detail: string, tooltip_meta: string, mode: string, working_days: int, started_at: Carbon, holder: string}|null
     */
    public static function forFolder(ProcurementFolder $folder, ?CarbonInterface $now = null): ?array
    {
        $status = (string) ($folder->status ?? 'DRAFT');
        if (in_array($status, self::TERMINAL_STATUSES, true)) {
            return null;
        }

        $tz = config('app.timezone', 'Asia/Manila');
        $referenceNow = ($now ? Carbon::instance($now)->copy() : now())->setTimezone($tz);

        $mode = 'ON_DESK';
        $startedAt = null;
        $holderLabel = null;

        // Stage-aware resolution: pair each workflow status with its exact incoming transmittal stage(s) and holder.
        if ($status === 'CREATOR_SIGNED') {
            $mode = 'ON_DESK';
            $startedAt = $folder->requested_signed_at ?? $folder->updated_at ?? $folder->created_at;
            $holderLabel = self::formatEmployeeHolder(
                $folder->relationLoaded('creator') ? $folder->creator?->employee : null,
                $folder->office_display_label !== '—' ? $folder->office_display_label : 'Requesting Office'
            );
        } elseif ($status === 'ROUTING') {
            if (empty($folder->recommended_signed_at)) {
                $expectedStage = ['CREATOR_TO_RECOMMENDING'];
                $defaultHolder = self::formatEmployeeHolder(
                    $folder->relationLoaded('currentSignatory') ? $folder->currentSignatory : ($folder->relationLoaded('recommendedBy') ? $folder->recommendedBy : null),
                    'Recommending Officer'
                );
            } elseif (empty($folder->budget_signed_at)) {
                $expectedStage = ['CU_TO_BUDGET'];
                $defaultHolder = self::formatEmployeeHolder(
                    $folder->relationLoaded('currentSignatory') ? $folder->currentSignatory : null,
                    'Budget Officer (CU)'
                );
            } else {
                $expectedStage = ['BUDGET_TO_APPROVING'];
                $defaultHolder = self::formatEmployeeHolder(
                    $folder->relationLoaded('currentSignatory') ? $folder->currentSignatory : ($folder->relationLoaded('approvedBy') ? $folder->approvedBy : null),
                    'Approving Officer'
                );
            }

            $trm = self::findMatchingTransmittal($folder, $expectedStage);
            if ($trm) {
                $receipt = self::resolveTransmittalItemReceipt($trm, $tz);
                $holderLabel = $trm->to_office ?: $defaultHolder;
                if (!$receipt['received']) {
                    $mode = 'PENDING_RECEIPT';
                    $startedAt = $trm->forwarded_at ?? $trm->created_at;
                } else {
                    $mode = 'ON_DESK';
                    $startedAt = $receipt['received_at'] ?? $trm->forwarded_at;
                }
            } else {
                $mode = 'ON_DESK';
                $startedAt = $folder->updated_at ?? $folder->created_at;
                $holderLabel = $defaultHolder;
            }
        } elseif ($status === 'RECOMMENDED_SIGNED') {
            $trm = self::findMatchingTransmittal($folder, ['CREATOR_TO_RECOMMENDING']);
            $receipt = $trm ? self::resolveTransmittalItemReceipt($trm, $tz) : null;
            $mode = 'ON_DESK';
            $startedAt = ($receipt && $receipt['received_at']) ? $receipt['received_at'] : ($folder->recommended_signed_at ?? $folder->updated_at);
            $holderLabel = self::formatEmployeeHolder(
                $folder->relationLoaded('recommendedBy') ? $folder->recommendedBy : null,
                $folder->status_subtext ?: 'Recommending Officer'
            );
        } elseif ($status === 'SUBMITTED_TO_GSU') {
            $trm = self::findMatchingTransmittal($folder, ['RECOMMENDING_TO_GSU']);
            if ($folder->gsu_received_at) {
                $mode = 'ON_DESK';
                $startedAt = $folder->gsu_received_at;
                $holderLabel = self::formatEmployeeHolder(
                    $folder->relationLoaded('gsuReceivedBy') ? $folder->gsuReceivedBy : null,
                    $trm?->to_office ?: 'GSU (Procurement)'
                );
            } else {
                $mode = 'PENDING_RECEIPT';
                $startedAt = $trm?->forwarded_at ?? $folder->recommended_signed_at ?? $folder->updated_at;
                $holderLabel = $trm?->to_office ?: 'GSU (Procurement)';
            }
        } elseif ($status === 'READY_FOR_TRANSMITTAL') {
            $mode = 'ON_DESK';
            $startedAt = $folder->gsu_received_at ?? $folder->gsu_accepted_at ?? $folder->updated_at;
            $holderLabel = self::formatEmployeeHolder(
                $folder->relationLoaded('gsuReceivedBy') ? $folder->gsuReceivedBy : null,
                'GSU (Procurement)'
            );
        } elseif ($status === 'FOR_CU_RECEIVING') {
            $trm = self::findMatchingTransmittal($folder, ['GSU_TO_CU']);
            $mode = 'PENDING_RECEIPT';
            $startedAt = $trm?->forwarded_at ?? $folder->gsu_accepted_at ?? $folder->updated_at;
            $holderLabel = $trm?->to_office ?: 'Comptrollership Unit (CU Admin Officer)';
        } elseif (in_array($status, ['CU_PROCESSING', 'CU_STAMPED'], true)) {
            $mode = 'ON_DESK';
            $startedAt = $folder->cu_received_at ?? $folder->cu_stamped_at ?? $folder->updated_at;
            $holderLabel = self::formatEmployeeHolder(
                $folder->relationLoaded('cuReceivedBy') ? $folder->cuReceivedBy : ($folder->relationLoaded('cuStampedBy') ? $folder->cuStampedBy : null),
                'Comptrollership Unit (CU Admin Officer)'
            );
        } elseif ($status === 'BUDGET_SIGNED') {
            $trm = self::findMatchingTransmittal($folder, ['CU_TO_BUDGET']);
            $receipt = $trm ? self::resolveTransmittalItemReceipt($trm, $tz) : null;
            $mode = 'ON_DESK';
            $startedAt = ($receipt && $receipt['received_at']) ? $receipt['received_at'] : ($folder->budget_signed_at ?? $folder->updated_at);
            $holderLabel = $trm?->to_office ?: 'Budget Officer (CU)';
        } elseif ($status === 'APPROVED') {
            if (!$folder->requiresPoJo()) {
                $returnTrm = self::findMatchingTransmittal($folder, ['APPROVING_TO_CREATOR']);
                if ($returnTrm) {
                    $receipt = self::resolveTransmittalItemReceipt($returnTrm, $tz);
                    $mode = $receipt['received'] ? 'ON_DESK' : 'PENDING_RECEIPT';
                    $startedAt = $receipt['received']
                        ? ($receipt['received_at'] ?? $returnTrm->forwarded_at)
                        : ($returnTrm->forwarded_at ?? $returnTrm->created_at);
                    $holderLabel = $returnTrm->to_office ?: 'End-User / Creator';
                } else {
                    $apprTrm = self::findMatchingTransmittal($folder, ['BUDGET_TO_APPROVING']);
                    $apprReceipt = $apprTrm ? self::resolveTransmittalItemReceipt($apprTrm, $tz) : null;
                    $mode = 'ON_DESK';
                    $startedAt = ($apprReceipt && $apprReceipt['received_at']) ? $apprReceipt['received_at'] : ($folder->approved_signed_at ?? $folder->updated_at);
                    $holderLabel = $apprTrm?->to_office ?: self::formatEmployeeHolder(
                        $folder->relationLoaded('approvedBy') ? $folder->approvedBy : null,
                        'Approving Officer'
                    );
                }
            } else {
                $returnTrm = self::findMatchingTransmittal($folder, ['APPROVING_TO_GSU']);
                if ($returnTrm) {
                    $receipt = self::resolveTransmittalItemReceipt($returnTrm, $tz);
                    if (!$receipt['received'] && is_null($folder->returned_to_procurement_at)) {
                        $mode = 'PENDING_RECEIPT';
                        $startedAt = $returnTrm->forwarded_at ?? $returnTrm->created_at;
                        $holderLabel = $returnTrm->to_office ?: 'GSU (Procurement)';
                    } else {
                        $mode = 'ON_DESK';
                        $startedAt = $folder->returned_to_procurement_at ?? $receipt['received_at'] ?? $returnTrm->forwarded_at;
                        $holderLabel = $returnTrm->to_office ?: 'GSU (Procurement)';
                    }
                } elseif (!is_null($folder->returned_to_procurement_at)) {
                    $mode = 'ON_DESK';
                    $startedAt = $folder->returned_to_procurement_at;
                    $holderLabel = 'GSU (Procurement)';
                } else {
                    $apprTrm = self::findMatchingTransmittal($folder, ['BUDGET_TO_APPROVING']);
                    $apprReceipt = $apprTrm ? self::resolveTransmittalItemReceipt($apprTrm, $tz) : null;
                    $mode = 'ON_DESK';
                    $startedAt = ($apprReceipt && $apprReceipt['received_at']) ? $apprReceipt['received_at'] : ($folder->approved_signed_at ?? $folder->updated_at);
                    $holderLabel = $apprTrm?->to_office ?: self::formatEmployeeHolder(
                        $folder->relationLoaded('approvedBy') ? $folder->approvedBy : null,
                        'Approving Officer'
                    );
                }
            }
        } elseif ($status === 'AWAITING_RFQS') {
            $mode = 'ON_DESK';
            $startedAt = $folder->returned_to_procurement_at ?? $folder->updated_at;
            $holderLabel = 'GSU (Procurement)';
        } elseif (in_array($status, ['FOR_CANVASSING', 'FOR_AOC', 'AOC_FOR_GSU_TRANSMITTAL', 'RFQ', 'RFQ_SENT'], true)) {
            $trm = self::findMatchingTransmittal($folder, ['GSU_TO_REGIONAL_CANVASSER']);
            if ($trm) {
                $receipt = self::resolveTransmittalItemReceipt($trm, $tz);
                $holderLabel = $trm->to_office ?: 'Regional Office Canvasser (GSU)';
                if (!$receipt['received']) {
                    $mode = 'PENDING_RECEIPT';
                    $startedAt = $trm->forwarded_at ?? $trm->created_at;
                } else {
                    $mode = 'ON_DESK';
                    $startedAt = $receipt['received_at'] ?? $trm->forwarded_at;
                }
            } else {
                $mode = 'ON_DESK';
                $startedAt = $folder->aoc_signed_at ?? $folder->updated_at ?? $folder->created_at;
                $holderLabel = self::formatEmployeeHolder(
                    $folder->relationLoaded('aocSignedBy') ? $folder->aocSignedBy : null,
                    'Regional Office Canvasser (GSU)'
                );
            }
        } elseif (in_array($status, ['AOC_FOR_GSU_REVIEW', 'AOC_GSU_SIGNED'], true)) {
            $trm = self::findMatchingTransmittal($folder, ['AOC_CANVASSER_TO_GSU_HEAD']);
            $defaultHolder = self::formatEmployeeHolder(
                $folder->relationLoaded('currentSignatory') ? $folder->currentSignatory : null,
                'GSU Head'
            );
            if ($trm) {
                $receipt = self::resolveTransmittalItemReceipt($trm, $tz);
                $holderLabel = $trm->to_office ?: $defaultHolder;
                if (!$receipt['received'] && $status === 'AOC_FOR_GSU_REVIEW') {
                    $mode = 'PENDING_RECEIPT';
                    $startedAt = $trm->forwarded_at ?? $trm->created_at;
                } else {
                    $mode = 'ON_DESK';
                    $startedAt = $receipt['received_at'] ?? $folder->aoc_gsu_signed_at ?? $trm->forwarded_at;
                }
            } else {
                $mode = 'ON_DESK';
                $startedAt = $folder->aoc_gsu_signed_at ?? $folder->updated_at;
                $holderLabel = $defaultHolder;
            }
        } elseif (in_array($status, ['AOC_FOR_ASS_REVIEW', 'AOC_APPROVED'], true)) {
            $trm = self::findMatchingTransmittal($folder, ['AOC_GSU_HEAD_TO_ASS_HEAD']);
            $defaultHolder = self::formatEmployeeHolder(
                $folder->relationLoaded('currentSignatory') ? $folder->currentSignatory : null,
                'ASS Head'
            );
            if ($trm) {
                $receipt = self::resolveTransmittalItemReceipt($trm, $tz);
                $holderLabel = $trm->to_office ?: $defaultHolder;
                if (!$receipt['received'] && $status === 'AOC_FOR_ASS_REVIEW') {
                    $mode = 'PENDING_RECEIPT';
                    $startedAt = $trm->forwarded_at ?? $trm->created_at;
                } else {
                    $mode = 'ON_DESK';
                    $startedAt = $receipt['received_at'] ?? $folder->aoc_ass_signed_at ?? $trm->forwarded_at;
                }
            } else {
                $mode = 'ON_DESK';
                $startedAt = $folder->aoc_ass_signed_at ?? $folder->updated_at;
                $holderLabel = $defaultHolder;
            }
        } elseif ($status === 'AWARDED') {
            $trm = self::findMatchingTransmittal($folder, ['AOC_ASS_HEAD_TO_PROCUREMENT']);
            if ($trm) {
                $receipt = self::resolveTransmittalItemReceipt($trm, $tz);
                $holderLabel = $trm->to_office ?: 'GSU (Procurement)';
                if (!$receipt['received'] && is_null($folder->aoc_returned_to_procurement_at)) {
                    $mode = 'PENDING_RECEIPT';
                    $startedAt = $trm->forwarded_at ?? $trm->created_at;
                } else {
                    $mode = 'ON_DESK';
                    $startedAt = $folder->aoc_returned_to_procurement_at ?? $receipt['received_at'] ?? $trm->forwarded_at;
                }
            } else {
                $mode = 'ON_DESK';
                $startedAt = $folder->aoc_returned_to_procurement_at ?? $folder->updated_at;
                $holderLabel = 'GSU (Procurement)';
            }
        } else {
            // RETURNED_FOR_EDIT, RETURNED_FOR_COMPLIANCE, or any other active status
            $mode = 'ON_DESK';
            $startedAt = $folder->updated_at ?? $folder->created_at;
            $holderLabel = self::formatEmployeeHolder(
                $folder->relationLoaded('creator') ? $folder->creator?->employee : null,
                $folder->status_subtext ?: ($folder->office_display_label !== '—' ? $folder->office_display_label : 'Requesting Office')
            );
        }

        if (!$startedAt) {
            return null;
        }

        $startedCarbon = Carbon::instance($startedAt)->copy()->setTimezone($tz);
        $workingDays = self::workingDaysBetween($startedCarbon, $referenceNow);
        if ($workingDays < 1) {
            return null;
        }

        $longLabel = self::formatLongWorkingDays($workingDays);
        $formattedStart = $startedCarbon->format('M d, Y h:i A');

        if ($mode === 'PENDING_RECEIPT') {
            return [
                'doc' => null,
                'label' => "Wait {$workingDays} wd",
                'icon' => 'hourglass_empty',
                'tone' => self::toneForWorkingDays($workingDays, 'PENDING_RECEIPT'),
                'tooltip_title' => "Pending Receipt — {$longLabel}",
                'tooltip_detail' => "Forwarded to {$holderLabel}. Working days exclude Sat, Sun & Holidays.",
                'tooltip_meta' => "Forwarded {$formattedStart}",
                'mode' => 'PENDING_RECEIPT',
                'working_days' => $workingDays,
                'started_at' => $startedCarbon,
                'holder' => $holderLabel,
            ];
        }

        return [
            'doc' => null,
            'label' => "{$workingDays} wd",
            'icon' => 'timer',
            'tone' => self::toneForWorkingDays($workingDays, 'ON_DESK'),
            'tooltip_title' => "On Officer's Desk — {$longLabel}",
            'tooltip_detail' => "Currently with {$holderLabel}. Working days exclude Sat, Sun & Holidays.",
            'tooltip_meta' => "Since {$formattedStart}",
            'mode' => 'ON_DESK',
            'working_days' => $workingDays,
            'started_at' => $startedCarbon,
            'holder' => $holderLabel,
        ];
    }

    /**
     * Build per-step aging deltas and bottleneck summary for the Audit Trail modal & sidebar.
     *
     * @return array{total_working_days: int, longest_stage: ?array{label: string, actor: string, working_days: int, duration: string}, log_deltas: array<int|string, array{working_days: int, duration: string, tone: string, is_longest: bool}>}
     */
    public static function buildAuditTrailAging(ProcurementFolder $folder, ?CarbonInterface $now = null): array
    {
        $tz = config('app.timezone', 'Asia/Manila');
        $referenceNow = ($now ? Carbon::instance($now)->copy() : now())->setTimezone($tz);

        $logs = $folder->relationLoaded('logs')
            ? $folder->logs
            : $folder->logs()->with('actor')->get();

        if ($logs->isEmpty()) {
            return [
                'total_working_days' => 0,
                'longest_stage' => null,
                'log_deltas' => [],
            ];
        }

        // Chronological order (oldest -> newest) to measure elapsed time between consecutive events
        $chronological = $logs->sortBy([
            ['created_at', 'asc'],
            ['id', 'asc'],
        ])->values();

        $firstAt = $chronological->first()->created_at;
        $endRef = in_array((string) $folder->status, self::TERMINAL_STATUSES, true)
            ? ($chronological->last()->created_at ?? $referenceNow)
            : $referenceNow;

        $totalWorkingDays = $firstAt ? self::workingDaysBetween($firstAt, $endRef) : 0;

        $deltas = [];
        $longestKey = null;
        $longestMinutes = -1;
        $longestStage = null;

        $previousLog = null;
        foreach ($chronological as $log) {
            if ($previousLog && $previousLog->created_at && $log->created_at) {
                $wd = self::workingDaysBetween($previousLog->created_at, $log->created_at);
                $mins = max(0, (int) $previousLog->created_at->diffInMinutes($log->created_at, false));
                $duration = self::formatElapsedDuration($previousLog->created_at, $log->created_at);
                $tone = $wd >= 4 ? 'red' : ($wd >= 2 ? 'amber' : 'slate');

                $deltas[$log->id] = [
                    'working_days' => $wd,
                    'duration' => $duration,
                    'tone' => $tone,
                    'is_longest' => false,
                ];

                if ($mins > $longestMinutes) {
                    $longestMinutes = $mins;
                    $longestKey = $log->id;
                    $longestStage = [
                        'label' => $previousLog->action_label . ' → ' . $log->action_label,
                        'actor' => $log->actor?->fullname ?? 'Officer',
                        'working_days' => $wd,
                        'duration' => $duration,
                    ];
                }
            }
            $previousLog = $log;
        }

        // Also check current active desk/pending stay against the longest historical step
        $currentAging = self::forFolder($folder, $referenceNow);
        if ($currentAging && isset($currentAging['started_at'])) {
            $currentMins = max(0, (int) $currentAging['started_at']->diffInMinutes($referenceNow, false));
            if ($currentMins > $longestMinutes) {
                $longestKey = null;
                $longestStage = [
                    'label' => $currentAging['mode'] === 'PENDING_RECEIPT' ? 'Pending Receipt (Current)' : 'On Desk (Current)',
                    'actor' => $currentAging['holder'],
                    'working_days' => $currentAging['working_days'],
                    'duration' => self::formatElapsedDuration($currentAging['started_at'], $referenceNow),
                ];
            }
        }

        if ($longestKey !== null && isset($deltas[$longestKey])) {
            $deltas[$longestKey]['is_longest'] = true;
        }

        return [
            'total_working_days' => $totalWorkingDays,
            'longest_stage' => $longestStage,
            'log_deltas' => $deltas,
        ];
    }

    /**
     * Compute pending-receipt aging badge for an incoming Transmittal.
     *
     * @return array{doc: null, label: string, icon: string, tone: string, tooltip_title: string, tooltip_detail: string, tooltip_meta: string, mode: string, working_days: int, started_at: Carbon}|null
     */
    public static function forPendingTransmittal(Transmittal $transmittal, ?CarbonInterface $now = null): ?array
    {
        if ($transmittal->isFullyReceived()) {
            return null;
        }

        $startedAt = $transmittal->forwarded_at ?? $transmittal->created_at;
        if (!$startedAt) {
            return null;
        }

        $tz = config('app.timezone', 'Asia/Manila');
        $startedCarbon = Carbon::instance($startedAt)->copy()->setTimezone($tz);
        $workingDays = self::workingDaysBetween($startedCarbon, $now);
        if ($workingDays < 1) {
            return null;
        }

        $longLabel = self::formatLongWorkingDays($workingDays);

        return [
            'doc' => null,
            'label' => "Wait {$workingDays} wd",
            'icon' => 'hourglass_empty',
            'tone' => self::toneForWorkingDays($workingDays, 'PENDING_RECEIPT'),
            'tooltip_title' => "Pending Receipt — {$longLabel}",
            'tooltip_detail' => 'Forwarded from ' . ($transmittal->from_office ?: 'Sending Office') . '. Working days exclude Sat, Sun & Holidays.',
            'tooltip_meta' => 'Forwarded ' . $startedCarbon->format('M d, Y h:i A'),
            'mode' => 'PENDING_RECEIPT',
            'working_days' => $workingDays,
            'started_at' => $startedCarbon,
        ];
    }
}
