<div class="space-y-4">
    <div class="tms-surface p-4">
        <h2 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">Awaiting Verification</h2>
        <p class="text-xs text-charcoal-500 dark:text-charcoal-400">
            {{ $isAdmin ? 'Showing all resolved tasks awaiting verification.' : 'Showing resolved tasks you own awaiting your verification.' }}
        </p>
    </div>

    @if($tasks->isNotEmpty())
        <div class="space-y-3">
            @foreach($tasks as $task)
                <div class="flex flex-col gap-3 tms-surface p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('tasks.show', $task) }}" class="font-mono text-xs font-bold text-forest-700 hover:underline dark:text-sage-200">
                                {{ $task->task_no }}
                            </a>
                            <span class="rounded bg-canvas-warm px-2 py-0.5 text-[11px] font-medium text-charcoal-700 dark:bg-charcoal-800 dark:text-charcoal-300">
                                {{ $task->department?->name }}
                            </span>
                        </div>
                        <a href="{{ route('tasks.show', $task) }}" class="mt-1 block font-display text-base font-semibold text-charcoal-900 hover:text-forest-700 dark:text-canvas dark:hover:text-sage-200">
                            {{ $task->title }}
                        </a>
                        <div class="mt-1 text-xs text-charcoal-500 dark:text-charcoal-400">
                            Resolved by <strong>{{ $task->resolver?->name }}</strong> &middot; {{ \App\Support\DateHelper::formatLocal($task->resolved_at) }}
                            @if($isAdmin) &middot; Owner: {{ $task->owner?->name }} @endif
                        </div>
                    </div>
                    <a href="{{ route('tasks.show', $task) }}"
                       class="inline-flex shrink-0 items-center justify-center rounded-lg bg-forest-600 px-4 py-2 text-xs font-semibold text-canvas-paper hover:bg-forest-700 dark:bg-forest-500">
                        Review &amp; Verify
                    </a>
                </div>
            @endforeach
        </div>
        <div>{{ $tasks->links() }}</div>
    @else
        <x-ui.empty-state title="Verification queue is empty" description="No resolved tasks are currently waiting for your sign-off." />
    @endif
</div>
