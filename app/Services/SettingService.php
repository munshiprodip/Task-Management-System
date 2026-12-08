<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

class SettingService
{
    public const CACHE_KEY = 'tms_settings_all';

    public const ALLOWED_KEYS = [
        'organization_name',
        'logo_path',
        'address',
        'footer_text',
        'app_name',
        'task_prefix',
        'upload_max_mb',
        'default_theme',
        'monitor_enabled',
        'monitor_token_hash',
        'monitor_token_encrypted',
        'monitor_title',
        'monitor_theme',
        'monitor_refresh_seconds',
        'monitor_rotation_seconds',
        'monitor_resolution',
        'monitor_allowed_ips',
        'monitor_show_logo',
        'monitor_show_clock',
        'monitor_show_summary',
        'monitor_show_active_tasks',
        'monitor_show_queue',
        'monitor_show_workload',
        'monitor_show_resolved',
        'monitor_show_schedules',
        'monitor_show_activity',
        'monitor_show_reassignments',
        'monitor_animations_enabled',
        'monitor_animation_intensity',
        'monitor_highlight_new',
        'monitor_animated_stats',
        'monitor_show_ticker',
        'monitor_tv_compat_mode',
    ];

    public static function defaults(): array
    {
        return [
            'organization_name' => 'Khwaja Yunus Ali Medical College & Hospital',
            'logo_path' => null,
            'address' => 'Enayetpur, Sirajganj',
            'footer_text' => 'KYAMCH Internal Task Management System',
            'app_name' => 'KYAMCH TMS',
            'task_prefix' => config('tms.default_task_prefix', 'TSK'),
            'upload_max_mb' => (int) config('tms.default_upload_max_mb', 5),
            'default_theme' => 'system',
            'monitor_enabled' => false,
            'monitor_token_hash' => null,
            'monitor_token_encrypted' => null,
            'monitor_title' => 'Department Operations Monitor',
            'monitor_theme' => 'dark',
            'monitor_refresh_seconds' => 15,
            'monitor_rotation_seconds' => 10,
            'monitor_resolution' => 'auto',
            'monitor_allowed_ips' => null,
            'monitor_show_logo' => true,
            'monitor_show_clock' => true,
            'monitor_show_summary' => true,
            'monitor_show_active_tasks' => true,
            'monitor_show_queue' => true,
            'monitor_show_workload' => true,
            'monitor_show_resolved' => true,
            'monitor_show_schedules' => true,
            'monitor_show_activity' => true,
            'monitor_show_reassignments' => true,
            'monitor_animations_enabled' => true,
            'monitor_animation_intensity' => 'standard',
            'monitor_highlight_new' => true,
            'monitor_animated_stats' => true,
            'monitor_show_ticker' => true,
            'monitor_tv_compat_mode' => false,
        ];
    }

    public function all(): array
    {
        $cached = Cache::rememberForever(self::CACHE_KEY, function () {
            $defaults = self::defaults();
            $stored = Setting::query()
                ->whereIn('key', self::ALLOWED_KEYS)
                ->pluck('value', 'key')
                ->all();

            return array_merge($defaults, $stored);
        });

        return array_merge(self::defaults(), is_array($cached) ? $cached : []);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if (! in_array($key, self::ALLOWED_KEYS, true)) {
            throw new InvalidArgumentException("Unknown setting key: {$key}");
        }

        $all = $this->all();

        return $all[$key] ?? $default;
    }

    public function updateMany(array $values, User $actor): void
    {
        foreach ($values as $key => $value) {
            if (! in_array($key, self::ALLOWED_KEYS, true)) {
                throw new InvalidArgumentException("Disallowed setting key: {$key}");
            }

            Setting::updateOrCreate(
                ['key' => $key],
                [
                    'value' => $value,
                    'updated_by' => $actor->id,
                ]
            );
        }

        Cache::forget(self::CACHE_KEY);
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
