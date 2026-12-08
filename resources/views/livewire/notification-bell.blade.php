<div wire:poll.45s>
    <a href="{{ route('notifications.index') }}"
       class="relative inline-flex h-9 w-9 items-center justify-center rounded-lg border border-canvas-border bg-canvas-paper text-charcoal-600 transition hover:bg-canvas-warm hover:text-charcoal-900 focus:outline-none focus:ring-2 focus:ring-forest-600/20 dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-charcoal-200 dark:hover:bg-charcoal-700"
       aria-label="Notifications"
       title="Notifications">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
        </svg>
        @if($unreadCount > 0)
            <span class="absolute -top-1 -right-1 inline-flex min-w-[1.1rem] items-center justify-center rounded-full bg-terracotta-500 px-1 py-0.5 text-[10px] font-bold leading-none text-canvas-paper">
                {{ $unreadCount > 99 ? '99+' : $unreadCount }}
            </span>
        @endif
    </a>
</div>
