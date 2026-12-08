@props([
    'options' => [],
    'placeholder' => 'Select an option...',
    'searchPlaceholder' => 'Search...',
    'clearable' => false,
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
    $uid = $id ?? 'ss-'.trim(preg_replace('/[^a-zA-Z0-9_-]+/', '-', $modelProp ?: 'select'), '-');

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
     x-data="tmsSearchableSelect($wire)"
     data-model="{{ $modelProp }}"
     data-live="{{ $isLive ? '1' : '0' }}"
     data-placeholder="{{ $placeholder }}"
     @resize.window="if (open) positionPanel()"
     @scroll.window="if (open) positionPanel()">

    <span x-ref="optionsMeta"
          data-options="{{ json_encode($normalizedOptions) }}"
          data-disabled="{{ $disabled ? '1' : '0' }}"
          class="hidden"></span>

    @if($label)
        <label for="{{ $uid }}" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-charcoal-500 dark:text-charcoal-200">
            {{ $label }} @if($required)<span class="text-terracotta-600">*</span>@endif
        </label>
    @endif

    <div wire:ignore>
        <div class="relative">
            <button type="button"
                    id="{{ $uid }}"
                    x-ref="trigger"
                    @click="toggle()"
                    @keydown.arrow-down.prevent="moveDown()"
                    @keydown.enter.prevent="open ? selectHighlighted() : openDropdown()"
                    @keydown.escape.prevent="close()"
                    :aria-expanded="open.toString()"
                    aria-haspopup="listbox"
                    :disabled="disabled"
                    class="flex w-full items-center justify-between gap-2 rounded-lg border border-canvas-border bg-canvas-paper px-3 py-2 text-left text-sm text-charcoal-800 transition hover:border-forest-400 focus:border-forest-600 focus:outline-none focus:ring-2 focus:ring-forest-600/20 disabled:cursor-not-allowed disabled:opacity-60 dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-canvas dark:hover:border-forest-500">
                <span class="truncate" :class="selectedOption ? 'text-charcoal-800 dark:text-canvas' : 'text-charcoal-400'"
                      x-text="selectedOption ? selectedOption.label : placeholder"></span>

                <span class="flex shrink-0 items-center gap-1">
                    @if($clearable)
                        <span x-show="selectedOption" x-cloak @click.stop="clear()" role="button" tabindex="-1"
                              class="rounded p-0.5 text-charcoal-400 hover:bg-canvas-warm hover:text-charcoal-700 dark:hover:bg-charcoal-700 dark:hover:text-canvas"
                              aria-label="Clear selection">
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                        </span>
                    @endif
                    <svg class="h-4 w-4 text-charcoal-400 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                    </svg>
                </span>
            </button>
        </div>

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
                           @keydown.enter.prevent="selectHighlighted()"
                           @keydown.escape.prevent="close()"
                           @keydown.tab="close()"
                           placeholder="{{ $searchPlaceholder }}"
                           class="w-full rounded-md border border-canvas-border bg-canvas px-2.5 py-1.5 text-xs text-charcoal-800 placeholder-charcoal-400 focus:border-forest-600 focus:outline-none focus:ring-1 focus:ring-forest-600 dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-canvas">
                </div>

                <ul role="listbox" class="max-h-48 overflow-y-auto py-1 text-sm">
                    <template x-for="(opt, idx) in filteredOptions" :key="opt.value">
                        <li role="option"
                            :aria-selected="(selectedOption && selectedOption.value === opt.value) ? 'true' : 'false'"
                            @click="select(opt)"
                            @mouseenter="highlighted = idx"
                            :class="[
                                highlighted === idx ? 'bg-sage-50 dark:bg-forest-900/50' : '',
                                (selectedOption && selectedOption.value === opt.value) ? 'font-semibold text-forest-700 dark:text-sage-200' : 'text-charcoal-800 dark:text-canvas'
                            ]"
                            class="flex cursor-pointer items-center justify-between gap-2 px-3 py-2 text-xs transition-colors">
                            <span class="truncate" x-text="opt.label"></span>
                            <span class="flex items-center gap-1.5 shrink-0">
                                <span x-show="opt.meta" class="rounded bg-canvas-warm px-1.5 py-0.5 text-[10px] text-charcoal-500 dark:bg-charcoal-800 dark:text-charcoal-200" x-text="opt.meta"></span>
                                <svg x-show="selectedOption && selectedOption.value === opt.value" class="h-3.5 w-3.5 text-forest-600 dark:text-sage-200" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                                </svg>
                            </span>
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
