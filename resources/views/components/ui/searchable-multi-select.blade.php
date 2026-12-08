@props([
    'options' => [],
    'placeholder' => 'Select users...',
    'searchPlaceholder' => 'Search by name or role...',
    'clearable' => true,
    'disabled' => false,
    'required' => false,
    'label' => null,
    'error' => null,
    'id' => null,
])

@php
    $wireModel = $attributes->wire('model');
    $modelProp = $wireModel->value();
    $isLive = $wireModel->hasModifier('live');
    $uid = $id ?? 'sms-'.trim(preg_replace('/[^a-zA-Z0-9_-]+/', '-', $modelProp ?: 'multi'), '-');

    $normalizedOptions = collect($options)->map(function ($opt) {
        if (is_array($opt)) {
            return [
                'value' => (string) ($opt['value'] ?? ''),
                'label' => (string) ($opt['label'] ?? ''),
                'meta' => isset($opt['meta']) ? (string) $opt['meta'] : null,
            ];
        }
        return ['value' => (string) $opt, 'label' => (string) $opt, 'meta' => null];
    })->values()->all();
@endphp

<div class="w-full"
     wire:key="{{ $uid }}-root"
     x-data="tmsSearchableMultiSelect($wire)"
     data-model="{{ $modelProp }}"
     data-live="{{ $isLive ? '1' : '0' }}"
     data-placeholder="{{ $placeholder }}"
     @resize.window="if (open) positionPanel()"
     @scroll.window="if (open) positionPanel()">

    <span x-ref="optionsMeta"
          data-options="{{ json_encode($normalizedOptions) }}"
          data-disabled="{{ $disabled ? '1' : '0' }}"
          class="hidden"></span>

    <div wire:ignore>
        @if($label)
            <div class="mb-1.5 flex items-center justify-between gap-2">
                <label for="{{ $uid }}" class="block text-xs font-semibold uppercase tracking-wider text-charcoal-500 dark:text-charcoal-200">
                    {{ $label }} @if($required)<span class="text-terracotta-600">*</span>@endif
                </label>
                @if($clearable)
                    <button type="button" x-show="selectedOptions.length > 0" x-cloak @click="clearAll()"
                            class="text-[11px] font-medium text-terracotta-600 hover:underline dark:text-terracotta-200">
                        Clear (<span x-text="selectedOptions.length"></span>)
                    </button>
                @endif
            </div>
        @endif

        <button type="button"
                id="{{ $uid }}"
                x-ref="trigger"
                @click="toggle()"
                @keydown.arrow-down.prevent="moveDown()"
                @keydown.escape.prevent="close()"
                :aria-expanded="open.toString()"
                aria-haspopup="listbox"
                :disabled="disabled"
                class="flex min-h-[40px] w-full flex-wrap items-center justify-between gap-1.5 rounded-lg border border-canvas-border bg-canvas-paper px-3 py-1.5 text-left text-sm transition hover:border-forest-400 focus:border-forest-600 focus:outline-none focus:ring-2 focus:ring-forest-600/20 disabled:cursor-not-allowed disabled:opacity-60 dark:border-charcoal-700 dark:bg-charcoal-800 dark:hover:border-forest-500">
            <div class="flex flex-1 flex-wrap items-center gap-1.5">
                <span x-show="selectedOptions.length === 0" class="text-charcoal-400" x-text="placeholder"></span>
                <template x-for="opt in selectedOptions" :key="opt.value">
                    <span class="inline-flex items-center gap-1 rounded-md border border-sage-200 bg-sage-50 px-2 py-0.5 text-xs font-medium text-forest-800 dark:border-forest-700 dark:bg-forest-900/60 dark:text-sage-100">
                        <span x-text="opt.label"></span>
                        <span @click.stop="removeValue(opt.value)" role="button" tabindex="-1"
                              class="rounded p-0.5 text-forest-600 hover:bg-sage-200 dark:text-sage-200 dark:hover:bg-forest-800"
                              aria-label="Remove">
                            <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                        </span>
                    </span>
                </template>
            </div>

            <svg class="h-4 w-4 shrink-0 text-charcoal-400 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
            </svg>
        </button>

        <template x-teleport="body">
            <div x-show="open"
                 x-cloak
                 @click.outside="if (!$refs.trigger?.contains($event.target)) close()"
                 :style="panelStyle"
                 class="overflow-hidden rounded-xl border border-canvas-border bg-canvas-paper shadow-editorial dark:border-charcoal-700 dark:bg-charcoal-900">
                <div class="border-b border-canvas-border p-2 dark:border-charcoal-700">
                    <input type="text"
                           x-ref="searchInput"
                           x-model="search"
                           @input="highlighted = 0"
                           @keydown.arrow-down.prevent="moveDown()"
                           @keydown.arrow-up.prevent="moveUp()"
                           @keydown.enter.prevent="toggleHighlighted()"
                           @keydown.escape.prevent="close()"
                           @keydown.tab="close()"
                           placeholder="{{ $searchPlaceholder }}"
                           class="w-full rounded-md border border-canvas-border bg-canvas px-2.5 py-1.5 text-xs text-charcoal-800 placeholder-charcoal-400 focus:border-forest-600 focus:outline-none focus:ring-1 focus:ring-forest-600 dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-canvas">
                </div>

                <ul role="listbox" aria-multiselectable="true" class="max-h-52 overflow-y-auto py-1 text-sm">
                    <template x-for="(opt, idx) in filteredOptions" :key="opt.value">
                        <li role="option"
                            :aria-selected="isSelected(opt.value) ? 'true' : 'false'"
                            @click="toggleOption(opt)"
                            @mouseenter="highlighted = idx"
                            :class="[
                                highlighted === idx ? 'bg-sage-50 dark:bg-forest-900/50' : '',
                                isSelected(opt.value) ? 'font-semibold text-forest-700 dark:text-sage-200' : 'text-charcoal-800 dark:text-canvas'
                            ]"
                            class="flex cursor-pointer items-center justify-between gap-2 px-3 py-2 text-xs transition-colors">
                            <span class="flex items-center gap-2 min-w-0">
                                <span class="flex h-4 w-4 shrink-0 items-center justify-center rounded border transition"
                                      :class="isSelected(opt.value) ? 'border-forest-600 bg-forest-600 text-canvas-paper dark:border-forest-500 dark:bg-forest-500' : 'border-canvas-border bg-canvas dark:border-charcoal-600 dark:bg-charcoal-800'">
                                    <svg x-show="isSelected(opt.value)" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke-width="3" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                                    </svg>
                                </span>
                                <span class="truncate" x-text="opt.label"></span>
                            </span>
                            <span x-show="opt.meta" class="shrink-0 rounded bg-canvas-warm px-1.5 py-0.5 text-[10px] text-charcoal-500 dark:bg-charcoal-800 dark:text-charcoal-200" x-text="opt.meta"></span>
                        </li>
                    </template>
                    <li x-show="filteredOptions.length === 0" class="px-3 py-4 text-center text-xs text-charcoal-400">
                        No results found
                    </li>
                </ul>
            </div>
        </template>
    </div>

    @if($error)
        <p class="mt-1 text-xs text-terracotta-600 dark:text-terracotta-200">{{ $error }}</p>
    @endif
</div>
