<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

// Deletes a stored upload only when its path sits under the directory we own.
// A tampered or legacy path (absolute, backslashes, '.'/'..' or empty segments,
// another directory) is left alone rather than risk deleting someone else's file.
class OwnedFile
{
    public static function delete(string $dir, ?string $path, string $disk = 'public'): bool
    {
        if (! self::isOwned($dir, $path)) {
            return false;
        }

        return Storage::disk($disk)->delete($path);
    }

    // For deletes after the commit, when it is too late to fail: a problem is only logged.
    public static function deleteOrLog(string $dir, ?string $path): void
    {
        try {
            $error = self::delete($dir, $path) ? null : 'delete failed';
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        if ($error !== null) {
            Log::warning('Could not delete an uploaded file.', ['path' => $path, 'error' => $error]);
        }
    }

    public static function isOwned(string $dir, ?string $path): bool
    {
        if ($path === null || $path === '' || $dir === '' || str_contains($path, '\\') || str_contains($path, "\0")) {
            return false;
        }

        $segments = explode('/', $path);

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false; // also catches a leading '/' (absolute path)
            }
        }

        return count($segments) > 1 && str_starts_with($path, trim($dir, '/').'/');
    }
}
