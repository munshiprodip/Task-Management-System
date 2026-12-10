<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\MonitorController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\TaskAttachmentController;
use App\Livewire\Admin\CategoryManager;
use App\Livewire\Admin\DepartmentManager;
use App\Livewire\Admin\MonitorSettings;
use App\Livewire\Admin\SettingsManager;
use App\Livewire\Admin\UserManager;
use App\Livewire\Dashboard;
use App\Livewire\MyTasks\MyTaskList;
use App\Livewire\Notifications\NotificationList;
use App\Livewire\Profile;
use App\Livewire\Queues\ReassignmentQueue;
use App\Livewire\Queues\VerificationQueue;
use App\Livewire\Reports\ReportViewer;
use App\Livewire\Schedules\ScheduleManager;
use App\Livewire\TaskQueue\TaskQueue;
use App\Livewire\Tasks\CreateTask;
use App\Livewire\Tasks\TaskDetail;
use App\Livewire\Tasks\TaskList;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'));

Route::middleware(['monitor.token', 'throttle:120,1'])
    ->prefix('monitor/{token}')
    ->name('monitor.')
    ->group(function () {
        Route::get('/', [MonitorController::class, 'show'])->name('show');
        Route::get('/data', [MonitorController::class, 'data'])->name('data');
        Route::get('/logo', [MonitorController::class, 'logo'])->name('logo');
    });

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/change-password', [PasswordController::class, 'showChangeForm'])->name('password.change');
    Route::post('/change-password', [PasswordController::class, 'updateForced'])->name('password.change.update');

    Route::middleware('password.changed')->group(function () {
        Route::get('/branding/logo', [BrandingController::class, 'logo'])->name('branding.logo');
        Route::get('/dashboard', Dashboard::class)->name('dashboard');
        Route::get('/profile', Profile::class)->name('profile');

        Route::get('/notifications', NotificationList::class)->name('notifications.index');
        Route::get('/notifications/{id}/open', [NotificationController::class, 'open'])->name('notifications.open');

        Route::get('/attachments/{attachment}', [TaskAttachmentController::class, 'show'])->name('attachments.show');
        Route::get('/attachments/{attachment}/download', [TaskAttachmentController::class, 'download'])->name('attachments.download');

        Route::get('/tasks/{task}', TaskDetail::class)->whereNumber('task')->name('tasks.show');

        Route::get('/task-queue', TaskQueue::class)->name('task-queue.index');
        Route::get('/my-tasks', MyTaskList::class)->name('my-tasks.index');

        Route::middleware('role:admin,assigner,receptionist')->group(function () {
            Route::get('/tasks', TaskList::class)->name('tasks.index');
            Route::get('/tasks/create', CreateTask::class)->name('tasks.create');
        });

        Route::middleware('role:admin,assigner')->group(function () {
            Route::get('/queues/verification', VerificationQueue::class)->name('queues.verification');
            Route::get('/queues/reassignments', ReassignmentQueue::class)->name('queues.reassignments');
            Route::get('/schedules', ScheduleManager::class)->name('schedules.index');
            Route::get('/reports', ReportViewer::class)->name('reports.index');
            Route::get('/reports/export', [ReportExportController::class, 'exportCsv'])->name('reports.export');
        });

        // Admin-only routes
        Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
            Route::get('/users', UserManager::class)->name('users');
            Route::get('/departments', DepartmentManager::class)->name('departments');
            Route::get('/categories', CategoryManager::class)->name('categories');
            Route::get('/settings', SettingsManager::class)->name('settings');
            Route::get('/monitor-settings', MonitorSettings::class)->name('monitor-settings');
        });
    });
});
