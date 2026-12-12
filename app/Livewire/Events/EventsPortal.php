<?php

namespace App\Livewire\Events;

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
            'userOfficeLabel' => $user->office?->acronym ?? $user->office?->name ?? $user->employee?->office_division ?? 'My Office',
            'registryRoute' => $user->hasAnyRole(['System Admin', 'Procurement Officer']) ? 'procurement.admin' : 'procurement.portal',
        ]);
    }
}
