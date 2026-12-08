@php
    $settings = app(\App\Services\SettingService::class)->all();
    $defaultTheme = $settings['default_theme'] ?? 'system';
@endphp
<!DOCTYPE html>
<html lang="en"
      x-data="{
          theme: '{{ $defaultTheme }}',
          applyTheme() {
              const isDark = this.theme === 'dark' || (this.theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
              document.documentElement.classList.toggle('dark', isDark);
          }
      }"
      x-init="applyTheme(); window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => applyTheme())">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title.' — ' : '' }}{{ $settings['app_name'] ?? 'KYAMCH TMS' }}</title>
    <script>
        (function () {
            var t = '{{ $defaultTheme }}';
            var d = t === 'dark' || (t === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            if (d) document.documentElement.classList.add('dark');
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-canvas text-charcoal-800 antialiased dark:bg-charcoal-950 dark:text-canvas">
    {{ $slot }}
    @livewireScripts
</body>
</html>
