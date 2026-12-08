@php
    $roleOptions = collect($roles)->map(fn ($r) => ['value' => $r->value, 'label' => $r->label()])->all();
    $statusOptions = [
        ['value' => 'active', 'label' => 'Active'],
        ['value' => 'inactive', 'label' => 'Inactive'],
    ];
@endphp
<div class="space-y-4">
    <div class="tms-surface p-4">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
            <div class="grid flex-1 gap-3 sm:grid-cols-3">
                <div>
                    <label class="tms-label mb-1">Search</label>
                    <input type="text" wire:model.live.debounce.300ms="search" placeholder="Name, email, or username..." class="tms-input">
                </div>

                <x-ui.searchable-select
                    wire:model.live="roleFilter"
                    label="Role"
                    placeholder="All Roles"
                    :clearable="true"
                    :options="$roleOptions"
                />

                <x-ui.searchable-select
                    wire:model.live="statusFilter"
                    label="Status"
                    placeholder="All Statuses"
                    :clearable="true"
                    :options="$statusOptions"
                />
            </div>

            <x-ui.button type="button" variant="primary" size="md" wire:click="openCreate">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2.25" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                Add User
            </x-ui.button>
        </div>
    </div>

    <div class="overflow-hidden tms-surface">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-canvas-border dark:divide-charcoal-700 text-sm">
                <thead class="bg-canvas-warm/70 dark:bg-charcoal-800/70 text-left text-[11px] font-bold uppercase tracking-wider text-charcoal-500">
                    <tr>
                        <th class="px-4 py-3">Name</th>
                        <th class="px-4 py-3">Email / Username</th>
                        <th class="px-4 py-3">Role</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-canvas-border dark:divide-charcoal-700">
                    @forelse($users as $u)
                        <tr class="transition hover:bg-sage-50/40 dark:hover:bg-charcoal-800/40">
                            <td class="px-4 py-3 font-medium text-charcoal-900 dark:text-canvas">
                                {{ $u->name }}
                                @if($u->must_change_password)
                                    <span class="ml-1 inline-flex rounded bg-gold-100 px-1.5 py-0.5 text-[10px] font-semibold text-gold-700 dark:bg-gold-700/25 dark:text-gold-200">Must change password</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-charcoal-600 dark:text-charcoal-300">{{ $u->email }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-md border border-canvas-border bg-canvas-warm px-2 py-0.5 text-xs font-medium text-charcoal-700 dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-charcoal-200">
                                    {{ $u->role->label() }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                @if($u->is_active)
                                    <span class="inline-flex rounded-full border border-sage-200 bg-sage-50 px-2.5 py-0.5 text-[11px] font-semibold text-forest-800 dark:border-forest-700 dark:bg-forest-900/50 dark:text-sage-100">Active</span>
                                @else
                                    <span class="inline-flex rounded-full border border-terracotta-200 bg-terracotta-50 px-2.5 py-0.5 text-[11px] font-semibold text-terracotta-700 dark:border-terracotta-700/40 dark:bg-terracotta-700/20 dark:text-terracotta-200">Inactive</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right space-x-3 whitespace-nowrap text-xs">
                                <button type="button" wire:click="openEdit({{ $u->id }})" class="font-semibold text-forest-700 hover:underline dark:text-sage-200">Edit</button>
                                <button type="button" wire:click="openResetPassword({{ $u->id }})" class="font-semibold text-charcoal-600 hover:underline dark:text-charcoal-300">Reset Password</button>
                                <button type="button" wire:click="toggleActive({{ $u->id }})"
                                        class="font-semibold {{ $u->is_active ? 'text-terracotta-600 dark:text-terracotta-200' : 'text-forest-700 dark:text-sage-200' }} hover:underline">
                                    {{ $u->is_active ? 'Deactivate' : 'Activate' }}
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-xs text-charcoal-400">No users found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-canvas-border px-4 py-3 dark:border-charcoal-700">{{ $users->links() }}</div>
    </div>

    {{-- Create/Edit User Modal --}}
    @if($showFormModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-charcoal-950/60 p-4 backdrop-blur-[2px]">
            <div class="w-full max-w-md tms-surface p-6 shadow-2xl">
                <h3 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">
                    {{ $editingUserId ? 'Edit User' : 'Create User' }}
                </h3>

                @error('form')
                    <div class="mt-3 rounded-lg border border-terracotta-200 bg-terracotta-50 p-3 text-xs text-terracotta-700 dark:border-terracotta-700/50 dark:bg-terracotta-700/20 dark:text-terracotta-200">{{ $message }}</div>
                @enderror

                <form wire:submit="saveUser" class="mt-4 space-y-4">
                    <div>
                        <label class="tms-label mb-1">Full Name</label>
                        <input type="text" wire:model="name" required maxlength="150" class="tms-input">
                        @error('name') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="tms-label mb-1">Email / Username</label>
                        <input type="text" wire:model="email" required maxlength="190" placeholder="e.g. prodip or user@kyamch.org" class="tms-input">
                        @error('email') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
                    </div>

                    <x-ui.searchable-select
                        wire:model="role"
                        label="Role"
                        :required="true"
                        :options="$roleOptions"
                        :error="$errors->first('role')"
                    />

                    @if(!$editingUserId)
                        <div x-data="{ showPwd: false }">
                            <div class="mb-1 flex items-center justify-between gap-2">
                                <label class="tms-label mb-0">Temporary Password (min 8 characters)</label>
                                <button type="button"
                                        wire:click="setDefaultTemporaryPassword"
                                        class="rounded-md border border-canvas-border bg-canvas-warm px-2 py-0.5 text-[11px] font-semibold text-forest-700 transition hover:bg-sage-100 dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-sage-200 dark:hover:bg-forest-900/50">
                                    Set Default Password
                                </button>
                            </div>
                            <div class="relative">
                                <input :type="showPwd ? 'text' : 'password'" wire:model="temporary_password" required class="tms-input pr-14">
                                <button type="button"
                                        @click="showPwd = !showPwd"
                                        class="absolute inset-y-0 right-0 flex items-center px-3 text-[11px] font-semibold text-charcoal-500 hover:text-charcoal-800 dark:text-charcoal-400 dark:hover:text-canvas"
                                        x-text="showPwd ? 'Hide' : 'Show'">
                                </button>
                            </div>
                            @error('temporary_password') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
                        </div>
                    @endif

                    <div class="flex justify-end gap-2 pt-2">
                        <x-ui.button type="button" variant="secondary" wire:click="$set('showFormModal', false)">Cancel</x-ui.button>
                        <x-ui.button type="submit" variant="primary" wire:loading.attr="disabled">Save User</x-ui.button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Reset Password Modal --}}
    @if($showResetModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-charcoal-950/60 p-4 backdrop-blur-[2px]">
            <div class="w-full max-w-md tms-surface p-6 shadow-2xl">
                <h3 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">
                    Reset Password for {{ $resetUserName }}
                </h3>
                <p class="mt-1 text-xs text-charcoal-500 dark:text-charcoal-400">
                    The user will be forced to change this password on their next login and all active sessions will be revoked.
                </p>

                <form wire:submit="resetUserPassword" class="mt-4 space-y-4">
                    <div x-data="{ showPwd: false }">
                        <div class="mb-1 flex items-center justify-between gap-2">
                            <label class="tms-label mb-0">New Temporary Password (min 8 characters)</label>
                            <button type="button"
                                    wire:click="setDefaultResetPassword"
                                    class="rounded-md border border-canvas-border bg-canvas-warm px-2 py-0.5 text-[11px] font-semibold text-forest-700 transition hover:bg-sage-100 dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-sage-200 dark:hover:bg-forest-900/50">
                                Set Default Password
                            </button>
                        </div>
                        <div class="relative">
                            <input :type="showPwd ? 'text' : 'password'" wire:model="new_temporary_password" required class="tms-input pr-14">
                            <button type="button"
                                    @click="showPwd = !showPwd"
                                    class="absolute inset-y-0 right-0 flex items-center px-3 text-[11px] font-semibold text-charcoal-500 hover:text-charcoal-800 dark:text-charcoal-400 dark:hover:text-canvas"
                                    x-text="showPwd ? 'Hide' : 'Show'">
                            </button>
                        </div>
                        @error('new_temporary_password') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <x-ui.button type="button" variant="secondary" wire:click="$set('showResetModal', false)">Cancel</x-ui.button>
                        <x-ui.button type="submit" variant="danger" wire:loading.attr="disabled">Reset Password</x-ui.button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
