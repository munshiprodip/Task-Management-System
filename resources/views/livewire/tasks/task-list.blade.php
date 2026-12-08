@php
    $statusOptions = collect($statuses)->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()])->all();
    $deptOptions = $departments->map(fn ($d) => ['value' => (string) $d->id, 'label' => $d->name])->all();
    $catOptions = $categories->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name])->all();
    $staffOptions = $staffMembers->map(fn ($u) => ['value' => (string) $u->id, 'label' => $u->name.(!$u->is_active ? ' (Inactive)' : ''), 'meta' => $u->role->shortLabel()])->all();
    $sourceOptions = collect($sources)->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()])->all();
@endphp
<div class="space-y-4">
    <div class="tms-surface p-4">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <label class="tms-label mb-1">Search</label>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Task #, title, or requester..." class="tms-input">
            </div>

            <x-ui.searchable-select
                wire:model.live="status"
                label="Status"
                placeholder="All Statuses"
                :clearable="true"
                :options="$statusOptions"
            />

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

            <x-ui.searchable-select
                wire:model.live="staffId"
                label="Assigned User"
                placeholder="All Assigned Users"
                :clearable="true"
                :options="$staffOptions"
            />

            <x-ui.searchable-select
                wire:model.live="source"
                label="Source"
                placeholder="All Sources"
                :clearable="true"
                :options="$sourceOptions"
            />

            <div>
                <label class="tms-label mb-1">Created From</label>
                <input type="date" wire:model.live="dateFrom" aria-label="Created from date" class="tms-input">
            </div>

            <div>
                <label class="tms-label mb-1">Created To</label>
                <input type="date" wire:model.live="dateTo" aria-label="Created to date" class="tms-input">
            </div>
        </div>

        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-canvas-border pt-3 dark:border-charcoal-700">
            <button type="button" wire:click="clearFilters" class="text-xs font-semibold text-charcoal-500 hover:text-charcoal-900 hover:underline dark:text-charcoal-400 dark:hover:text-canvas">
                Reset filters
            </button>
            <a href="{{ route('tasks.create') }}"
               class="inline-flex items-center gap-1.5 rounded-lg bg-forest-600 px-3.5 py-2 text-xs font-semibold text-canvas-paper shadow-sm hover:bg-forest-700 dark:bg-forest-500">
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.25" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                New Task
            </a>
        </div>
    </div>

    {{-- Desktop Table --}}
    <div class="hidden overflow-hidden tms-surface md:block">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-canvas-border dark:divide-charcoal-700 text-sm">
                <thead class="bg-canvas-warm/70 dark:bg-charcoal-800/70 text-left text-[11px] font-bold uppercase tracking-wider text-charcoal-500 dark:text-charcoal-300">
                    <tr>
                        <th class="px-4 py-3">Task #</th>
                        <th class="px-4 py-3">Work Summary</th>
                        <th class="px-4 py-3">Assigned</th>
                        <th class="px-4 py-3">Owner</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Created (BDT)</th>
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-canvas-border dark:divide-charcoal-700">
                    @forelse($tasks as $task)
                        <tr class="transition hover:bg-sage-50/40 dark:hover:bg-charcoal-800/40">
                            <td class="px-4 py-3 whitespace-nowrap font-mono text-xs font-bold">
                                <a href="{{ route('tasks.show', $task) }}" class="text-forest-700 hover:underline dark:text-sage-200">
                                    {{ $task->task_no }}
                                </a>
                            </td>
                            <td class="px-4 py-3">
                                <a href="{{ route('tasks.show', $task) }}" class="font-semibold text-charcoal-900 hover:text-forest-700 dark:text-canvas dark:hover:text-sage-200">
                                    {{ $task->title }}
                                </a>
                                <div class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px] text-charcoal-500 dark:text-charcoal-400">
                                    <span class="rounded bg-canvas-warm px-1.5 py-0.5 dark:bg-charcoal-800">{{ $task->department?->name }}</span>
                                    <span>&middot;</span>
                                    <span>{{ $task->category?->name }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                @if($task->activeAssignments->isNotEmpty())
                                    <div class="flex flex-wrap items-center gap-1">
                                        @foreach($task->activeAssignments as $a)
                                            <span class="inline-flex items-center gap-1 rounded-md border border-sage-200 bg-sage-50 px-2 py-0.5 text-[11px] font-medium text-forest-800 dark:border-forest-700 dark:bg-forest-900/50 dark:text-sage-100"
                                                  title="{{ $a->user?->name }}">
                                                <span class="flex h-4 w-4 items-center justify-center rounded-full bg-forest-600 text-[9px] font-bold text-canvas-paper">
                                                    {{ strtoupper(mb_substr($a->user?->name ?? 'U', 0, 1)) }}
                                                </span>
                                                <span class="max-w-[90px] truncate">{{ $a->user?->name }}</span>
                                            </span>
                                        @endforeach
                                    </div>
                                @else
                                    <span class="text-xs italic text-charcoal-400">In Task Queue</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-charcoal-600 dark:text-charcoal-300">{{ $task->owner?->name }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <x-ui.status-badge :status="$task->status" />
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-xs text-charcoal-500 dark:text-charcoal-400">
                                {{ \App\Support\DateHelper::formatLocal($task->created_at) }}
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <a href="{{ route('tasks.show', $task) }}" class="rounded-md border border-canvas-border px-2.5 py-1 text-xs font-semibold text-charcoal-700 hover:bg-canvas-warm dark:border-charcoal-700 dark:text-charcoal-200 dark:hover:bg-charcoal-800">
                                    Open
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-6">
                                <x-ui.empty-state title="No matching tasks" description="Try adjusting your search or filter criteria, or record a new work request." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-canvas-border px-4 py-3 dark:border-charcoal-700">{{ $tasks->links() }}</div>
    </div>

    {{-- Mobile Cards --}}
    <div class="space-y-3 md:hidden">
        @forelse($tasks as $task)
            <a href="{{ route('tasks.show', $task) }}"
               class="block tms-surface p-4 transition hover:border-forest-500">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-mono text-xs font-bold text-forest-700 dark:text-sage-200">{{ $task->task_no }}</span>
                    <x-ui.status-badge :status="$task->status" />
                </div>
                <div class="mt-1.5 font-semibold text-charcoal-900 dark:text-canvas">{{ $task->title }}</div>
                <div class="mt-1 text-xs text-charcoal-500 dark:text-charcoal-400">
                    {{ $task->department?->name }} &middot; {{ $task->category?->name }} &middot; {{ \App\Support\DateHelper::formatLocal($task->created_at) }}
                </div>
            </a>
        @empty
            <x-ui.empty-state title="No matching tasks" description="Try clearing filters to see all recorded tasks." />
        @endforelse
        <div>{{ $tasks->links() }}</div>
    </div>
</div>
