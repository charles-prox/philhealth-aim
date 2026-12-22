<?php

namespace App\Http\Controllers;

use App\Models\ProcurementFolder;
use App\Models\Transmittal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Spatie\LaravelPdf\Facades\Pdf;

class ProcurementController extends Controller
{
    public function __construct() {}

    public function initiateRfq(Request $request, ProcurementFolder $folder)
    {
        // Example suppliers array
        $suppliers = $request->input('suppliers', []);

        $folder->update([
            'status' => 'RFQ',
        ]);

        return redirect()->back()->with('success', 'RFQ Form Generated and Emails Sent.');
    }

    public function syncBids(ProcurementFolder $folder)
    {
        $bids = [];

        return view('procurement.bids', compact('folder', 'bids'));
    }

    public function viewPrPdf(ProcurementFolder $folder)
    {
        $folder->refresh();

        // Explicit security check: Validate permission levels before displaying sensitive data
        $user = auth()->user();
        $hasBypassRole = $user->hasAnyRole(['System Admin', 'Procurement Officer', 'CU Admin Officer', 'Budget Officer']);
        if (!$hasBypassRole && (!$user->employee || !$user->employee->isAllowedToSignOrViewDocs())) {
            abort(403, 'Unauthorized access to secure financial records.');
        }

        if (in_array($folder->status, ['DRAFT', 'CANCELLED', 'CANCELLED_BY_USER'])) {
            abort(403, 'Generating or viewing PDFs for Draft or Cancelled Purchase Requests is not allowed.');
        }

        $secureDisk = Storage::disk('secure_procurement');
        $lockKey = 'pr-pdf-gen-' . $folder->id;
        $lock = Cache::lock($lockKey, 15);

        try {
            $attachment = $lock->block(10, function () use ($folder, $secureDisk) {
                // Re-check attachment within lock to prevent double compilation
                $existing = $folder->attachments()->where('attachment_type', 'SYSTEM_PR')->first();
                if ($existing && $secureDisk->exists($existing->file_path)) {
                    // Check if file is stale (i.e. model was signed or stamped after the file was generated)
                    $lastSigned = max(
                        $folder->requested_signed_at ? $folder->requested_signed_at->timestamp : 0,
                        $folder->recommended_signed_at ? $folder->recommended_signed_at->timestamp : 0,
                        $folder->cu_stamped_at ? $folder->cu_stamped_at->timestamp : 0,
                        $folder->budget_signed_at ? $folder->budget_signed_at->timestamp : 0,
                        $folder->approved_signed_at ? $folder->approved_signed_at->timestamp : 0,
                        $folder->updated_at ? $folder->updated_at->timestamp : 0
                    );
                    $fileTime = $secureDisk->lastModified($existing->file_path);

                    if ($lastSigned <= $fileTime) {
                        return $existing;
                    }
                }

                $folderName = preg_replace('/[^A-Za-z0-9\-]/', '_', $folder->tracking_number);
                $prPath = "{$folderName}/generated/PR_{$folder->id}.pdf";

                if (!$secureDisk->exists("{$folderName}/generated")) {
                    $secureDisk->makeDirectory("{$folderName}/generated");
                }

                // Render and save PDF using Spatie templates/purchase-request
                Pdf::view('pdf.templates.purchase-request', compact('folder'))
                    ->save($secureDisk->path($prPath));

                // Sourcing attributes: pull initial author employee ID from folder/creator
                $authorId = $folder->creator?->employee_id ?: ($folder->requested_by_id ?: (auth()->user()->employee_id ?: 1));

                return $folder->attachments()->updateOrCreate(
                    ['attachment_type' => 'SYSTEM_PR'],
                    [
                        'file_path' => $prPath,
                        'original_name' => "PR_{$folder->tracking_number}.pdf",
                        'mime_type' => 'application/pdf',
                        'file_size' => $secureDisk->exists($prPath) ? $secureDisk->size($prPath) : 0,
                        'uploaded_by_employee_id' => $authorId,
                    ]
                );
            });
        } catch (\Exception $e) {
            Log::error('Failed to generate/fetch PR PDF: ' . $e->getMessage(), ['exception' => $e]);

            return back()->with('error', 'Failed to generate PR PDF: ' . $e->getMessage());
        }

        if (!$attachment || !$secureDisk->exists($attachment->file_path)) {
            abort(404, 'The physical asset was not found on the secure storage server.');
        }

        return $secureDisk->response($attachment->file_path, null, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="PR_' . $folder->tracking_number . '.pdf"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    public function viewRfqPdf(ProcurementFolder $folder)
    {
        $folder->refresh();
        $folder->loadMissing(['office.parent', 'prItems', 'creator']);

        $user = auth()->user();

        if (!$folder->canUserPrintRfq($user)) {
            abort(403, 'Only the PR Creator, designated Canvasser, or Procurement Officer may print this Request for Quotation.');
        }

        if (in_array($folder->status, ['DRAFT', 'CANCELLED', 'CANCELLED_BY_USER'], true)) {
            abort(403, 'Printing the Request for Quotation (RFQ) is only available once the Purchase Request has been submitted by the creator.');
        }

        $secureDisk = Storage::disk('secure_procurement');
        $docName = $folder->pr_number ?: $folder->tracking_number;
        $folderName = preg_replace('/[^A-Za-z0-9\-]/', '_', $folder->tracking_number);
        $rfqPath = "{$folderName}/generated/RFQ_{$folder->id}.pdf";

        try {
            if (!$secureDisk->exists("{$folderName}/generated")) {
                $secureDisk->makeDirectory("{$folderName}/generated");
            }

            Pdf::view('pdf.templates.request-for-quotation', compact('folder'))
                ->save($secureDisk->path($rfqPath));

            $authorId = $user->employee_id ?: ($folder->creator?->employee_id ?: ($folder->requested_by_id ?: 1));

            $attachment = $folder->attachments()->updateOrCreate(
                ['attachment_type' => 'SYSTEM_RFQ'],
                [
                    'file_path' => $rfqPath,
                    'original_name' => "RFQ_{$docName}.pdf",
                    'mime_type' => 'application/pdf',
                    'file_size' => $secureDisk->exists($rfqPath) ? $secureDisk->size($rfqPath) : 0,
                    'uploaded_by_employee_id' => $authorId,
                ]
            );
        } catch (\Exception $e) {
            Log::error('Failed to generate/fetch RFQ PDF: ' . $e->getMessage(), ['exception' => $e]);

            return back()->with('error', 'Failed to generate RFQ PDF: ' . $e->getMessage());
        }

        if (!$attachment || !$secureDisk->exists($attachment->file_path)) {
            abort(404, 'The generated RFQ document was not found on the secure storage server.');
        }

        return $secureDisk->response($attachment->file_path, null, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="RFQ_' . $docName . '.pdf"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    public function viewTransmittalPdf(Transmittal $transmittal)
    {
        $user = auth()->user();
        $hasBypassRole = $user->hasAnyRole(['System Admin', 'Procurement Officer', 'CU Admin Officer', 'Budget Officer']);
        $isParticipant = ($user->employee_id && in_array($user->employee_id, [$transmittal->forwarded_by_id, $transmittal->to_employee_id, $transmittal->received_by_id], true))
            || ($transmittal->to_role && $user->hasRole($transmittal->to_role))
            || ($user->office_id && in_array($user->office_id, [$transmittal->from_office_id, $transmittal->to_office_id], true));

        if (!$hasBypassRole && !$isParticipant && (!$user->employee || !$user->employee->isAllowedToSignOrViewDocs())) {
            abort(403, 'Unauthorized access to official transmittal records.');
        }

        $transmittal->load([
            'forwardedBy',
            'receivedBy',
            'toEmployee',
            'items.purchaseOrder.supplier',
            'items.folder.office',
            'items.folder.prItems',
            'folders.office',
            'folders.prItems',
            'folders.attachments',
            'folders.requestedBy',
            'folders.creator.employee',
            'folders.cuStampedBy',
        ]);

        $secureDisk = Storage::disk('secure_procurement');
        $safeNumber = preg_replace('/[^A-Za-z0-9\-]/', '_', $transmittal->transmittal_number);
        $pdfPath = "transmittals/{$safeNumber}.pdf";

        if (!$secureDisk->exists('transmittals')) {
            $secureDisk->makeDirectory('transmittals');
        }

        try {
            Pdf::view('pdf.templates.transmittal', compact('transmittal'))
                ->format('a4')
                ->save($secureDisk->path($pdfPath));
        } catch (\Exception $e) {
            Log::error('Failed to generate Transmittal PDF: ' . $e->getMessage(), ['exception' => $e]);

            return back()->with('error', 'Failed to generate Transmittal PDF: ' . $e->getMessage());
        }

        if (!$secureDisk->exists($pdfPath)) {
            abort(404, 'The transmittal PDF could not be located on storage.');
        }

        return $secureDisk->response($pdfPath, null, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Transmittal_' . $safeNumber . '.pdf"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    public function viewAocPdf(ProcurementFolder $folder)
    {
        $user = auth()->user();

        if (!$folder->canUserManageCanvass($user) && !$user->isOfficerViewer()) {
            abort(403, 'Unauthorized access to this Abstract of Canvass.');
        }

        if (is_null($folder->aoc_signed_at)) {
            abort(403, 'The Abstract of Canvass PDF is available only after it has been finalized and signed by the Regional Canvasser.');
        }

        $folder->load([
            'office.parent',
            'prItems',
            'quotations.supplier',
            'quotations.items',
            'aocSignedBy',
        ]);

        $secureDisk = Storage::disk('secure_procurement');
        $folderDir = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $folder->tracking_number);
        $aocPath = "{$folderDir}/generated/AOC_{$folder->id}.pdf";

        if (!$secureDisk->exists($aocPath)) {
            if (!$secureDisk->exists("{$folderDir}/generated")) {
                $secureDisk->makeDirectory("{$folderDir}/generated");
            }

            Pdf::view('pdf.templates.abstract-of-canvass', ['folder' => $folder])
                ->landscape()
                ->save($secureDisk->path($aocPath));
        }

        $filename = 'AOC_' . preg_replace('/[^A-Za-z0-9\-]/', '_', (string) ($folder->aoc_number ?: $folder->pr_number ?: $folder->tracking_number)) . '.pdf';

        return $secureDisk->response($aocPath, null, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    public function viewPoJoPdf(Request $request, ProcurementFolder $folder)
    {
        $user = auth()->user();

        if (!$user || !$this->canUserViewFolderOrder($user, $folder)) {
            abort(403, 'Unauthorized access to this Purchase Order / Job Order.');
        }

        $folder->load([
            'office.parent',
            'prItems',
            'quotations.supplier',
            'quotations.items',
            'purchaseOrders.supplier',
            'purchaseOrder.supplier',
        ]);

        $poId = $request->query('po');
        $supplierId = $request->query('supplier');

        $po = $poId
            ? $folder->purchaseOrders->firstWhere('id', $poId)
            : ($supplierId
                ? $folder->purchaseOrders->firstWhere('supplier_id', $supplierId)
                : $folder->purchaseOrder);

        if (!$po) {
            abort(404, 'No Purchase Order or Job Order has been generated for this request yet.');
        }

        if ($po->isReserved()) {
            abort(403, "Order {$po->po_number} is currently RESERVED and cannot be printed until the PR & AOC are approved and the order is formally issued.");
        }

        $orderType = strtoupper($po->order_type ?: $folder->order_document_type);
        $secureDisk = Storage::disk('secure_procurement');
        $folderDir = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $folder->tracking_number);
        $safeSup = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $po->supplier_id);
        $pdfPath = $po->pdf_path ?: "{$folderDir}/generated/{$orderType}_{$folder->id}_{$safeSup}.pdf";

        if (!$secureDisk->exists($pdfPath)) {
            if (!$secureDisk->exists("{$folderDir}/generated")) {
                $secureDisk->makeDirectory("{$folderDir}/generated");
            }

            Pdf::view('pdf.templates.purchase-or-job-order', [
                'folder' => $folder,
                'po' => $po,
            ])->format('a4')->save($secureDisk->path($pdfPath));

            if ($po->pdf_path !== $pdfPath) {
                $po->update(['pdf_path' => $pdfPath]);
            }
        }

        $filename = $orderType . '_' . preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $po->po_number) . '.pdf';

        return $secureDisk->response($pdfPath, null, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    public function viewBlankAprPdf(ProcurementFolder $folder)
    {
        $user = auth()->user();

        if (!$folder->canUserManageApr($user) && !$user->isOfficerViewer()) {
            abort(403, 'Unauthorized access to this Agency Procurement Request.');
        }

        $folder->load(['office.parent', 'prItems', 'aprCreatedBy', 'aprMsdSignedBy', 'aprBudgetSignedBy', 'aprRvpSignedBy']);

        $secureDisk = Storage::disk('secure_procurement');
        $folderDir = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $folder->tracking_number);
        if (!$secureDisk->exists("{$folderDir}/generated")) {
            $secureDisk->makeDirectory("{$folderDir}/generated");
        }

        $pdfPath = "{$folderDir}/generated/APR_BLANK_{$folder->id}.pdf";
        Pdf::view('pdf.templates.agency-procurement-request', [
            'folder' => $folder,
            'isBlank' => true,
        ])->format('a4')->save($secureDisk->path($pdfPath));

        $filename = 'APR_BLANK_' . preg_replace('/[^A-Za-z0-9\-]/', '_', (string) ($folder->pr_number ?: $folder->tracking_number)) . '.pdf';

        return $secureDisk->response($pdfPath, null, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    public function viewFinalAprPdf(ProcurementFolder $folder)
    {
        $user = auth()->user();

        if (!$folder->canUserManageApr($user) && !$user->isOfficerViewer()) {
            abort(403, 'Unauthorized access to this Agency Procurement Request.');
        }

        if (!$folder->apr_created_at) {
            abort(404, 'Final Agency Procurement Request has not been generated yet.');
        }

        $folder->load(['office.parent', 'prItems', 'aprCreatedBy', 'aprMsdSignedBy', 'aprBudgetSignedBy', 'aprRvpSignedBy']);

        $secureDisk = Storage::disk('secure_procurement');
        $folderDir = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $folder->tracking_number);
        $pdfPath = "{$folderDir}/generated/APR_{$folder->id}.pdf";

        if (!$secureDisk->exists($pdfPath)) {
            if (!$secureDisk->exists("{$folderDir}/generated")) {
                $secureDisk->makeDirectory("{$folderDir}/generated");
            }
            Pdf::view('pdf.templates.agency-procurement-request', [
                'folder' => $folder,
                'isBlank' => false,
            ])->format('a4')->save($secureDisk->path($pdfPath));
        }

        $filename = 'APR_' . preg_replace('/[^A-Za-z0-9\-]/', '_', (string) ($folder->apr_number ?: $folder->pr_number ?: $folder->tracking_number)) . '.pdf';

        return $secureDisk->response($pdfPath, null, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    public function viewIarPdf(\App\Models\InspectionAcceptanceReport $iar)
    {
        $iar->loadMissing(['folder.office', 'purchaseOrder']);
        $user = auth()->user();
        if (!$user || ($iar->folder && !$this->canUserViewFolderOrder($user, $iar->folder))) {
            abort(403, 'Unauthorized access to this Inspection and Acceptance Report.');
        }

        $secureDisk = Storage::disk('secure_procurement');

        if (!$iar->pdf_path || !$secureDisk->exists($iar->pdf_path)) {
            app(\App\Services\DeliveryAndIarService::class)->generateIarPdf($iar, auth()->user()?->employee_id);
            $iar->refresh();
        }

        if (!$iar->pdf_path || !$secureDisk->exists($iar->pdf_path)) {
            abort(404, 'Inspection and Acceptance Report PDF not found.');
        }

        $filename = 'IAR_' . preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $iar->iar_number) . '.pdf';

        return $secureDisk->response($iar->pdf_path, null, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    protected function canUserViewFolderOrder(\App\Models\User $user, ProcurementFolder $folder): bool
    {
        $gsuHeadId = \App\Services\SignatoryService::getGsuHeadSignatory();
        $hasRegionalSlot = $user->employee_id && \App\Models\SignatoryRegistry::whereNull('office_id')
            ->get()
            ->contains(fn ($reg) => (int) $reg->getActiveSignatoryId() === (int) $user->employee_id);

        if ($user->hasAnyRole([
            'System Admin',
            'Procurement Officer',
            'Regional Canvasser',
            'CU Admin Officer',
            'Budget Officer',
            'Inventory Manager',
            'Inspection Committee Chairman',
            'Inspection Committee Member',
        ]) || ($gsuHeadId && (int) $user->employee_id === (int) $gsuHeadId) || $hasRegionalSlot) {
            return true;
        }

        if ((int) $folder->created_by_id === (int) $user->id) {
            return true;
        }

        $userOfficeId = $user->office_id ?: $user->employee?->office_id;

        return $userOfficeId && (int) $folder->office_id === (int) $userOfficeId;
    }
}
