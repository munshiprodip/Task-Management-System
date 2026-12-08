@php
    $userOptions = $activeStaff->map(fn ($u) => ['value' => (string) $u->id, 'label' => $u->name, 'meta' => $u->role->shortLabel()])->all();
@endphp
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex rounded-xl border border-canvas-border bg-canvas-paper p-1 dark:border-charcoal-700 dark:bg-charcoal-900">
            <button type="button" wire:click="setFilter('pending')"
                    class="rounded-lg px-4 py-2 text-xs font-semibold transition {{ $filter === 'pending' ? 'bg-forest-600 text-canvas-paper shadow-sm dark:bg-forest-500' : 'text-charcoal-600 dark:text-charcoal-300' }}">
                Pending Decisions
            </button>
            <button type="button" wire:click="setFilter('history')"
                    class="rounded-lg px-4 py-2 text-xs font-semibold transition {{ $filter === 'history' ? 'bg-forest-600 text-canvas-paper shadow-sm dark:bg-forest-500' : 'text-charcoal-600 dark:text-charcoal-300' }}">
                Decision History
            </button>
        </div>
    </div>

    @if($requests->isNotEmpty())
        <div class="space-y-3">
            @foreach($requests as $req)
                <div class="tms-surface p-4 sm:p-5">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <a href="{{ route('tasks.show', $req->task) }}" class="font-mono text-xs font-bold text-forest-700 hover:underline dark:text-sage-200">
                                {{ $req->task->task_no }}
                            </a>
                            <span class="ml-2 font-display text-base font-semibold text-charcoal-900 dark:text-canvas">{{ $req->task->title }}</span>
                        </div>
                        <span class="inline-flex w-fit rounded-full border border-canvas-border bg-canvas-warm px-2.5 py-0.5 text-[11px] font-semibold text-charcoal-700 dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-charcoal-200">
                            {{ $req->status->label() }}
                        </span>
                    </div>
                    <p class="mt-2 rounded-lg border border-canvas-border/60 bg-canvas/60 px-3 py-2 text-xs text-charcoal-700 dark:border-charcoal-700 dark:bg-charcoal-800/60 dark:text-charcoal-200">
                        <strong>{{ $req->requester?->name }}:</strong> {{ $req->reason }}
                    </p>
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-charcoal-500 dark:text-charcoal-400">
                        <span>Requested {{ \App\Support\DateHelper::formatLocal($req->created_at) }}</span>
                        @if($req->status === \App\Enums\ReassignmentStatus::Pending)
                            <x-ui.button type="button" variant="primary" size="xs" wire:click="openDecision({{ $req->id }})">Decide Request</x-ui.button>
                        @elseif($req->decided_at)
                            <span>{{ $req->status->label() }} by {{ $req->decider?->name ?? 'System' }} &middot; {{ \App\Support\DateHelper::formatLocal($req->decided_at) }}</span>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        <div>{{ $requests->links() }}</div>
    @else
        <x-ui.empty-state title="No reassignment requests" description="Requests from assigned users will appear here for owner review." />
    @endif

    @if($decidingRequestId)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-charcoal-950/60 p-4 backdrop-blur-[2px]">
            <div class="w-full max-w-md tms-surface p-6 shadow-2xl">
                <h3 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">Decide Reassignment</h3>
                <div class="mt-4 space-y-4">
                    <x-ui.searchable-multi-select
                        wire:model="replacementStaffIds"
                        label="Replacement Users (required if sole assignee)"
                        placeholder="Select replacements..."
                        :options="$userOptions"
                    />
                    <div>
                        <label class="tms-label mb-1">Decision Note (required if declining)</label>
                        <textarea wire:model="decisionNote" rows="2" class="tms-input"></textarea>
                    </div>
                    <div class="flex flex-wrap justify-end gap-2 pt-2">
                        <x-ui.button type="button" variant="secondary" size="sm" wire:click="$set('decidingRequestId', null)">Close</x-ui.button>
                        <x-ui.button type="button" variant="danger" size="sm" wire:click="reject">Decline</x-ui.button>
                        <x-ui.button type="button" variant="primary" size="sm" wire:click="approve">Approve</x-ui.button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
