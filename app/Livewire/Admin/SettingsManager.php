<?php

namespace App\Livewire\Admin;

use App\Services\SettingService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
#[Title('Organization Settings')]
class SettingsManager extends Component
{
    use WithFileUploads;

    public string $organization_name = '';

    public string $app_name = '';

    public string $address = '';

    public string $footer_text = '';

    public string $task_prefix = 'TSK';

    public int $upload_max_mb = 5;

    public string $default_theme = 'system';

    public ?string $current_logo_path = null;

    public $logo = null;

    public function mount(SettingService $settings): void
    {
        $all = $settings->all();
        $this->organization_name = (string) $all['organization_name'];
        $this->app_name = (string) $all['app_name'];
        $this->address = (string) ($all['address'] ?? '');
        $this->footer_text = (string) ($all['footer_text'] ?? '');
        $this->task_prefix = (string) $all['task_prefix'];
        $this->upload_max_mb = (int) $all['upload_max_mb'];
        $this->default_theme = (string) $all['default_theme'];
        $this->current_logo_path = $all['logo_path'] ?? null;
    }

    public function save(SettingService $settings): void
    {
        $this->task_prefix = strtoupper(trim($this->task_prefix));
        $this->organization_name = trim($this->organization_name);
        $this->app_name = trim($this->app_name);
        $this->address = trim($this->address);
        $this->footer_text = trim($this->footer_text);

        $validated = $this->validate([
            'organization_name' => ['required', 'string', 'max:150'],
            'app_name' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'footer_text' => ['nullable', 'string', 'max:255'],
            'task_prefix' => ['required', 'regex:/^[A-Z0-9]{2,10}$/'],
            'upload_max_mb' => ['required', 'integer', 'min:1', 'max:10'],
            'default_theme' => ['required', 'in:light,dark,system'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $values = [
            'organization_name' => $validated['organization_name'],
            'app_name' => $validated['app_name'],
            'address' => $validated['address'] !== '' ? $validated['address'] : null,
            'footer_text' => $validated['footer_text'] !== '' ? $validated['footer_text'] : null,
            'task_prefix' => $validated['task_prefix'],
            'upload_max_mb' => (int) $validated['upload_max_mb'],
            'default_theme' => $validated['default_theme'],
        ];

        if ($this->logo) {
            $ext = strtolower($this->logo->getClientOriginalExtension() ?: 'png');
            if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $ext = 'png';
            }

            $filename = 'branding/'.Str::uuid()->toString().'.'.$ext;
            $stored = Storage::disk('private')->putFileAs(
                'branding',
                $this->logo->getRealPath(),
                basename($filename)
            );

            if ($stored) {
                if ($this->current_logo_path && Storage::disk('private')->exists($this->current_logo_path)) {
                    Storage::disk('private')->delete($this->current_logo_path);
                }
                $values['logo_path'] = $stored;
                $this->current_logo_path = $stored;
            }
            $this->logo = null;
        }

        $settings->updateMany($values, Auth::user());
        session()->flash('status', 'Organization settings saved.');
    }

    public function removeLogo(SettingService $settings): void
    {
        if ($this->current_logo_path && Storage::disk('private')->exists($this->current_logo_path)) {
            Storage::disk('private')->delete($this->current_logo_path);
        }

        $settings->updateMany(['logo_path' => null], Auth::user());
        $this->current_logo_path = null;
        session()->flash('status', 'Logo removed.');
    }

    public function render()
    {
        return view('livewire.admin.settings-manager');
    }
}
