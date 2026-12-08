<div x-data="{
    toasts: [],
    init() {
        window.aimToast = (options) => this.add(options);
    },
    add(data) {
        const raw = Array.isArray(data) ? (data[0] || {}) : (data || {});
        const toast = {
            id: Date.now() + Math.random(),
            type: raw.type || 'info',
            title: raw.title || '',
            message: raw.message || '',
            duration: raw.duration || 6000,
        };
        if (!toast.message && !toast.title) return;

        this.toasts.push(toast);
        setTimeout(() => this.remove(toast.id), toast.duration);
    },
    remove(id) {
        this.toasts = this.toasts.filter(t => t.id !== id);
    }
}"
@toast.window="add($event.detail)"
class="fixed top-20 right-6 z-[250] flex flex-col gap-3 pointer-events-none w-full max-w-sm">

    <template x-for="toast in toasts" :key="toast.id">
        <div x-show="true"
             role="status"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="translate-x-full opacity-0"
             x-transition:enter-end="translate-x-0 opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="pointer-events-auto w-full bg-white border border-[#c3c6d1] rounded-xl shadow-2xl overflow-hidden flex items-stretch ring-1 ring-[#001e40]/5">

            {{-- Icon Strip --}}
            <div class="flex items-center justify-center px-4" :class="{
                'bg-emerald-50 text-emerald-600': toast.type === 'success',
                'bg-red-50 text-[#ba1a1a]': toast.type === 'error' || toast.type === 'danger',
                'bg-[#eeedf2] text-[#001e40]': toast.type === 'info',
                'bg-amber-50 text-amber-600': toast.type === 'warning'
            }">
                <x-icon name="check_circle" class="text-[24px]" x-show="toast.type === 'success'" style="display:none;" />
                <x-icon name="error" class="text-[24px]" x-show="toast.type === 'error' || toast.type === 'danger'" style="display:none;" />
                <x-icon name="warning" class="text-[24px]" x-show="toast.type === 'warning'" style="display:none;" />
                <x-icon name="info" class="text-[24px]" x-show="!['success', 'error', 'danger', 'warning'].includes(toast.type)" style="display:none;" />
            </div>

            <div class="p-4 pr-10 flex-1 relative">
                <h4 class="text-xs font-bold text-[#001e40] uppercase tracking-wider mb-0.5"
                    x-text="toast.title || (toast.type === 'success' ? 'Success' : ((toast.type === 'error' || toast.type === 'danger') ? 'Error' : (toast.type === 'warning' ? 'Warning' : 'Notice')))"></h4>
                <p class="text-xs text-[#43474f] font-medium leading-relaxed" x-text="toast.message"></p>

                <button type="button" @click="remove(toast.id)" aria-label="Dismiss notification"
                        class="absolute top-2.5 right-2.5 text-[#43474f]/60 hover:text-[#001e40] transition-colors p-1 rounded-lg hover:bg-[#f4f3f8]">
                    <x-icon name="close" class="text-[18px]" />
                </button>
            </div>
        </div>
    </template>
</div>
