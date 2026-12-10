<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AttachmentService
{
    public const ALLOWED_MIMES = ImageOptimizationService::ALLOWED_MIMES;

    public function __construct(
        private readonly SettingService $settings,
        private readonly ImageOptimizationService $optimizer,
    ) {}

    /**
     * Validate, optimize to WebP, strip EXIF, and store uploaded images privately.
     * Returns array of stored metadata. Cleans up any stored files if an error occurs.
     *
     * @param  array<int, UploadedFile>  $files
     * @return array<int, array{disk: string, path: string, original_name: string, mime_type: string, size_bytes: int, sha256: string}>
     */
    public function storeTaskImages(int $taskId, array $files): array
    {
        if (count($files) === 0) {
            return [];
        }

        $maxFiles = (int) config('tms.max_attachments_per_upload', 5);
        if (count($files) > $maxFiles) {
            throw ValidationException::withMessages([
                'photos' => "You can upload at most {$maxFiles} photos at a time.",
            ]);
        }

        $maxMb = (int) $this->settings->get('upload_max_mb', config('tms.default_upload_max_mb', 10));
        $maxBytes = $maxMb * 1024 * 1024;
        $maxPixels = (int) config('tms.max_image_megapixels', 24) * 1_000_000;

        $stored = [];

        try {
            foreach ($files as $file) {
                if (! $file instanceof UploadedFile || ! $file->isValid()) {
                    throw ValidationException::withMessages([
                        'photos' => 'One of the uploaded files is invalid or failed to upload.',
                    ]);
                }

                $realPath = $file->getRealPath();
                if (! $realPath || ! is_file($realPath)) {
                    throw ValidationException::withMessages([
                        'photos' => 'Uploaded file could not be read.',
                    ]);
                }

                if ($file->getSize() > $maxBytes) {
                    throw ValidationException::withMessages([
                        'photos' => "Each photo must be {$maxMb} MB or smaller.",
                    ]);
                }

                $optimized = $this->optimizer->optimizeToWebp($realPath, $maxPixels);

                $relativePath = "tasks/{$taskId}/".Str::uuid()->toString().'.webp';
                $ok = Storage::disk('private')->put($relativePath, $optimized['bytes']);
                if (! $ok) {
                    throw new \RuntimeException('Failed to write attachment to private storage.');
                }

                $baseName = pathinfo(basename($file->getClientOriginalName()), PATHINFO_FILENAME) ?: 'photo';
                $cleanOriginal = Str::limit($baseName, 240, '').'.webp';

                $stored[] = [
                    'disk' => 'private',
                    'path' => $relativePath,
                    'original_name' => $cleanOriginal,
                    'mime_type' => $optimized['mime_type'],
                    'size_bytes' => $optimized['size_bytes'],
                    'sha256' => $optimized['sha256'],
                ];
            }
        } catch (\Throwable $e) {
            $this->cleanupPaths(array_column($stored, 'path'));
            throw $e;
        }

        return $stored;
    }

    public function cleanupPaths(array $paths, string $disk = 'private'): void
    {
        foreach ($paths as $path) {
            if ($path && Storage::disk($disk)->exists($path)) {
                Storage::disk($disk)->delete($path);
            }
        }
    }
}
