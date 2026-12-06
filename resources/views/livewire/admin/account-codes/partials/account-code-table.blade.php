<div class="bg-white border border-outline-variant rounded-xl overflow-hidden shadow-sm">
    <div class="overflow-x-auto custom-scrollbar">
        <table class="w-full border-collapse text-left text-xs">
            <thead class="bg-surface-container-high border-b border-outline-variant font-bold text-on-surface-variant">
                <tr>
                    <th class="p-4 w-36">Account Code</th>
                    <th class="p-4">Account Name</th>
                    <th class="p-4 w-44">Group</th>
                    <th class="p-4 w-44">Active Years</th>
                    <th class="p-4 w-28">Status</th>
                    <th class="p-4 w-32 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant text-on-surface">
                @forelse($accounts as $account)
                    @php $isTrashed = $account->trashed(); @endphp
                    <tr class="hover:bg-surface-container-low transition-colors {{ $isTrashed ? 'opacity-70 bg-slate-50/60' : '' }}">
                        <td class="p-4 align-top">
                            <span class="font-mono font-bold text-[#001e40] bg-[#f4f3f8] px-2 py-1 rounded border border-outline-variant inline-block">
                                {{ $account->account_code }}
                            </span>
                        </td>
                        <td class="p-4 align-top">
                            <p class="font-bold text-[#001e40] leading-snug">{{ $account->account_name }}</p>
                            @if($account->description)
                                <p class="text-[11px] text-on-surface-variant mt-0.5 leading-snug">{{ $account->description }}</p>
                            @endif
                        </td>
                        <td class="p-4 align-top">
                            <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold {{ $account->group_badge_class }}">
                                {{ $account->account_group }}
                            </span>
                        </td>
                        <td class="p-4 align-top">
                            <div class="flex flex-wrap gap-1">
                                @forelse($account->active_years ?? [] as $yr)
                                    <span class="px-2 py-0.5 rounded bg-[#d5e3ff]/70 text-[#001b3c] font-mono text-[10px] font-bold">
                                        {{ $yr }}
                                    </span>
                                @empty
                                    <span class="text-[10px] italic text-on-surface-variant">None</span>
                                @endforelse
                            </div>
                        </td>
                        <td class="p-4 align-top">
                            @if($isTrashed)
                                <span class="px-2.5 py-0.5 rounded-full bg-slate-200 text-slate-700 text-[10px] font-bold uppercase">Archived</span>
                            @elseif($account->is_active)
                                <span class="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-bold uppercase">Active</span>
                            @else
                                <span class="px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-bold uppercase">Inactive</span>
                            @endif
                        </td>
                        <td class="p-4 align-top text-right">
                            <div class="flex items-center justify-end gap-1">
                                @if($isTrashed)
                                    <x-icon-button wire:click="promptRestore({{ $account->id }})"
                                                   icon="restore_from_trash"
                                                   variant="tertiary"
                                                   size="sm"
                                                   tooltip="Restore Account Code" />
                                @else
                                    <x-icon-button wire:click="openEditModal({{ $account->id }})"
                                                   icon="edit"
                                                   variant="tertiary"
                                                   size="sm"
                                                   tooltip="Edit Account & Active Years" />
                                    <x-icon-button wire:click="toggleStatus({{ $account->id }})"
                                                   :icon="$account->is_active ? 'pause_circle' : 'play_circle'"
                                                   variant="tertiary"
                                                   size="sm"
                                                   :tooltip="$account->is_active ? 'Deactivate Account' : 'Activate Account'" />
                                    <x-icon-button wire:click="promptSoftDelete({{ $account->id }})"
                                                   icon="delete"
                                                   variant="danger-ghost"
                                                   size="sm"
                                                   tooltip="Soft-Remove Account" />
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="p-10 text-center text-on-surface-variant">
                            No account codes match your current filters.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <x-pagination :paginator="$accounts" label="account codes" />
</div>
