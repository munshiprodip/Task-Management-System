<?php

namespace App\Livewire\Admin;

use App\Enums\Role;
use App\Models\User;
use App\Services\UserService;
use App\Support\LoginIdentifier;
use App\Support\PasswordPolicy;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('User Management')]
class UserManager extends Component
{
    use WithPagination;

    public string $search = '';

    public string $roleFilter = '';

    public string $statusFilter = '';

    // Create / Edit modal state
    public bool $showFormModal = false;

    public ?int $editingUserId = null;

    public string $name = '';

    public string $email = '';

    public string $role = 'staff';

    public string $temporary_password = '';

    // Reset password modal state
    public bool $showResetModal = false;

    public ?int $resetUserId = null;

    public string $resetUserName = '';

    public string $new_temporary_password = '';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingRoleFilter(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->resetValidation();
        $this->editingUserId = null;
        $this->name = '';
        $this->email = '';
        $this->role = Role::Staff->value;
        $this->temporary_password = '';
        $this->showFormModal = true;
    }

    public function openEdit(int $userId): void
    {
        $this->resetValidation();
        $user = User::findOrFail($userId);
        $this->editingUserId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->role = $user->role->value;
        $this->temporary_password = '';
        $this->showFormModal = true;
    }

    public function setDefaultTemporaryPassword(): void
    {
        $this->temporary_password = '12345678';
        $this->resetErrorBag('temporary_password');
    }

    public function setDefaultResetPassword(): void
    {
        $this->new_temporary_password = '12345678';
        $this->resetErrorBag('new_temporary_password');
    }

    public function saveUser(UserService $userService): void
    {
        $this->email = LoginIdentifier::normalize($this->email);

        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'email' => LoginIdentifier::rules($this->editingUserId),
            'role' => ['required', Rule::in(array_column(Role::cases(), 'value'))],
        ];

        if (! $this->editingUserId) {
            $rules['temporary_password'] = ['required', 'string', PasswordPolicy::rule()];
        }

        $validated = $this->validate($rules);

        try {
            if ($this->editingUserId) {
                $target = User::findOrFail($this->editingUserId);
                $userService->updateUser($target, $validated);
                session()->flash('status', 'User updated successfully.');
            } else {
                $userService->createUser($validated);
                session()->flash('status', 'User created. They will be required to change their temporary password on first login.');
            }

            $this->showFormModal = false;
        } catch (ValidationException $e) {
            $this->addError('form', collect($e->errors())->flatten()->first());
        }
    }

    public function openResetPassword(int $userId): void
    {
        $this->resetValidation();
        $user = User::findOrFail($userId);
        $this->resetUserId = $user->id;
        $this->resetUserName = $user->name;
        $this->new_temporary_password = '';
        $this->showResetModal = true;
    }

    public function resetUserPassword(UserService $userService): void
    {
        $validated = $this->validate([
            'new_temporary_password' => ['required', 'string', PasswordPolicy::rule()],
        ]);

        $target = User::findOrFail($this->resetUserId);
        $userService->resetPassword($target, $validated['new_temporary_password']);

        $this->showResetModal = false;
        session()->flash('status', "Password reset for {$target->name}. Active sessions revoked.");
    }

    public function toggleActive(int $userId, UserService $userService): void
    {
        $target = User::findOrFail($userId);

        try {
            $userService->setActive($target, ! $target->is_active);
            session()->flash('status', $target->is_active ? 'User deactivated.' : 'User activated.');
        } catch (ValidationException $e) {
            session()->flash('error', collect($e->errors())->flatten()->first());
        }
    }

    public function render()
    {
        $users = User::query()
            ->when($this->search !== '', function ($q) {
                $term = '%'.trim($this->search).'%';
                $q->where(fn ($sub) => $sub->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->when($this->roleFilter !== '', fn ($q) => $q->where('role', $this->roleFilter))
            ->when($this->statusFilter !== '', fn ($q) => $q->where('is_active', $this->statusFilter === 'active'))
            ->orderBy('name')
            ->paginate(15);

        return view('livewire.admin.user-manager', [
            'users' => $users,
            'roles' => Role::cases(),
        ]);
    }
}
