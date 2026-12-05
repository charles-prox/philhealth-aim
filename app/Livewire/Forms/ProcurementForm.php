<?php

namespace App\Livewire\Forms;

use App\Models\ProcurementFolder;
use Livewire\Attributes\Validate;
use Livewire\Form;

class ProcurementForm extends Form
{
    public string $trackingNumber = '';

    public string $purpose = '';

    public ?int $recommendedById = null;

    public ?int $approvedById = null;

    public string $procurementCategory = '';

    public string $requestType = 'STANDARD_PROCUREMENT';

    public ?bool $isTiedToEvent = null;

    public ?string $eventDate = null;

    /**
     * Validate Step 2 metadata inputs specifically.
     */
    public function validateStepTwo(string $validRecommenderIds, string $validApproverIds, ?string $folderId = null): void
    {
        $this->validate([
            'trackingNumber' => 'required|string|max:50|unique:procurement_folders,tracking_number,' . ($folderId ?? 'NULL') . ',id',
            'purpose' => 'required|string|max:1000',
            'recommendedById' => 'required|integer|in:' . $validRecommenderIds,
            'approvedById' => 'required|integer|in:' . $validApproverIds,
            'procurementCategory' => 'required|string',
            'requestType' => 'required|string|in:' . implode(',', array_keys(ProcurementFolder::REQUEST_TYPES)),
            'isTiedToEvent' => 'required|boolean',
            'eventDate' => 'required_if:isTiedToEvent,true|nullable|date|after:today',
        ], [
            'recommendedById.in' => 'The selected recommending officer is not an authorized signatory for this PR.',
            'approvedById.in' => 'The selected approving officer is not an authorized signatory for this PR.',
            'procurementCategory.required' => 'Please select a procurement category.',
            'requestType.required' => 'Please select the type of request for this Purchase Request.',
            'requestType.in' => 'The selected type of request is invalid.',
            'eventDate.required_if' => 'Because this request is tied to an event, please specify the date of the event.',
            'eventDate.after' => 'The event date must be a future date (after today).',
        ]);
    }

    /**
     * Validate the entire form at final compilation step.
     */
    public function validateFinal(string $validRecommenderIds, string $validApproverIds, ?string $folderId = null): void
    {
        $this->validateStepTwo($validRecommenderIds, $validApproverIds, $folderId);
    }
}
