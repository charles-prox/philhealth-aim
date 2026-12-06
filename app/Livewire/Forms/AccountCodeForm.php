<?php

namespace App\Livewire\Forms;

use App\Models\AccountCode;
use Illuminate\Validation\Rule;
use Livewire\Form;

class AccountCodeForm extends Form
{
    public ?int $accountId = null;

    public string $account_code = '';

    public string $account_name = '';

    public string $account_group = 'MOOE';

    /** @var array<int, int> */
    public array $active_years = [];

    public string $customYear = '';

    public bool $is_active = true;

    public string $description = '';

    public function rules(): array
    {
        return [
            'account_code' => [
                'required',
                'string',
                'max:32',
                Rule::unique('account_codes', 'account_code')->ignore($this->accountId),
            ],
            'account_name' => 'required|string|min:2|max:255',
            'account_group' => ['required', Rule::in(array_keys(AccountCode::ACCOUNT_GROUPS))],
            'active_years' => 'required|array|min:1',
            'active_years.*' => 'integer|min:2000|max:2100',
            'is_active' => 'boolean',
            'description' => 'nullable|string|max:1000',
        ];
    }

    public function messages(): array
    {
        return [
            'account_code.required' => 'Please enter the official account code.',
            'account_code.unique' => 'This account code already exists in the registry.',
            'account_name.required' => 'Please enter the account name.',
            'active_years.required' => 'Assign at least one active fiscal year for this account.',
            'active_years.min' => 'Assign at least one active fiscal year for this account.',
        ];
    }

    public function loadFromModel(AccountCode $account): void
    {
        $this->accountId = $account->id;
        $this->account_code = $account->account_code;
        $this->account_name = $account->account_name;
        $this->account_group = $account->account_group;
        $this->active_years = array_values(array_map('intval', $account->active_years ?? []));
        $this->is_active = (bool) $account->is_active;
        $this->description = (string) ($account->description ?? '');
        $this->customYear = '';
    }

    public function toggleYear(int $year): void
    {
        $years = array_map('intval', $this->active_years);
        if (in_array($year, $years, true)) {
            $years = array_values(array_diff($years, [$year]));
        } else {
            $years[] = $year;
            sort($years);
        }
        $this->active_years = $years;
    }

    public function addCustomYear(): void
    {
        $year = (int) trim($this->customYear);
        if ($year < 2000 || $year > 2100) {
            $this->addError('customYear', 'Enter a valid 4-digit year (e.g. 2027).');

            return;
        }

        $this->resetErrorBag('customYear');
        $years = array_map('intval', $this->active_years);
        if (!in_array($year, $years, true)) {
            $years[] = $year;
            sort($years);
            $this->active_years = $years;
        }
        $this->customYear = '';
    }

    public function payload(): array
    {
        return [
            'account_code' => strtoupper(trim($this->account_code)),
            'account_name' => trim($this->account_name),
            'account_group' => $this->account_group,
            'active_years' => array_values(array_unique(array_map('intval', $this->active_years))),
            'is_active' => $this->is_active,
            'description' => trim($this->description) !== '' ? trim($this->description) : null,
        ];
    }
}
