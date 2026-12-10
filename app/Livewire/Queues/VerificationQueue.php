<?php

namespace App\Livewire\Queues;

use App\Enums\TaskStatus;
use App\Models\Task;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Awaiting Verification')]
class VerificationQueue extends Component
{
    use WithPagination;

    public function render()
    {
        $user = Auth::user();

        $query = Task::query()
            ->where('status', TaskStatus::Resolved->value)
            ->with(['department', 'category', 'owner', 'resolver', 'activeAssignments.user'])
            ->when(! $user->isAdmin(), fn ($q) => $q->where(fn ($sub) => $sub->where('assigned_by', $user->id)->orWhereNull('assigned_by')))
            ->orderBy('resolved_at');

        return view('livewire.queues.verification-queue', [
            'tasks' => $query->paginate(20),
            'isAdmin' => $user->isAdmin(),
        ]);
    }
}
