@php
    $checklistItems = $this->creatorChecklist;
    $svpMeta = $this->creatorSvpMeta;
    $requiredCount = $this->creatorRequiredCount;
    $checkedRequiredCount = $this->creatorCheckedRequiredCount;
    $allRequiredChecked = $requiredCount > 0 && $checkedRequiredCount >= $requiredCount;
@endphp

@if(!empty($checklistItems))
    <div class="border border-[#c3c6d1] rounded-2xl overflow-hidden bg-white shadow-2xs">
        {{-- Header --}}
        <div class="px-5 py-4 bg-[#f9f9fe] border-b border-[#eeedf2] flex flex-wrap items-start justify-between gap-3">
            <div class="space-y-1 min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <x-icon name="checklist" class="text-[20px] text-[#001e40]" />
                    <h4 class="text-sm font-bold text-[#001e40]">
                        {{ $svpMeta['svp_code'] }} Pre-Submission Attachment Checklist
                    </h4>
                    <span class="px-2 py-0.5 rounded bg-[#001e40] text-white font-mono text-[10px] font-bold">
                        {{ $svpMeta['svp_code'] }}
                    </span>
                </div>
                <p class="text-[11px] text-[#43474f] leading-snug">
                    PhilHealth CM 2026-0001 (Small Value Procurement) · <strong class="text-[#001e40]">{{ $svpMeta['name'] }}</strong>
                </p>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold {{ $allRequiredChecked ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                    {{ $checkedRequiredCount }} / {{ $requiredCount }} Required Checked
                </span>
            </div>
        </div>

        {{-- Guidance Note --}}
        <div class="px-5 py-3 bg-blue-50/60 border-b border-blue-100 flex items-start gap-2.5 text-[11px] text-[#001b3c] leading-relaxed">
            <x-icon name="info" class="text-[17px] text-[#001e40] shrink-0 mt-0.5" />
            <p>
                Verify your attachments against this checklist before submitting. The system automatically generates your <strong>Purchase Request (PR)</strong>, <strong>Cover Letter</strong>, and <strong>ABC</strong> upon compiling; upload any remaining required supporting documents below or attach their original copies to your printed folder.
            </p>
        </div>

        {{-- Interactive Checklist Grid --}}
        <div class="p-5 space-y-2.5">
            @foreach($checklistItems as $item)
                @php
                    $isChecked = in_array($item['key'], $creatorCheckedItems, true);
                    $isRequired = (bool) ($item['required'] ?? true);
                @endphp
                <label class="flex items-start gap-3 p-3 rounded-xl border transition-all cursor-pointer {{ $isChecked ? 'bg-emerald-50/60 border-emerald-300' : 'bg-[#f9f9fe] border-[#c3c6d1] hover:border-[#001e40]' }}">
                    <input
                        type="checkbox"
                        wire:model.live="creatorCheckedItems"
                        value="{{ $item['key'] }}"
                        @disabled($entirelyLocked ?? false)
                        class="mt-0.5 rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]"
                    />
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-bold leading-snug {{ $isChecked ? 'text-emerald-900' : 'text-[#001e40]' }}">
                            <span class="font-mono mr-1">{{ $item['number'] }}.</span>{{ $item['label'] }}
                        </p>
                        <div class="flex flex-wrap items-center gap-1.5 mt-1.5">
                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold {{ $isRequired ? 'bg-[#d5e3ff] text-[#001b3c]' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                {{ $item['presentation'] ?? 'original' }}
                            </span>
                            <span class="text-[10px] font-semibold {{ $isRequired ? 'text-[#43474f]' : 'text-amber-700' }}">
                                {{ $isRequired ? 'Required' : 'If Applicable' }}
                            </span>
                        </div>
                    </div>
                </label>
            @endforeach

            @if($this->totalBasketValue > \App\Models\ProcurementFolder::PHILGEPS_THRESHOLD)
                <div class="mt-3 p-3 rounded-xl bg-indigo-50/70 border border-indigo-200 flex items-start gap-2.5 text-[11px] text-indigo-950">
                    <x-icon name="fact_check" class="text-[18px] text-indigo-700 shrink-0 mt-0.5" />
                    <div>
                        <span class="font-bold">Note — MPhilGEPS Posting (&gt; ₱50,000.00):</span>
                        Because this PR totals <strong>₱{{ number_format($this->totalBasketValue, 2) }}</strong>, the GSU Procurement Officer will also post this request on MPhilGEPS and record the PhilGEPS Reference Number during GSU verification.
                    </div>
                </div>
            @endif
        </div>
    </div>
@endif
