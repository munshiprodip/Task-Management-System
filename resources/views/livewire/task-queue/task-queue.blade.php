@php
    $deptOptions = $departments->map(fn ($d) => ['value' => (string) $d->id, 'label' => $d->name])->all();
    $catOptions = $categories->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name])->all();
@endphp
<div class="space-y-4">
    <div class="tms-surface p-4 sm:p-5">
        <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">Common Task Queue</h2>
                <p class="text-xs text-charcoal-500 dark:text-charcoal-400">Open unassigned tasks available for immediate pickup by any active user.</p>
            </div>
            <span class="inline-flex w-fit items-center gap-1.5 rounded-full border border-gold-200 bg-gold-100 px-3 py-1 text-xs font-bold text-gold-700 dark:border-gold-700/40 dark:bg-gold-700/20 dark:text-gold-200">
                {{ $tasks->total() }} available
            </span>
        </div>

        <div class="mt-4 grid gap-3 sm:grid-cols-3">
            <div>
                <label class="tms-label mb-1">Search</label>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search task # or title..." class="tms-input">
            </div>

            <x-ui.searchable-select
                wire:model.live="departmentId"
                label="Department"
                placeholder="All Departments"
                :clearable="true"
                :options="$deptOptions"
            />

            <x-ui.searchable-select
                wire:model.live="categoryId"
                label="Category"
                placeholder="All Categories"
                :clearable="true"
                :options="$catOptions"
            />
        </div>
    </div>

    {{-- Work Board Grid --}}
    @if($tasks->isNotEmpty())
        <div class="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
            @foreach($tasks as $task)
                <div class="flex flex-col justify-between tms-surface p-5 transition hover:border-forest-500">
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-mono text-xs font-bold text-forest-700 dark:text-sage-200">{{ $task->task_no }}</span>
                            <span class="text-[11px] text-charcoal-400">{{ \App\Support\DateHelper::formatLocal($task->created_at) }}</span>
                        </div>

                        <h3 class="mt-2 font-display text-base font-semibold leading-snug text-charcoal-900 dark:text-canvas">
                            {{ $task->title }}
                        </h3>

                        <div class="mt-3 flex flex-wrap gap-1.5 text-[11px]">
                            <span class="rounded-md bg-canvas-warm px-2 py-0.5 font-medium text-charcoal-700 dark:bg-charcoal-800 dark:text-charcoal-200">
                                {{ $task->department?->name }}
                            </span>
                            <span class="rounded-md border border-sage-200 bg-sage-50 px-2 py-0.5 font-medium text-forest-800 dark:border-forest-700 dark:bg-forest-900/40 dark:text-sage-100">
                                {{ $task->category?->name }}
                            </span>
                        </div>
                    </div>

                    <div class="mt-4 border-t border-canvas-border pt-3 dark:border-charcoal-700">
                        <x-ui.button type="button"
                                     variant="primary"
                                     size="md"
                                     class="w-full"
                                     wire:click="pickTask({{ $task->id }})"
                                     wire:loading.attr="disabled">
                            Pick Task
                        </x-ui.button>
                    </div>
                </div>
            @endforeach
        </div>
        <div>{{ $tasks->links() }}</div>
    @else
        <x-ui.empty-state title="Queue is clear" description="All open tasks have been assigned. Check back later or view your assigned tasks in My Tasks." />
    @endif
</div>
