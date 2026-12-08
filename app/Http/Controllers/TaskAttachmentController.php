<?php

namespace App\Http\Controllers;

use App\Models\TaskAttachment;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TaskAttachmentController extends Controller
{
    use AuthorizesRequests;

    public function show(TaskAttachment $attachment): BinaryFileResponse
    {
        $this->authorize('view', $attachment);

        if (! Storage::disk($attachment->disk)->exists($attachment->path)) {
            abort(404);
        }

        $fullPath = Storage::disk($attachment->disk)->path($attachment->path);

        return response()->file($fullPath, [
            'Content-Type' => $attachment->mime_type,
            'Content-Disposition' => 'inline; filename="'.addslashes($attachment->original_name).'"',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function download(TaskAttachment $attachment): BinaryFileResponse
    {
        $this->authorize('view', $attachment);

        if (! Storage::disk($attachment->disk)->exists($attachment->path)) {
            abort(404);
        }

        $fullPath = Storage::disk($attachment->disk)->path($attachment->path);

        return response()->download($fullPath, $attachment->original_name, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
