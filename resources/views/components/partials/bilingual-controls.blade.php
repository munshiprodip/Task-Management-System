@props([
    'label' => null,
    'required' => false,
    'uid' => '',
])

<div class="mb-1 flex items-center justify-between gap-2">
    @if($label)
        <label for="{{ $uid }}" class="tms-label mb-0">
            {{ $label }} @if($required)<span class="text-terracotta-600">*</span>@endif
        </label>
    @else
        <span></span>
    @endif

    <div class="inline-flex shrink-0 items-center rounded-md border border-canvas-border bg-canvas-warm p-0.5 text-[11px] font-semibold dark:border-charcoal-700 dark:bg-charcoal-800"
         role="group"
         aria-label="Typing language"
         title="Switch typing mode (Ctrl+Shift+B)">
        <button type="button"
                @click="setMode('en')"
                :aria-pressed="(mode === 'en').toString()"
                :class="mode === 'en'
                    ? 'bg-canvas-paper text-charcoal-900 shadow-sm dark:bg-charcoal-700 dark:text-canvas'
                    : 'text-charcoal-500 hover:text-charcoal-800 dark:text-charcoal-400 dark:hover:text-canvas'"
                class="rounded px-1.5 py-0.5 leading-none transition">
            EN
        </button>
        <button type="button"
                @click="setMode('bn')"
                :aria-pressed="(mode === 'bn').toString()"
                :class="mode === 'bn'
                    ? 'bg-forest-600 text-canvas-paper shadow-sm dark:bg-forest-500 dark:text-canvas-paper'
                    : 'text-charcoal-500 hover:text-charcoal-800 dark:text-charcoal-400 dark:hover:text-canvas'"
                class="rounded px-1.5 py-0.5 leading-none transition">
            বাংলা
        </button>
    </div>
</div>
