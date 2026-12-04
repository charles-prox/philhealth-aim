<?php

namespace App\Livewire\Events;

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

    public string $search = '';

    public ?string $selectedDate = null;

    public ?string $selectedEventId = null;

    public function mount(): void
    {
        $now = now();
        $this->year = (int) $now->year;
        $this->month = (int) $now->month;
        $this->selectedDate = $now->toDateString();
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
        $monthLabel = Carbon::create($this->year, $this->month, 1)->format('F Y');
        $events = $service->getMonthEvents($user, $this->year, $this->month, $this->statusFilter, $this->search);
        $calendarDays = $service->buildCalendarGrid($this->year, $this->month, $events);
        $statusCounts = $service->getMonthStatusCounts($user, $this->year, $this->month);

        $selectedDayEvents = $this->selectedDate
            ? $events->filter(fn (array $e) => $this->selectedDate >= $e['start_date'] && $this->selectedDate <= $e['end_date'])->values()
            : collect();

        $monthStartStr = Carbon::create($this->year, $this->month, 1)->toDateString();
        $monthEndStr = Carbon::create($this->year, $this->month, 1)->endOfMonth()->toDateString();
        $monthEvents = $events->filter(fn (array $e) => $e['start_date'] <= $monthEndStr && $e['end_date'] >= $monthStartStr)->values();

        $activeEvent = $this->selectedEventId
            ? $service->getEventDetail($user, $this->selectedEventId)
            : null;

        return view('livewire.events.events-portal', [
            'monthLabel' => $monthLabel,
            'calendarDays' => $calendarDays,
            'statusCounts' => $statusCounts,
            'statusMeta' => EventCalendarService::STATUS_META,
            'selectedDayEvents' => $selectedDayEvents,
            'monthEvents' => $monthEvents,
            'activeEvent' => $activeEvent,
            'registryRoute' => $user->hasAnyRole(['Admin', 'Procurement Officer']) ? 'procurement.admin' : 'procurement.portal',
        ]);
    }
}
