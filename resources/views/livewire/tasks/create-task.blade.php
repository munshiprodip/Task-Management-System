@php
    $catOptions = $categories->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name])->all();
    $deptOptions = $departments->map(fn ($d) => ['value' => (string) $d->id, 'label' => $d->name])->all();
    $sourceOptions = collect($sources)->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()])->all();
    $userOptions = $staffList->map(fn ($u) => ['value' => (string) $u->id, 'label' => $u->name, 'meta' => $u->role->shortLabel()])->all();
@endphp
<div class="mx-auto max-w-4xl">
    <form wire:submit="submit" class="space-y-6">
        @error('form')
            <div class="rounded-xl border border-terracotta-200 bg-terracotta-50 p-3.5 text-xs font-medium text-terracotta-700 dark:border-terracotta-700/50 dark:bg-terracotta-700/20 dark:text-terracotta-200">{{ $message }}</div>
        @enderror

        <div class="flex items-start gap-2.5 rounded-xl border border-gold-200 bg-gold-50/70 px-4 py-3 text-xs text-gold-700 dark:border-gold-700/40 dark:bg-gold-700/15 dark:text-gold-200">
            <svg class="mt-0.5 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" /></svg>
            <span><strong>Privacy reminder:</strong> Do not enter identifiable patient details, medical records, or passwords in task descriptions or photo attachments.</span>
        </div>

        {{-- Section 1: Requester & Intake --}}
        <div class="tms-surface p-5 sm:p-6">
            <div class="border-b border-canvas-border pb-3 dark:border-charcoal-700">
                <h2 class="font-display text-base font-semibold text-charcoal-900 dark:text-canvas">1. Requester &amp; Intake</h2>
                <p class="text-xs text-charcoal-500 dark:text-charcoal-400">Record how the request arrived and who reported it.</p>
            </div>

            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                <x-ui.searchable-select
                    wire:model="request_source"
                    label="Request Source"
                    :required="true"
                    :options="$sourceOptions"
                    :error="$errors->first('request_source')"
                />

                <div>
                    <label for="requester_name" class="tms-label mb-1">Requester Name</label>
                    <input id="requester_name" type="text" wire:model="requester_name" maxlength="150" placeholder="Optional" class="tms-input">
                    @error('requester_name') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="requester_contact" class="tms-label mb-1">Contact / Extension</label>
                    <input id="requester_contact" type="text" wire:model="requester_contact" maxlength="50" placeholder="Phone or ext." class="tms-input">
                    @error('requester_contact') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        {{-- Section 2: Task Details --}}
        <div class="tms-surface p-5 sm:p-6">
            <div class="border-b border-canvas-border pb-3 dark:border-charcoal-700">
                <h2 class="font-display text-base font-semibold text-charcoal-900 dark:text-canvas">2. Work Details</h2>
                <p class="text-xs text-charcoal-500 dark:text-charcoal-400">Classify the department, category, and scope of work.</p>
            </div>

            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-ui.searchable-select
                    wire:model="category_id"
                    label="Category"
                    placeholder="Select category..."
                    :required="true"
                    :options="$catOptions"
                    :error="$errors->first('category_id')"
                />

                <x-ui.searchable-select
                    wire:model="department_id"
                    label="Requesting Department"
                    placeholder="Select department..."
                    :required="true"
                    :options="$deptOptions"
                    :error="$errors->first('department_id')"
                />
            </div>

            <div class="mt-4">
                <label for="title" class="tms-label mb-1">Task Title <span class="text-terracotta-600">*</span></label>
                <input id="title" type="text" wire:model="title" required maxlength="200" placeholder="Concise summary of the issue or work" class="tms-input">
                @error('title') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
            </div>

            <div class="mt-4">
                <label for="description" class="tms-label mb-1">Description <span class="text-terracotta-600">*</span></label>
                <textarea id="description" wire:model="description" rows="4" required maxlength="10000" placeholder="Include room/floor or equipment details if relevant..." class="tms-input"></textarea>
                @error('description') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
            </div>

            <div class="mt-4">
                <label for="photos" class="tms-label mb-1">Attach Photos (optional, max 5 files, JPG/PNG/WebP, up to {{ $uploadMaxMb }} MB)</label>
                <input id="photos" type="file" wire:model="photos" multiple accept="image/jpeg,image/png,image/webp"
                       class="mt-1 block w-full text-xs text-charcoal-600 dark:text-charcoal-300 file:mr-3 file:rounded-lg file:border file:border-canvas-border file:bg-canvas-warm file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-charcoal-800 hover:file:bg-sage-100 dark:file:border-charcoal-700 dark:file:bg-charcoal-800 dark:file:text-canvas">
                @error('photos') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
                @error('photos.*') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
            </div>
        </div>

        {{-- Section 3: Assignment --}}
        <div class="tms-surface p-5 sm:p-6">
            <div class="border-b border-canvas-border pb-3 dark:border-charcoal-700">
                <h2 class="font-display text-base font-semibold text-charcoal-900 dark:text-canvas">3. User Assignment</h2>
                <p class="text-xs text-charcoal-500 dark:text-charcoal-400">Assign one or more active users of any role, or leave empty to place in the Common Task Queue.</p>
            </div>

            <div class="mt-4">
                <x-ui.searchable-multi-select
                    wire:model.live="staff_ids"
                    label="Assign Users"
                    placeholder="Select one or more users (optional)..."
                    :options="$userOptions"
                    :error="$errors->first('staff_ids') ?: $errors->first('staff_ids.*')"
                />
            </div>

            @if(count($staff_ids) === 0)
                <div class="mt-3 flex items-center gap-2 rounded-lg border border-gold-200 bg-gold-50/60 px-3 py-2 text-xs text-gold-700 dark:border-gold-700/40 dark:bg-gold-700/15 dark:text-gold-200">
                    <span class="h-2 w-2 rounded-full bg-gold-500"></span>
                    <span>No users selected — this task will be saved as <strong>Open</strong> and placed in the <strong>Common Task Queue</strong>.</span>
                </div>
            @endif
        </div>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('tasks.index') }}" class="rounded-lg border border-canvas-border bg-canvas-paper px-4 py-2 text-sm font-semibold text-charcoal-700 hover:bg-canvas-warm dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-charcoal-200">
                Cancel
            </a>
            <x-ui.button type="submit" variant="primary" size="lg" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="submit">
                    {{ count($staff_ids) > 0 ? 'Create & Assign Task' : 'Create Open Task' }}
                </span>
                <span wire:loading wire:target="submit">Saving...</span>
            </x-ui.button>
        </div>
    </form>
</div>
