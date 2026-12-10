@php
    $settings = app(\App\Services\SettingService::class)->all();
    $user = auth()->user();
    $userTheme = $user?->theme ?: ($settings['default_theme'] ?? 'system');

    $navQueueCount = \App\Models\Task::query()
        ->where('status', \App\Enums\TaskStatus::Open->value)
        ->doesntHave('activeAssignments')
        ->count();

    $navVerifyCount = 0;
    $navReassignCount = 0;
    if ($user && $user->canAssignTasks()) {
        $navVerifyCount = \App\Models\Task::query()
            ->where('status', \App\Enums\TaskStatus::Resolved->value)
            ->when(! $user->isAdmin(), fn ($q) => $q->where(fn ($sub) => $sub->where('assigned_by', $user->id)->orWhereNull('assigned_by')))
            ->count();

        $navReassignCount = \App\Models\ReassignmentRequest::query()
            ->where('status', \App\Enums\ReassignmentStatus::Pending->value)
            ->when(! $user->isAdmin(), fn ($q) => $q->whereHas('task', fn ($t) => $t->where('assigned_by', $user->id)->orWhereNull('assigned_by')))
            ->count();
    }
@endphp
<!DOCTYPE html>
<html lang="en"
      x-data="{
          theme: '{{ $userTheme }}',
          sidebarCollapsed: localStorage.getItem('tms_sidebar_collapsed') === 'true',
          mobileDrawerOpen: false,
          applyTheme() {
              const isDark = this.theme === 'dark' || (this.theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
              document.documentElement.classList.toggle('dark', isDark);
          },
          toggleSidebar() {
              this.sidebarCollapsed = !this.sidebarCollapsed;
              localStorage.setItem('tms_sidebar_collapsed', this.sidebarCollapsed);
          }
      }"
      x-init="applyTheme(); window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => applyTheme()); window.addEventListener('resize', () => { if (window.innerWidth >= 1024 && mobileDrawerOpen) mobileDrawerOpen = false; })"
      x-effect="document.documentElement.classList.toggle('overflow-hidden', mobileDrawerOpen); document.body.classList.toggle('overflow-hidden', mobileDrawerOpen)"
      x-on:theme-changed.window="theme = $event.detail.theme; applyTheme()">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title.' — ' : '' }}{{ $settings['app_name'] ?? 'KYAMCH TMS' }}</title>
    <script>
        (function () {
            var t = '{{ $userTheme }}';
            var d = t === 'dark' || (t === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            if (d) document.documentElement.classList.add('dark');
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-canvas text-charcoal-800 antialiased dark:bg-charcoal-950 dark:text-canvas">
    <div class="flex min-h-screen">
        {{-- Mobile drawer backdrop --}}
        <div x-show="mobileDrawerOpen"
             x-cloak
             x-transition.opacity
             @click="mobileDrawerOpen = false"
             class="fixed inset-0 z-40 bg-charcoal-950/50 backdrop-blur-[2px] lg:hidden no-print"></div>

        {{-- Editorial Fixed Sidebar --}}
        <aside :class="[
                    mobileDrawerOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
                    sidebarCollapsed ? 'w-64 lg:w-[4.75rem]' : 'w-64 lg:w-64'
               ]"
               class="fixed inset-y-0 left-0 z-50 flex h-[100dvh] max-h-screen flex-col overflow-hidden border-r border-canvas-border bg-canvas-paper transition-all duration-200 dark:border-charcoal-700 dark:bg-charcoal-900 no-print">

            {{-- Sticky Brand header --}}
            <div class="flex h-16 shrink-0 items-center justify-between border-b border-canvas-border px-4 dark:border-charcoal-700">
                <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-3 overflow-hidden" :class="sidebarCollapsed && !mobileDrawerOpen ? 'lg:mx-auto lg:justify-center' : ''">
                    @if(!empty($settings['logo_path']))
                        <img src="{{ route('branding.logo') }}" alt="{{ $settings['app_name'] ?? 'KYAMCH TMS' }}" class="h-9 w-9 shrink-0 rounded-lg border border-canvas-border bg-canvas-paper object-contain p-0.5 dark:border-charcoal-700">
                    @else
                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-forest-600 font-display text-sm font-bold tracking-tight text-canvas-paper shadow-sm">
                            KY
                        </div>
                    @endif
                    <div x-show="!sidebarCollapsed || mobileDrawerOpen" class="min-w-0">
                        <div class="truncate font-display text-sm font-bold tracking-tight text-charcoal-900 dark:text-canvas">
                            {{ $settings['app_name'] ?? 'KYAMCH TMS' }}
                        </div>
                        <div class="truncate text-[11px] text-charcoal-500 dark:text-charcoal-400">
                            {{ $settings['address'] ?? 'Enayetpur, Sirajganj' }}
                        </div>
                    </div>
                </a>

                <button type="button"
                        @click="mobileDrawerOpen = false"
                        class="rounded-lg p-1.5 text-charcoal-500 hover:bg-canvas-warm dark:text-charcoal-200 dark:hover:bg-charcoal-800 lg:hidden"
                        aria-label="Close navigation">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            {{-- Navigation --}}
            <nav class="min-h-0 flex-1 space-y-1 overflow-y-auto overflow-x-hidden px-3 py-4 text-[13px] font-medium">
                @php
                    $navLink = function (string $routeName, ?string $activePattern = null) {
                        $active = request()->routeIs($activePattern ?? $routeName);
                        return $active
                            ? 'bg-forest-600 text-canvas-paper shadow-sm dark:bg-forest-500 dark:text-canvas-paper'
                            : 'text-charcoal-700 hover:bg-canvas-warm hover:text-charcoal-900 dark:text-charcoal-200 dark:hover:bg-charcoal-800 dark:hover:text-canvas';
                    };
                @endphp

                <div x-show="!sidebarCollapsed || mobileDrawerOpen" class="px-3 pb-1 text-[10px] font-bold uppercase tracking-widest text-charcoal-400">
                    Workspace
                </div>

                <a href="{{ route('dashboard') }}" class="flex items-center justify-between gap-3 rounded-lg px-3 py-2 transition {{ $navLink('dashboard') }}" title="Dashboard">
                    <span class="flex items-center gap-3 min-w-0">
                        <svg class="h-[18px] w-[18px] shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z" /></svg>
                        <span x-show="!sidebarCollapsed || mobileDrawerOpen" class="truncate">Dashboard</span>
                    </span>
                </a>

                <a href="{{ route('task-queue.index') }}" class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 transition {{ $navLink('task-queue.index', 'task-queue.*') }}" title="Task Queue">
                    <span class="flex items-center gap-3 min-w-0">
                        <svg class="h-[18px] w-[18px] shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 12h16.5m-16.5 3.75h16.5M3.75 19.5h16.5M5.625 4.5h12.75a1.875 1.875 0 010 3.75H5.625a1.875 1.875 0 010-3.75z" /></svg>
                        <span x-show="!sidebarCollapsed || mobileDrawerOpen" class="truncate">Task Queue</span>
                    </span>
                    @if($navQueueCount > 0)
                        <span x-show="!sidebarCollapsed || mobileDrawerOpen" class="rounded-full bg-gold-100 px-2 py-0.5 text-[10px] font-bold text-gold-700 dark:bg-gold-700/30 dark:text-gold-200">
                            {{ $navQueueCount }}
                        </span>
                    @endif
                </a>

                <a href="{{ route('my-tasks.index') }}" class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 transition {{ $navLink('my-tasks.index', 'my-tasks.*') }}" title="My Tasks">
                    <span class="flex items-center gap-3 min-w-0">
                        <svg class="h-[18px] w-[18px] shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                        <span x-show="!sidebarCollapsed || mobileDrawerOpen" class="truncate">My Tasks</span>
                    </span>
                </a>

                @if($user && $user->canCreateTasks())
                    <div x-show="!sidebarCollapsed || mobileDrawerOpen" class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-widest text-charcoal-400">
                        Operations
                    </div>

                    <a href="{{ route('tasks.create') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 transition {{ $navLink('tasks.create') }}" title="Create Task">
                        <svg class="h-[18px] w-[18px] shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                        <span x-show="!sidebarCollapsed || mobileDrawerOpen" class="truncate">Create Task</span>
                    </a>

                    <a href="{{ route('tasks.index') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 transition {{ $navLink('tasks.index', 'tasks.index') }}" title="{{ $user->isReceptionist() ? 'My Created Tasks' : 'All Tasks' }}">
                        <svg class="h-[18px] w-[18px] shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.007v.008H3.75V6.75zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zM3.75 12h.007v.008H3.75V12zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm-.375 5.25h.007v.008H3.75v-.008zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" /></svg>
                        <span x-show="!sidebarCollapsed || mobileDrawerOpen" class="truncate">{{ $user->isReceptionist() ? 'My Created Tasks' : 'All Tasks' }}</span>
                    </a>
                @endif

                @if($user && $user->canAssignTasks())

                    <a href="{{ route('queues.verification') }}" class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 transition {{ $navLink('queues.verification') }}" title="Verification Queue">
                        <span class="flex items-center gap-3 min-w-0">
                            <svg class="h-[18px] w-[18px] shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" /></svg>
                            <span x-show="!sidebarCollapsed || mobileDrawerOpen" class="truncate">Verification</span>
                        </span>
                        @if($navVerifyCount > 0)
                            <span x-show="!sidebarCollapsed || mobileDrawerOpen" class="rounded-full bg-sage-100 px-2 py-0.5 text-[10px] font-bold text-forest-800 dark:bg-forest-800 dark:text-sage-100">
                                {{ $navVerifyCount }}
                            </span>
                        @endif
                    </a>

                    <a href="{{ route('queues.reassignments') }}" class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 transition {{ $navLink('queues.reassignments') }}" title="Reassignments">
                        <span class="flex items-center gap-3 min-w-0">
                            <svg class="h-[18px] w-[18px] shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" /></svg>
                            <span x-show="!sidebarCollapsed || mobileDrawerOpen" class="truncate">Reassignments</span>
                        </span>
                        @if($navReassignCount > 0)
                            <span x-show="!sidebarCollapsed || mobileDrawerOpen" class="rounded-full bg-terracotta-100 px-2 py-0.5 text-[10px] font-bold text-terracotta-700 dark:bg-terracotta-700/30 dark:text-terracotta-200">
                                {{ $navReassignCount }}
                            </span>
                        @endif
                    </a>

                    <a href="{{ route('schedules.index') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 transition {{ $navLink('schedules.index', 'schedules.*') }}" title="Scheduled Tasks">
                        <svg class="h-[18px] w-[18px] shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" /></svg>
                        <span x-show="!sidebarCollapsed || mobileDrawerOpen" class="truncate">Scheduled Tasks</span>
                    </a>

                    <a href="{{ route('reports.index') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 transition {{ $navLink('reports.index', 'reports.*') }}" title="Reports">
                        <svg class="h-[18px] w-[18px] shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" /></svg>
                        <span x-show="!sidebarCollapsed || mobileDrawerOpen" class="truncate">Reports</span>
                    </a>
                @endif

                @if($user && $user->isAdmin())
                    <div x-show="!sidebarCollapsed || mobileDrawerOpen" class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-widest text-charcoal-400">
                        Administration
                    </div>
                    <a href="{{ route('admin.users') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 transition {{ $navLink('admin.users') }}" title="Users">
                        <svg class="h-[18px] w-[18px] shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" /></svg>
                        <span x-show="!sidebarCollapsed || mobileDrawerOpen" class="truncate">Users</span>
                    </a>
                    <a href="{{ route('admin.departments') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 transition {{ $navLink('admin.departments') }}" title="Departments">
                        <svg class="h-[18px] w-[18px] shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21m-3.75 3.75h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008z" /></svg>
                        <span x-show="!sidebarCollapsed || mobileDrawerOpen" class="truncate">Departments</span>
                    </a>
                    <a href="{{ route('admin.categories') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 transition {{ $navLink('admin.categories') }}" title="Categories">
                        <svg class="h-[18px] w-[18px] shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9.568 3H5.25A2.25 2.25 0 003 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 005.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 009.568 3z" /></svg>
                        <span x-show="!sidebarCollapsed || mobileDrawerOpen" class="truncate">Categories</span>
                    </a>
                    <a href="{{ route('admin.settings') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 transition {{ $navLink('admin.settings') }}" title="Settings">
                        <svg class="h-[18px] w-[18px] shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                        <span x-show="!sidebarCollapsed || mobileDrawerOpen" class="truncate">Settings</span>
                    </a>
                    <a href="{{ route('admin.monitor-settings') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 transition {{ $navLink('admin.monitor-settings') }}" title="Monitoring Display">
                        <svg class="h-[18px] w-[18px] shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 20.25h12m-7.5-3v3m3-3v3m-10.125-3h17.25c.621 0 1.125-.504 1.125-1.125V4.875c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125z" /></svg>
                        <span x-show="!sidebarCollapsed || mobileDrawerOpen" class="truncate">TV Monitor</span>
                    </a>
                @endif
            </nav>

            {{-- Collapse toggle --}}
            <div class="hidden shrink-0 border-t border-canvas-border p-3 dark:border-charcoal-700 lg:block">
                <button type="button"
                        @click="toggleSidebar()"
                        class="flex w-full items-center justify-center gap-2 rounded-lg px-3 py-2 text-xs font-medium text-charcoal-500 transition hover:bg-canvas-warm hover:text-charcoal-800 dark:text-charcoal-400 dark:hover:bg-charcoal-800 dark:hover:text-canvas"
                        aria-label="Toggle sidebar">
                    <svg :class="sidebarCollapsed ? 'rotate-180' : ''" class="h-4 w-4 transition-transform" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5" />
                    </svg>
                    <span x-show="!sidebarCollapsed || mobileDrawerOpen">Collapse</span>
                </button>
            </div>
        </aside>

        {{-- Main column --}}
        <div :class="sidebarCollapsed ? 'lg:pl-[4.75rem]' : 'lg:pl-64'"
             class="flex min-h-screen min-w-0 flex-1 flex-col transition-[padding] duration-200 print:pl-0">
            {{-- Header --}}
            <header class="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-canvas-border bg-canvas-paper/90 px-4 backdrop-blur-sm dark:border-charcoal-700 dark:bg-charcoal-900/90 sm:px-6 no-print">
                <div class="flex items-center gap-3 min-w-0">
                    <button type="button"
                            @click="mobileDrawerOpen = true"
                            class="rounded-lg border border-canvas-border p-2 text-charcoal-600 hover:bg-canvas-warm dark:border-charcoal-700 dark:text-charcoal-200 dark:hover:bg-charcoal-800 lg:hidden"
                            aria-label="Open navigation">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                        </svg>
                    </button>
                    <div class="min-w-0">
                        <h1 class="truncate font-display text-lg font-semibold tracking-tight text-charcoal-900 dark:text-canvas sm:text-xl">
                            {{ $header ?? ($title ?? 'Dashboard') }}
                        </h1>
                        <p class="hidden truncate text-[11px] text-charcoal-500 dark:text-charcoal-400 sm:block">
                            {{ $settings['organization_name'] ?? 'KYAMCH' }} &middot; {{ \App\Support\DateHelper::formatLocalDate(now(), 'D, d M Y') }} (BDT)
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    @if($user && $user->canCreateTasks() && !request()->routeIs('tasks.create'))
                        <a href="{{ route('tasks.create') }}"
                           class="hidden items-center gap-1.5 rounded-lg bg-forest-600 px-3 py-1.5 text-xs font-semibold text-canvas-paper shadow-sm transition hover:bg-forest-700 sm:inline-flex dark:bg-forest-500 dark:hover:bg-forest-600">
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.25" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                            <span>New Task</span>
                        </a>
                    @endif

                    @livewire('theme-switcher')
                    @livewire('notification-bell')

                    {{-- User profile dropdown --}}
                    <div class="relative" x-data="{ open: false }">
                        <button type="button" @click="open = !open"
                                class="flex items-center gap-2 rounded-lg border border-canvas-border bg-canvas-paper px-2.5 py-1.5 text-xs font-medium text-charcoal-800 transition hover:bg-canvas-warm dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-canvas dark:hover:bg-charcoal-700">
                            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-sage-100 text-[11px] font-bold text-forest-700 dark:bg-forest-800 dark:text-sage-100">
                                {{ strtoupper(mb_substr($user?->name ?? 'U', 0, 1)) }}
                            </span>
                            <span class="hidden max-w-[110px] truncate md:inline">{{ $user?->name }}</span>
                            <svg class="h-3.5 w-3.5 text-charcoal-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>
                        </button>

                        <div x-show="open" x-cloak @click.outside="open = false"
                             class="absolute right-0 z-50 mt-2 w-52 overflow-hidden rounded-xl border border-canvas-border bg-canvas-paper py-1 shadow-editorial dark:border-charcoal-700 dark:bg-charcoal-900">
                            <div class="border-b border-canvas-border px-3 py-2 dark:border-charcoal-700">
                                <div class="truncate text-xs font-semibold text-charcoal-900 dark:text-canvas">{{ $user?->name }}</div>
                                <div class="truncate text-[11px] text-charcoal-500 dark:text-charcoal-400">{{ $user?->role?->label() }}</div>
                            </div>
                            <a href="{{ route('profile') }}" class="block px-3 py-2 text-xs text-charcoal-700 hover:bg-sage-50 dark:text-charcoal-200 dark:hover:bg-forest-900/50">
                                Profile &amp; Password
                            </a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="w-full px-3 py-2 text-left text-xs font-medium text-terracotta-600 hover:bg-terracotta-50 dark:text-terracotta-200 dark:hover:bg-terracotta-700/20">
                                    Sign Out
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </header>

            {{-- Page Content --}}
            <main class="flex-1 px-4 py-6 sm:px-6 lg:px-8 print-full">
                @if(session('status'))
                    <div class="mb-5 flex items-center gap-2.5 rounded-xl border border-sage-200 bg-sage-50 px-4 py-3 text-xs font-medium text-forest-800 dark:border-forest-700 dark:bg-forest-900/40 dark:text-sage-100 no-print">
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                        <span>{{ session('status') }}</span>
                    </div>
                @endif

                @if(session('warning'))
                    <div class="mb-5 flex items-center gap-2.5 rounded-xl border border-gold-200 bg-gold-50 px-4 py-3 text-xs font-medium text-gold-700 dark:border-gold-700/50 dark:bg-gold-700/20 dark:text-gold-200 no-print">
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" /></svg>
                        <span>{{ session('warning') }}</span>
                    </div>
                @endif

                @if(session('error'))
                    <div class="mb-5 flex items-center gap-2.5 rounded-xl border border-terracotta-200 bg-terracotta-50 px-4 py-3 text-xs font-medium text-terracotta-700 dark:border-terracotta-700/50 dark:bg-terracotta-700/20 dark:text-terracotta-200 no-print">
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>
                        <span>{{ session('error') }}</span>
                    </div>
                @endif

                {{ $slot }}
            </main>

            <footer class="border-t border-canvas-border px-4 py-3 text-center text-[11px] text-charcoal-500 dark:border-charcoal-700 dark:text-charcoal-400 no-print">
                {{ $settings['footer_text'] ?? 'KYAMCH Internal Task Management System' }} &middot; Asia/Dhaka (UTC+06:00)
            </footer>
        </div>
    </div>

    @livewireScripts
</body>
</html>
