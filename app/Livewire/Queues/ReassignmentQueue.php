<?php

namespace App\Livewire\Queues;

use App\Enums\ReassignmentStatus;
use App\Models\ReassignmentRequest;
use App\Models\User;
use App\Services\ReassignmentService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Reassignment Requests')]
class ReassignmentQueue extends Component
{
    use WithPagination;

    public string $filter = 'pending';

    public ?int $decidingRequestId = null;

    public array $replacementStaffIds = [];

    public string $decisionNote = '';

    public function setFilter(string $filter): void
    {
        $this->filter = in_array($filter, ['pending', 'history'], true) ? $filter : 'pending';
        $this->resetPage();
    }

    public function openDecision(int $requestId): void
    {
        $this->decidingRequestId = $requestId;
        $this->replacementStaffIds = [];
        $this->decisionNote = '';
    }

    public function approve(ReassignmentService $service): void
    {
        $req = ReassignmentRequest::findOrFail($this->decidingRequestId);
        try {
            $service->approve($req, $this->replacementStaffIds, $this->decisionNote, Auth::user());
            $this->decidingRequestId = null;
            session()->flash('status', 'Reassignment approved.');
        } catch (ValidationException $e) {
            session()->flash('error', collect($e->errors())->flatten()->first());
        }
    }

    public function reject(ReassignmentService $service): void
    {
        $req = ReassignmentRequest::findOrFail($this->decidingRequestId);
        try {
            $service->reject($req, $this->decisionNote, Auth::user());
            $this->decidingRequestId = null;
            session()->flash('status', 'Reassignment request declined.');
        } catch (ValidationException $e) {
            session()->flash('error', collect($e->errors())->flatten()->first());
        }
    }

    public function render()
    {
        $user = Auth::user();

        $query = ReassignmentRequest::query()
            ->with(['task.owner', 'requester', 'decider'])
            ->when(! $user->isAdmin(), fn ($q) => $q->whereHas('task', fn ($t) => $t->where('assigned_by', $user->id)->orWhereNull('assigned_by')))
            ->when($this->filter === 'pending',
                fn ($q) => $q->where('status', ReassignmentStatus::Pending->value),
                fn ($q) => $q->where('status', '!=', ReassignmentStatus::Pending->value)
            )
            ->orderByDesc('created_at');

        return view('livewire.queues.reassignment-queue', [
            'requests' => $query->paginate(20),
            'activeStaff' => User::query()->active()->orderBy('name')->get(),
        ]);
    }
}
