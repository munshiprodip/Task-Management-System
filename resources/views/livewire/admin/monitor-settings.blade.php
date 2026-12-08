@php
    $themeOptions = [
        ['value' => 'dark', 'label' => 'Dark Operations (#101B19)'],
        ['value' => 'light', 'label' => 'Warm Canvas (#F6F4EE)'],
    ];
    $refreshOptions = [
        ['value' => '10', 'label' => 'Every 10 seconds'],
        ['value' => '15', 'label' => 'Every 15 seconds (Recommended)'],
        ['value' => '30', 'label' => 'Every 30 seconds'],
        ['value' => '60', 'label' => 'Every 60 seconds'],
    ];
    $rotationOptions = [
        ['value' => '8', 'label' => 'Every 8 seconds'],
        ['value' => '10', 'label' => 'Every 10 seconds (Recommended)'],
        ['value' => '15', 'label' => 'Every 15 seconds'],
        ['value' => '20', 'label' => 'Every 20 seconds'],
        ['value' => '30', 'label' => 'Every 30 seconds'],
    ];
    $resolutionOptions = [
        ['value' => 'auto', 'label' => 'Automatic (Adaptive 720p / 1080p / 4K)'],
        ['value' => '720p', 'label' => 'HD (1280 × 720)'],
        ['value' => '1080p', 'label' => 'Full HD (1920 × 1080)'],
        ['value' => '4k', 'label' => '4K UHD (3840 × 2160)'],
    ];
    $intensityOptions = [
        ['value' => 'minimal', 'label' => 'Minimal (Subtle fades)'],
        ['value' => 'standard', 'label' => 'Standard (Recommended)'],
        ['value' => 'enhanced', 'label' => 'Enhanced (Rich transitions)'],
    ];
@endphp
<div class="mx-auto max-w-4xl space-y-6">
    {{-- Access & URL Panel --}}
    <div class="tms-surface p-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between border-b border-canvas-border pb-4 dark:border-charcoal-700">
            <div>
                <h2 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">Smart TV Display URL &amp; Token</h2>
                <p class="text-xs text-charcoal-500 dark:text-charcoal-400">Read-only display endpoint for departmental monitors. No admin or mutation access is granted.</p>
            </div>
            <x-ui.button type="button" variant="terracotta" size="sm" wire:click="regenerateToken"
                         wire:confirm="Generate a new display token? Any Smart TV using the previous URL will immediately lose access.">
                {{ $displayToken ? 'Regenerate Token' : 'Generate Token' }}
            </x-ui.button>
        </div>

        @if($monitorUrl)
            <div class="mt-4 space-y-3" x-data="{ copied: false }">
                <label class="tms-label">Monitoring Display URL</label>
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <input type="text" readonly value="{{ $monitorUrl }}" class="tms-input font-mono text-xs flex-1">
                    <div class="flex gap-2 shrink-0">
                        <x-ui.button type="button" variant="secondary" size="md"
                                     @click="navigator.clipboard.writeText(@js($monitorUrl)); copied = true; setTimeout(() => copied = false, 2000)">
                            <span x-show="!copied">Copy URL</span>
                            <span x-show="copied" x-cloak class="text-forest-700 dark:text-sage-200">Copied!</span>
                        </x-ui.button>
                        @if($monitor_enabled)
                            <a href="{{ $monitorUrl }}" target="_blank"
                               class="inline-flex items-center justify-center rounded-lg bg-forest-600 px-4 py-2 text-sm font-semibold text-canvas-paper hover:bg-forest-700 dark:bg-forest-500">
                                Open Display
                            </a>
                        @endif
                    </div>
                </div>
                @if(!$monitor_enabled)
                    <p class="text-xs text-gold-700 dark:text-gold-200">Display is currently disabled. Enable it below and save before opening on a Smart TV.</p>
                @endif
            </div>
        @else
            <p class="mt-4 text-xs text-charcoal-500 dark:text-charcoal-400">No display token generated yet. Click <strong>Generate Token</strong> or enable the display and save.</p>
        @endif
    </div>

    {{-- Display Configuration Form --}}
    <form wire:submit="save" class="tms-surface p-6 space-y-6">
        <div class="flex items-center justify-between border-b border-canvas-border pb-4 dark:border-charcoal-700">
            <div>
                <h2 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">Display Configuration</h2>
                <p class="text-xs text-charcoal-500 dark:text-charcoal-400">Configure appearance, refresh cadence, network restriction, and visible panels.</p>
            </div>
            <label class="inline-flex items-center gap-2 rounded-lg border border-canvas-border bg-canvas px-3 py-2 text-xs font-semibold dark:border-charcoal-700 dark:bg-charcoal-800">
                <input type="checkbox" wire:model="monitor_enabled" class="rounded text-forest-600 focus:ring-forest-600/30">
                <span>Enable Display</span>
            </label>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="tms-label mb-1">Display Title</label>
                <input type="text" wire:model="monitor_title" required maxlength="150" class="tms-input">
                @error('monitor_title') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
            </div>

            <x-ui.searchable-select wire:model="monitor_theme" label="Display Theme" :required="true" :options="$themeOptions" />
            <x-ui.searchable-select wire:model="monitor_refresh_seconds" label="Data Refresh Interval" :required="true" :options="$refreshOptions" />
            <x-ui.searchable-select wire:model="monitor_rotation_seconds" label="Content Rotation Interval" :required="true" :options="$rotationOptions" />
            <x-ui.searchable-select wire:model="monitor_resolution" label="Resolution Scaling" :required="true" :options="$resolutionOptions" />
            <x-ui.searchable-select wire:model="monitor_animation_intensity" label="Animation Intensity" :required="true" :options="$intensityOptions" />

            <div class="sm:col-span-2">
                <label class="tms-label mb-1">Allowed Internal IPs / CIDRs (optional)</label>
                <input type="text" wire:model="monitor_allowed_ips" placeholder="e.g. 192.168.1.0/24, 10.0.0.0/8" class="tms-input font-mono text-xs">
                <p class="mt-1 text-[11px] text-charcoal-400">Leave empty to allow all internal requests with valid token.</p>
            </div>
        </div>

        <div class="border-t border-canvas-border pt-4 dark:border-charcoal-700">
            <h3 class="tms-label mb-3">Motion &amp; Smart TV Compatibility</h3>
            <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3 text-xs">
                @php
                    $motionToggles = [
                        'monitor_animations_enabled' => 'Enable Animations',
                        'monitor_animated_stats' => 'Animated KPI Counters',
                        'monitor_highlight_new' => 'Highlight New & Changed Tasks',
                        'monitor_show_ticker' => 'Live Activity Ticker',
                        'monitor_tv_compat_mode' => 'TV Compatibility Mode (Static / Low-CPU)',
                    ];
                @endphp
                @foreach($motionToggles as $prop => $label)
                    <label class="flex items-center gap-2.5 rounded-lg border border-canvas-border bg-canvas/60 px-3 py-2.5 font-medium text-charcoal-800 dark:border-charcoal-700 dark:bg-charcoal-800/60 dark:text-canvas">
                        <input type="checkbox" wire:model="{{ $prop }}" class="rounded text-forest-600 focus:ring-forest-600/30">
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        <div class="border-t border-canvas-border pt-4 dark:border-charcoal-700">
            <h3 class="tms-label mb-3">Visible Dashboard Sections</h3>
            <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3 text-xs">
                @php
                    $toggles = [
                        'monitor_show_logo' => 'Organization Logo',
                        'monitor_show_clock' => 'Live Clock & Date',
                        'monitor_show_summary' => 'Task Status Summary',
                        'monitor_show_reassignments' => 'Reassignment Counter',
                        'monitor_show_active_tasks' => 'Active Tasks List',
                        'monitor_show_queue' => 'Unassigned Task Queue',
                        'monitor_show_workload' => 'Staff Workload',
                        'monitor_show_resolved' => 'Resolved / Awaiting Verify',
                        'monitor_show_schedules' => 'Upcoming Schedules',
                        'monitor_show_activity' => 'Recent Activity Feed',
                    ];
                @endphp
                @foreach($toggles as $prop => $label)
                    <label class="flex items-center gap-2.5 rounded-lg border border-canvas-border bg-canvas/60 px-3 py-2.5 font-medium text-charcoal-800 dark:border-charcoal-700 dark:bg-charcoal-800/60 dark:text-canvas">
                        <input type="checkbox" wire:model="{{ $prop }}" class="rounded text-forest-600 focus:ring-forest-600/30">
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        <div class="flex justify-end border-t border-canvas-border pt-4 dark:border-charcoal-700">
            <x-ui.button type="submit" variant="primary" size="lg" wire:loading.attr="disabled">
                Save Display Settings
            </x-ui.button>
        </div>
    </form>
</div>
