@php
    $statusOptions = collect($statuses)->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()])->all();
    $deptOptions = $departments->map(fn ($d) => ['value' => (string) $d->id, 'label' => $d->name])->all();
    $catOptions = $categories->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name])->all();
    $staffOptions = $staffMembers->map(fn ($u) => ['value' => (string) $u->id, 'label' => $u->name, 'meta' => $u->role->shortLabel()])->all();
    $dateFieldOptions = [
        ['value' => 'created_at', 'label' => 'Filter by Created Date'],
        ['value' => 'completed_at', 'label' => 'Filter by Completed Date'],
    ];
    $presets = [
        'all' => 'All Tasks',
        'pending' => 'Pending',
        'resolved' => 'Resolved',
        'completed' => 'Completed',
        'staff_wise' => 'User-wise',
        'department_wise' => 'Department-wise',
        'category_wise' => 'Category-wise',
        'scheduled' => 'Scheduled',
        'reassignments' => 'Reassignments',
    ];
@endphp
<div class="space-y-4">
    {{-- Preset tabs --}}
    <div class="flex flex-wrap gap-1.5 tms-surface p-2 no-print">
        @foreach($presets as $key => $label)
            <button type="button" wire:click="setPreset('{{ $key }}')"
                    class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ $preset === $key ? 'bg-forest-600 text-canvas-paper shadow-sm dark:bg-forest-500' : 'text-charcoal-600 hover:bg-canvas-warm dark:text-charcoal-300 dark:hover:bg-charcoal-800' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    {{-- Filters --}}
    <div class="tms-surface p-4 no-print">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            @if(in_array($preset, ['all', 'staff_wise', 'department_wise', 'category_wise'], true))
                <x-ui.searchable-select wire:model.live="status" label="Status" placeholder="All Statuses" :clearable="true" :options="$statusOptions" />
            @endif

            @if(!in_array($preset, ['scheduled', 'reassignments'], true))
                <x-ui.searchable-select wire:model.live="departmentId" label="Department" placeholder="All Departments" :clearable="true" :options="$deptOptions" />
                <x-ui.searchable-select wire:model.live="categoryId" label="Category" placeholder="All Categories" :clearable="true" :options="$catOptions" />
                <x-ui.searchable-select wire:model.live="staffId" label="User" placeholder="All Users" :clearable="true" :options="$staffOptions" />
            @endif

            @if($preset === 'completed')
                <x-ui.searchable-select wire:model.live="dateField" label="Date Field" :options="$dateFieldOptions" />
            @endif

            <div>
                <label class="tms-label mb-1">From Date</label>
                <input type="date" wire:model.live="dateFrom" aria-label="Date from" class="tms-input">
            </div>

            <div>
                <label class="tms-label mb-1">To Date</label>
                <input type="date" wire:model.live="dateTo" aria-label="Date to" class="tms-input">
            </div>
        </div>

        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-canvas-border pt-3 dark:border-charcoal-700">
            <span class="text-xs text-charcoal-500 dark:text-charcoal-400">
                Date range applies to {{ $preset === 'completed' && $dateField === 'completed_at' ? 'completion date' : 'task creation date' }} (Asia/Dhaka).
            </span>
            <div class="flex gap-2">
                <x-ui.button type="button" variant="secondary" size="sm" onclick="window.print()">Print View</x-ui.button>
                <a href="{{ route('reports.export', $filters) }}"
                   class="inline-flex items-center rounded-lg bg-forest-600 px-3.5 py-1.5 text-xs font-semibold text-canvas-paper hover:bg-forest-700 dark:bg-forest-500">
                    Export CSV
                </a>
            </div>
        </div>
    </div>

    {{-- Report Table --}}
    <div class="overflow-hidden tms-surface">
        <div class="overflow-x-auto">
            @if(in_array($preset, ['department_wise', 'category_wise'], true))
                <table class="min-w-full divide-y divide-canvas-border dark:divide-charcoal-700 text-sm">
                    <thead class="bg-canvas-warm/70 dark:bg-charcoal-800/70 text-left text-[11px] font-bold uppercase tracking-wider text-charcoal-500">
                        <tr>
                            <th class="px-4 py-3">{{ $preset === 'department_wise' ? 'Department' : 'Category' }}</th>
                            <th class="px-4 py-3 text-right">Distinct Tasks</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-canvas-border dark:divide-charcoal-700">
                        @forelse($rows as $row)
                            <tr>
                                <td class="px-4 py-3 font-medium text-charcoal-900 dark:text-canvas">{{ $row->group_name }}</td>
                                <td class="px-4 py-3 text-right font-bold">{{ $row->total_count }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="px-4 py-8 text-center text-xs text-charcoal-400">No matching records.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @elseif($preset === 'staff_wise')
                <table class="min-w-full divide-y divide-canvas-border dark:divide-charcoal-700 text-sm">
                    <thead class="bg-canvas-warm/70 dark:bg-charcoal-800/70 text-left text-[11px] font-bold uppercase tracking-wider text-charcoal-500">
                        <tr>
                            <th class="px-4 py-3">User</th>
                            <th class="px-4 py-3">Membership</th>
                            <th class="px-4 py-3">Task #</th>
                            <th class="px-4 py-3">Title</th>
                            <th class="px-4 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-canvas-border dark:divide-charcoal-700">
                        @forelse($rows as $row)
                            <tr>
                                <td class="px-4 py-3 font-medium text-charcoal-900 dark:text-canvas">{{ $row->user?->name }}</td>
                                <td class="px-4 py-3 text-xs">{{ $row->is_currently_active ? 'Active' : 'Historical' }}</td>
                                <td class="px-4 py-3 font-mono text-xs font-bold text-forest-700 dark:text-sage-200">
                                    <a href="{{ route('tasks.show', $row->task_id) }}">{{ $row->task?->task_no }}</a>
                                </td>
                                <td class="px-4 py-3">{{ $row->task?->title }}</td>
                                <td class="px-4 py-3 text-xs">{{ $row->task?->status?->label() }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-xs text-charcoal-400">No matching records.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="border-t border-canvas-border px-4 py-3 dark:border-charcoal-700 no-print">{{ $rows->links() }}</div>
            @elseif($preset === 'scheduled')
                <table class="min-w-full divide-y divide-canvas-border dark:divide-charcoal-700 text-sm">
                    <thead class="bg-canvas-warm/70 dark:bg-charcoal-800/70 text-left text-[11px] font-bold uppercase tracking-wider text-charcoal-500">
                        <tr>
                            <th class="px-4 py-3">Schedule</th>
                            <th class="px-4 py-3">Frequency</th>
                            <th class="px-4 py-3">State</th>
                            <th class="px-4 py-3">Generated Tasks</th>
                            <th class="px-4 py-3">Next Run (BDT)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-canvas-border dark:divide-charcoal-700">
                        @forelse($rows as $row)
                            <tr>
                                <td class="px-4 py-3 font-medium text-charcoal-900 dark:text-canvas">{{ $row->title }}</td>
                                <td class="px-4 py-3 text-xs">{{ $row->frequency->label() }}</td>
                                <td class="px-4 py-3 text-xs">{{ $row->state->label() }}</td>
                                <td class="px-4 py-3 text-xs">{{ $row->generated_tasks_count }}</td>
                                <td class="px-4 py-3 text-xs">{{ \App\Support\DateHelper::formatLocal($row->next_run_at) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-xs text-charcoal-400">No schedules found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="border-t border-canvas-border px-4 py-3 dark:border-charcoal-700 no-print">{{ $rows->links() }}</div>
            @elseif($preset === 'reassignments')
                <table class="min-w-full divide-y divide-canvas-border dark:divide-charcoal-700 text-sm">
                    <thead class="bg-canvas-warm/70 dark:bg-charcoal-800/70 text-left text-[11px] font-bold uppercase tracking-wider text-charcoal-500">
                        <tr>
                            <th class="px-4 py-3">Task #</th>
                            <th class="px-4 py-3">Requester</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Reason</th>
                            <th class="px-4 py-3">Requested (BDT)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-canvas-border dark:divide-charcoal-700">
                        @forelse($rows as $row)
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs font-bold text-forest-700 dark:text-sage-200"><a href="{{ route('tasks.show', $row->task_id) }}">{{ $row->task?->task_no }}</a></td>
                                <td class="px-4 py-3 text-xs">{{ $row->requester?->name }}</td>
                                <td class="px-4 py-3 text-xs">{{ $row->status->label() }}</td>
                                <td class="px-4 py-3 text-xs">{{ $row->reason }}</td>
                                <td class="px-4 py-3 text-xs">{{ \App\Support\DateHelper::formatLocal($row->created_at) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-xs text-charcoal-400">No reassignment requests found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="border-t border-canvas-border px-4 py-3 dark:border-charcoal-700 no-print">{{ $rows->links() }}</div>
            @else
                <table class="min-w-full divide-y divide-canvas-border dark:divide-charcoal-700 text-sm">
                    <thead class="bg-canvas-warm/70 dark:bg-charcoal-800/70 text-left text-[11px] font-bold uppercase tracking-wider text-charcoal-500">
                        <tr>
                            <th class="px-4 py-3">Task #</th>
                            <th class="px-4 py-3">Title</th>
                            <th class="px-4 py-3">Department</th>
                            <th class="px-4 py-3">Assigned Users</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Created (BDT)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-canvas-border dark:divide-charcoal-700">
                        @forelse($rows as $task)
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs font-bold text-forest-700 dark:text-sage-200">
                                    <a href="{{ route('tasks.show', $task) }}">{{ $task->task_no }}</a>
                                </td>
                                <td class="px-4 py-3 font-medium text-charcoal-900 dark:text-canvas">{{ $task->title }}</td>
                                <td class="px-4 py-3 text-xs">{{ $task->department?->name }}</td>
                                <td class="px-4 py-3 text-xs">{{ $task->activeAssignments->map(fn ($a) => $a->user?->name)->filter()->implode(', ') ?: 'Unassigned' }}</td>
                                <td class="px-4 py-3 text-xs"><x-ui.status-badge :status="$task->status" /></td>
                                <td class="px-4 py-3 text-xs">{{ \App\Support\DateHelper::formatLocal($task->created_at) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-xs text-charcoal-400">No matching tasks.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="border-t border-canvas-border px-4 py-3 dark:border-charcoal-700 no-print">{{ $rows->links() }}</div>
            @endif
        </div>
    </div>
</div>
