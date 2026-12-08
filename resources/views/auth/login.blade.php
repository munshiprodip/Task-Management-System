@php
    $settings = app(\App\Services\SettingService::class)->all();
@endphp
<x-guest-layout title="Sign In">
    <div class="grid min-h-screen lg:grid-cols-12">
        {{-- Left Editorial Panel --}}
        <div class="relative hidden flex-col justify-between bg-forest-600 p-10 text-canvas-paper lg:col-span-5 lg:flex tms-paper-texture">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl border border-canvas-paper/20 bg-forest-700 font-display text-base font-bold text-canvas-paper">
                    KY
                </div>
                <div>
                    <div class="font-display text-base font-semibold tracking-tight">{{ $settings['app_name'] ?? 'KYAMCH TMS' }}</div>
                    <div class="text-xs text-sage-200">{{ $settings['address'] ?? 'Enayetpur, Sirajganj' }}</div>
                </div>
            </div>

            <div class="max-w-md space-y-4">
                <div class="inline-flex items-center gap-2 rounded-full border border-gold-500/40 bg-forest-700/70 px-3 py-1 text-[11px] font-medium text-gold-200">
                    <span class="h-1.5 w-1.5 rounded-full bg-gold-500"></span>
                    Internal Hospital Work Register
                </div>
                <h1 class="font-display text-3xl font-semibold leading-tight tracking-tight text-canvas-paper">
                    Coordinated care begins with dependable operations.
                </h1>
                <p class="text-sm leading-relaxed text-sage-100/90">
                    {{ $settings['organization_name'] ?? 'Khwaja Yunus Ali Medical College & Hospital' }} — internal register for recording, assigning, tracking, and verifying technical support and maintenance work.
                </p>
            </div>

            <div class="border-t border-canvas-paper/15 pt-4 text-xs text-sage-200">
                {{ $settings['footer_text'] ?? 'KYAMCH Internal Task Management System' }}
            </div>
        </div>

        {{-- Right Sign-in Form --}}
        <div class="flex flex-col items-center justify-center px-6 py-12 lg:col-span-7">
            <div class="w-full max-w-md">
                <div class="mb-8 flex items-center gap-3 lg:hidden">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-forest-600 font-display text-base font-bold text-canvas-paper">
                        KY
                    </div>
                    <div>
                        <div class="font-display text-base font-bold text-charcoal-900 dark:text-canvas">{{ $settings['app_name'] ?? 'KYAMCH TMS' }}</div>
                        <div class="text-xs text-charcoal-500 dark:text-charcoal-400">{{ $settings['organization_name'] ?? 'KYAMCH' }}</div>
                    </div>
                </div>

                <div class="tms-surface p-6 sm:p-8">
                    <h2 class="font-display text-2xl font-semibold tracking-tight text-charcoal-900 dark:text-canvas">Sign in</h2>
                    <p class="mt-1 text-xs text-charcoal-500 dark:text-charcoal-400">Authorized internal personnel only. Contact an administrator for account access.</p>

                    <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-4">
                        @csrf

                        <div>
                            <label for="email" class="tms-label mb-1.5">Email / Username</label>
                            <input id="email" name="email" type="text" value="{{ old('email') }}" required autofocus autocomplete="username" class="tms-input">
                            @error('email')
                                <p class="mt-1 text-xs text-terracotta-600 dark:text-terracotta-200">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="password" class="tms-label mb-1.5">Password</label>
                            <input id="password" name="password" type="password" required autocomplete="current-password" class="tms-input">
                            @error('password')
                                <p class="mt-1 text-xs text-terracotta-600 dark:text-terracotta-200">{{ $message }}</p>
                            @enderror
                        </div>

                        <label class="inline-flex items-center gap-2 text-xs text-charcoal-600 dark:text-charcoal-300">
                            <input type="checkbox" name="remember" class="rounded border-canvas-border text-forest-600 focus:ring-forest-600/30 dark:border-charcoal-700 dark:bg-charcoal-800">
                            <span>Keep me signed in on this workstation</span>
                        </label>

                        <x-ui.button type="submit" variant="primary" size="lg" class="w-full">
                            Sign In to Workspace
                        </x-ui.button>
                    </form>
                </div>

                <p class="mt-6 text-center text-[11px] text-charcoal-500 dark:text-charcoal-400 lg:hidden">
                    {{ $settings['footer_text'] ?? 'KYAMCH Internal Task Management System' }}
                </p>
            </div>
        </div>
    </div>
</x-guest-layout>
