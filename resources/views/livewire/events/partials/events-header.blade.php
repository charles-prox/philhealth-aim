{{-- Status KPI Filter Strip --}}
<div class="grid grid-cols-2 lg:grid-cols-4 gap-gutter">
    @foreach (['pending', 'processing', 'approved', 'cancelled'] as $key)
        @php
            $meta = $statusMeta[$key];
            $isActive = $statusFilter === $key;
        @endphp
        <button type="button"
                wire:click="setStatusFilter('{{ $key }}')"
                class="text-left bg-white border p-gutter rounded-xl shadow-sm flex items-center gap-4 transition-all hover:border-[#001e40] {{ $isActive ? 'border-[#001e40] ring-2 ring-[#001e40]/15' : 'border-[#c3c6d1]' }}">
            <div class="w-12 h-12 {{ $meta['card_bg'] }} rounded-xl flex items-center justify-center flex-shrink-0">
                <x-icon :name="$meta['icon']" class="{{ $meta['card_icon'] }} text-[26px]" />
            </div>
            <div class="min-w-0 flex-1">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[11px] font-bold text-[#43474f] uppercase tracking-wider truncate">{{ $meta['label'] }}</p>
                    <span class="w-2.5 h-2.5 rounded-full {{ $meta['dot'] }} flex-shrink-0"></span>
                </div>
                <p class="text-2xl font-bold text-[#001e40] mt-0.5">{{ $statusCounts[$key] }}</p>
            </div>
        </button>
    @endforeach
</div>

{{-- Toolbar: Filter Pills + Search --}}
<div class="bg-white border border-[#c3c6d1] rounded-xl p-4 shadow-sm flex flex-wrap items-center justify-between gap-4">
    <div class="inline-flex flex-wrap items-center p-1 bg-[#eeedf2] border border-[#c3c6d1] rounded-lg gap-1">
        <button type="button"
                wire:click="setStatusFilter('all')"
                class="px-3 py-1.5 rounded-md text-xs font-bold transition-all {{ $statusFilter === 'all' ? 'bg-[#001e40] text-white shadow-sm' : 'text-[#43474f] hover:text-[#001e40]' }}">
            All ({{ $statusCounts['all'] }})
        </button>
        @foreach (['pending', 'processing', 'approved', 'cancelled'] as $key)
            @php $meta = $statusMeta[$key]; @endphp
            <button type="button"
                    wire:click="setStatusFilter('{{ $key }}')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-all {{ $statusFilter === $key ? 'bg-[#001e40] text-white shadow-sm' : 'text-[#43474f] hover:text-[#001e40]' }}">
                <span class="w-2 h-2 rounded-full {{ $meta['dot'] }}"></span>
                <span>{{ $meta['label'] }} ({{ $statusCounts[$key] }})</span>
            </button>
        @endforeach
    </div>

    <div class="flex flex-wrap items-center gap-3 w-full sm:w-auto">
        @if ($canFilterOffices)
            <div class="relative w-full sm:w-56">
                <select wire:model.live="officeFilter"
                        class="w-full pl-3 pr-8 py-2 bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg text-sm font-semibold text-[#001e40] focus:bg-white focus:ring-2 focus:ring-[#001e40] focus:border-[#001e40] outline-none transition-all">
                    <option value="all">All Offices</option>
                    @foreach ($offices as $office)
                        <option value="{{ $office->id }}">{{ $office->acronym ? "{$office->acronym} — {$office->name}" : $office->name }}</option>
                    @endforeach
                </select>
            </div>
        @else
            <span class="inline-flex items-center gap-1.5 px-3 py-2 bg-[#eeedf2] border border-[#c3c6d1] rounded-lg text-xs font-bold text-[#001e40]">
                <x-icon name="apartment" class="text-[16px]" />
                <span>{{ $userOfficeLabel }}</span>
            </span>
        @endif

        <div class="relative w-full sm:w-64">
            <x-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-[#43474f] text-[18px]" />
            <input wire:model.live.debounce.300ms="search"
                   type="text"
                   placeholder="Search PR number, purpose, office..."
                   class="w-full pl-9 pr-4 py-2 bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg text-sm focus:bg-white focus:ring-2 focus:ring-[#001e40] focus:border-[#001e40] outline-none transition-all placeholder-[#43474f]/50"/>
        </div>
    </div>
</div>
