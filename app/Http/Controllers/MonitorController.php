<?php

namespace App\Http\Controllers;

use App\Services\MonitorQueryService;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MonitorController extends Controller
{
    public function show(string $token, SettingService $settings, MonitorQueryService $monitor): View
    {
        return view('monitor.show', [
            'token' => $token,
            'settings' => $settings->all(),
            'initialData' => $monitor->snapshot(),
        ]);
    }

    public function data(string $token, MonitorQueryService $monitor): JsonResponse
    {
        return response()
            ->json($monitor->snapshot())
            ->header('Cache-Control', 'no-store, private');
    }

    public function logo(string $token, SettingService $settings): BinaryFileResponse
    {
        $all = $settings->all();
        $path = $all['logo_path'] ?? null;

        if (empty($all['monitor_show_logo']) || ! $path || ! Storage::disk('private')->exists($path)) {
            abort(404);
        }

        return response()->file(Storage::disk('private')->path($path), [
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
