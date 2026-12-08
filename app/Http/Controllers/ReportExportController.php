<?php

namespace App\Http\Controllers;

use App\Services\ReportQueryService;
use App\Support\DateHelper;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller
{
    public function exportCsv(Request $request, ReportQueryService $reports): StreamedResponse
    {
        $user = $request->user();
        if (! $user || ! $user->canAssignTasks()) {
            abort(403);
        }

        $filters = $request->only([
            'preset', 'status', 'departmentId', 'categoryId', 'staffId', 'dateFrom', 'dateTo', 'dateField',
        ]);

        $preset = $filters['preset'] ?? 'all';
        $filename = 'kyamch-tms-report-'.$preset.'-'.DateHelper::toLocal(now())->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($user, $filters, $preset, $reports) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM for Excel compatibility
            fwrite($handle, "\xEF\xBB\xBF");

            $safe = fn (?string $val) => ReportQueryService::neutralizeCsvCell($val);

            if ($preset === 'staff_wise') {
                fputcsv($handle, ['Staff Member', 'Membership Status', 'Task No', 'Title', 'Department', 'Category', 'Task Status', 'First Assigned (BDT)']);
                $reports->buildStaffWiseQuery($user, $filters)->chunk(500, function ($rows) use ($handle, $safe) {
                    foreach ($rows as $row) {
                        fputcsv($handle, [
                            $safe($row->user?->name),
                            $row->is_currently_active ? 'Active' : 'Historical',
                            $safe($row->task?->task_no),
                            $safe($row->task?->title),
                            $safe($row->task?->department?->name),
                            $safe($row->task?->category?->name),
                            $safe($row->task?->status?->label()),
                            $row->first_assigned_at ? DateHelper::formatLocal(CarbonImmutable::parse($row->first_assigned_at)) : '',
                        ]);
                    }
                });
            } elseif ($preset === 'department_wise' || $preset === 'category_wise') {
                $label = $preset === 'department_wise' ? 'Department' : 'Category';
                fputcsv($handle, [$label, 'Distinct Task Count']);
                $rows = $preset === 'department_wise'
                    ? $reports->departmentSummary($user, $filters)
                    : $reports->categorySummary($user, $filters);
                foreach ($rows as $row) {
                    fputcsv($handle, [$safe($row->group_name), $row->total_count]);
                }
            } elseif ($preset === 'scheduled') {
                fputcsv($handle, ['Schedule Title', 'Frequency', 'State', 'Owner', 'Department', 'Generated Count', 'Next Run (BDT)']);
                $reports->buildScheduledQuery($user)->chunk(500, function ($rows) use ($handle, $safe) {
                    foreach ($rows as $row) {
                        fputcsv($handle, [
                            $safe($row->title),
                            $safe($row->frequency->label()),
                            $safe($row->state->label()),
                            $safe($row->owner?->name),
                            $safe($row->department?->name),
                            $row->generated_tasks_count,
                            DateHelper::formatLocal($row->next_run_at),
                        ]);
                    }
                });
            } elseif ($preset === 'reassignments') {
                fputcsv($handle, ['Task No', 'Title', 'Requested By', 'Status', 'Reason', 'Decided By', 'Requested At (BDT)']);
                $reports->buildReassignmentQuery($user, $filters)->chunk(500, function ($rows) use ($handle, $safe) {
                    foreach ($rows as $row) {
                        fputcsv($handle, [
                            $safe($row->task?->task_no),
                            $safe($row->task?->title),
                            $safe($row->requester?->name),
                            $safe($row->status->label()),
                            $safe($row->reason),
                            $safe($row->decider?->name),
                            DateHelper::formatLocal($row->created_at),
                        ]);
                    }
                });
            } else {
                fputcsv($handle, ['Task No', 'Title', 'Status', 'Category', 'Department', 'Source', 'Owner', 'Assigned Staff', 'Created At (BDT)', 'Resolved At (BDT)', 'Completed At (BDT)']);
                $reports->buildTaskQuery($user, $filters)->chunk(500, function ($rows) use ($handle, $safe) {
                    foreach ($rows as $task) {
                        $staffNames = $task->activeAssignments->map(fn ($a) => $a->user?->name)->filter()->implode(', ');
                        fputcsv($handle, [
                            $safe($task->task_no),
                            $safe($task->title),
                            $safe($task->status->label()),
                            $safe($task->category?->name),
                            $safe($task->department?->name),
                            $safe($task->request_source->label()),
                            $safe($task->owner?->name),
                            $safe($staffNames),
                            DateHelper::formatLocal($task->created_at),
                            DateHelper::formatLocal($task->resolved_at),
                            DateHelper::formatLocal($task->completed_at),
                        ]);
                    }
                });
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
