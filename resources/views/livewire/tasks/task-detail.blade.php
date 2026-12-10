@php
    $catOptions = $categories->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name])->all();
    $deptOptions = $departments->map(fn ($d) => ['value' => (string) $d->id, 'label' => $d->name])->all();
    $sourceOptions = collect($sources)->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()])->all();
    $userOptions = $activeStaff->map(fn ($u) => ['value' => (string) $u->id, 'label' => $u->name, 'meta' => $u->role->shortLabel()])->all();
    $ownerOptions = $eligibleOwners->map(fn ($u) => ['value' => (string) $u->id, 'label' => $u->name, 'meta' => $u->role->shortLabel()])->all();
@endphp
<div class="mx-auto max-w-6xl space-y-5" x-data="{ lightboxUrl: null, lightboxName: '' }">
    @if($task->lock_version !== $lockVersion)
        <div class="flex items-center justify-between gap-3 rounded-xl border border-gold-200 bg-gold-50 px-4 py-3 text-xs font-medium text-gold-700 dark:border-gold-700/50 dark:bg-gold-700/20 dark:text-gold-200">
            <span>This task was updated in another session. Refresh to load the latest state before making changes.</span>
            <x-ui.button type="button" variant="gold" size="xs" wire:click="refreshTaskState">Refresh</x-ui.button>
        </div>
    @endif

    {{-- Top Editorial Header --}}
    <div class="tms-surface p-5 sm:p-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-mono text-sm font-bold text-forest-700 dark:text-sage-200">{{ $task->task_no }}</span>
                    <x-ui.status-badge :status="$task->status" />
                    <span class="rounded-md border border-canvas-border bg-canvas-warm px-2 py-0.5 text-[11px] font-medium text-charcoal-600 dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-charcoal-300">
                        {{ $task->request_source->label() }}
                    </span>
                    @if($task->schedule_id)
                        <span class="rounded-md border border-sage-200 bg-sage-50 px-2 py-0.5 text-[11px] font-medium text-forest-700 dark:border-forest-700 dark:bg-forest-900/50 dark:text-sage-200">
                            Scheduled &middot; {{ \App\Support\DateHelper::formatLocal($task->scheduled_for) }}
                        </span>
                    @endif
                </div>
                <h2 class="mt-2 font-display text-xl font-bold tracking-tight text-charcoal-900 dark:text-canvas sm:text-2xl">
                    {{ $task->title }}
                </h2>
            </div>

            <div class="flex flex-wrap gap-2 no-print shrink-0">
                @can('update', $task)
                    <x-ui.button type="button" variant="secondary" size="sm" wire:click="openEditModal">Edit Details</x-ui.button>
                @endcan
                @can('manageAssignments', $task)
                    <x-ui.button type="button" variant="secondary" size="sm" wire:click="openStaffModal">Manage Users</x-ui.button>
                @endcan
                @can('transferOwnership', $task)
                    <x-ui.button type="button" variant="secondary" size="sm" wire:click="openTransferModal">Transfer Owner</x-ui.button>
                @endcan
            </div>
        </div>
    </div>

    {{-- Two-Column Desktop Workspace / Single-Column Mobile --}}
    <div class="grid gap-6 lg:grid-cols-12">
        {{-- Main Work Area (8 cols) --}}
        <div class="space-y-5 lg:col-span-8">
            {{-- Description --}}
            <div class="tms-surface p-5 sm:p-6">
                <h3 class="tms-label">Work Description</h3>
                @if(filled($task->description))
                    <p class="mt-2.5 whitespace-pre-line text-sm leading-relaxed text-charcoal-800 dark:text-charcoal-200">{{ $task->description }}</p>
                @else
                    <p class="mt-2.5 text-sm italic text-charcoal-400 dark:text-charcoal-500">No description provided.</p>
                @endif
            </div>

            {{-- Context-Sensitive Action Panel --}}
            <div class="space-y-4 no-print">
                @can('start', $task)
                    <div class="flex flex-col gap-3 rounded-xl border border-terracotta-200 bg-terracotta-50/50 p-5 dark:border-terracotta-700/40 dark:bg-terracotta-700/15 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h3 class="font-display text-base font-semibold text-charcoal-900 dark:text-canvas">Ready to begin?</h3>
                            <p class="text-xs text-charcoal-600 dark:text-charcoal-300">Mark this shared task In Progress so the assigner and co-assignees know work is underway.</p>
                        </div>
                        <x-ui.button type="button" variant="terracotta" size="lg" wire:click="startWork" wire:loading.attr="disabled" class="w-full sm:w-auto">
                            Start Work
                        </x-ui.button>
                    </div>
                @endcan

                @can('resolve', $task)
                    <div class="tms-surface p-5">
                        <h3 class="font-display text-base font-semibold text-charcoal-900 dark:text-canvas">Resolve Task</h3>
                        <p class="mt-0.5 text-xs text-charcoal-500 dark:text-charcoal-400">Record a clear resolution summary for verification by {{ $task->owner?->name ?? 'an authorized assigner or admin' }}.</p>
                        <form wire:submit="resolveTask" class="mt-3 space-y-3">
                            <x-bilingual-textarea
                                wire:model="resolveNote"
                                label="Resolution Summary"
                                :required="true"
                                :rows="3"
                                maxlength="10000"
                                placeholder="Describe what was done to resolve the work..."
                                :error="$errors->first('resolveNote')"
                            />
                            <x-ui.photo-attachment
                                wire:model="resolvePhotos"
                                label="Resolution Photos"
                                :max-files="(int) config('tms.max_attachments_per_upload', 5)"
                                :max-mb="(int) app(\App\Services\SettingService::class)->get('upload_max_mb', config('tms.default_upload_max_mb', 10))"
                                :error="$errors->first('resolvePhotos') ?: $errors->first('resolvePhotos.*')"
                            />
                            <x-ui.button type="submit" variant="primary" size="lg" wire:loading.attr="disabled" class="w-full sm:w-auto">
                                Mark as Resolved
                            </x-ui.button>
                        </form>
                    </div>
                @endcan

                @can('requestReassignment', $task)
                    <div class="tms-surface p-5" x-data="{ open: false }">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <h3 class="text-sm font-semibold text-charcoal-900 dark:text-canvas">Request Reassignment</h3>
                                <p class="text-xs text-charcoal-500 dark:text-charcoal-400">Ask {{ $task->owner?->name }} to reassign your membership.</p>
                            </div>
                            @if(!$hasPendingMyReassignment)
                                <x-ui.button type="button" variant="secondary" size="sm" @click="open = !open">Request</x-ui.button>
                            @else
                                <span class="rounded-full border border-gold-200 bg-gold-100 px-2.5 py-0.5 text-[11px] font-semibold text-gold-700 dark:border-gold-700/40 dark:bg-gold-700/20 dark:text-gold-200">
                                    Pending Decision
                                </span>
                            @endif
                        </div>

                        @if(!$hasPendingMyReassignment)
                            <form x-show="open" x-cloak wire:submit="submitReassignmentRequest" class="mt-3 space-y-3 border-t border-canvas-border pt-3 dark:border-charcoal-700">
                                <x-bilingual-textarea
                                    wire:model="reassignmentReason"
                                    label="Reason"
                                    :required="true"
                                    :rows="2"
                                    maxlength="2000"
                                    placeholder="Reason for reassignment request..."
                                    :error="$errors->first('reassignmentReason')"
                                />
                                <x-ui.button type="submit" variant="gold" size="sm" wire:loading.attr="disabled">Submit Request</x-ui.button>
                            </form>
                        @endif
                    </div>
                @endcan

                @can('complete', $task)
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="rounded-xl border border-sage-200 bg-sage-50/60 p-5 dark:border-forest-700 dark:bg-forest-900/30">
                            <h3 class="font-display text-base font-semibold text-forest-800 dark:text-sage-100">Verify &amp; Complete</h3>
                            <form wire:submit="completeTask" class="mt-3 space-y-3">
                                <x-bilingual-textarea
                                    wire:model="verificationNote"
                                    label="Verification Note"
                                    :rows="2"
                                    maxlength="10000"
                                    placeholder="Optional verification note..."
                                />
                                <x-ui.button type="submit" variant="primary" size="md" wire:confirm="Confirm that this task is verified and complete?" wire:loading.attr="disabled" class="w-full">
                                    Verify &amp; Complete Task
                                </x-ui.button>
                            </form>
                        </div>

                        <div class="rounded-xl border border-gold-200 bg-gold-50/50 p-5 dark:border-gold-700/40 dark:bg-gold-700/15">
                            <h3 class="font-display text-base font-semibold text-gold-700 dark:text-gold-200">Return to Work</h3>
                            <form wire:submit="returnToWork" class="mt-3 space-y-3">
                                <x-bilingual-textarea
                                    wire:model="returnReason"
                                    label="Return Reason"
                                    :required="true"
                                    :rows="2"
                                    maxlength="10000"
                                    placeholder="Reason for returning..."
                                    :error="$errors->first('returnReason')"
                                />
                                <x-ui.button type="submit" variant="gold" size="md" wire:loading.attr="disabled" class="w-full">
                                    Return to In Progress
                                </x-ui.button>
                            </form>
                        </div>
                    </div>
                @endcan

                @can('reopen', $task)
                    <div class="tms-surface p-5" x-data="{ open: false }">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <h3 class="text-sm font-semibold text-charcoal-900 dark:text-canvas">Task Completed</h3>
                                <p class="text-xs text-charcoal-500 dark:text-charcoal-400">Read-only record. Authorized owners/admins can reopen if follow-up is needed.</p>
                            </div>
                            <x-ui.button type="button" variant="secondary" size="sm" @click="open = !open">Reopen Task</x-ui.button>
                        </div>
                        <form x-show="open" x-cloak wire:submit="reopenTask" class="mt-3 space-y-3 border-t border-canvas-border pt-3 dark:border-charcoal-700">
                            <x-bilingual-textarea
                                wire:model="reopenReason"
                                label="Reopen Reason"
                                :required="true"
                                :rows="2"
                                maxlength="10000"
                                placeholder="Reason for reopening..."
                            />
                            <x-ui.button type="submit" variant="primary" size="sm" wire:loading.attr="disabled">Confirm Reopen</x-ui.button>
                        </form>
                    </div>
                @endcan

                @can('cancel', $task)
                    <div class="tms-surface p-4" x-data="{ open: false }">
                        <div class="flex items-center justify-between">
                            <span class="text-xs text-charcoal-500 dark:text-charcoal-400">Need to permanently cancel this request?</span>
                            <button type="button" @click="open = !open" class="text-xs font-semibold text-terracotta-600 hover:underline dark:text-terracotta-200">Cancel Task</button>
                        </div>
                        <form x-show="open" x-cloak wire:submit="cancelTask" class="mt-3 space-y-2 border-t border-canvas-border pt-3 dark:border-charcoal-700">
                            <x-bilingual-textarea
                                wire:model="cancelReason"
                                label="Cancellation Reason"
                                :required="true"
                                :rows="2"
                                maxlength="10000"
                                placeholder="Mandatory cancellation reason..."
                            />
                            <x-ui.button type="submit" variant="danger" size="sm" wire:confirm="Cancel this task? Cancelled tasks cannot be reopened." wire:loading.attr="disabled">
                                Confirm Cancellation
                            </x-ui.button>
                        </form>
                    </div>
                @endcan
            </div>

            {{-- Reassignment Requests --}}
            @if($task->reassignmentRequests->isNotEmpty())
                <div class="tms-surface p-5">
                    <h3 class="font-display text-base font-semibold text-charcoal-900 dark:text-canvas">Reassignment Requests</h3>
                    <div class="mt-3 space-y-2.5">
                        @foreach($task->reassignmentRequests as $req)
                            <div class="rounded-lg border border-canvas-border bg-canvas/50 p-3 text-xs dark:border-charcoal-700 dark:bg-charcoal-800/50">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="font-semibold text-charcoal-900 dark:text-canvas">{{ $req->requester?->name }}</span>
                                    <span class="rounded-full bg-canvas-warm px-2 py-0.5 text-[11px] font-semibold text-charcoal-700 dark:bg-charcoal-700 dark:text-charcoal-200">
                                        {{ $req->status->label() }}
                                    </span>
                                </div>
                                <p class="mt-1 text-charcoal-700 dark:text-charcoal-300">{{ $req->reason }}</p>
                                @if($req->decision_note)
                                    <p class="mt-1 text-charcoal-500 dark:text-charcoal-400">Decision note: {{ $req->decision_note }}</p>
                                @endif
                                @if($req->status === \App\Enums\ReassignmentStatus::Pending && $user->can('decideReassignment', $task))
                                    <div class="mt-2 no-print">
                                        <button type="button" wire:click="openDecision({{ $req->id }})" class="font-semibold text-forest-700 hover:underline dark:text-sage-200">
                                            Decide Request &rarr;
                                        </button>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Photo Gallery --}}
            @if($task->attachments->isNotEmpty())
                <div class="tms-surface p-5">
                    <h3 class="font-display text-base font-semibold text-charcoal-900 dark:text-canvas">Photos ({{ $task->attachments->count() }})</h3>
                    <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
                        @foreach($task->attachments as $att)
                            <div class="overflow-hidden rounded-xl border border-canvas-border bg-canvas dark:border-charcoal-700 dark:bg-charcoal-800">
                                <button type="button"
                                        @click="lightboxUrl = '{{ route('attachments.show', $att) }}'; lightboxName = @js($att->original_name)"
                                        class="block aspect-square w-full overflow-hidden bg-canvas-warm dark:bg-charcoal-900">
                                    <img src="{{ route('attachments.show', $att) }}" alt="{{ $att->original_name }}" class="h-full w-full object-cover transition duration-200 hover:scale-105">
                                </button>
                                <div class="flex items-center justify-between px-2.5 py-1.5 text-[11px] text-charcoal-500 dark:text-charcoal-400">
                                    <span class="truncate">{{ $att->uploader?->name }}</span>
                                    <a href="{{ route('attachments.download', $att) }}" class="font-semibold text-forest-700 hover:underline dark:text-sage-200">Save</a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Add Comment / Photos --}}
            @can('comment', $task)
                <div class="tms-surface p-5 no-print">
                    <h3 class="font-display text-base font-semibold text-charcoal-900 dark:text-canvas">Post Update or Photos</h3>
                    <p class="mt-0.5 text-[11px] text-gold-700 dark:text-gold-200">Do not upload identifiable patient photos, medical records, or credentials.</p>
                    <form wire:submit="submitComment" class="mt-3 space-y-3">
                        <x-bilingual-textarea
                            wire:model="commentBody"
                            label="Progress Note / Comment"
                            :rows="3"
                            maxlength="10000"
                            placeholder="Write a progress note or comment..."
                            :error="$errors->first('commentBody')"
                        />

                        <x-ui.photo-attachment
                            wire:model="photos"
                            label="Attach Photos"
                            :max-files="(int) config('tms.max_attachments_per_upload', 5)"
                            :max-mb="(int) app(\App\Services\SettingService::class)->get('upload_max_mb', config('tms.default_upload_max_mb', 10))"
                            :error="$errors->first('photos') ?: $errors->first('photos.*')"
                        />

                        <x-ui.button type="submit" variant="primary" size="md" wire:loading.attr="disabled">
                            Post Update
                        </x-ui.button>
                    </form>
                </div>
            @endcan

            {{-- Unified Activity Timeline --}}
            <div class="tms-surface p-5 sm:p-6">
                <h3 class="font-display text-base font-semibold text-charcoal-900 dark:text-canvas">Activity Timeline</h3>
                <ol class="mt-4 space-y-4 border-l-2 border-sage-200 pl-4 dark:border-forest-700">
                    @foreach($task->activities as $act)
                        <li class="relative text-sm">
                            <span class="absolute -left-[21px] top-1.5 h-2.5 w-2.5 rounded-full border-2 border-canvas-paper bg-forest-600 dark:border-charcoal-900 dark:bg-sage-200"></span>
                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                <span class="text-xs font-semibold text-charcoal-900 dark:text-canvas">
                                    {{ $act->actor?->name ?? 'System Scheduler' }}
                                    <span class="font-normal text-charcoal-600 dark:text-charcoal-300">
                                        @switch($act->event_type)
                                            @case('created') created this task ({{ $act->to_status }}) @break
                                            @case('task_claimed') picked this task from the queue @break
                                            @case('schedule_generated') generated this scheduled task @break
                                            @case('assignment_added') assigned {{ $act->metadata['user_name'] ?? 'user' }} @break
                                            @case('assignment_removed') removed {{ $act->metadata['user_name'] ?? 'user' }} @break
                                            @case('started') started work @break
                                            @case('resolved') marked task Resolved @break
                                            @case('completed') verified &amp; completed task @break
                                            @case('returned') returned task to In Progress @break
                                            @case('reopened') reopened task to In Progress @break
                                            @case('cancelled') cancelled task @break
                                            @case('details_updated') updated task details @break
                                            @case('comment_added') posted a comment @break
                                            @case('attachment_added') uploaded photo ({{ $act->metadata['original_name'] ?? 'image' }}) @break
                                            @case('reassignment_requested') requested reassignment @break
                                            @case('reassignment_approved') approved reassignment (removed {{ $act->metadata['removed_user_name'] ?? 'user' }}) @break
                                            @case('reassignment_rejected') declined reassignment @break
                                            @case('ownership_transferred') transferred ownership to {{ $act->metadata['to_user_name'] ?? 'new owner' }} @break
                                            @default {{ str_replace('_', ' ', $act->event_type) }}
                                        @endswitch
                                    </span>
                                </span>
                                <span class="text-[11px] text-charcoal-400">{{ \App\Support\DateHelper::formatLocal($act->created_at) }}</span>
                            </div>

                            @if(!empty($act->metadata['comment_id']) && ($c = $commentsById->get($act->metadata['comment_id'])))
                                <div class="mt-1.5 rounded-lg border border-canvas-border bg-canvas p-3 text-xs whitespace-pre-line text-charcoal-800 dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-charcoal-200">{{ $c->body }}</div>
                            @elseif(!empty($act->metadata['reason']))
                                <div class="mt-1.5 rounded-lg border border-canvas-border bg-canvas p-2.5 text-xs text-charcoal-700 dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-charcoal-300">{{ $act->metadata['reason'] }}</div>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>

        {{-- Right Contextual Information Panel (4 cols) --}}
        <aside class="space-y-5 lg:col-span-4">
            <div class="tms-surface p-5 lg:sticky lg:top-20 space-y-5">
                <div>
                    <h3 class="tms-label">Classification &amp; Intake</h3>
                    <dl class="mt-3 space-y-3 text-xs">
                        <div class="flex justify-between gap-2">
                            <dt class="text-charcoal-500 dark:text-charcoal-400">Category</dt>
                            <dd class="font-semibold text-charcoal-900 dark:text-canvas text-right">{{ $task->category?->name }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-charcoal-500 dark:text-charcoal-400">Department</dt>
                            <dd class="font-semibold text-charcoal-900 dark:text-canvas text-right">{{ $task->department?->name }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-charcoal-500 dark:text-charcoal-400">Requester</dt>
                            <dd class="font-medium text-charcoal-900 dark:text-canvas text-right">
                                {{ $task->requester_name ?? '—' }}
                                @if($task->requester_contact)
                                    <div class="text-[11px] text-charcoal-500">{{ $task->requester_contact }}</div>
                                @endif
                            </dd>
                        </div>
                    </dl>
                </div>

                <div class="border-t border-canvas-border pt-4 dark:border-charcoal-700">
                    <h3 class="tms-label">Assigned Users</h3>
                    <div class="mt-2.5 flex flex-wrap gap-1.5">
                        @forelse($task->activeAssignments as $a)
                            <span class="inline-flex items-center gap-1.5 rounded-lg border border-sage-200 bg-sage-50 px-2.5 py-1 text-xs font-medium text-forest-800 dark:border-forest-700 dark:bg-forest-900/50 dark:text-sage-100">
                                <span class="flex h-4 w-4 items-center justify-center rounded-full bg-forest-600 text-[9px] font-bold text-canvas-paper">
                                    {{ strtoupper(mb_substr($a->user?->name ?? 'U', 0, 1)) }}
                                </span>
                                <span>{{ $a->user?->name }}</span>
                            </span>
                        @empty
                            <span class="text-xs italic text-charcoal-400">No users currently assigned.</span>
                        @endforelse
                    </div>
                </div>

                <div class="border-t border-canvas-border pt-4 dark:border-charcoal-700">
                    <h3 class="tms-label">Ownership &amp; Milestones</h3>
                    <dl class="mt-3 space-y-2.5 text-xs">
                        <div>
                            <dt class="text-charcoal-500 dark:text-charcoal-400">Responsible Assigner</dt>
                            <dd class="mt-0.5 font-semibold text-charcoal-900 dark:text-canvas">{{ $task->owner?->name ?? 'Unassigned (Awaiting Assigner)' }}</dd>
                        </div>
                        <div>
                            <dt class="text-charcoal-500 dark:text-charcoal-400">Created</dt>
                            <dd class="mt-0.5 text-charcoal-800 dark:text-charcoal-200">{{ $task->creator?->name }} &middot; {{ \App\Support\DateHelper::formatLocal($task->created_at) }}</dd>
                        </div>
                        @if($task->resolved_at)
                            <div>
                                <dt class="text-charcoal-500 dark:text-charcoal-400">Resolved</dt>
                                <dd class="mt-0.5 text-charcoal-800 dark:text-charcoal-200">{{ $task->resolver?->name }} &middot; {{ \App\Support\DateHelper::formatLocal($task->resolved_at) }}</dd>
                            </div>
                        @endif
                        @if($task->completed_at)
                            <div>
                                <dt class="text-charcoal-500 dark:text-charcoal-400">Completed</dt>
                                <dd class="mt-0.5 text-charcoal-800 dark:text-charcoal-200">{{ $task->completer?->name }} &middot; {{ \App\Support\DateHelper::formatLocal($task->completed_at) }}</dd>
                            </div>
                        @endif
                    </dl>
                </div>
            </div>
        </aside>
    </div>

    {{-- Lightbox Modal --}}
    <div x-show="lightboxUrl" x-cloak @click.self="lightboxUrl = null" @keydown.escape.window="lightboxUrl = null"
         class="fixed inset-0 z-50 flex items-center justify-center bg-charcoal-950/80 p-4 backdrop-blur-sm">
        <div class="relative max-h-[90vh] max-w-4xl overflow-hidden rounded-2xl border border-charcoal-700 bg-charcoal-900 p-2 shadow-2xl">
            <div class="flex items-center justify-between px-3 py-2 text-xs text-canvas">
                <span class="truncate font-medium" x-text="lightboxName"></span>
                <button type="button" @click="lightboxUrl = null" class="rounded-md bg-charcoal-800 px-2.5 py-1 font-semibold hover:bg-charcoal-700">Close</button>
            </div>
            <img :src="lightboxUrl" :alt="lightboxName" class="max-h-[78vh] w-auto rounded-xl object-contain">
        </div>
    </div>

    {{-- Edit Details Modal --}}
    @if($showEditModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-charcoal-950/60 p-4 overflow-y-auto backdrop-blur-[2px]">
            <div class="w-full max-w-2xl tms-surface p-6 shadow-2xl">
                <h3 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">Edit Task Details</h3>
                <form wire:submit="saveEdit" class="mt-4 space-y-4">
                    <div class="grid gap-3 sm:grid-cols-3">
                        <x-ui.searchable-select wire:model="editCategoryId" label="Category" :required="true" :options="$catOptions" />
                        <x-ui.searchable-select wire:model="editDepartmentId" label="Department" :required="true" :options="$deptOptions" />
                        <x-ui.searchable-select wire:model="editRequestSource" label="Source" :required="true" :options="$sourceOptions" />
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-bilingual-input
                            wire:model="editRequesterName"
                            label="Requester Name"
                            maxlength="150"
                        />
                        <div>
                            <label class="tms-label mb-1">Requester Contact</label>
                            <input type="text" wire:model="editRequesterContact" maxlength="50" class="tms-input">
                        </div>
                    </div>
                    <x-bilingual-input
                        wire:model="editTitle"
                        label="Title"
                        :required="true"
                        maxlength="200"
                    />
                    <x-bilingual-textarea
                        wire:model="editDescription"
                        label="Description (Optional)"
                        :required="false"
                        :rows="3"
                        maxlength="10000"
                    />
                    <div class="flex justify-end gap-2 pt-2">
                        <x-ui.button type="button" variant="secondary" wire:click="$set('showEditModal', false)">Cancel</x-ui.button>
                        <x-ui.button type="submit" variant="primary">Save Changes</x-ui.button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Manage Users Modal --}}
    @if($showStaffModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-charcoal-950/60 p-4 backdrop-blur-[2px]">
            <div class="w-full max-w-md tms-surface p-6 shadow-2xl">
                <h3 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">Manage Assigned Users</h3>
                <form wire:submit="saveStaff" class="mt-4 space-y-4">
                    <x-ui.searchable-multi-select
                        wire:model="selectedStaffIds"
                        label="Assigned Users"
                        placeholder="Select users..."
                        :options="$userOptions"
                    />
                    <div class="flex justify-end gap-2 pt-2">
                        <x-ui.button type="button" variant="secondary" wire:click="$set('showStaffModal', false)">Cancel</x-ui.button>
                        <x-ui.button type="submit" variant="primary">Update Assignments</x-ui.button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Transfer Owner Modal --}}
    @if($showTransferModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-charcoal-950/60 p-4 backdrop-blur-[2px]">
            <div class="w-full max-w-md tms-surface p-6 shadow-2xl">
                <h3 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">Transfer Task Ownership</h3>
                <form wire:submit="saveTransfer" class="mt-4 space-y-4">
                    <x-ui.searchable-select wire:model="newOwnerId" label="New Owner" :required="true" :options="$ownerOptions" />
                    <x-bilingual-textarea
                        wire:model="transferReason"
                        label="Reason"
                        :required="true"
                        :rows="2"
                    />
                    <div class="flex justify-end gap-2 pt-2">
                        <x-ui.button type="button" variant="secondary" wire:click="$set('showTransferModal', false)">Cancel</x-ui.button>
                        <x-ui.button type="submit" variant="primary">Transfer</x-ui.button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Decide Reassignment Modal --}}
    @if($decidingRequestId)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-charcoal-950/60 p-4 backdrop-blur-[2px]">
            <div class="w-full max-w-md tms-surface p-6 shadow-2xl">
                <h3 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">Decide Reassignment Request</h3>
                <div class="mt-4 space-y-4">
                    <x-ui.searchable-multi-select
                        wire:model="approveReplacementIds"
                        label="Replacement Users (required if sole assignee)"
                        placeholder="Select replacements..."
                        :options="$userOptions"
                    />
                    <x-bilingual-textarea
                        wire:model="decisionNote"
                        label="Decision Note (required if declining)"
                        :rows="2"
                    />
                    <div class="flex flex-wrap justify-end gap-2 pt-2">
                        <x-ui.button type="button" variant="secondary" size="sm" wire:click="$set('decidingRequestId', null)">Close</x-ui.button>
                        <x-ui.button type="button" variant="danger" size="sm" wire:click="rejectReassignment">Decline</x-ui.button>
                        <x-ui.button type="button" variant="primary" size="sm" wire:click="approveReassignment">Approve</x-ui.button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
