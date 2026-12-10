<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class ImageOptimizationService
{
    public const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    public const MAX_DIMENSION = 1600;

    public const INITIAL_QUALITY = 80;

    public const TARGET_MAX_BYTES = 307_200; // 300 KB

    /**
     * Validate, orient, strip metadata, resize, and adaptively encode an image to WebP.
     *
     * @return array{bytes: string, mime_type: string, extension: string, width: int, height: int, size_bytes: int, sha256: string}
     */
    public function optimizeToWebp(string $realPath, int $maxPixels = 24_000_000): array
    {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            throw ValidationException::withMessages([
                'photos' => 'Server image optimization (PHP GD WebP) is not available.',
            ]);
        }

        if (! is_file($realPath) || ! is_readable($realPath)) {
            throw ValidationException::withMessages([
                'photos' => 'Uploaded image file could not be read.',
            ]);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($realPath);

        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw ValidationException::withMessages([
                'photos' => 'Only JPG, PNG, and WebP photographs are allowed.',
            ]);
        }

        if ($mime === 'image/webp' && $this->isAnimatedWebp($realPath)) {
            throw ValidationException::withMessages([
                'photos' => 'Animated WebP images are not supported. Please upload a still photograph.',
            ]);
        }

        $imageInfo = @getimagesize($realPath);
        if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
            throw ValidationException::withMessages([
                'photos' => 'The uploaded file is corrupted or not a valid image.',
            ]);
        }

        $origWidth = (int) $imageInfo[0];
        $origHeight = (int) $imageInfo[1];
        if (($origWidth * $origHeight) > $maxPixels) {
            throw ValidationException::withMessages([
                'photos' => 'Image dimensions exceed the maximum allowed resolution.',
            ]);
        }

        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($realPath),
            'image/png' => @imagecreatefrompng($realPath),
            'image/webp' => @imagecreatefromwebp($realPath),
            default => false,
        };

        if (! $image instanceof \GdImage) {
            throw ValidationException::withMessages([
                'photos' => 'The uploaded photograph could not be decoded.',
            ]);
        }

        try {
            if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
                $exif = @exif_read_data($realPath);
                $orientation = (int) ($exif['Orientation'] ?? 1);
                $image = $this->applyExifOrientation($image, $orientation);
            }

            $image = $this->resizeToMax($image, self::MAX_DIMENSION, self::MAX_DIMENSION);
            $width = imagesx($image);
            $height = imagesy($image);

            $bytes = $this->encodeWebp($image, self::INITIAL_QUALITY);

            // Adaptive compression if still above 300 KB without sacrificing legibility
            if (strlen($bytes) > self::TARGET_MAX_BYTES) {
                foreach ([72, 65] as $q) {
                    $candidate = $this->encodeWebp($image, $q);
                    if (strlen($candidate) < strlen($bytes)) {
                        $bytes = $candidate;
                    }
                    if (strlen($bytes) <= self::TARGET_MAX_BYTES) {
                        break;
                    }
                }
            }

            if (strlen($bytes) > 358_400 && max($width, $height) > 1200) {
                $scaled = $this->resizeToMax($image, 1200, 1200);
                if ($scaled !== $image) {
                    imagedestroy($image);
                    $image = $scaled;
                    $width = imagesx($image);
                    $height = imagesy($image);
                    $bytes = $this->encodeWebp($image, 70);
                }
            }

            $verified = @getimagesizefromstring($bytes);
            if ($verified === false || ($verified['mime'] ?? '') !== 'image/webp') {
                throw ValidationException::withMessages([
                    'photos' => 'Failed to verify optimized photograph output.',
                ]);
            }

            return [
                'bytes' => $bytes,
                'mime_type' => 'image/webp',
                'extension' => 'webp',
                'width' => $width,
                'height' => $height,
                'size_bytes' => strlen($bytes),
                'sha256' => hash('sha256', $bytes),
            ];
        } finally {
            imagedestroy($image);
        }
    }

    private function encodeWebp(\GdImage $image, int $quality): string
    {
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        $ok = @imagewebp($image, null, $quality);
        $bytes = ob_get_clean();

        if (! $ok || $bytes === false || $bytes === '') {
            throw ValidationException::withMessages([
                'photos' => 'Failed to encode photograph as WebP.',
            ]);
        }

        return $bytes;
    }

    private function resizeToMax(\GdImage $image, int $maxWidth, int $maxHeight): \GdImage
    {
        $srcW = imagesx($image);
        $srcH = imagesy($image);

        if ($srcW <= $maxWidth && $srcH <= $maxHeight) {
            return $image;
        }

        $ratio = min($maxWidth / $srcW, $maxHeight / $srcH);
        $dstW = max(1, (int) round($srcW * $ratio));
        $dstH = max(1, (int) round($srcH * $ratio));

        $canvas = imagecreatetruecolor($dstW, $dstH);
        if (! $canvas instanceof \GdImage) {
            return $image;
        }

        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $dstW, $dstH, $transparent);

        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
        imagedestroy($image);

        return $canvas;
    }

    private function applyExifOrientation(\GdImage $image, int $orientation): \GdImage
    {
        $result = match ($orientation) {
            2 => $this->flipImage($image, IMG_FLIP_HORIZONTAL),
            3 => imagerotate($image, 180, 0) ?: $image,
            4 => $this->flipImage($image, IMG_FLIP_VERTICAL),
            5 => $this->rotateAndFlip($image, -90, IMG_FLIP_HORIZONTAL),
            6 => imagerotate($image, -90, 0) ?: $image,
            7 => $this->rotateAndFlip($image, 90, IMG_FLIP_HORIZONTAL),
            8 => imagerotate($image, 90, 0) ?: $image,
            default => $image,
        };

        if ($result !== $image) {
            imagedestroy($image);
        }

        return $result;
    }

    private function flipImage(\GdImage $image, int $mode): \GdImage
    {
        imageflip($image, $mode);

        return $image;
    }

    private function rotateAndFlip(\GdImage $image, int $angle, int $flipMode): \GdImage
    {
        $rotated = imagerotate($image, $angle, 0) ?: $image;
        imageflip($rotated, $flipMode);

        return $rotated;
    }

    private function isAnimatedWebp(string $realPath): bool
    {
        $fh = @fopen($realPath, 'rb');
        if (! $fh) {
            return false;
        }

        $head = fread($fh, 1024);
        fclose($fh);

        if ($head === false) {
            return false;
        }

        return str_contains($head, 'ANIM') || substr_count($head, 'ANMF') > 1;
    }
}
