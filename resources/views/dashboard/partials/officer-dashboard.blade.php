        @php
            $totalPendingAction = $myPendingTasksCount + $gsuPendingCount + $cuPendingCount;
            $incomingTrmCount = (int) ($actionableTransmittals['incoming'] ?? 0);
            $forwardTrmCount = (int) ($actionableTransmittals['forward'] ?? 0);
            $isSignatoryOfficer = auth()->user()->employee_id && \App\Models\SignatoryRegistry::isEmployeeSignatory(auth()->user()->employee_id);
        @endphp

        {{-- Personal & Office Officer KPI Strip --}}
        <div class="grid grid-cols-2 md:grid-cols-4 gap-gutter">
            <div class="bg-white border border-[#c3c6d1] p-gutter rounded-xl shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start mb-3">
                    <span class="text-[12px] font-bold text-[#43474f] uppercase tracking-wider">Pending My Review</span>
                    <div class="w-9 h-9 bg-amber-50 rounded-xl flex items-center justify-center">
                        <x-icon name="pending_actions" class="text-amber-700 text-[20px]" />
                    </div>
                </div>
                <p class="text-3xl font-bold {{ $totalPendingAction > 0 ? 'text-[#001e40]' : 'text-[#c3c6d1]' }}">
                    {{ $totalPendingAction > 0 ? number_format($totalPendingAction) : '0' }}
                </p>
                <p class="text-[11px] text-[#43474f] mt-2 uppercase tracking-wider font-bold">
                    @if($gsuPendingCount > 0)
                        {{ $gsuPendingCount }} GSU · {{ $myPendingTasksCount }} Approvals
                    @elseif($cuPendingCount > 0)
                        {{ $cuPendingCount }} CU Stamp · {{ $myPendingTasksCount }} Approvals
                    @else
                        {{ $mySignedCount > 0 ? number_format($mySignedCount) . ' signed to date' : 'Assigned Review Queue' }}
                    @endif
                </p>
            </div>

            <div class="bg-white border border-[#c3c6d1] p-gutter rounded-xl shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start mb-3">
                    <span class="text-[12px] font-bold text-[#43474f] uppercase tracking-wider">Incoming Transmittals</span>
                    <div class="w-9 h-9 bg-[#d5e3ff]/60 rounded-xl flex items-center justify-center">
                        <x-icon name="move_to_inbox" class="text-[#1f477b] text-[20px]" />
                    </div>
                </div>
                <p class="text-3xl font-bold {{ $incomingTrmCount > 0 ? 'text-[#001e40]' : 'text-[#c3c6d1]' }}">
                    {{ number_format($incomingTrmCount) }}
                </p>
                <p class="text-[11px] text-[#43474f] mt-2 uppercase tracking-wider font-bold">
                    {{ $incomingTrmCount > 0 ? 'Awaiting Receipt Checklist' : 'All Receipts Cleared' }}
                </p>
            </div>

            <div class="bg-white border border-[#c3c6d1] p-gutter rounded-xl shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start mb-3">
                    <span class="text-[12px] font-bold text-[#43474f] uppercase tracking-wider">Ready to Forward</span>
                    <div class="w-9 h-9 bg-emerald-50 rounded-xl flex items-center justify-center">
                        <x-icon name="send" class="text-emerald-700 text-[20px]" />
                    </div>
                </div>
                <p class="text-3xl font-bold {{ $forwardTrmCount > 0 ? 'text-emerald-700' : 'text-[#c3c6d1]' }}">
                    {{ number_format($forwardTrmCount) }}
                </p>
                <p class="text-[11px] text-[#43474f] mt-2 uppercase tracking-wider font-bold">
                    {{ $forwardTrmCount > 0 ? 'Signed · Pending Transmittal' : 'No Pending Forwards' }}
                </p>
            </div>

            <div class="bg-[#001e40] border border-[#003366] p-gutter rounded-xl shadow-lg flex flex-col justify-between">
                <div class="flex justify-between items-start mb-3">
                    <span class="text-[12px] font-bold text-[#a7c8ff] uppercase tracking-wider">My Office Active PRs</span>
                    <x-icon name="apartment" class="text-[#a7c8ff] text-[20px]" />
                </div>
                <p class="text-3xl font-bold text-[#a7c8ff]">{{ number_format($myOfficeActivePrCount) }}</p>
                <p class="text-[10px] text-[#a7c8ff]/80 mt-2 uppercase tracking-wider font-bold truncate" title="{{ $userOfficeName }}">
                    {{ $userOfficeName }}
                </p>
            </div>
        </div>

        {{-- Main Officer Workspace Split: Personal Queue & Office Activity (Left) + Desk Links (Right) --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-gutter items-start">
            <div class="lg:col-span-2 flex flex-col gap-6">
                {{-- Personal Pending Action Queue --}}
                <div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
                    <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex flex-wrap justify-between items-center gap-3">
                        <div>
                            <h3 class="font-bold text-[#001e40] text-lg">My Pending Action Queue</h3>
                            <p class="text-xs text-[#43474f] mt-0.5">Purchase Requests currently routed to you for review and signature.</p>
                        </div>
                        @if ($isSignatoryOfficer)
                            <a href="{{ route('admin.unified-desk') }}" wire:navigate class="text-[12px] font-bold text-[#001e40] hover:underline flex items-center gap-1">
                                Open Approval Desk <x-icon name="arrow_forward" class="text-[16px]" />
                            </a>
                        @else
                            <a href="{{ route('procurement.portal', ['create' => 1]) }}" wire:navigate class="text-[12px] font-bold text-[#001e40] hover:underline flex items-center gap-1">
                                New PR <x-icon name="add" class="text-[16px]" />
                            </a>
                        @endif
                    </div>
                    <div class="divide-y divide-[#eeedf2]">
                        @forelse($myPendingTasks as $task)
                            @php
                                $doc = $task->document;
                                $isReceived = $task->isReceived();
                            @endphp
                            <div class="p-4 hover:bg-[#f4f3f8] transition-colors flex flex-wrap items-center justify-between gap-3">
                                <div class="min-w-0 flex-1 space-y-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-mono font-bold text-xs text-[#001e40]">
                                            {{ $doc?->pr_number ?: $task->tracking_number }}
                                        </span>
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $isReceived ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                            {{ $isReceived ? 'Received · Ready to Sign' : 'Receive on Transmittals First' }}
                                        </span>
                                    </div>
                                    <p class="text-xs font-semibold text-[#1a1c1f] truncate">
                                        {{ $doc?->overall_purpose ?: 'Purchase Request for Review' }}
                                    </p>
                                    <p class="text-[11px] text-[#43474f]">
                                        {{ $doc?->office?->acronym ?? $task->originating_office }} · Submitted {{ $task->created_at?->format('M d, Y') }}
                                    </p>
                                </div>
                                @if($isReceived)
                                    <a href="{{ route('admin.document-workspace', $task->id) }}" wire:navigate
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#001e40] hover:bg-[#003272] text-white text-xs font-bold transition-all">
                                        <x-icon name="rate_review" class="text-[15px]" />
                                        <span>Review</span>
                                    </a>
                                @else
                                    <a href="{{ route('transmittals.index', ['tab' => 'incoming']) }}" wire:navigate
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-[#c3c6d1] bg-white hover:bg-[#eeedf2] text-[#001e40] text-xs font-bold transition-all">
                                        <x-icon name="move_to_inbox" class="text-[15px]" />
                                        <span>Receive</span>
                                    </a>
                                @endif
                            </div>
                        @empty
                            <div class="px-6 py-10 text-center flex flex-col items-center gap-2 text-[#43474f]/70">
                                <x-icon name="done_all" class="text-[38px] text-[#c3c6d1]" />
                                <p class="font-bold text-sm text-[#001e40]">No Pending Approval Tasks</p>
                                <p class="text-xs max-w-xs">You have no documents waiting for your signature right now.</p>
                            </div>
                        @endforelse
                    </div>
                </div>

                {{-- My Office Purchase Requests --}}
                <div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
                    <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex flex-wrap justify-between items-center gap-3">
                        <div>
                            <h3 class="font-bold text-[#001e40] text-lg">My Office Requests</h3>
                            <p class="text-xs text-[#43474f] mt-0.5">Recent Purchase Requests originating from {{ $userOfficeName }}.</p>
                        </div>
                        <a href="{{ route('procurement') }}" wire:navigate class="text-[12px] font-bold text-[#001e40] hover:underline flex items-center gap-1">
                            View Procurement <x-icon name="arrow_forward" class="text-[16px]" />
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
                                @forelse($myOfficeRecentFolders as $folder)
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
                                        <td colspan="4" class="px-6 py-12 text-center">
                                            <div class="flex flex-col items-center gap-2 text-[#43474f]/70">
                                                <x-icon name="receipt_long" class="text-[36px] text-[#c3c6d1]" />
                                                <p class="font-bold text-xs text-[#001e40]">No Requests From Your Office Yet</p>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Right Column: Officer Workspace & Quick Actions --}}
            <div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm p-gutter flex flex-col gap-3">
                <h3 class="font-bold text-[#001e40] text-lg mb-1">My Officer Desk</h3>
                @php
                    $officerLinks = [
                        ['icon' => 'move_to_inbox',   'label' => 'Transmittals',        'sub' => $incomingTrmCount > 0 ? "{$incomingTrmCount} incoming · {$forwardTrmCount} to forward" : ($forwardTrmCount > 0 ? "{$forwardTrmCount} ready to forward" : 'Receive & forward packages'), 'route' => 'transmittals.index', 'color' => 'bg-blue-50 text-[#001e40]'],
                    ];
                    if ($isSignatoryOfficer) {
                        $officerLinks[] = ['icon' => 'fact_check', 'label' => 'Approval Desk', 'sub' => $myPendingTasksCount > 0 ? "{$myPendingTasksCount} awaiting your signature" : 'Review & sign routed documents', 'route' => 'admin.unified-desk', 'color' => 'bg-amber-50 text-amber-800'];
                    } else {
                        $officerLinks[] = ['icon' => 'add', 'label' => 'New PR / Procurement Portal', 'sub' => 'Create or track office PRs', 'route' => 'procurement.portal', 'color' => 'bg-amber-50 text-amber-800'];
                    }
                    if (auth()->user()->hasRole('Procurement Officer')) {
                        $officerLinks[] = ['icon' => 'inbox', 'label' => 'GSU Procurement Desk', 'sub' => $gsuPendingCount > 0 ? "{$gsuPendingCount} PRs awaiting GSU verification" : 'Verify checklists & assign PR numbers', 'route' => 'procurement.admin', 'color' => 'bg-cyan-50 text-cyan-800'];
                    }
                    if (auth()->user()->isRegionalCanvasser() || auth()->user()->hasRole('Procurement Officer')) {
                        $officerLinks[] = ['icon' => 'gavel', 'label' => 'Canvassing & AOC', 'sub' => 'Compile RFQs & finalize AOCs', 'route' => 'procurement.canvassing', 'color' => 'bg-indigo-50 text-indigo-800'];
                    }
                    if (auth()->user()->hasRole('CU Admin Officer')) {
                        $officerLinks[] = ['icon' => 'approval', 'label' => 'CU Admin Officer Desk', 'sub' => $cuPendingCount > 0 ? "{$cuPendingCount} PRs awaiting CU stamp" : 'Stamp account codes before Budget review', 'route' => 'procurement.cu-desk', 'color' => 'bg-teal-50 text-teal-800'];
                    }
                    $officerLinks[] = ['icon' => 'calendar_month', 'label' => 'Office Events', 'sub' => $eventPrCount > 0 ? number_format($eventPrCount) . ' upcoming PR events' : 'Schedule for your office', 'route' => 'events', 'color' => 'bg-[#eeedf2] text-[#001e40]'];
                @endphp
                @foreach($officerLinks as $module)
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
