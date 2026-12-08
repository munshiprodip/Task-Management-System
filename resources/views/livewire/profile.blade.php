@php
    $themeOptions = [
        ['value' => 'system', 'label' => 'System Default'],
        ['value' => 'light', 'label' => 'Light Canvas'],
        ['value' => 'dark', 'label' => 'Dark Charcoal'],
    ];
@endphp
<div class="mx-auto max-w-3xl space-y-6">
    <div class="tms-surface p-6">
        <div class="flex flex-wrap items-center justify-between gap-4 border-b border-canvas-border pb-4 dark:border-charcoal-700">
            <div>
                <h2 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">Account &amp; Appearance</h2>
                <p class="mt-0.5 text-xs text-charcoal-500 dark:text-charcoal-400">
                    {{ $user->email }} &middot; <span class="font-semibold text-forest-700 dark:text-sage-200">{{ $user->role->label() }}</span>
                </p>
            </div>
            <div class="flex h-11 w-11 items-center justify-center rounded-full bg-sage-100 font-display text-base font-bold text-forest-700 dark:bg-forest-800 dark:text-sage-100">
                {{ strtoupper(mb_substr($user->name, 0, 1)) }}
            </div>
        </div>

        <form wire:submit="updateProfile" class="mt-5 space-y-4">
            <div>
                <label for="profile_name" class="tms-label mb-1.5">Full Name</label>
                <input id="profile_name" type="text" wire:model="name" required maxlength="150" class="tms-input">
                @error('name') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
            </div>

            <x-ui.searchable-select
                wire:model="theme"
                label="Theme Preference"
                :options="$themeOptions"
                :error="$errors->first('theme')"
            />

            <div class="flex justify-end pt-2">
                <x-ui.button type="submit" variant="primary" wire:loading.attr="disabled">
                    Save Preferences
                </x-ui.button>
            </div>
        </form>
    </div>

    <div class="tms-surface p-6">
        <h2 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">Update Password</h2>
        <p class="mt-0.5 text-xs text-charcoal-500 dark:text-charcoal-400">Minimum 8 characters. Letters, numbers, or symbols allowed.</p>

        <form wire:submit="updatePassword" class="mt-5 space-y-4">
            <div>
                <label for="current_password" class="tms-label mb-1.5">Current Password</label>
                <input id="current_password" type="password" wire:model="current_password" required class="tms-input">
                @error('current_password') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="new_password" class="tms-label mb-1.5">New Password (min 8 characters)</label>
                    <input id="new_password" type="password" wire:model="password" required class="tms-input">
                    @error('password') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="password_confirmation" class="tms-label mb-1.5">Confirm New Password</label>
                    <input id="password_confirmation" type="password" wire:model="password_confirmation" required class="tms-input">
                </div>
            </div>

            <div class="flex justify-end pt-2">
                <x-ui.button type="submit" variant="secondary" wire:loading.attr="disabled">
                    Update Password
                </x-ui.button>
            </div>
        </form>
    </div>
</div>
