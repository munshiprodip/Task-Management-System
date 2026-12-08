<?php

namespace App\Livewire\Admin;

use App\Models\TaskCategory;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Task Categories')]
class CategoryManager extends Component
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
        $category = TaskCategory::findOrFail($id);
        $this->editingId = $category->id;
        $this->name = $category->name;
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->name = trim($this->name);
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('task_categories', 'name')->ignore($this->editingId)],
        ]);

        if ($this->editingId) {
            TaskCategory::findOrFail($this->editingId)->update($validated);
            session()->flash('status', 'Category updated.');
        } else {
            TaskCategory::create($validated + ['is_active' => true]);
            session()->flash('status', 'Category created.');
        }

        $this->showModal = false;
    }

    public function toggleActive(int $id): void
    {
        $category = TaskCategory::findOrFail($id);
        $category->update(['is_active' => ! $category->is_active]);
        session()->flash('status', $category->is_active ? 'Category activated.' : 'Category deactivated.');
    }

    public function render()
    {
        $categories = TaskCategory::query()
            ->when($this->search !== '', fn ($q) => $q->where('name', 'like', '%'.trim($this->search).'%'))
            ->orderBy('name')
            ->paginate(15);

        return view('livewire.admin.category-manager', [
            'categories' => $categories,
        ]);
    }
}
