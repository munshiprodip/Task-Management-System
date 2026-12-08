@php
    $stateOptions = collect($states)->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()])->all();
    $freqOptions = collect($frequencies)->map(fn ($f) => ['value' => $f->value, 'label' => $f->label()])->all();
    $catOptions = $categories->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name])->all();
    $deptOptions = $departments->map(fn ($d) => ['value' => (string) $d->id, 'label' => $d->name])->all();
    $userOptions = $activeStaff->map(fn ($u) => ['value' => (string) $u->id, 'label' => $u->name, 'meta' => $u->role->shortLabel()])->all();
    $ownerOptions = $eligibleOwners->map(fn ($u) => ['value' => (string) $u->id, 'label' => $u->name, 'meta' => $u->role->shortLabel()])->all();
@endphp
<div class="space-y-4">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="w-full sm:w-56">
            <x-ui.searchable-select
                wire:model.live="stateFilter"
                label="Filter by State"
                placeholder="All States"
                :clearable="true"
                :options="$stateOptions"
            />
        </div>

        <x-ui.button type="button" variant="primary" size="md" wire:click="openCreate">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2.25" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
            New Schedule
        </x-ui.button>
    </div>

    @if($schedules->isNotEmpty())
        <div class="space-y-3">
            @foreach($schedules as $sched)
                @php
                    $nextLocal = $sched->next_run_at ? \App\Support\DateHelper::toLocal($sched->next_run_at) : null;
                @endphp
                <div class="tms-surface p-4 sm:p-5">
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div class="flex items-start gap-4 min-w-0">
                            {{-- Calendar-inspired date badge --}}
                            <div class="hidden h-14 w-14 shrink-0 flex-col items-center justify-center rounded-xl border border-canvas-border bg-canvas text-center dark:border-charcoal-700 dark:bg-charcoal-800 sm:flex">
                                @if($nextLocal)
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-terracotta-600 dark:text-terracotta-200">{{ $nextLocal->format('M') }}</span>
                                    <span class="font-display text-xl font-bold leading-none text-charcoal-900 dark:text-canvas">{{ $nextLocal->format('d') }}</span>
                                @else
                                    <span class="text-[10px] font-bold uppercase text-charcoal-400">—</span>
                                @endif
                            </div>

                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="font-display text-base font-semibold text-charcoal-900 dark:text-canvas">{{ $sched->title }}</h3>
                                    <x-ui.status-badge :status="$sched->state" />
                                    <span class="rounded-md border border-canvas-border bg-canvas-warm px-2 py-0.5 text-[11px] font-medium text-charcoal-700 dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-charcoal-200">
                                        {{ $sched->frequency->label() }}
                                    </span>
                                </div>

                                <div class="mt-1 text-xs text-charcoal-500 dark:text-charcoal-400">
                                    {{ $sched->department?->name }} &middot; {{ $sched->category?->name }} &middot; Owner: {{ $sched->owner?->name }}
                                </div>

                                <div class="mt-1.5 text-xs text-charcoal-700 dark:text-charcoal-300">
                                    Next run: <strong>{{ \App\Support\DateHelper::formatLocal($sched->next_run_at) }}</strong>
                                    @if($sched->last_run_at)
                                        &middot; Last run: {{ \App\Support\DateHelper::formatLocal($sched->last_run_at) }}
                                    @endif
                                    @if($sched->end_date)
                                        &middot; Ends: {{ $sched->end_date->format('d M Y') }}
                                    @endif
                                </div>

                                @if($sched->assignments->isNotEmpty())
                                    <div class="mt-2 flex flex-wrap gap-1">
                                        @foreach($sched->assignments as $a)
                                            <span class="rounded border border-sage-200 bg-sage-50 px-2 py-0.5 text-[11px] font-medium text-forest-800 dark:border-forest-700 dark:bg-forest-900/40 dark:text-sage-100">
                                                {{ $a->user?->name }}
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-2 text-xs shrink-0">
                            <button type="button" wire:click="$set('viewingId', {{ $sched->id }})" class="rounded-md border border-canvas-border px-2.5 py-1 font-semibold text-charcoal-700 hover:bg-canvas-warm dark:border-charcoal-700 dark:text-charcoal-200">History</button>
                            @if(in_array($sched->state, [\App\Enums\ScheduleState::Enabled, \App\Enums\ScheduleState::Paused], true))
                                <button type="button" wire:click="openEdit({{ $sched->id }})" class="rounded-md border border-canvas-border px-2.5 py-1 font-semibold text-forest-700 hover:bg-sage-50 dark:border-charcoal-700 dark:text-sage-200">Edit</button>
                            @else
                                <button type="button" wire:click="cloneSchedule({{ $sched->id }})" class="rounded-md border border-canvas-border px-2.5 py-1 font-semibold text-forest-700 hover:bg-sage-50 dark:border-charcoal-700 dark:text-sage-200">Clone</button>
                            @endif
                            @if($sched->state === \App\Enums\ScheduleState::Enabled)
                                <button type="button" wire:click="pause({{ $sched->id }})" class="rounded-md border border-gold-200 bg-gold-50 px-2.5 py-1 font-semibold text-gold-700 hover:bg-gold-100 dark:border-gold-700/40 dark:bg-gold-700/20 dark:text-gold-200">Pause</button>
                            @elseif($sched->state === \App\Enums\ScheduleState::Paused)
                                <button type="button" wire:click="resume({{ $sched->id }})" class="rounded-md border border-sage-200 bg-sage-50 px-2.5 py-1 font-semibold text-forest-700 hover:bg-sage-100 dark:border-forest-700 dark:bg-forest-900/40 dark:text-sage-200">Resume</button>
                            @endif
                            @if($sched->state !== \App\Enums\ScheduleState::Disabled)
                                <button type="button" wire:click="disable({{ $sched->id }})" wire:confirm="Disable this schedule permanently? Disabled schedules cannot be resumed." class="rounded-md border border-terracotta-200 px-2.5 py-1 font-semibold text-terracotta-600 hover:bg-terracotta-50 dark:border-terracotta-700/40 dark:text-terracotta-200">Disable</button>
                            @endif
                            @if($isAdmin)
                                <button type="button" wire:click="openTransfer({{ $sched->id }})" class="rounded-md border border-canvas-border px-2.5 py-1 font-semibold text-charcoal-600 hover:bg-canvas-warm dark:border-charcoal-700 dark:text-charcoal-300">Transfer</button>
                            @endif
                        </div>
                    </div>

                    @if($sched->last_error)
                        <div class="mt-3 rounded-lg border border-terracotta-200 bg-terracotta-50 px-3 py-2 text-xs text-terracotta-700 dark:border-terracotta-700/50 dark:bg-terracotta-700/20 dark:text-terracotta-200">
                            <strong>Generation Error ({{ \App\Support\DateHelper::formatLocal($sched->last_error_at) }}):</strong> {{ $sched->last_error }}
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
        <div>{{ $schedules->links() }}</div>
    @else
        <x-ui.empty-state title="No scheduled tasks" description="Create a one-time or recurring schedule to automatically generate planned work." />
    @endif

    {{-- Create/Edit Schedule Modal --}}
    @if($showFormModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-charcoal-950/60 p-4 overflow-y-auto backdrop-blur-[2px]">
            <div class="w-full max-w-2xl tms-surface p-6 shadow-2xl">
                <h3 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">{{ $editingId ? 'Edit Schedule' : 'Create Schedule' }}</h3>

                @error('form')
                    <div class="mt-3 rounded-lg border border-terracotta-200 bg-terracotta-50 p-3 text-xs text-terracotta-700 dark:border-terracotta-700/50 dark:bg-terracotta-700/20 dark:text-terracotta-200">{{ $message }}</div>
                @enderror

                <form wire:submit="save" class="mt-4 space-y-4">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-ui.searchable-select wire:model="category_id" label="Category" placeholder="Select category..." :required="true" :options="$catOptions" />
                        <x-ui.searchable-select wire:model="department_id" label="Department" placeholder="Select department..." :required="true" :options="$deptOptions" />
                    </div>

                    <x-bilingual-input
                        wire:model="title"
                        label="Title"
                        :required="true"
                        maxlength="200"
                    />

                    <x-bilingual-textarea
                        wire:model="description"
                        label="Description"
                        :required="true"
                        :rows="3"
                        maxlength="10000"
                    />

                    <div class="grid gap-3 sm:grid-cols-3">
                        <x-ui.searchable-select wire:model="frequency" label="Recurrence" :required="true" :options="$freqOptions" />
                        <div>
                            <label class="tms-label mb-1">First Run (BDT) *</label>
                            <input type="datetime-local" wire:model="first_run_local" required class="tms-input">
                        </div>
                        <div>
                            <label class="tms-label mb-1">End Date (inclusive)</label>
                            <input type="date" wire:model="end_date" class="tms-input">
                        </div>
                    </div>

                    <p class="text-[11px] text-charcoal-500 dark:text-charcoal-400">
                        Monthly schedules preserve the anchor day (clamping to the last day of shorter months, e.g. Jan 31 &rarr; Feb 28/29 &rarr; Mar 31). Pausing skips occurrences during pause.
                    </p>

                    <x-ui.searchable-multi-select
                        wire:model="staff_ids"
                        label="Assigned Users (at least 1 required)"
                        placeholder="Select users..."
                        :required="true"
                        :options="$userOptions"
                        :error="$errors->first('staff_ids')"
                    />

                    <div class="flex justify-end gap-2 pt-2">
                        <x-ui.button type="button" variant="secondary" wire:click="$set('showFormModal', false)">Cancel</x-ui.button>
                        <x-ui.button type="submit" variant="primary">Save Schedule</x-ui.button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- History Modal --}}
    @if($viewingSchedule)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-charcoal-950/60 p-4 overflow-y-auto backdrop-blur-[2px]">
            <div class="w-full max-w-2xl tms-surface p-6 shadow-2xl">
                <div class="flex items-center justify-between border-b border-canvas-border pb-3 dark:border-charcoal-700">
                    <h3 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">{{ $viewingSchedule->title }} — History</h3>
                    <button type="button" wire:click="$set('viewingId', null)" class="text-xs font-semibold text-charcoal-500 hover:underline">Close</button>
                </div>

                <div class="mt-4 space-y-4">
                    <div>
                        <h4 class="tms-label">Generated Tasks (latest 25)</h4>
                        <div class="mt-2 max-h-44 overflow-y-auto divide-y divide-canvas-border rounded-lg border border-canvas-border text-xs dark:divide-charcoal-700 dark:border-charcoal-700">
                            @forelse($viewingSchedule->generatedTasks as $gt)
                                <div class="flex items-center justify-between px-3 py-2">
                                    <a href="{{ route('tasks.show', $gt) }}" class="font-mono font-bold text-forest-700 hover:underline dark:text-sage-200">{{ $gt->task_no }}</a>
                                    <span>{{ \App\Support\DateHelper::formatLocal($gt->scheduled_for) }}</span>
                                    <x-ui.status-badge :status="$gt->status" />
                                </div>
                            @empty
                                <div class="p-3 text-center text-charcoal-400">No tasks generated yet.</div>
                            @endforelse
                        </div>
                    </div>

                    <div>
                        <h4 class="tms-label">Configuration Audit Log</h4>
                        <div class="mt-2 max-h-40 overflow-y-auto space-y-1.5 text-xs text-charcoal-700 dark:text-charcoal-300">
                            @foreach(array_reverse($viewingSchedule->change_history ?? []) as $entry)
                                <div class="rounded-lg border border-canvas-border bg-canvas px-3 py-1.5 dark:border-charcoal-700 dark:bg-charcoal-800">
                                    <strong>{{ $entry['actor_name'] ?? 'System' }}</strong> {{ $entry['action'] ?? '' }}
                                    &middot; {{ \App\Support\DateHelper::formatLocal(\Carbon\CarbonImmutable::parse($entry['at'])) }}
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Transfer Owner Modal --}}
    @if($transferringId)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-charcoal-950/60 p-4 backdrop-blur-[2px]">
            <div class="w-full max-w-md tms-surface p-6 shadow-2xl">
                <h3 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">Transfer Schedule Ownership</h3>
                <form wire:submit="saveTransfer" class="mt-4 space-y-4">
                    <x-ui.searchable-select wire:model="newOwnerId" label="New Owner" :required="true" :options="$ownerOptions" />
                    <x-bilingual-textarea
                        wire:model="transferReason"
                        label="Reason"
                        :required="true"
                        :rows="2"
                        placeholder="Reason for transfer..."
                    />
                    <div class="flex justify-end gap-2">
                        <x-ui.button type="button" variant="secondary" size="sm" wire:click="$set('transferringId', null)">Cancel</x-ui.button>
                        <x-ui.button type="submit" variant="primary" size="sm">Transfer</x-ui.button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
