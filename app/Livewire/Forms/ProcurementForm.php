<?php

namespace App\Livewire\Forms;

use App\Models\ProcurementFolder;
use Livewire\Attributes\Validate;
use Livewire\Form;

class ProcurementForm extends Form
{
    public string $trackingNumber = '';

    public string $purpose = '';

    public ?int $preparedById = null;

    public ?int $requestedById = null;

    public ?int $recommendedById = null;

    public ?int $approvedById = null;

    public string $procurementCategory = '';

    public string $requestType = 'STANDARD_PROCUREMENT';

    public ?bool $isTiedToEvent = null;

    public ?string $eventDate = null;

    /** @var array<int, string> */
    public array $eventDates = [];

    /**
     * Synchronize single eventDate and multi-date eventDates so both single-date
     * callers and multi-date / range selections stay consistent before validation.
     */
    public function syncEventDates(): void
    {
        if (!$this->isTiedToEvent) {
            $this->eventDate = null;
            $this->eventDates = [];

            return;
        }

        if (!empty($this->eventDates)) {
            $cleaned = array_values(array_unique(array_filter(
                array_map(fn ($d) => is_string($d) ? trim($d) : '', $this->eventDates),
                fn ($d) => $d !== ''
            )));
            sort($cleaned);
            $this->eventDates = $cleaned;
            $this->eventDate = $cleaned[0] ?? null;
        } elseif (!empty($this->eventDate)) {
            $single = trim((string) $this->eventDate);
            $this->eventDate = $single;
            $this->eventDates = [$single];
        }
    }

    /**
     * Validate Step 2 metadata inputs specifically.
     */
    public function validateStepTwo(
        string $validRecommenderIds,
        string $validApproverIds,
        ?string $folderId = null,
        ?string $validRequesterIds = null
    ): void {
        $this->syncEventDates();

        $rules = [
            'trackingNumber' => 'required|string|max:50|unique:procurement_folders,tracking_number,' . ($folderId ?? 'NULL') . ',id',
            'purpose' => 'required|string|max:1000',
            'recommendedById' => 'required|integer|in:' . $validRecommenderIds,
            'approvedById' => 'required|integer|in:' . $validApproverIds,
            'procurementCategory' => 'required|string',
            'requestType' => 'required|string|in:' . implode(',', array_keys(ProcurementFolder::REQUEST_TYPES)),
            'isTiedToEvent' => 'required|boolean',
            'eventDate' => 'required_if:isTiedToEvent,true|nullable|date|after:today',
            'eventDates' => 'required_if:isTiedToEvent,true|array',
            'eventDates.*' => 'required|date|after:today',
        ];

        if ($validRequesterIds !== null && $validRequesterIds !== '') {
            $rules['requestedById'] = 'required|integer|in:' . $validRequesterIds . '|different:recommendedById|different:approvedById';
            $rules['preparedById'] = 'nullable|integer|in:' . $validRequesterIds;
        }

        $this->validate($rules, [
            'preparedById.in' => 'The selected Prepared By employee must belong to your office.',
            'requestedById.required' => 'Please select the requesting officer (Requested By).',
            'requestedById.in' => 'The selected Requested By employee must belong to your office.',
            'requestedById.different' => 'The Requested By employee cannot be the same as the Recommending or Approving Officer.',
            'recommendedById.in' => 'The selected recommending officer is not an authorized signatory for this PR.',
            'approvedById.in' => 'The selected approving officer is not an authorized signatory for this PR.',
            'procurementCategory.required' => 'Please select a procurement category.',
            'requestType.required' => 'Please select the type of request for this Purchase Request.',
            'requestType.in' => 'The selected type of request is invalid.',
            'eventDate.required_if' => 'Because this request is tied to an event, please specify at least one event date.',
            'eventDate.after' => 'Every selected event date must be a future date (after today).',
            'eventDates.required_if' => 'Because this request is tied to an event, please specify at least one event date.',
            'eventDates.*.date' => 'One or more selected event dates are invalid.',
            'eventDates.*.after' => 'Every selected event date must be a future date (after today).',
        ]);
    }

    /**
     * Validate the entire form at final compilation step.
     */
    public function validateFinal(
        string $validRecommenderIds,
        string $validApproverIds,
        ?string $folderId = null,
        ?string $validRequesterIds = null
    ): void {
        $this->validateStepTwo($validRecommenderIds, $validApproverIds, $folderId, $validRequesterIds);
    }
}
