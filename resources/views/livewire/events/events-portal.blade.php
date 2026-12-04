<div class="p-container-padding bg-background flex flex-col gap-6">
    @section('header_title', 'Events')

    @include('livewire.events.partials.events-header')

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        <div class="xl:col-span-9">
            @include('livewire.events.partials.events-calendar-grid')
        </div>

        <div class="xl:col-span-3">
            @include('livewire.events.partials.events-agenda-sidebar')
        </div>
    </div>

    @include('livewire.events.partials.events-detail-modal')
</div>
