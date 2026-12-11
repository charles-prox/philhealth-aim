        @php
            $incomingTrmCount = (int) ($actionableTransmittals['incoming'] ?? 0);
            $forwardTrmCount = (int) ($actionableTransmittals['forward'] ?? 0);
        @endphp

        {{-- Personal & Office Admin Designate KPI Strip --}}
        <div class="grid grid-cols-2 md:grid-cols-4 gap-gutter">
            <div class="bg-white border border-[#c3c6d1] p-gutter rounded-xl shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start mb-3">
                    <span class="text-[12px] font-bold text-[#43474f] uppercase tracking-wider">My Draft PRs</span>
                    <div class="w-9 h-9 bg-[#eeedf2] rounded-xl flex items-center justify-center">
                        <x-icon name="edit_note" class="text-[#001e40] text-[20px]" />
                    </div>
                </div>
                <p class="text-3xl font-bold {{ $myDraftCount > 0 ? 'text-[#001e40]' : 'text-[#c3c6d1]' }}">{{ number_format($myDraftCount) }}</p>
                <p class="text-[11px] text-[#43474f] mt-2 uppercase tracking-wider font-bold">
                    {{ $myDraftCount > 0 ? 'Ready to Complete & Sign' : 'No Open Drafts' }}
                </p>
            </div>

            <div class="bg-white border border-[#c3c6d1] p-gutter rounded-xl shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start mb-3">
                    <span class="text-[12px] font-bold text-[#43474f] uppercase tracking-wider">In-Progress PRs</span>
                    <div class="w-9 h-9 bg-[#d5e3ff]/60 rounded-xl flex items-center justify-center">
                        <x-icon name="pending_actions" class="text-[#1f477b] text-[20px]" />
                    </div>
                </div>
                <p class="text-3xl font-bold {{ $myInProgressCount > 0 ? 'text-[#001e40]' : 'text-[#c3c6d1]' }}">{{ number_format($myInProgressCount) }}</p>
                <p class="text-[11px] text-[#43474f] mt-2 uppercase tracking-wider font-bold">
                    {{ $forwardTrmCount > 0 ? "{$forwardTrmCount} ready for transmittal" : 'Under Routing & Review' }}
                </p>
            </div>

            <div class="bg-white border border-[#c3c6d1] p-gutter rounded-xl shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start mb-3">
                    <span class="text-[12px] font-bold text-[#43474f] uppercase tracking-wider">Needs Attention</span>
                    <div class="w-9 h-9 bg-amber-50 rounded-xl flex items-center justify-center">
                        <x-icon name="assignment_return" class="text-amber-700 text-[20px]" />
                    </div>
                </div>
                <p class="text-3xl font-bold {{ ($myReturnedCount + $forwardTrmCount) > 0 ? 'text-[#ba1a1a]' : 'text-[#c3c6d1]' }}">
                    {{ number_format($myReturnedCount + $forwardTrmCount) }}
                </p>
                <p class="text-[11px] text-[#43474f] mt-2 uppercase tracking-wider font-bold">
                    {{ $myReturnedCount }} Returned · {{ $forwardTrmCount }} To Forward
                </p>
            </div>

            <div class="bg-[#001e40] border border-[#003366] p-gutter rounded-xl shadow-lg flex flex-col justify-between">
                <div class="flex justify-between items-start mb-3">
                    <span class="text-[12px] font-bold text-[#a7c8ff] uppercase tracking-wider">Approved PRs</span>
                    <x-icon name="task_alt" class="text-[#a7c8ff] text-[20px]" />
                </div>
                <p class="text-3xl font-bold text-[#a7c8ff]">{{ number_format($myApprovedCount) }}</p>
                <p class="text-[10px] text-[#a7c8ff]/80 mt-2 uppercase tracking-wider font-bold truncate" title="{{ $userOfficeName }}">
                    {{ $userOfficeName }}
                </p>
            </div>
        </div>

        {{-- Main Admin Designate Workspace: Personal & Office PR Tracker + Office Quick Actions --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-gutter items-start">
            <div class="lg:col-span-2 bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
                <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex flex-wrap justify-between items-center gap-3">
                    <div>
                        <h3 class="font-bold text-[#001e40] text-lg">My &amp; Office Purchase Requests</h3>
                        <p class="text-xs text-[#43474f] mt-0.5">Track your PRs and submitted requests from {{ $userOfficeName }}.</p>
                    </div>
                    <a href="{{ route('procurement.portal') }}" wire:navigate class="text-[12px] font-bold text-[#001e40] hover:underline flex items-center gap-1">
                        Open Procurement Portal <x-icon name="arrow_forward" class="text-[16px]" />
                    </a>
                </div>
                <div class="overflow-x-auto custom-scrollbar">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Ref No.</th>
                                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Purpose</th>
                                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Amount</th>
                                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                            @forelse($officeRecentFolders as $folder)
                                <tr class="hover:bg-[#f4f3f8] transition-colors">
                                    <td class="p-table-cell-padding font-mono font-bold text-[#001e40] whitespace-nowrap">
                                        {{ $folder->pr_number ?: $folder->tracking_number }}
                                    </td>
                                    <td class="p-table-cell-padding text-[#1a1c1f] max-w-xs truncate">
                                        {{ $folder->overall_purpose ?: ($folder->project_title ?: '—') }}
                                    </td>
                                    <td class="p-table-cell-padding text-right font-bold text-[#1a1c1f] whitespace-nowrap">
                                        ₱{{ number_format($folder->prItems->sum('estimated_total_cost'), 2) }}
                                    </td>
                                    <td class="p-table-cell-padding text-center whitespace-nowrap">
                                        <span class="px-2.5 py-0.5 bg-[#eeedf2] text-[#001e40] text-[10px] font-bold rounded-full uppercase">
                                            {{ $folder->status_label }}
                                        </span>
                                        @if($folder->status_subtext)
                                            <div class="text-[10px] text-[#43474f] mt-1 leading-tight">{{ $folder->status_subtext }}</div>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-6 py-16 text-center">
                                        <div class="flex flex-col items-center gap-2 text-[#43474f]/70">
                                            <x-icon name="receipt_long" class="text-[44px] text-[#c3c6d1]" />
                                            <p class="font-bold text-[#001e40]">No Purchase Requests Yet</p>
                                            <p class="text-xs max-w-xs">Start a new Purchase Request in the Procurement Portal to track its progress here.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Right Column: My Office Workspace Links --}}
            <div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm p-gutter flex flex-col gap-3">
                <h3 class="font-bold text-[#001e40] text-lg mb-1">My Office Workspace</h3>
                @foreach([
                    ['icon' => 'shopping_cart',  'label' => 'Procurement Portal',  'sub' => $myDraftCount > 0 ? "{$myDraftCount} drafts · {$myInProgressCount} active" : ($myInProgressCount > 0 ? "{$myInProgressCount} in-progress PRs" : 'Create & manage office PRs'), 'route' => 'procurement.portal', 'color' => 'bg-[#d5e3ff] text-[#001b3c]'],
                    ['icon' => 'move_to_inbox',  'label' => 'Transmittals',        'sub' => ($forwardTrmCount + $incomingTrmCount) > 0 ? "{$incomingTrmCount} incoming · {$forwardTrmCount} to forward" : 'Forward signed PRs & track slips', 'route' => 'transmittals.index', 'color' => 'bg-blue-50 text-[#001e40]'],
                    ['icon' => 'calendar_month', 'label' => 'Office Events',       'sub' => $eventPrCount > 0 ? number_format($eventPrCount) . ' upcoming office events' : 'Event schedule for ' . $userOfficeName, 'route' => 'events', 'color' => 'bg-amber-50 text-amber-800'],
                ] as $module)
                    <a href="{{ route($module['route']) }}" wire:navigate
                       class="flex items-center gap-4 p-3 rounded-xl border border-transparent hover:border-[#c3c6d1] hover:bg-[#f9f9fe] transition-all group">
                        <div class="w-10 h-10 {{ $module['color'] }} rounded-xl flex items-center justify-center flex-shrink-0">
                            <x-icon :name="$module['icon']" class="text-[20px]" />
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-bold text-[#001e40]">{{ $module['label'] }}</p>
                            <p class="text-[11px] text-[#43474f] font-medium truncate">{{ $module['sub'] }}</p>
                        </div>
                        <x-icon name="arrow_forward_ios" class="text-[18px] text-[#c3c6d1] group-hover:text-[#001e40] transition-colors" />
                    </a>
                @endforeach
            </div>
        </div>
