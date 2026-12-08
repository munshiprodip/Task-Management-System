<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AttachmentService
{
    public const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private readonly SettingService $settings
    ) {}

    /**
     * Validate, strip EXIF, and store uploaded images privately.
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

        $maxMb = (int) $this->settings->get('upload_max_mb', config('tms.default_upload_max_mb', 5));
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

                $finfo = new \finfo(FILEINFO_MIME_TYPE);
                $mime = (string) $finfo->file($realPath);

                if (! array_key_exists($mime, self::ALLOWED_MIMES)) {
                    throw ValidationException::withMessages([
                        'photos' => 'Only JPG, PNG, and WebP images are allowed.',
                    ]);
                }

                $imageInfo = @getimagesize($realPath);
                if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
                    throw ValidationException::withMessages([
                        'photos' => 'The uploaded file is not a valid image.',
                    ]);
                }

                $width = (int) $imageInfo[0];
                $height = (int) $imageInfo[1];
                if (($width * $height) > $maxPixels) {
                    throw ValidationException::withMessages([
                        'photos' => 'Image dimensions exceed the maximum allowed resolution (24 MP).',
                    ]);
                }

                $reencodedBytes = $this->reencodeWithoutExif($realPath, $mime);
                $ext = self::ALLOWED_MIMES[$mime];
                $relativePath = "tasks/{$taskId}/".Str::uuid()->toString().".{$ext}";

                $ok = Storage::disk('private')->put($relativePath, $reencodedBytes);
                if (! $ok) {
                    throw new \RuntimeException('Failed to write attachment to private storage.');
                }

                $stored[] = [
                    'disk' => 'private',
                    'path' => $relativePath,
                    'original_name' => Str::limit(basename($file->getClientOriginalName()), 255, ''),
                    'mime_type' => $mime,
                    'size_bytes' => strlen($reencodedBytes),
                    'sha256' => hash('sha256', $reencodedBytes),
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

    private function reencodeWithoutExif(string $realPath, string $mime): string
    {
        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($realPath),
            'image/png' => @imagecreatefrompng($realPath),
            'image/webp' => @imagecreatefromwebp($realPath),
            default => false,
        };

        if (! $image) {
            throw ValidationException::withMessages([
                'photos' => 'The uploaded image could not be decoded.',
            ]);
        }

        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($realPath);
            $orientation = (int) ($exif['Orientation'] ?? 1);
            $image = $this->applyExifOrientation($image, $orientation);
        }

        if ($mime === 'image/png') {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        ob_start();
        $encoded = match ($mime) {
            'image/jpeg' => imagejpeg($image, null, 88),
            'image/png' => imagepng($image, null, 6),
            'image/webp' => imagewebp($image, null, 85),
        };
        $bytes = ob_get_clean();
        imagedestroy($image);

        if (! $encoded || $bytes === false || $bytes === '') {
            throw new \RuntimeException('Failed to process uploaded image.');
        }

        return $bytes;
    }

    private function applyExifOrientation(\GdImage $image, int $orientation): \GdImage
    {
        return match ($orientation) {
            3 => imagerotate($image, 180, 0) ?: $image,
            6 => imagerotate($image, -90, 0) ?: $image,
            8 => imagerotate($image, 90, 0) ?: $image,
            default => $image,
        };
    }
}
