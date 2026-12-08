<div class="mx-auto max-w-4xl space-y-4">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="inline-flex rounded-xl border border-canvas-border bg-canvas-paper p-1 dark:border-charcoal-700 dark:bg-charcoal-900">
            <button type="button" wire:click="setTab('active')"
                    class="rounded-lg px-4 py-2 text-xs font-semibold transition {{ $tab === 'active' ? 'bg-forest-600 text-canvas-paper shadow-sm dark:bg-forest-500' : 'text-charcoal-600 hover:text-charcoal-900 dark:text-charcoal-300 dark:hover:text-canvas' }}">
                Active Work
            </button>
            <button type="button" wire:click="setTab('history')"
                    class="rounded-lg px-4 py-2 text-xs font-semibold transition {{ $tab === 'history' ? 'bg-forest-600 text-canvas-paper shadow-sm dark:bg-forest-500' : 'text-charcoal-600 hover:text-charcoal-900 dark:text-charcoal-300 dark:hover:text-canvas' }}">
                Completed / Cancelled
            </button>
        </div>

        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search task # or title..." class="tms-input sm:w-64">
    </div>

    @if($tasks->isNotEmpty())
        <div class="space-y-3">
            @foreach($tasks as $task)
                <a href="{{ route('tasks.show', $task) }}"
                   class="block tms-surface p-4 sm:p-5 transition hover:border-forest-500">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-mono text-xs font-bold text-forest-700 dark:text-sage-200">{{ $task->task_no }}</span>
                        <x-ui.status-badge :status="$task->status" />
                    </div>

                    <h3 class="mt-1.5 font-display text-base font-semibold text-charcoal-900 dark:text-canvas">{{ $task->title }}</h3>

                    <div class="mt-1 text-xs text-charcoal-500 dark:text-charcoal-400">
                        {{ $task->department?->name }} &middot; {{ $task->category?->name }} &middot; {{ \App\Support\DateHelper::formatLocal($task->updated_at) }}
                    </div>

                    <div class="mt-3 flex flex-wrap items-center gap-1.5">
                        @foreach($task->activeAssignments as $a)
                            <span class="inline-flex items-center gap-1 rounded-md border border-sage-200 bg-sage-50 px-2 py-0.5 text-[11px] font-medium text-forest-800 dark:border-forest-700 dark:bg-forest-900/50 dark:text-sage-100">
                                <span class="flex h-4 w-4 items-center justify-center rounded-full bg-forest-600 text-[9px] font-bold text-canvas-paper">
                                    {{ strtoupper(mb_substr($a->user?->name ?? 'U', 0, 1)) }}
                                </span>
                                {{ $a->user?->name }}
                            </span>
                        @endforeach
                    </div>
                </a>
            @endforeach
        </div>
        <div>{{ $tasks->links() }}</div>
    @else
        <x-ui.empty-state
            :title="$tab === 'active' ? 'No active tasks assigned to you' : 'No closed tasks in history'"
            :description="$tab === 'active' ? 'Visit the Task Queue to pick an open task.' : 'Completed and cancelled tasks you worked on will appear here.'"
        >
            @if($tab === 'active')
                <a href="{{ route('task-queue.index') }}" class="inline-flex items-center rounded-lg bg-forest-600 px-4 py-2 text-xs font-semibold text-canvas-paper hover:bg-forest-700">
                    Browse Task Queue
                </a>
            @endif
        </x-ui.empty-state>
    @endif
</div>
