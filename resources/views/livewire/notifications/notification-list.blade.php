<div class="mx-auto max-w-3xl space-y-4">
    <div class="flex items-center justify-between">
        <div>
            <h2 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">Notifications</h2>
            <p class="text-xs text-charcoal-500 dark:text-charcoal-400">Your recent workflow updates and alerts.</p>
        </div>
        <x-ui.button type="button" variant="secondary" size="xs" wire:click="markAllRead">
            Mark all as read
        </x-ui.button>
    </div>

    @if($notifications->isNotEmpty())
        <div class="divide-y divide-canvas-border overflow-hidden tms-surface dark:divide-charcoal-700">
            @foreach($notifications as $notif)
                <a href="{{ route('notifications.open', $notif->id) }}"
                   class="flex items-start justify-between gap-4 p-4 transition hover:bg-sage-50/50 dark:hover:bg-charcoal-800/50 {{ $notif->read_at === null ? 'bg-sage-50/60 dark:bg-forest-900/20' : '' }}">
                    <div class="min-w-0">
                        <p class="text-sm {{ $notif->read_at === null ? 'font-semibold text-charcoal-900 dark:text-canvas' : 'text-charcoal-700 dark:text-charcoal-300' }}">
                            {{ $notif->data['message'] ?? 'Workflow notification' }}
                        </p>
                        <p class="mt-1 text-[11px] text-charcoal-500 dark:text-charcoal-400">
                            {{ \App\Support\DateHelper::formatLocal($notif->created_at) }}
                        </p>
                    </div>
                    @if($notif->read_at === null)
                        <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-terracotta-500"></span>
                    @endif
                </a>
            @endforeach
        </div>
        <div>{{ $notifications->links() }}</div>
    @else
        <x-ui.empty-state title="No notifications yet" description="Task assignments, resolutions, and schedule alerts will appear here." />
    @endif
</div>
