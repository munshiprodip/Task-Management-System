@php
    $themeOptions = [
        ['value' => 'system', 'label' => 'System Default'],
        ['value' => 'light', 'label' => 'Light Canvas'],
        ['value' => 'dark', 'label' => 'Dark Charcoal'],
    ];
@endphp
<div class="mx-auto max-w-3xl">
    <form wire:submit="save" class="space-y-6 tms-surface p-6 sm:p-8">
        <div class="border-b border-canvas-border pb-4 dark:border-charcoal-700">
            <h2 class="font-display text-lg font-semibold text-charcoal-900 dark:text-canvas">Organization Branding &amp; Configuration</h2>
            <p class="mt-1 text-xs text-charcoal-500 dark:text-charcoal-400">Task prefix changes apply to future tasks only; existing task numbers remain immutable.</p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="tms-label mb-1">Organization Name</label>
                <input type="text" wire:model="organization_name" required maxlength="150" class="tms-input">
                @error('organization_name') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="tms-label mb-1">Application Name</label>
                <input type="text" wire:model="app_name" required maxlength="100" class="tms-input">
                @error('app_name') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="tms-label mb-1">Address</label>
                <input type="text" wire:model="address" maxlength="255" class="tms-input">
                @error('address') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="tms-label mb-1">Footer Text</label>
                <input type="text" wire:model="footer_text" maxlength="255" class="tms-input">
                @error('footer_text') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="tms-label mb-1">Task Prefix (2–10 uppercase A-Z/0-9)</label>
                <input type="text" wire:model="task_prefix" required maxlength="10" class="tms-input uppercase">
                @error('task_prefix') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="tms-label mb-1">Max Photo Upload Size (1–10 MB)</label>
                <input type="number" wire:model="upload_max_mb" min="1" max="10" required class="tms-input">
                @error('upload_max_mb') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror
            </div>

            <x-ui.searchable-select
                wire:model="default_theme"
                label="Default Theme"
                :required="true"
                :options="$themeOptions"
                :error="$errors->first('default_theme')"
            />

            <div>
                <label class="tms-label mb-1">Organization Logo (JPG, PNG, WebP)</label>
                <input type="file" wire:model="logo" accept="image/jpeg,image/png,image/webp"
                       class="mt-1 block w-full text-xs text-charcoal-600 dark:text-charcoal-300 file:mr-3 file:rounded-lg file:border file:border-canvas-border file:bg-canvas-warm file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-charcoal-800 dark:file:border-charcoal-700 dark:file:bg-charcoal-800 dark:file:text-canvas">
                @error('logo') <p class="mt-1 text-xs text-terracotta-600">{{ $message }}</p> @enderror

                @if($current_logo_path)
                    <div class="mt-2 flex items-center gap-3">
                        <img src="{{ route('branding.logo') }}" alt="Current logo" class="h-10 w-10 rounded-lg border border-canvas-border bg-canvas-paper object-contain p-0.5">
                        <button type="button" wire:click="removeLogo" class="text-xs font-semibold text-terracotta-600 hover:underline">Remove logo</button>
                    </div>
                @endif
            </div>
        </div>

        <div class="flex justify-end border-t border-canvas-border pt-4 dark:border-charcoal-700">
            <x-ui.button type="submit" variant="primary" size="lg" wire:loading.attr="disabled">
                Save Settings
            </x-ui.button>
        </div>
    </form>
</div>
