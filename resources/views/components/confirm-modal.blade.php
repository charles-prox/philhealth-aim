<div x-data="{
    show: false,
    title: '',
    message: '',
    type: 'info',
    icon: null,
    confirmLabel: 'Confirm',
    cancelLabel: 'Cancel',
    showCancel: true,
    onConfirm: null,

    init() {
        window.aimConfirm = (options) => this.open(options, true);
        window.aimAlert = (options) => this.open(options, false);
    },

    open(raw, withCancel = true) {
        const data = Array.isArray(raw) ? (raw[0] || {}) : (raw || {});
        this.title = data.title || (withCancel ? 'Are you sure?' : 'Notice');
        this.message = data.message || '';
        this.type = data.type || 'info';
        this.icon = data.icon || null;
        this.confirmLabel = data.confirmLabel || (withCancel ? 'Confirm' : 'Understood');
        this.cancelLabel = data.cancelLabel || 'Cancel';
        this.showCancel = data.showCancel !== undefined ? Boolean(data.showCancel) : withCancel;
        this.onConfirm = typeof data.onConfirm === 'function' ? data.onConfirm : null;
        this.show = true;
    },

    resolvedIcon() {
        if (this.icon) return this.icon;
        if (this.type === 'danger' || this.type === 'error') return 'delete';
        if (this.type === 'warning') return 'warning';
        if (this.type === 'success') return 'check_circle';
        return this.showCancel ? 'help' : 'info';
    },

    close() {
        this.show = false;
        this.onConfirm = null;
    },

    confirm() {
        const cb = this.onConfirm;
        this.show = false;
        this.onConfirm = null;
        if (cb) {
            cb();
        }
    }
}"
@confirm.window="open($event.detail, true)"
@alert.window="open($event.detail, false)"
@keydown.escape.window="if (show) close()"
class="relative"
x-cloak>
    <template x-teleport="body">
        <div x-show="show" class="fixed inset-0 z-[9999]" style="display: none;">
            {{-- Backdrop --}}
            <div x-show="show"
                 @click="close()"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="transition ease-in duration-150"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0"
                 class="fixed inset-0 bg-[#001e40]/60 backdrop-blur-sm"></div>

    {{-- Dialog Surface --}}
    <div x-show="show"
         @click.self="close()"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 scale-95 translate-y-2"
         x-transition:enter-end="opacity-100 scale-100 translate-y-0"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100 scale-100 translate-y-0"
         x-transition:leave-end="opacity-0 scale-95 translate-y-2"
         role="dialog"
         aria-modal="true"
         class="fixed inset-0 z-10 flex items-center justify-center p-4">

        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden border border-[#c3c6d1]">
            <div class="p-6 sm:p-8 text-center">
                {{-- Status Icon --}}
                <div class="w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-5"
                     :class="{
                        'bg-red-50': type === 'danger' || type === 'error',
                        'bg-amber-50': type === 'warning',
                        'bg-emerald-50': type === 'success',
                        'bg-[#f4f3f8]': type === 'info'
                     }">
                    <span class="inline-block w-9 h-9 bg-current"
                          :class="{
                            'text-[#ba1a1a]': type === 'danger' || type === 'error',
                            'text-amber-600': type === 'warning',
                            'text-emerald-600': type === 'success',
                            'text-[#001e40]': type === 'info'
                          }"
                          :style="`-webkit-mask: url('/icons/${resolvedIcon()}.svg') no-repeat center / contain; mask: url('/icons/${resolvedIcon()}.svg') no-repeat center / contain;`">
                    </span>
                </div>

                <h3 class="text-lg font-bold text-[#001e40]" x-text="title"></h3>
                <p class="text-sm text-[#43474f] mt-2 leading-relaxed" x-text="message"></p>
            </div>

            <div class="px-6 py-4 bg-[#f9f9fe] border-t border-[#eeedf2] flex gap-3"
                 :class="showCancel ? 'justify-between' : 'justify-center'">
                <button type="button"
                        x-show="showCancel"
                        @click="close()"
                        class="flex-1 px-4 py-2.5 border border-[#c3c6d1] bg-white text-[#43474f] text-sm font-bold rounded-xl hover:bg-[#f4f3f8] hover:border-[#001e40] hover:text-[#001e40] transition-all active:scale-95">
                    <span x-text="cancelLabel"></span>
                </button>
                <button type="button"
                        @click="confirm()"
                        class="flex-1 px-4 py-2.5 text-sm font-bold rounded-xl transition-all shadow-sm active:scale-95 text-white"
                        :class="{
                            'bg-[#ba1a1a] hover:bg-[#93000a]': type === 'danger' || type === 'error',
                            'bg-amber-600 hover:bg-amber-700': type === 'warning',
                            'bg-emerald-600 hover:bg-emerald-700': type === 'success',
                            'bg-[#001e40] hover:bg-[#003366]': type === 'info'
                        }">
                    <span x-text="confirmLabel"></span>
                </button>
            </div>
        </div>
        </div>
        </div>
    </template>
</div>
