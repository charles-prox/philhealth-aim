<div x-data="{
        barLoading: false,
        overlayLoading: false,
        message: 'Loading page...',
        overlayTimer: null,
        safetyTimer: null,
        showBar() {
            this.barLoading = true;
            clearTimeout(this.overlayTimer);
            clearTimeout(this.safetyTimer);
            this.overlayTimer = setTimeout(() => { this.overlayLoading = true; }, 450);
            this.safetyTimer = setTimeout(() => { this.hide(); }, 8000);
        },
        show(msg = 'Processing...') {
            this.message = msg || 'Processing...';
            this.barLoading = true;
            clearTimeout(this.overlayTimer);
            clearTimeout(this.safetyTimer);
            this.overlayLoading = true;
            this.safetyTimer = setTimeout(() => { this.hide(); }, 8000);
        },
        hide() {
            clearTimeout(this.overlayTimer);
            clearTimeout(this.safetyTimer);
            this.barLoading = false;
            this.overlayLoading = false;
        },
        init() {
            window.aimPageLoader = {
                show: (msg) => this.show(msg),
                hide: () => this.hide(),
            };
            if (window.__aimPageLoaderBound) return;
            window.__aimPageLoaderBound = true;

            document.addEventListener('livewire:navigating', () => this.showBar());
            document.addEventListener('livewire:navigated', () => this.hide());
            window.addEventListener('pageshow', () => this.hide());
            window.addEventListener('page-loading', (e) => {
                const detail = Array.isArray(e.detail) ? (e.detail[0] || {}) : (e.detail || {});
                if (detail.show === false) {
                    this.hide();
                } else {
                    this.show(detail.message || 'Processing...');
                }
            });
        }
    }"
    x-cloak>

    {{-- Top Slim Progress Bar (Instantaneous SPA Navigation Feedback without blocking the screen) --}}
    <div x-show="barLoading"
         x-transition:enter="transition ease-out duration-150"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed top-0 left-0 right-0 h-[3px] bg-[#001e40]/15 z-[9999] overflow-hidden pointer-events-none">
        <div class="h-full w-2/5 bg-gradient-to-r from-[#001e40] via-[#4a80d6] to-[#001e40] aim-progress-slide rounded-full"></div>
    </div>

    {{-- Delayed Slow-Request Overlay (Only visible if an action or navigation takes >450ms) --}}
    <div x-show="overlayLoading"
         x-transition:enter="transition ease-out duration-150"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         role="status"
         aria-live="polite"
         class="fixed inset-0 z-[9998] flex items-center justify-center bg-[#f1f3f6]/45 backdrop-blur-[1px] pointer-events-none">
        <div class="bg-white px-7 py-5 rounded-2xl shadow-2xl border border-[#c3c6d1] flex items-center gap-4 min-w-[230px]">
            <div class="relative w-10 h-10 shrink-0">
                <div class="absolute inset-0 rounded-full border-[3px] border-[#eeedf2]"></div>
                <div class="absolute inset-0 rounded-full border-[3px] border-transparent border-t-[#001e40] border-r-[#4a80d6] animate-spin"></div>
                <div class="absolute inset-0 flex items-center justify-center">
                    <span class="w-2 h-2 rounded-full bg-[#001e40] animate-pulse"></span>
                </div>
            </div>
            <div class="text-left">
                <p class="text-xs font-bold text-[#001e40] uppercase tracking-wider" x-text="message"></p>
                <p class="text-[10px] font-semibold text-[#43474f]/75 mt-0.5">PhilHealth AIM · Region X</p>
            </div>
        </div>
    </div>
</div>
