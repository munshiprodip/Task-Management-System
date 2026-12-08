<?php

namespace App\Livewire\Reports;

use App\Enums\TaskStatus;
use App\Models\Department;
use App\Models\TaskCategory;
use App\Models\User;
use App\Services\ReportQueryService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Reports')]
class ReportViewer extends Component
{
    use WithPagination;

    #[Url(except: 'all')]
    public string $preset = 'all';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $departmentId = '';

    #[Url(except: '')]
    public string $categoryId = '';

    #[Url(except: '')]
    public string $staffId = '';

    #[Url(except: '')]
    public string $dateFrom = '';

    #[Url(except: '')]
    public string $dateTo = '';

    #[Url(except: 'created_at')]
    public string $dateField = 'created_at';

    public function mount(): void
    {
        if (! Auth::user()->canAssignTasks()) {
            abort(403);
        }
    }

    public function setPreset(string $preset): void
    {
        $this->preset = $preset;
        if ($preset !== 'completed') {
            $this->dateField = 'created_at';
        }
        $this->resetPage();
    }

    public function updated($property): void
    {
        if ($property !== 'page') {
            $this->resetPage();
        }
    }

    public function render(ReportQueryService $reports)
    {
        $user = Auth::user();
        $filters = [
            'preset' => $this->preset,
            'status' => $this->status,
            'departmentId' => $this->departmentId,
            'categoryId' => $this->categoryId,
            'staffId' => $this->staffId,
            'dateFrom' => $this->dateFrom,
            'dateTo' => $this->dateTo,
            'dateField' => $this->dateField,
        ];

        $data = match ($this->preset) {
            'staff_wise' => ['rows' => $reports->buildStaffWiseQuery($user, $filters)->paginate(25)],
            'department_wise' => ['rows' => $reports->departmentSummary($user, $filters)],
            'category_wise' => ['rows' => $reports->categorySummary($user, $filters)],
            'scheduled' => ['rows' => $reports->buildScheduledQuery($user)->paginate(25)],
            'reassignments' => ['rows' => $reports->buildReassignmentQuery($user, $filters)->paginate(25)],
            default => ['rows' => $reports->buildTaskQuery($user, $filters)->paginate(25)],
        };

        return view('livewire.reports.report-viewer', array_merge($data, [
            'filters' => $filters,
            'statuses' => TaskStatus::cases(),
            'departments' => Department::query()->orderBy('name')->get(),
            'categories' => TaskCategory::query()->orderBy('name')->get(),
            'staffMembers' => User::query()->orderBy('name')->get(),
        ]));
    }
}
