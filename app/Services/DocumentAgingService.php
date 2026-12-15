<?php

namespace App\Services;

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
        'PO_RELEASED',
    ];

    /**
     * Count elapsed working days (Monday–Friday) between two timestamps in the application timezone.
     * Same calendar day or weekend-only gaps return 0 working days.
     */
    public static function workingDaysBetween(CarbonInterface $start, ?CarbonInterface $end = null): int
    {
        $tz = config('app.timezone', 'Asia/Manila');
        $cursor = Carbon::instance($start)->copy()->setTimezone($tz)->startOfDay();
        $target = ($end ? Carbon::instance($end)->copy() : now())->setTimezone($tz)->startOfDay();

        if ($target->lte($cursor)) {
            return 0;
        }

        $days = 0;
        while ($cursor->lt($target)) {
            $cursor->addDay();
            if ($cursor->isWeekday()) {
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
     * Compute desk aging or pending-receipt aging for a ProcurementFolder.
     * Clock starts when received by the current officer until forwarded to the next officer;
     * when forwarded but not yet received, counts pending-receipt working days since forwarding.
     *
     * @return array{doc: null, label: string, icon: string, tone: string, tooltip_title: string, tooltip_detail: string, tooltip_meta: string, mode: string, working_days: int, started_at: Carbon}|null
     */
    public static function forFolder(ProcurementFolder $folder, ?CarbonInterface $now = null): ?array
    {
        $status = (string) ($folder->status ?? 'DRAFT');
        if (in_array($status, self::TERMINAL_STATUSES, true)) {
            return null;
        }

        $tz = config('app.timezone', 'Asia/Manila');
        $referenceNow = ($now ? Carbon::instance($now)->copy() : now())->setTimezone($tz);

        $mode = null;
        $startedAt = null;
        $holderLabel = null;

        // 1. Prefer the latest transmittal record when available (exact forwarded_at / received_at lifecycle)
        $latestTransmittal = $folder->relationLoaded('transmittals')
            ? $folder->transmittals->first()
            : null;

        if ($latestTransmittal) {
            $pivotReceivedAt = $latestTransmittal->pivot?->received_at
                ? Carbon::parse($latestTransmittal->pivot->received_at, $tz)
                : null;
            $pivotStatus = (string) ($latestTransmittal->pivot?->receive_status ?? '');
            $isReceived = !is_null($pivotReceivedAt)
                || $pivotStatus === 'RECEIVED'
                || $latestTransmittal->isFullyReceived();

            if (!$isReceived) {
                $mode = 'PENDING_RECEIPT';
                $startedAt = $latestTransmittal->forwarded_at ?? $latestTransmittal->created_at;
                $holderLabel = $latestTransmittal->to_office ?: 'Receiving Officer';
            } else {
                $mode = 'ON_DESK';
                $startedAt = $pivotReceivedAt ?? $latestTransmittal->received_at ?? $latestTransmittal->forwarded_at;
                $holderLabel = $latestTransmittal->to_office ?: ($folder->status_subtext ?: 'Current Officer');
            }
        } else {
            // 2. Fallback to folder milestone timestamps when no transmittal is loaded/present
            if ($status === 'SUBMITTED_TO_GSU') {
                if ($folder->gsu_received_at) {
                    $mode = 'ON_DESK';
                    $startedAt = $folder->gsu_received_at;
                    $holderLabel = 'GSU (Procurement)';
                } else {
                    $mode = 'PENDING_RECEIPT';
                    $startedAt = $folder->recommended_signed_at ?? $folder->updated_at ?? $folder->created_at;
                    $holderLabel = 'GSU (Procurement)';
                }
            } elseif ($status === 'FOR_CU_RECEIVING') {
                $mode = 'PENDING_RECEIPT';
                $startedAt = $folder->gsu_accepted_at ?? $folder->updated_at ?? $folder->created_at;
                $holderLabel = 'Comptrollership Unit (CU Admin)';
            } elseif (in_array($status, ['CU_PROCESSING', 'CU_STAMPED'], true)) {
                $mode = 'ON_DESK';
                $startedAt = $folder->cu_received_at ?? $folder->updated_at ?? $folder->created_at;
                $holderLabel = 'Comptrollership Unit (CU Admin)';
            } elseif ($status === 'CREATOR_SIGNED') {
                $mode = 'ON_DESK';
                $startedAt = $folder->requested_signed_at ?? $folder->updated_at ?? $folder->created_at;
                $holderLabel = $folder->office_display_label !== '—' ? $folder->office_display_label : 'Requesting Office';
            } else {
                $mode = 'ON_DESK';
                $startedAt = $folder->aoc_returned_to_procurement_at
                    ?? $folder->returned_to_procurement_at
                    ?? $folder->updated_at
                    ?? $folder->created_at;
                $holderLabel = $folder->status_subtext ?: 'Current Officer';
            }
        }

        if (!$startedAt) {
            return null;
        }

        $startedCarbon = Carbon::instance($startedAt)->copy()->setTimezone($tz);
        $workingDays = self::workingDaysBetween($startedCarbon, $referenceNow);
        $longLabel = self::formatLongWorkingDays($workingDays);
        $formattedStart = $startedCarbon->format('M d, Y h:i A');

        if ($mode === 'PENDING_RECEIPT') {
            return [
                'doc' => null,
                'label' => "Wait {$workingDays}d",
                'icon' => 'hourglass_empty',
                'tone' => self::toneForWorkingDays($workingDays, 'PENDING_RECEIPT'),
                'tooltip_title' => "Pending Receipt — {$longLabel}",
                'tooltip_detail' => "Forwarded to {$holderLabel}. Waiting for physical receipt confirmation on Transmittals.",
                'tooltip_meta' => "Forwarded {$formattedStart}",
                'mode' => 'PENDING_RECEIPT',
                'working_days' => $workingDays,
                'started_at' => $startedCarbon,
            ];
        }

        return [
            'doc' => null,
            'label' => "{$workingDays}d",
            'icon' => 'timer',
            'tone' => self::toneForWorkingDays($workingDays, 'ON_DESK'),
            'tooltip_title' => "On Officer's Desk — {$longLabel}",
            'tooltip_detail' => "At {$holderLabel}. Working-day clock runs from receipt until forwarded to the next officer.",
            'tooltip_meta' => "Since {$formattedStart}",
            'mode' => 'ON_DESK',
            'working_days' => $workingDays,
            'started_at' => $startedCarbon,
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
        $longLabel = self::formatLongWorkingDays($workingDays);

        return [
            'doc' => null,
            'label' => "Wait {$workingDays}d",
            'icon' => 'hourglass_empty',
            'tone' => self::toneForWorkingDays($workingDays, 'PENDING_RECEIPT'),
            'tooltip_title' => "Pending Receipt — {$longLabel}",
            'tooltip_detail' => 'Forwarded from ' . ($transmittal->from_office ?: 'Sending Office') . '. Waiting for receipt confirmation.',
            'tooltip_meta' => 'Forwarded ' . $startedCarbon->format('M d, Y h:i A'),
            'mode' => 'PENDING_RECEIPT',
            'working_days' => $workingDays,
            'started_at' => $startedCarbon,
        ];
    }
}
