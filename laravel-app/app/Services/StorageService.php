<?php

namespace App\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class StorageService
{
    /**
     * Get the configured primary storage disk name (s3 / minio).
     */
    public static function diskName(): string
    {
        return config('filesystems.default', 's3');
    }

    /**
     * Get the primary storage disk instance.
     */
    public static function disk(): Filesystem
    {
        return Storage::disk(self::diskName());
    }

    /**
     * Resolve the existing disk for a path in a single pass (returns null if not found on either disk).
     */
    public static function resolveExistingDisk(?string $path): ?Filesystem
    {
        if (empty($path)) {
            return null;
        }

        $primary = self::diskName();

        try {
            $primaryDisk = Storage::disk($primary);
            if ($primaryDisk->exists($path)) {
                return $primaryDisk;
            }
        } catch (\Throwable $e) {
            // Fall through to local public fallback
        }

        try {
            $publicDisk = Storage::disk('public');
            if ($publicDisk->exists($path)) {
                return $publicDisk;
            }
        } catch (\Throwable $e) {
            // Ignore
        }

        return null;
    }

    /**
     * Resolve the disk where a file actually exists.
     * Checks S3/MinIO first, then falls back to local 'public' storage for backward compatibility.
     */
    public static function diskForPath(?string $path): Filesystem
    {
        return self::resolveExistingDisk($path) ?? Storage::disk(self::diskName());
    }

    /**
     * Infer MIME type from file extension to avoid extra synchronous S3 HEAD calls.
     */
    public static function guessMimeTypeFromPath(string $path): ?string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($ext) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
            'bmp' => 'image/bmp',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            default => null,
        };
    }

    /**
     * Check if a file exists on either MinIO/S3 or local public storage.
     */
    public static function exists(?string $path): bool
    {
        return self::resolveExistingDisk($path) !== null;
    }

    /**
     * Store an uploaded file onto MinIO/S3.
     */
    public static function store(UploadedFile $file, string $directory): string|false
    {
        return $file->store($directory, self::diskName());
    }

    /**
     * Store an uploaded file with a given filename onto MinIO/S3.
     */
    public static function storeAs(UploadedFile $file, string $directory, string $filename): string|false
    {
        return $file->storeAs($directory, $filename, self::diskName());
    }

    /**
     * Put raw content or binary into MinIO/S3.
     */
    public static function put(string $path, mixed $contents, mixed $options = []): bool
    {
        return Storage::disk(self::diskName())->put($path, $contents, $options);
    }

    /**
     * Delete a file from MinIO/S3 and local public storage.
     */
    public static function delete(?string $path): bool
    {
        if (empty($path)) {
            return false;
        }

        $deleted = false;
        $primary = self::diskName();

        try {
            if (Storage::disk($primary)->exists($path)) {
                $deleted = Storage::disk($primary)->delete($path) || $deleted;
            }
        } catch (\Throwable $e) {
            // Ignore
        }

        try {
            if (Storage::disk('public')->exists($path)) {
                $deleted = Storage::disk('public')->delete($path) || $deleted;
            }
        } catch (\Throwable $e) {
            // Ignore
        }

        return $deleted;
    }

    /**
     * Download a file from MinIO/S3 or local storage.
     */
    public static function download(string $path, ?string $name = null, array $headers = []): Response
    {
        $disk = self::diskForPath($path);
        return $disk->download($path, $name, $headers);
    }

    /**
     * Stream a file inline in the browser if it exists, avoiding redundant S3 HEAD requests.
     */
    public static function responseIfExists(string $path, ?string $name = null, array $headers = []): ?Response
    {
        $disk = self::resolveExistingDisk($path);
        if (!$disk) {
            return null;
        }

        return self::buildInlineResponse($disk, $path, $name, $headers);
    }

    /**
     * Stream a file inline in the browser (e.g. PDF view in iframe/modal).
     */
    public static function response(string $path, ?string $name = null, array $headers = []): Response
    {
        $disk = self::diskForPath($path);
        return self::buildInlineResponse($disk, $path, $name, $headers);
    }

    protected static function buildInlineResponse(Filesystem $disk, string $path, ?string $name = null, array $headers = []): Response
    {
        $mime = self::guessMimeTypeFromPath($path) ?: ($disk->mimeType($path) ?: 'application/pdf');
        $filename = $name ?? basename($path);

        $mergedHeaders = array_merge([
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="' . addslashes($filename) . '"',
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, OPTIONS',
            'Access-Control-Allow-Headers' => '*',
            'X-Frame-Options' => 'ALLOWALL',
        ], $headers);

        return $disk->response($path, $filename, $mergedHeaders, 'inline');
    }

    /**
     * Get the full URL to access the file.
     */
    public static function url(?string $path): ?string
    {
        if (empty($path)) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $disk = self::diskForPath($path);
        return $disk->url($path);
    }
}
