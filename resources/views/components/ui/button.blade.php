@props([
    'variant' => 'primary',
    'size' => 'md',
    'type' => 'button',
])

@php
    $variants = [
        'primary' => 'bg-forest-600 text-canvas-paper hover:bg-forest-700 focus:ring-forest-600/30 shadow-sm dark:bg-forest-500 dark:hover:bg-forest-600',
        'secondary' => 'border border-canvas-border bg-canvas-paper text-charcoal-800 hover:bg-canvas-warm focus:ring-forest-600/20 dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-canvas dark:hover:bg-charcoal-700',
        'terracotta' => 'bg-terracotta-500 text-canvas-paper hover:bg-terracotta-600 focus:ring-terracotta-500/30 shadow-sm',
        'gold' => 'bg-gold-500 text-charcoal-900 hover:bg-gold-600 hover:text-canvas-paper focus:ring-gold-500/30 shadow-sm',
        'ghost' => 'text-charcoal-600 hover:bg-canvas-warm hover:text-charcoal-900 focus:ring-forest-600/20 dark:text-charcoal-200 dark:hover:bg-charcoal-800 dark:hover:text-canvas',
        'danger' => 'bg-terracotta-600 text-canvas-paper hover:bg-terracotta-700 focus:ring-terracotta-600/30 shadow-sm',
    ];

    $sizes = [
        'xs' => 'px-2.5 py-1.5 text-xs',
        'sm' => 'px-3 py-1.5 text-xs',
        'md' => 'px-4 py-2 text-sm',
        'lg' => 'px-5 py-2.5 text-sm',
    ];

    $classes = 'inline-flex items-center justify-center gap-2 rounded-lg font-semibold transition duration-150 focus:outline-none focus:ring-2 disabled:cursor-not-allowed disabled:opacity-50 '
        .($variants[$variant] ?? $variants['primary']).' '
        .($sizes[$size] ?? $sizes['md']);
@endphp

<button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</button>
