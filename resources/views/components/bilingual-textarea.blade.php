@props([
    'label' => null,
    'required' => false,
    'error' => null,
    'id' => null,
    'rows' => 3,
    'wrapperClass' => '',
])

@php
    $wireModel = $attributes->wire('model')->value();
    $uid = $id ?? 'bt-'.trim(preg_replace('/[^a-zA-Z0-9_-]+/', '-', $wireModel ?: 'textarea'), '-');
    $listboxId = $uid.'-suggestions';
@endphp

<div class="{{ $wrapperClass }}" wire:key="{{ $uid }}-root" x-data="tmsBilingualInput()">
    <x-partials.bilingual-controls :label="$label" :required="$required" :uid="$uid" />

    <div class="relative">
        <textarea
            id="{{ $uid }}"
            x-ref="field"
            rows="{{ $rows }}"
            @if($required) required @endif
            @input="handleInput()"
            @keydown="handleKeydown($event)"
            @keyup="handleClickOrKeyup($event)"
            @click="handleClickOrKeyup($event)"
            @blur="handleBlur()"
            @compositionstart="handleCompositionStart()"
            @compositionend="handleCompositionEnd()"
            :aria-expanded="(mode === 'bn' && open).toString()"
            aria-autocomplete="list"
            aria-controls="{{ $listboxId }}"
            {{ $attributes->merge(['class' => 'tms-input']) }}
        ></textarea>
    </div>

    @if($error)
        <p class="mt-1 text-xs text-terracotta-600">{{ $error }}</p>
    @endif

    <div wire:ignore wire:key="{{ $uid }}-portal">
        <template x-teleport="body">
            <div x-ref="popup"
                 x-show="mode === 'bn' && open && candidates.length > 0"
                 x-cloak
                 x-transition.opacity.duration.100ms
                 id="{{ $listboxId }}"
                 role="listbox"
                 aria-label="Bangla phonetic suggestions"
                 :style="popupStyle"
                 class="fixed z-[95] overflow-hidden rounded-xl border border-canvas-border bg-canvas-paper shadow-editorial dark:border-charcoal-700 dark:bg-charcoal-900">
                <div class="flex items-center justify-between border-b border-canvas-border bg-canvas-warm/70 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wider text-charcoal-500 dark:border-charcoal-700 dark:bg-charcoal-800/80 dark:text-charcoal-400">
                    <span>বাংলা Suggestion</span>
                    <span class="font-mono text-[9px] opacity-80">↵ / Space</span>
                </div>
                <ul class="max-h-56 overflow-y-auto py-1">
                    <template x-for="(cand, idx) in candidates" :key="idx + '-' + cand">
                        <li role="option"
                            :aria-selected="(highlighted === idx).toString()"
                            @mousedown.prevent="acceptCandidate(idx, false)"
                            @touchend.prevent="acceptCandidate(idx, false)"
                            @mouseenter="highlighted = idx"
                            :class="highlighted === idx
                                ? 'bg-forest-600 text-canvas-paper dark:bg-forest-500 dark:text-canvas-paper'
                                : 'text-charcoal-800 hover:bg-canvas-warm dark:text-canvas dark:hover:bg-charcoal-800'"
                            class="flex cursor-pointer items-center justify-between gap-2 px-3 py-1.5 text-sm leading-normal transition-colors">
                            <span class="flex items-center gap-2 truncate">
                                <span class="font-mono text-[10px] opacity-65" x-text="idx + 1"></span>
                                <span class="truncate font-sans" x-text="cand"></span>
                            </span>
                            <span x-show="activeToken && cand === activeToken.word"
                                  class="shrink-0 rounded px-1 py-0.5 text-[9px] font-bold uppercase opacity-75 ring-1 ring-current">
                                EN
                            </span>
                        </li>
                    </template>
                </ul>
            </div>
        </template>
    </div>
</div>
