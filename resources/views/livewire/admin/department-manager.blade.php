<div class="space-y-4">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search departments..." class="tms-input sm:w-64">
        <x-ui.button type="button" variant="primary" size="md" wire:click="openCreate">+ Add Department</x-ui.button>
    </div>

    <div class="overflow-hidden tms-surface">
        <table class="min-w-full divide-y divide-canvas-border dark:divide-charcoal-700 text-sm">
            <thead class="bg-canvas-warm/70 dark:bg-charcoal-800/70 text-left text-[11px] font-bold uppercase tracking-wider text-charcoal-500">
                <tr>
                    <th class="px-4 py-3">Name</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-canvas-border dark:divide-charcoal-700">
                @forelse($departments as $dept)
                    <tr class="transition hover:bg-sage-50/40 dark:hover:bg-charcoal-800/40">
                        <td class="px-4 py-3 font-medium text-charcoal-900 dark:text-canvas">{{ $dept->name }}</td>
                        <td class="px-4 py-3">
                            @if($dept->is_active)
                                <span class="inline-flex rounded-full border border-sage-200 bg-sage-50 px-2.5 py-0.5 text-[11px] font-semibold text-forest-800 dark:border-forest-700 dark:bg-forest-900/50 dark:text-sage-100">Active</span>
                            @else
                                <span class="inline-flex rounded-full border border-canvas-border bg-canvas-warm px-2.5 py-0.5 text-[11px] font-semibold text-charcoal-500 dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-charcoal-400">Inactive</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right space-x-3 text-xs">
                            <button type="button" wire:click="openEdit({{ $dept->id }})" class="font-semibold text-forest-700 hover:underline dark:text-sage-200">Edit</button>
                            <button type="button" wire:click="toggleActive({{ $dept->id }})" class="font-semibold {{ $dept->is_active ? 'text-terracotta-600 dark:text-terracotta-200' : 'text-forest-700 dark:text-sage-200' }} hover:underline">
                                {{ $dept->is_active ? 'Deactivate' : 'Activate' }}
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="px-4 py-8 text-center text-xs text-charcoal-400">No departments found.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="border-t border-canvas-border px-4 py-3 dark:border-charcoal-700">{{ $departments->links() }}</div>
    </div>

    @if($showModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-charcoal-950/60 p-4 backdrop-blur-[2px]">
            <div class="w-full max-w-md tms-surface p-6 shadow-2xl">
                <h3 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">{{ $editingId ? 'Edit Department' : 'Add Department' }}</h3>
                <form wire:submit="save" class="mt-4 space-y-4">
                    <div>
                        <label class="tms-label mb-1">Department Name</label>
                        <input type="text" wire:model="name" required maxlength="150" class="tms-input">
                        @error('name') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex justify-end gap-2">
                        <x-ui.button type="button" variant="secondary" wire:click="$set('showModal', false)">Cancel</x-ui.button>
                        <x-ui.button type="submit" variant="primary">Save</x-ui.button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
