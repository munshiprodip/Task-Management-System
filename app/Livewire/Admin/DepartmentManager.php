<?php

namespace App\Livewire\Admin;

use App\Models\Department;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Departments')]
class DepartmentManager extends Component
{
    use WithPagination;

    public string $search = '';

    public bool $showModal = false;

    public ?int $editingId = null;

    public string $name = '';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->name = '';
        $this->showModal = true;
    }

    public function openEdit(int $id): void
    {
        $this->resetValidation();
        $dept = Department::findOrFail($id);
        $this->editingId = $dept->id;
        $this->name = $dept->name;
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->name = trim($this->name);
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('departments', 'name')->ignore($this->editingId)],
        ]);

        if ($this->editingId) {
            Department::findOrFail($this->editingId)->update($validated);
            session()->flash('status', 'Department updated.');
        } else {
            Department::create($validated + ['is_active' => true]);
            session()->flash('status', 'Department created.');
        }

        $this->showModal = false;
    }

    public function toggleActive(int $id): void
    {
        $dept = Department::findOrFail($id);
        $dept->update(['is_active' => ! $dept->is_active]);
        session()->flash('status', $dept->is_active ? 'Department activated.' : 'Department deactivated.');
    }

    public function render()
    {
        $departments = Department::query()
            ->when($this->search !== '', fn ($q) => $q->where('name', 'like', '%'.trim($this->search).'%'))
            ->orderBy('name')
            ->paginate(15);

        return view('livewire.admin.department-manager', [
            'departments' => $departments,
        ]);
    }
}
