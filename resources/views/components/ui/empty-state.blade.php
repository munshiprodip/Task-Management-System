@props([
    'title' => 'Nothing here yet',
    'description' => '',
])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center rounded-xl border border-dashed border-canvas-border bg-canvas-paper/70 px-6 py-12 text-center dark:border-charcoal-700 dark:bg-charcoal-900/50']) }}>
    <div class="flex h-12 w-12 items-center justify-center rounded-full border border-sage-200 bg-sage-50 text-forest-600 dark:border-forest-700 dark:bg-forest-900/40 dark:text-sage-200">
        {{ $icon ?? '' }}
        @if(!isset($icon))
            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
            </svg>
        @endif
    </div>
    <h3 class="mt-3 font-display text-base font-semibold text-charcoal-800 dark:text-canvas">{{ $title }}</h3>
    @if($description)
        <p class="mt-1 max-w-sm text-xs leading-relaxed text-charcoal-500 dark:text-charcoal-400">{{ $description }}</p>
    @endif
    @if($slot->isNotEmpty())
        <div class="mt-4">
            {{ $slot }}
        </div>
    @endif
</div>
