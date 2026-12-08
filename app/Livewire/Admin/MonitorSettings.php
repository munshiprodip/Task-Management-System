<?php

namespace App\Livewire\Admin;

use App\Services\SettingService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Monitoring Display Settings')]
class MonitorSettings extends Component
{
    public bool $monitor_enabled = false;

    public string $monitor_title = 'Department Operations Monitor';

    public string $monitor_theme = 'dark';

    public int $monitor_refresh_seconds = 15;

    public int $monitor_rotation_seconds = 10;

    public string $monitor_resolution = 'auto';

    public string $monitor_allowed_ips = '';

    public bool $monitor_show_logo = true;

    public bool $monitor_show_clock = true;

    public bool $monitor_show_summary = true;

    public bool $monitor_show_active_tasks = true;

    public bool $monitor_show_queue = true;

    public bool $monitor_show_workload = true;

    public bool $monitor_show_resolved = true;

    public bool $monitor_show_schedules = true;

    public bool $monitor_show_activity = true;

    public bool $monitor_show_reassignments = true;

    public bool $monitor_animations_enabled = true;

    public string $monitor_animation_intensity = 'standard';

    public bool $monitor_highlight_new = true;

    public bool $monitor_animated_stats = true;

    public bool $monitor_show_ticker = true;

    public bool $monitor_tv_compat_mode = false;

    public ?string $displayToken = null;

    public function mount(SettingService $settings): void
    {
        $all = $settings->all();

        $this->monitor_enabled = (bool) $all['monitor_enabled'];
        $this->monitor_title = (string) $all['monitor_title'];
        $this->monitor_theme = (string) $all['monitor_theme'];
        $this->monitor_refresh_seconds = (int) $all['monitor_refresh_seconds'];
        $this->monitor_rotation_seconds = (int) $all['monitor_rotation_seconds'];
        $this->monitor_resolution = (string) $all['monitor_resolution'];
        $this->monitor_allowed_ips = (string) ($all['monitor_allowed_ips'] ?? '');

        $this->monitor_show_logo = (bool) $all['monitor_show_logo'];
        $this->monitor_show_clock = (bool) $all['monitor_show_clock'];
        $this->monitor_show_summary = (bool) $all['monitor_show_summary'];
        $this->monitor_show_active_tasks = (bool) $all['monitor_show_active_tasks'];
        $this->monitor_show_queue = (bool) $all['monitor_show_queue'];
        $this->monitor_show_workload = (bool) $all['monitor_show_workload'];
        $this->monitor_show_resolved = (bool) $all['monitor_show_resolved'];
        $this->monitor_show_schedules = (bool) $all['monitor_show_schedules'];
        $this->monitor_show_activity = (bool) $all['monitor_show_activity'];
        $this->monitor_show_reassignments = (bool) $all['monitor_show_reassignments'];
        $this->monitor_animations_enabled = (bool) $all['monitor_animations_enabled'];
        $this->monitor_animation_intensity = (string) $all['monitor_animation_intensity'];
        $this->monitor_highlight_new = (bool) $all['monitor_highlight_new'];
        $this->monitor_animated_stats = (bool) $all['monitor_animated_stats'];
        $this->monitor_show_ticker = (bool) $all['monitor_show_ticker'];
        $this->monitor_tv_compat_mode = (bool) $all['monitor_tv_compat_mode'];

        $this->displayToken = $this->decryptToken($all['monitor_token_encrypted'] ?? null);
    }

    public function regenerateToken(SettingService $settings): void
    {
        $rawToken = bin2hex(random_bytes(24));

        $settings->updateMany([
            'monitor_token_hash' => hash('sha256', $rawToken),
            'monitor_token_encrypted' => Crypt::encryptString($rawToken),
        ], Auth::user());

        $this->displayToken = $rawToken;
        session()->flash('status', 'New display access token generated. Any previous monitoring URL is now invalid.');
    }

    public function save(SettingService $settings): void
    {
        $this->monitor_title = trim($this->monitor_title);
        $this->monitor_allowed_ips = trim($this->monitor_allowed_ips);

        $validated = $this->validate([
            'monitor_enabled' => ['boolean'],
            'monitor_title' => ['required', 'string', 'max:150'],
            'monitor_theme' => ['required', 'in:dark,light'],
            'monitor_refresh_seconds' => ['required', 'integer', 'min:5', 'max:300'],
            'monitor_rotation_seconds' => ['required', 'integer', 'min:5', 'max:120'],
            'monitor_resolution' => ['required', 'in:auto,720p,1080p,4k'],
            'monitor_allowed_ips' => ['nullable', 'string', 'max:1000'],
            'monitor_show_logo' => ['boolean'],
            'monitor_show_clock' => ['boolean'],
            'monitor_show_summary' => ['boolean'],
            'monitor_show_active_tasks' => ['boolean'],
            'monitor_show_queue' => ['boolean'],
            'monitor_show_workload' => ['boolean'],
            'monitor_show_resolved' => ['boolean'],
            'monitor_show_schedules' => ['boolean'],
            'monitor_show_activity' => ['boolean'],
            'monitor_show_reassignments' => ['boolean'],
            'monitor_animations_enabled' => ['boolean'],
            'monitor_animation_intensity' => ['required', 'in:minimal,standard,enhanced'],
            'monitor_highlight_new' => ['boolean'],
            'monitor_animated_stats' => ['boolean'],
            'monitor_show_ticker' => ['boolean'],
            'monitor_tv_compat_mode' => ['boolean'],
        ]);

        if ($validated['monitor_enabled'] && ! $this->displayToken) {
            $rawToken = bin2hex(random_bytes(24));
            $validated['monitor_token_hash'] = hash('sha256', $rawToken);
            $validated['monitor_token_encrypted'] = Crypt::encryptString($rawToken);
            $this->displayToken = $rawToken;
        }

        $validated['monitor_allowed_ips'] = $validated['monitor_allowed_ips'] !== '' ? $validated['monitor_allowed_ips'] : null;

        $settings->updateMany($validated, Auth::user());
        session()->flash('status', 'Monitoring display settings saved.');
    }

    private function decryptToken(?string $encrypted): ?string
    {
        if (! $encrypted) {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (\Throwable) {
            return null;
        }
    }

    public function render()
    {
        return view('livewire.admin.monitor-settings', [
            'monitorUrl' => $this->displayToken ? route('monitor.show', ['token' => $this->displayToken]) : null,
        ]);
    }
}
