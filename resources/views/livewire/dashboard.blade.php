<div class="space-y-6">
    {{-- Editorial Header Strip & Date Scope --}}
    <div class="flex flex-col gap-3 rounded-xl border border-canvas-border bg-canvas-paper px-5 py-4 shadow-card dark:border-charcoal-700 dark:bg-charcoal-900 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">
                Good {{ \App\Support\DateHelper::toLocal(now())->hour < 12 ? 'morning' : (\App\Support\DateHelper::toLocal(now())->hour < 17 ? 'afternoon' : 'evening') }}, {{ $user->name }}
            </h2>
            <p class="text-xs text-charcoal-500 dark:text-charcoal-400">
                {{ $user->canAssignTasks() ? 'Hospital-wide work register' : ($user->isReceptionist() ? 'Submitted requests, assigned work & open queue' : 'Your assigned work & open queue') }}
                &middot; {{ ($dateFrom || $dateTo) ? 'Filtered by creation date (Asia/Dhaka)' : 'All dates' }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <input type="date" wire:model.live="dateFrom" aria-label="Created from" class="tms-input !w-auto !py-1.5 !text-xs">
            <span class="text-xs text-charcoal-400">to</span>
            <input type="date" wire:model.live="dateTo" aria-label="Created to" class="tms-input !w-auto !py-1.5 !text-xs">
            @if($dateFrom || $dateTo)
                <button type="button" wire:click="clearDates" class="text-xs font-semibold text-terracotta-600 hover:underline dark:text-terracotta-200">Clear</button>
            @endif
        </div>
    </div>

    {{-- Bento Grid --}}
    <div class="grid gap-4 lg:grid-cols-12">
        {{-- Task Distribution & Total (7 cols for assigners, 8 cols for staff) --}}
        <div class="{{ $user->canAssignTasks() ? 'lg:col-span-7' : 'lg:col-span-8' }} tms-surface p-5">
            <div class="flex items-baseline justify-between gap-4">
                <div>
                    <span class="text-[11px] font-bold uppercase tracking-widest text-charcoal-400">Work Distribution</span>
                    <div class="mt-1 flex items-baseline gap-2.5">
                        <span class="font-display text-4xl font-bold tracking-tight text-charcoal-900 dark:text-canvas">{{ $counts['total'] }}</span>
                        <span class="text-xs text-charcoal-500 dark:text-charcoal-400">distinct tasks recorded</span>
                    </div>
                </div>
                @if($user->canAssignTasks())
                    <a href="{{ route('tasks.index') }}" class="text-xs font-semibold text-forest-700 hover:underline dark:text-sage-200">All Tasks &rarr;</a>
                @elseif($user->isReceptionist())
                    <a href="{{ route('tasks.index') }}" class="text-xs font-semibold text-forest-700 hover:underline dark:text-sage-200">My Created Tasks &rarr;</a>
                @endif
            </div>

            {{-- Proportional stacked bar --}}
            @php
                $totalSafe = max(1, $counts['total']);
                $segments = [
                    ['label' => 'Open', 'count' => $counts['open'], 'bar' => 'bg-gold-500'],
                    ['label' => 'Assigned', 'count' => $counts['assigned'], 'bar' => 'bg-sage-300 dark:bg-forest-400'],
                    ['label' => 'In Progress', 'count' => $counts['in_progress'], 'bar' => 'bg-terracotta-500'],
                    ['label' => 'Resolved', 'count' => $counts['resolved'], 'bar' => 'bg-forest-500'],
                    ['label' => 'Completed', 'count' => $counts['completed'], 'bar' => 'bg-forest-700 dark:bg-forest-600'],
                    ['label' => 'Cancelled', 'count' => $counts['cancelled'], 'bar' => 'bg-charcoal-200 dark:bg-charcoal-700'],
                ];
            @endphp

            <div class="mt-4 flex h-2.5 w-full overflow-hidden rounded-full bg-canvas-warm dark:bg-charcoal-800">
                @foreach($segments as $seg)
                    @if($seg['count'] > 0)
                        <div class="{{ $seg['bar'] }}" style="width: {{ round(($seg['count'] / $totalSafe) * 100, 2) }}%" title="{{ $seg['label'] }}: {{ $seg['count'] }}"></div>
                    @endif
                @endforeach
            </div>

            <div class="mt-4 grid grid-cols-3 gap-3 sm:grid-cols-6">
                @foreach($segments as $seg)
                    <div class="rounded-lg border border-canvas-border/70 bg-canvas/60 px-2.5 py-2 dark:border-charcoal-700 dark:bg-charcoal-800/60">
                        <div class="flex items-center gap-1.5 text-[11px] text-charcoal-500 dark:text-charcoal-400">
                            <span class="h-2 w-2 rounded-full {{ $seg['bar'] }}"></span>
                            <span class="truncate">{{ $seg['label'] }}</span>
                        </div>
                        <div class="mt-0.5 text-base font-bold text-charcoal-900 dark:text-canvas">{{ $seg['count'] }}</div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Actionable Queue Spotlight (5 cols for assigners, 4 cols for staff) --}}
        <div class="{{ $user->canAssignTasks() ? 'lg:col-span-5' : 'lg:col-span-4' }} flex flex-col justify-between rounded-xl border border-forest-700/20 bg-forest-600 p-5 text-canvas-paper shadow-editorial tms-paper-texture">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <span class="text-[11px] font-bold uppercase tracking-widest text-sage-200">Common Task Queue</span>
                    <div class="mt-1 font-display text-4xl font-bold">{{ $queueCount }}</div>
                    <p class="mt-1 text-xs text-sage-100/90">
                        {{ $queueCount === 1 ? 'Open task awaiting pickup by any active user.' : 'Open tasks awaiting pickup by any active user.' }}
                    </p>
                </div>
                <a href="{{ route('task-queue.index') }}"
                   class="shrink-0 rounded-lg bg-gold-500 px-3 py-1.5 text-xs font-bold text-charcoal-900 shadow-sm transition hover:bg-gold-200">
                    Open Queue
                </a>
            </div>

            <div class="mt-4 flex flex-wrap gap-2 border-t border-canvas-paper/15 pt-3 text-xs">
                <a href="{{ route('my-tasks.index') }}" class="rounded-lg bg-forest-700/80 px-3 py-1.5 font-medium text-canvas-paper hover:bg-forest-800">
                    My Tasks ({{ $myAssignedTasks->count() }})
                </a>
                @if($user->canCreateTasks())
                    <a href="{{ route('tasks.create') }}" class="rounded-lg bg-canvas-paper/15 px-3 py-1.5 font-medium text-canvas-paper hover:bg-canvas-paper/25">
                        + Record Request
                    </a>
                @endif
            </div>
        </div>

        {{-- Actionable Queues for Assigners/Admins --}}
        @if($user->canAssignTasks())
            <div class="lg:col-span-6 tms-surface p-5">
                <div class="flex items-center justify-between border-b border-canvas-border pb-3 dark:border-charcoal-700">
                    <div>
                        <h3 class="font-display text-base font-semibold text-charcoal-900 dark:text-canvas">Awaiting Verification</h3>
                        <p class="text-[11px] text-charcoal-500 dark:text-charcoal-400">Resolved work ready for sign-off or return</p>
                    </div>
                    <a href="{{ route('queues.verification') }}" class="text-xs font-semibold text-forest-700 hover:underline dark:text-sage-200">Queue &rarr;</a>
                </div>

                <div class="mt-3 space-y-2">
                    @forelse($awaitingVerification as $t)
                        <a href="{{ route('tasks.show', $t) }}"
                           class="flex items-center justify-between gap-3 rounded-lg border border-canvas-border/70 bg-canvas/50 px-3 py-2.5 transition hover:border-forest-500 dark:border-charcoal-700 dark:bg-charcoal-800/50">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="font-mono text-[11px] font-bold text-forest-700 dark:text-sage-200">{{ $t->task_no }}</span>
                                    <span class="truncate text-xs font-semibold text-charcoal-900 dark:text-canvas">{{ $t->title }}</span>
                                </div>
                                <div class="mt-0.5 text-[11px] text-charcoal-500 dark:text-charcoal-400">
                                    Resolved by {{ $t->resolver?->name }} &middot; {{ $t->department?->name }}
                                </div>
                            </div>
                            <span class="shrink-0 rounded-md bg-sage-100 px-2 py-1 text-[11px] font-semibold text-forest-800 dark:bg-forest-800 dark:text-sage-100">Verify</span>
                        </a>
                    @empty
                        <p class="py-4 text-center text-xs text-charcoal-400">All resolved tasks have been verified.</p>
                    @endforelse
                </div>
            </div>

            <div class="lg:col-span-6 tms-surface p-5">
                <div class="flex items-center justify-between border-b border-canvas-border pb-3 dark:border-charcoal-700">
                    <div>
                        <h3 class="font-display text-base font-semibold text-charcoal-900 dark:text-canvas">Pending Reassignments</h3>
                        <p class="text-[11px] text-charcoal-500 dark:text-charcoal-400">Transfer requests awaiting your decision</p>
                    </div>
                    <a href="{{ route('queues.reassignments') }}" class="text-xs font-semibold text-terracotta-600 hover:underline dark:text-terracotta-200">Decide &rarr;</a>
                </div>

                <div class="mt-3 space-y-2">
                    @forelse($pendingReassignments as $req)
                        <a href="{{ route('tasks.show', $req->task_id) }}"
                           class="flex items-center justify-between gap-3 rounded-lg border border-terracotta-200/70 bg-terracotta-50/40 px-3 py-2.5 transition hover:border-terracotta-500 dark:border-terracotta-700/40 dark:bg-terracotta-700/10">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="font-mono text-[11px] font-bold text-terracotta-700 dark:text-terracotta-200">{{ $req->task?->task_no }}</span>
                                    <span class="truncate text-xs font-semibold text-charcoal-900 dark:text-canvas">{{ $req->requester?->name }}</span>
                                </div>
                                <div class="mt-0.5 truncate text-[11px] text-charcoal-500 dark:text-charcoal-400">{{ $req->reason }}</div>
                            </div>
                            <span class="shrink-0 rounded-md bg-terracotta-500 px-2 py-1 text-[11px] font-semibold text-canvas-paper">Review</span>
                        </a>
                    @empty
                        <p class="py-4 text-center text-xs text-charcoal-400">No pending reassignment requests.</p>
                    @endforelse
                </div>
            </div>
        @endif

        {{-- My Created Tasks (Receptionist) --}}
        @if($user->isReceptionist())
            <div class="lg:col-span-12 tms-surface p-5">
                <div class="flex items-center justify-between border-b border-canvas-border pb-3 dark:border-charcoal-700">
                    <div>
                        <h3 class="font-display text-base font-semibold text-charcoal-900 dark:text-canvas">My Created Tasks</h3>
                        <p class="text-[11px] text-charcoal-500 dark:text-charcoal-400">Latest requests you logged and their current status</p>
                    </div>
                    <a href="{{ route('tasks.index') }}" class="text-xs font-semibold text-forest-700 hover:underline dark:text-sage-200">View all &rarr;</a>
                </div>
                <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-5">
                    @forelse($myCreatedTasks as $ct)
                        <a href="{{ route('tasks.show', $ct) }}"
                           class="block rounded-lg border border-canvas-border/70 bg-canvas/50 px-3 py-2.5 transition hover:border-forest-500 dark:border-charcoal-700 dark:bg-charcoal-800/50">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono text-[11px] font-bold text-forest-700 dark:text-sage-200">{{ $ct->task_no }}</span>
                                <x-ui.status-badge :status="$ct->status" />
                            </div>
                            <div class="mt-1 truncate text-xs font-semibold text-charcoal-900 dark:text-canvas">{{ $ct->title }}</div>
                            <div class="mt-0.5 text-[11px] text-charcoal-500 dark:text-charcoal-400">{{ $ct->department?->name }}</div>
                        </a>
                    @empty
                        <p class="col-span-full py-4 text-center text-xs text-charcoal-400">You have not created any tasks yet.</p>
                    @endforelse
                </div>
            </div>
        @endif

        {{-- My Assigned Tasks (All Roles) --}}
        <div class="{{ $user->canAssignTasks() ? 'lg:col-span-4' : 'lg:col-span-6' }} tms-surface p-5">
            <div class="flex items-center justify-between border-b border-canvas-border pb-3 dark:border-charcoal-700">
                <h3 class="font-display text-base font-semibold text-charcoal-900 dark:text-canvas">My Active Tasks</h3>
                <a href="{{ route('my-tasks.index') }}" class="text-xs font-semibold text-forest-700 hover:underline dark:text-sage-200">View all</a>
            </div>
            <div class="mt-3 space-y-2">
                @forelse($myAssignedTasks as $task)
                    <a href="{{ route('tasks.show', $task) }}"
                       class="block rounded-lg border border-canvas-border/70 bg-canvas/50 px-3 py-2.5 transition hover:border-forest-500 dark:border-charcoal-700 dark:bg-charcoal-800/50">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-mono text-[11px] font-bold text-forest-700 dark:text-sage-200">{{ $task->task_no }}</span>
                            <x-ui.status-badge :status="$task->status" />
                        </div>
                        <div class="mt-1 truncate text-xs font-semibold text-charcoal-900 dark:text-canvas">{{ $task->title }}</div>
                        <div class="mt-0.5 text-[11px] text-charcoal-500 dark:text-charcoal-400">{{ $task->department?->name }}</div>
                    </a>
                @empty
                    <p class="py-4 text-center text-xs text-charcoal-400">No active tasks assigned to you.</p>
                @endforelse
            </div>
        </div>

        {{-- Recent Activity Feed --}}
        <div class="{{ $user->canAssignTasks() ? 'lg:col-span-4' : 'lg:col-span-6' }} tms-surface p-5">
            <div class="border-b border-canvas-border pb-3 dark:border-charcoal-700">
                <h3 class="font-display text-base font-semibold text-charcoal-900 dark:text-canvas">Recent Activity</h3>
            </div>
            <ol class="mt-3 space-y-2.5 text-xs">
                @forelse($recentActivities as $act)
                    <li class="flex items-start gap-2.5">
                        <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-forest-600 dark:bg-sage-200"></span>
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('tasks.show', $act->task_id) }}" class="font-mono text-[11px] font-semibold text-forest-700 hover:underline dark:text-sage-200">
                                {{ $act->task?->task_no }}
                            </a>
                            <span class="text-charcoal-700 dark:text-charcoal-200">
                                {{ $act->actor?->name ?? 'Scheduler' }} &middot; {{ str_replace('_', ' ', $act->event_type) }}
                            </span>
                            <div class="text-[10px] text-charcoal-400">{{ \App\Support\DateHelper::formatLocal($act->created_at) }}</div>
                        </div>
                    </li>
                @empty
                    <li class="py-4 text-center text-charcoal-400">No recent activity.</li>
                @endforelse
            </ol>
        </div>

        {{-- Upcoming Schedules (Assigner/Admin) --}}
        @if($user->canAssignTasks())
            <div class="lg:col-span-4 tms-surface p-5">
                <div class="flex items-center justify-between border-b border-canvas-border pb-3 dark:border-charcoal-700">
                    <h3 class="font-display text-base font-semibold text-charcoal-900 dark:text-canvas">Upcoming Schedules</h3>
                    <a href="{{ route('schedules.index') }}" class="text-xs font-semibold text-forest-700 hover:underline dark:text-sage-200">Manage</a>
                </div>
                <div class="mt-3 space-y-2">
                    @forelse($upcomingSchedules as $sched)
                        <div class="rounded-lg border border-canvas-border/70 bg-canvas/50 px-3 py-2.5 text-xs dark:border-charcoal-700 dark:bg-charcoal-800/50">
                            <div class="flex items-center justify-between gap-2">
                                <span class="truncate font-semibold text-charcoal-900 dark:text-canvas">{{ $sched->title }}</span>
                                <span class="shrink-0 rounded bg-sage-100 px-1.5 py-0.5 text-[10px] font-semibold text-forest-800 dark:bg-forest-800 dark:text-sage-100">
                                    {{ $sched->frequency->label() }}
                                </span>
                            </div>
                            <div class="mt-0.5 text-[11px] text-charcoal-500 dark:text-charcoal-400">
                                Next: {{ \App\Support\DateHelper::formatLocal($sched->next_run_at) }}
                            </div>
                        </div>
                    @empty
                        <p class="py-4 text-center text-xs text-charcoal-400">No enabled schedules.</p>
                    @endforelse
                </div>
            </div>
        @endif
    </div>
</div>
