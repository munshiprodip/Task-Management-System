<x-guest-layout title="Change Password">
    <div class="flex min-h-screen flex-col items-center justify-center px-4 py-10">
        <div class="w-full max-w-md tms-surface p-6 sm:p-8">
            <div class="inline-flex items-center gap-2 rounded-full bg-gold-100 px-2.5 py-0.5 text-[11px] font-semibold text-gold-700 dark:bg-gold-700/25 dark:text-gold-200">
                Security Action Required
            </div>
            <h2 class="mt-3 font-display text-2xl font-semibold text-charcoal-900 dark:text-canvas">Update temporary password</h2>
            <p class="mt-1 text-xs text-charcoal-500 dark:text-charcoal-400">
                Set a personal password (minimum 8 characters) before accessing the workspace.
            </p>

            <form method="POST" action="{{ route('password.change.update') }}" class="mt-6 space-y-4">
                @csrf

                <div>
                    <label for="current_password" class="tms-label mb-1.5">Current / Temporary Password</label>
                    <input id="current_password" name="current_password" type="password" required autocomplete="current-password" class="tms-input">
                    @error('current_password') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="password" class="tms-label mb-1.5">New Password (min 8 characters)</label>
                    <input id="password" name="password" type="password" required autocomplete="new-password" class="tms-input">
                    @error('password') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="password_confirmation" class="tms-label mb-1.5">Confirm New Password</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="tms-input">
                </div>

                <x-ui.button type="submit" variant="primary" size="lg" class="w-full">
                    Update Password &amp; Continue
                </x-ui.button>
            </form>

            <form method="POST" action="{{ route('logout') }}" class="mt-4 text-center">
                @csrf
                <button type="submit" class="text-xs text-charcoal-500 hover:text-charcoal-800 dark:text-charcoal-400 dark:hover:text-canvas">
                    Sign out
                </button>
            </form>
        </div>
    </div>
</x-guest-layout>
