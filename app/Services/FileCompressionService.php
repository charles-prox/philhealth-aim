<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

class FileCompressionService
{
    /**
     * Max width/height (px) for uploaded photos/scans before downscaling.
     */
    private const MAX_IMAGE_DIMENSION = 1920;

    /**
     * JPEG/WebP re-encoding quality (0–100). 78 keeps text on scanned receipts crisp while shrinking 60–85%.
     */
    private const JPEG_QUALITY = 78;

    /**
     * Stores an uploaded file on the target disk and compresses it in-place when it is a PDF or image.
     * Always falls back safely to the original file if compression fails or does not reduce file size.
     *
     * @return array{path: string, size: int, compressed: bool, original_size: int}
     */
    public function storeCompressed(
        UploadedFile $file,
        string $directory,
        string $filename,
        string $disk = 'secure_procurement'
    ): array {
        $storage = Storage::disk($disk);
        $storedPath = $file->storeAs($directory, $filename, $disk);

        if (!$storedPath || !$storage->exists($storedPath)) {
            throw new \RuntimeException("Failed to store uploaded file {$filename}.");
        }

        $absolutePath = $storage->path($storedPath);
        $originalSize = is_file($absolutePath) ? (int) filesize($absolutePath) : (int) ($file->getSize() ?: 0);
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION) ?: $file->getClientOriginalExtension());
        $compressed = false;

        try {
            if ($ext === 'pdf') {
                $compressed = $this->compressPdf($absolutePath, $originalSize);
            } elseif (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $compressed = $this->compressImage($absolutePath, $ext, $originalSize);
            }
        } catch (\Throwable $e) {
            Log::warning("FileCompressionService skipped compression for {$storedPath}: {$e->getMessage()}");
        }

        clearstatcache(true, $absolutePath);
        $finalSize = is_file($absolutePath) ? (int) filesize($absolutePath) : $originalSize;

        return [
            'path' => $storedPath,
            'size' => $finalSize,
            'compressed' => $compressed,
            'original_size' => $originalSize,
        ];
    }

    /**
     * Compresses a PDF in-place using Ghostscript (/ebook = 150 DPI, ideal for scanned documents).
     * Keeps the original file if Ghostscript is unavailable, fails, or produces a larger file.
     */
    protected function compressPdf(string $absolutePath, int $originalSize): bool
    {
        if ($originalSize < 50 * 1024) {
            return false; // Already tiny (<50 KB)
        }

        $gsBinary = trim((string) shell_exec('which gs 2>/dev/null'));
        if ($gsBinary === '' || !is_executable($gsBinary)) {
            return false;
        }

        $tmpPath = $absolutePath . '.compressed.pdf';

        try {
            $process = new Process([
                $gsBinary,
                '-sDEVICE=pdfwrite',
                '-dCompatibilityLevel=1.4',
                '-dPDFSETTINGS=/ebook',
                '-dNOPAUSE',
                '-dQUIET',
                '-dBATCH',
                '-dDetectDuplicateImages=true',
                '-dCompressFonts=true',
                '-sOutputFile=' . $tmpPath,
                $absolutePath,
            ]);
            $process->setTimeout(25);
            $process->run();

            if ($process->isSuccessful() && is_file($tmpPath)) {
                $newSize = (int) filesize($tmpPath);
                if ($newSize > 0 && $newSize < $originalSize) {
                    @rename($tmpPath, $absolutePath);

                    return true;
                }
            }
        } finally {
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }

        return false;
    }

    /**
     * Compresses and optionally downscales JPEG, PNG, or WebP images using PHP GD.
     * Keeps the original file if compression fails or produces a larger file.
     */
    protected function compressImage(string $absolutePath, string $ext, int $originalSize): bool
    {
        if (!extension_loaded('gd') || $originalSize < 30 * 1024) {
            return false;
        }

        $info = @getimagesize($absolutePath);
        if (!$info || empty($info[0]) || empty($info[1])) {
            return false;
        }

        [$width, $height] = $info;
        $src = match ($ext) {
            'jpg', 'jpeg' => @imagecreatefromjpeg($absolutePath),
            'png' => @imagecreatefrompng($absolutePath),
            'webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absolutePath) : false,
            default => false,
        };

        if (!$src) {
            return false;
        }

        $target = $src;
        $maxDim = self::MAX_IMAGE_DIMENSION;

        if ($width > $maxDim || $height > $maxDim) {
            $ratio = min($maxDim / $width, $maxDim / $height);
            $newW = max(1, (int) round($width * $ratio));
            $newH = max(1, (int) round($height * $ratio));
            $resized = imagecreatetruecolor($newW, $newH);

            if ($ext === 'png' || $ext === 'webp') {
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
                imagefilledrectangle($resized, 0, 0, $newW, $newH, $transparent);
            }

            imagecopyresampled($resized, $src, 0, 0, 0, 0, $newW, $newH, $width, $height);
            imagedestroy($src);
            $target = $resized;
        } elseif ($ext === 'png' || $ext === 'webp') {
            imagealphablending($target, false);
            imagesavealpha($target, true);
        }

        $tmpPath = $absolutePath . '.compressed.' . $ext;
        $saved = false;

        try {
            $saved = match ($ext) {
                'jpg', 'jpeg' => @imagejpeg($target, $tmpPath, self::JPEG_QUALITY),
                'png' => @imagepng($target, $tmpPath, 9),
                'webp' => function_exists('imagewebp') ? @imagewebp($target, $tmpPath, self::JPEG_QUALITY) : false,
                default => false,
            };

            if ($saved && is_file($tmpPath)) {
                $newSize = (int) filesize($tmpPath);
                if ($newSize > 0 && $newSize < $originalSize) {
                    @rename($tmpPath, $absolutePath);

                    return true;
                }
            }
        } finally {
            imagedestroy($target);
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }

        return false;
    }
}
