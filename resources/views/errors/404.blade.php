<x-guest-layout title="Not Found">
    <div class="flex min-h-screen flex-col items-center justify-center px-4 text-center">
        <div class="tms-surface max-w-md p-8">
            <div class="font-display text-4xl font-bold text-forest-600 dark:text-sage-200">404</div>
            <h1 class="mt-2 font-display text-xl font-semibold text-charcoal-900 dark:text-canvas">Page Not Found</h1>
            <p class="mt-2 text-xs leading-relaxed text-charcoal-500 dark:text-charcoal-400">
                The requested record or page could not be located.
            </p>
            <div class="mt-6">
                <a href="{{ auth()->check() ? route('dashboard') : route('login') }}"
                   class="inline-flex items-center rounded-lg bg-forest-600 px-4 py-2 text-xs font-semibold text-canvas-paper hover:bg-forest-700">
                    Return to Dashboard
                </a>
            </div>
        </div>
    </div>
</x-guest-layout>
