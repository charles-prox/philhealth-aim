<?php

namespace App\Livewire\Events;

use App\Models\Holiday;
use App\Models\Office;
use App\Services\EventCalendarService;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class EventsPortal extends Component
{
    public int $year;

    public int $month;

    public string $statusFilter = 'all';

    public string $officeFilter = 'all';

    public string $search = '';

    public ?string $selectedDate = null;

    public ?string $selectedEventId = null;

    // Holiday Management Modal (System Admin only)
    public bool $showHolidayModal = false;

    public string $holidayDate = '';

    public string $holidayName = '';

    public string $holidayType = 'REGULAR';

    public function mount(): void
    {
        $now = now();
        $user = auth()->user();
        $this->year = (int) $now->year;
        $this->month = (int) $now->month;
        $this->selectedDate = $now->toDateString();
        $this->officeFilter = $user?->office_id ? (string) $user->office_id : 'all';
    }

    public function previousMonth(): void
    {
        $date = Carbon::create($this->year, $this->month, 1)->subMonth();
        $this->year = (int) $date->year;
        $this->month = (int) $date->month;
        $this->selectedDate = null;
    }

    public function nextMonth(): void
    {
        $date = Carbon::create($this->year, $this->month, 1)->addMonth();
        $this->year = (int) $date->year;
        $this->month = (int) $date->month;
        $this->selectedDate = null;
    }

    public function goToToday(): void
    {
        $now = now();
        $this->year = (int) $now->year;
        $this->month = (int) $now->month;
        $this->selectedDate = $now->toDateString();
    }

    public function setStatusFilter(string $status): void
    {
        $allowed = ['all', 'pending', 'processing', 'approved', 'cancelled'];
        if (!in_array($status, $allowed, true)) {
            return;
        }
        $this->statusFilter = ($this->statusFilter === $status && $status !== 'all') ? 'all' : $status;
    }

    public function selectDate(string $date): void
    {
        $this->selectedDate = $date;
    }

    public function openEventDetail(string $folderId): void
    {
        $this->selectedEventId = $folderId;
    }

    public function closeEventDetail(): void
    {
        $this->selectedEventId = null;
    }

    public function openHolidayModal(?string $date = null): void
    {
        if (!auth()->user()?->hasRole('System Admin')) {
            abort(403, 'Only System Administrators may manage holidays.');
        }

        $this->resetValidation();
        $this->holidayDate = $date ?: ($this->selectedDate ?: now()->toDateString());
        $this->holidayName = '';
        $this->holidayType = 'REGULAR';
        $this->showHolidayModal = true;
    }

    public function closeHolidayModal(): void
    {
        $this->showHolidayModal = false;
        $this->resetValidation();
    }

    public function saveHoliday(): void
    {
        if (!auth()->user()?->hasRole('System Admin')) {
            abort(403, 'Only System Administrators may manage holidays.');
        }

        $this->validate([
            'holidayDate' => 'required|date',
            'holidayName' => 'required|string|max:150',
            'holidayType' => 'required|in:REGULAR,SPECIAL_NON_WORKING',
        ], [
            'holidayDate.required' => 'Holiday date is required.',
            'holidayName.required' => 'Holiday name is required.',
        ]);

        Holiday::updateOrCreate(
            ['date' => $this->holidayDate],
            [
                'name' => trim($this->holidayName),
                'type' => $this->holidayType,
                'created_by_id' => auth()->id(),
            ]
        );

        $this->holidayName = '';
        $this->dispatch('toast', type: 'success', message: 'Holiday saved. Working-day aging will exclude this date.');
    }

    public function deleteHoliday(int $holidayId): void
    {
        if (!auth()->user()?->hasRole('System Admin')) {
            abort(403, 'Only System Administrators may manage holidays.');
        }

        Holiday::whereKey($holidayId)->delete();
        $this->dispatch('toast', type: 'info', message: 'Holiday removed from calendar.');
    }

    public function render(EventCalendarService $service)
    {
        $user = auth()->user();
        $canFilterOffices = $user->canFilterByAllOffices();
        $effectiveOfficeFilter = $canFilterOffices
            ? $this->officeFilter
            : ($user->office_id ? (string) $user->office_id : 'all');

        $monthLabel = Carbon::create($this->year, $this->month, 1)->format('F Y');
        $events = $service->getMonthEvents($user, $this->year, $this->month, $this->statusFilter, $this->search, $effectiveOfficeFilter);
        $calendarDays = $service->buildCalendarGrid($this->year, $this->month, $events);
        $statusCounts = $service->getMonthStatusCounts($user, $this->year, $this->month, $effectiveOfficeFilter);

        $selectedDayEvents = $this->selectedDate
            ? $events->filter(fn (array $e) => !empty($e['event_dates'])
                ? in_array($this->selectedDate, $e['event_dates'], true)
                : ($this->selectedDate >= $e['start_date'] && $this->selectedDate <= $e['end_date']))->values()
            : collect();

        $monthStartStr = Carbon::create($this->year, $this->month, 1)->toDateString();
        $monthEndStr = Carbon::create($this->year, $this->month, 1)->endOfMonth()->toDateString();
        $monthEvents = $events->filter(function (array $e) use ($monthStartStr, $monthEndStr) {
            if (!empty($e['event_dates'])) {
                foreach ($e['event_dates'] as $d) {
                    if ($d >= $monthStartStr && $d <= $monthEndStr) {
                        return true;
                    }
                }

                return false;
            }

            return $e['start_date'] <= $monthEndStr && $e['end_date'] >= $monthStartStr;
        })->values();

        $activeEvent = $this->selectedEventId
            ? $service->getEventDetail($user, $this->selectedEventId)
            : null;

        $offices = $canFilterOffices
            ? Office::orderBy('name')->get(['id', 'name', 'acronym'])
            : collect();

        // Holidays plotted across the visible calendar grid and for the selected year
        $gridStart = $calendarDays[0]['date'] ?? $monthStartStr;
        $gridEnd = $calendarDays[count($calendarDays) - 1]['date'] ?? $monthEndStr;
        $holidaysByDate = Holiday::whereBetween('date', [$gridStart, $gridEnd])
            ->orderBy('date')
            ->get()
            ->keyBy(fn (Holiday $h) => $h->date->format('Y-m-d'));

        $yearHolidays = $user->hasRole('System Admin')
            ? Holiday::whereYear('date', $this->year)->orderBy('date')->get()
            : collect();

        return view('livewire.events.events-portal', [
            'monthLabel' => $monthLabel,
            'calendarDays' => $calendarDays,
            'statusCounts' => $statusCounts,
            'statusMeta' => EventCalendarService::STATUS_META,
            'selectedDayEvents' => $selectedDayEvents,
            'monthEvents' => $monthEvents,
            'activeEvent' => $activeEvent,
            'offices' => $offices,
            'canFilterOffices' => $canFilterOffices,
            'isSystemAdmin' => $user->hasRole('System Admin'),
            'holidaysByDate' => $holidaysByDate,
            'yearHolidays' => $yearHolidays,
            'userOfficeLabel' => $user->office?->acronym ?? $user->office?->name ?? $user->employee?->office_division ?? 'My Office',
            'registryRoute' => $user->hasAnyRole(['System Admin', 'Procurement Officer']) ? 'procurement.admin' : 'procurement.portal',
        ]);
    }
}
