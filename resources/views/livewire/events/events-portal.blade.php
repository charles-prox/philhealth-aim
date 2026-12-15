<div class="p-container-padding bg-background flex flex-col gap-6">
    @section('header_title', 'Events')

    @include('livewire.events.partials.events-header')

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        <div class="xl:col-span-9">
            <x-skeleton variant="calendar" wire:loading wire:target="previousMonth,nextMonth,goToToday,statusFilter,officeFilter,search" />
            <div wire:loading.remove wire:target="previousMonth,nextMonth,goToToday,statusFilter,officeFilter,search">
                @include('livewire.events.partials.events-calendar-grid')
            </div>
        </div>

        <div class="xl:col-span-3">
            <x-skeleton variant="list" :rows="4" wire:loading wire:target="previousMonth,nextMonth,goToToday,statusFilter,officeFilter,search,selectDate" />
            <div wire:loading.remove wire:target="previousMonth,nextMonth,goToToday,statusFilter,officeFilter,search,selectDate">
                @include('livewire.events.partials.events-agenda-sidebar')
            </div>
        </div>
    </div>

    @include('livewire.events.partials.events-detail-modal')
    @include('livewire.events.partials.events-holiday-modal')
</div>
