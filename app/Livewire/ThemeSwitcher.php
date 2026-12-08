<?php

namespace App\Livewire;

use App\Services\SettingService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class ThemeSwitcher extends Component
{
    public string $theme = 'system';

    public function mount(): void
    {
        $user = Auth::user();
        $settings = app(SettingService::class)->all();
        $this->theme = $user?->theme ?: ($settings['default_theme'] ?? 'system');
    }

    public function setTheme(string $theme): void
    {
        if (! in_array($theme, ['light', 'dark', 'system'], true)) {
            return;
        }

        $this->theme = $theme;

        if ($user = Auth::user()) {
            $user->theme = $theme;
            $user->save();
        }

        $this->dispatch('theme-changed', theme: $theme);
    }

    public function render()
    {
        return view('livewire.theme-switcher');
    }
}
