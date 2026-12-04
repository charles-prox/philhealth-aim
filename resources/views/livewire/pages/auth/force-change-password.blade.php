<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    public function mount(): void
    {
        if (!Auth::user()?->must_change_password) {
            $this->redirect(route('dashboard', absolute: false), navigate: true);
        }
    }

    public function updatePassword(): void
    {
        $validated = $this->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::defaults()],
        ], [
            'password.different' => 'Your new password must be different from the temporary/default password.',
        ]);

        Auth::user()->update([
            'password' => Hash::make($validated['password']),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);

        Session::regenerate();

        session()->flash('status', 'Password updated successfully. Welcome to PhilHealth AIM!');

        $this->redirect(route('dashboard', absolute: false), navigate: true);
    }

    public function logout(): void
    {
        Auth::guard('web')->logout();
        Session::invalidate();
        Session::regenerateToken();

        $this->redirect(route('login', absolute: false), navigate: true);
    }
}; ?>

<div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-[#c3c6d1] overflow-hidden">
    <div class="bg-[#001e40] p-6 text-white">
        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-xl bg-white/10 flex items-center justify-center">
                <span class="material-symbols-outlined text-[24px] text-amber-300">key</span>
            </div>
            <div>
                <h1 class="text-lg font-bold tracking-tight">Change Temporary Password</h1>
                <p class="text-xs text-white/75">First-time login security requirement</p>
            </div>
        </div>
    </div>

    <div class="p-6 space-y-5">
        <div class="p-3.5 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-900 leading-relaxed">
            Welcome, <strong>{{ auth()->user()->name }}</strong>. Before continuing to the portal, please replace your temporary default password with a personal password (at least 8 characters).
        </div>

        <form wire:submit="updatePassword" class="space-y-4">
            <div>
                <label for="force_current_password" class="block text-[11px] font-bold text-[#43474f] uppercase tracking-wider mb-1">
                    Current / Temporary Password
                </label>
                <input wire:model="current_password" id="force_current_password" type="password" autocomplete="current-password"
                       placeholder="Enter temporary password"
                       class="w-full px-3.5 py-2.5 bg-white border border-[#c3c6d1] rounded-lg text-sm focus:ring-2 focus:ring-[#001e40] outline-none"/>
                @error('current_password')
                    <p class="text-xs text-[#ba1a1a] font-bold mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="force_new_password" class="block text-[11px] font-bold text-[#43474f] uppercase tracking-wider mb-1">
                    New Password
                </label>
                <input wire:model="password" id="force_new_password" type="password" autocomplete="new-password"
                       placeholder="Minimum 8 characters"
                       class="w-full px-3.5 py-2.5 bg-white border border-[#c3c6d1] rounded-lg text-sm focus:ring-2 focus:ring-[#001e40] outline-none"/>
                @error('password')
                    <p class="text-xs text-[#ba1a1a] font-bold mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="force_confirm_password" class="block text-[11px] font-bold text-[#43474f] uppercase tracking-wider mb-1">
                    Confirm New Password
                </label>
                <input wire:model="password_confirmation" id="force_confirm_password" type="password" autocomplete="new-password"
                       placeholder="Re-enter new password"
                       class="w-full px-3.5 py-2.5 bg-white border border-[#c3c6d1] rounded-lg text-sm focus:ring-2 focus:ring-[#001e40] outline-none"/>
            </div>

            <div class="pt-2 flex flex-col gap-2">
                <button type="submit" wire:loading.attr="disabled"
                        class="w-full inline-flex items-center justify-center gap-2 bg-[#001e40] hover:bg-[#003272] text-white font-bold py-2.5 px-4 rounded-xl text-sm shadow-sm transition-all">
                    <span class="material-symbols-outlined text-[18px]">lock_reset</span>
                    <span>Set New Password &amp; Continue</span>
                </button>

                <button type="button" wire:click="logout"
                        class="w-full py-2 text-xs font-bold text-[#43474f] hover:text-[#001e40] transition-colors">
                    Sign Out
                </button>
            </div>
        </form>
    </div>
</div>
