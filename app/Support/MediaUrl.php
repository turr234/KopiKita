<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MediaUrl
{
    /**
     * Resolve a stored image path or external URL into a displayable URL.
     */
    public static function resolve(?string $path, ?string $fallback = null, bool $requireExistingLocalFile = false): ?string
    {
        $path = is_string($path) ? trim($path) : '';
        if ($path === '') {
            return $fallback;
        }

        if (
            str_starts_with($path, 'http://') ||
            str_starts_with($path, 'https://') ||
            str_starts_with($path, 'data:') ||
            str_starts_with($path, '//')
        ) {
            return $path;
        }

        $clean = ltrim(str_replace('\\', '/', $path), '/');

        if (str_starts_with($clean, 'storage/')) {
            $storageRelative = substr($clean, strlen('storage/'));
            if ($requireExistingLocalFile && !Storage::disk('public')->exists($storageRelative)) {
                return $fallback;
            }

            return asset('storage/' . $storageRelative);
        }

        if (str_starts_with($clean, 'assets/') || file_exists(public_path($clean))) {
            return asset($clean);
        }

        if ($requireExistingLocalFile && !Storage::disk('public')->exists($clean)) {
            return $fallback;
        }

        return asset('storage/' . $clean);
    }

    /**
     * Store an uploaded image onto the public disk and remove the previous local file if replaced.
     */
    public static function storeUploadedFile(Request $request, string $field, string $directory, ?string $oldPath = null): ?string
    {
        if (!$request->hasFile($field)) {
            return null;
        }

        $newPath = $request->file($field)->store($directory, 'public');

        if ($oldPath) {
            self::deleteLocalFile($oldPath);
        }

        return $newPath;
    }

    /**
     * Delete a file from the public disk if it is a local storage path.
     */
    public static function deleteLocalFile(?string $path): void
    {
        $path = is_string($path) ? trim($path) : '';
        if (
            $path === '' ||
            str_starts_with($path, 'http://') ||
            str_starts_with($path, 'https://') ||
            str_starts_with($path, 'data:') ||
            str_starts_with($path, '//')
        ) {
            return;
        }

        $clean = ltrim(str_replace('\\', '/', $path), '/');
        if (str_starts_with($clean, 'storage/')) {
            $clean = substr($clean, strlen('storage/'));
        }

        if ($clean !== '' && Storage::disk('public')->exists($clean)) {
            Storage::disk('public')->delete($clean);
        }
    }
}
