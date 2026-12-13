<?php

namespace App\Support;

use Closure;

class SafeMediaPath
{
    /**
     * Validate that a stored image path is a safe relative asset path (or optional HTTP/HTTPS URL)
     * without directory traversal, backslashes, or dangerous URI schemes.
     */
    public static function isSafeInputPath(?string $value, bool $allowUrl = true): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        if (str_contains($value, "\0") || str_contains($value, '\\') || str_contains($value, '..')) {
            return false;
        }

        if (preg_match('#^https?://#i', $value)) {
            return $allowUrl && filter_var($value, FILTER_VALIDATE_URL) !== false;
        }

        if (str_starts_with($value, '/') || str_contains($value, ':') || str_contains($value, '//')) {
            return false;
        }

        return (bool) preg_match('#^(uploads|front)/[A-Za-z0-9._\-/]+$#', $value);
    }

    /**
     * Build a Laravel validation closure enforcing SafeMediaPath::isSafeInputPath().
     */
    public static function validationRule(bool $allowUrl = true): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($allowUrl): void {
            if (! is_string($value)) {
                return;
            }

            if (! self::isSafeInputPath($value, $allowUrl)) {
                $fail("The {$attribute} contains an invalid or unsafe path.");
            }
        };
    }

    /**
     * Validate a gallery_photos payload (JSON string or array of path/caption/alt_text entries).
     */
    public static function galleryPhotosValidationRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            $entries = $value;
            if (is_string($value)) {
                $decoded = json_decode($value, true);
                if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
                    $fail("The {$attribute} payload must be a valid JSON array.");

                    return;
                }
                $entries = $decoded;
            }

            if (! is_array($entries)) {
                $fail("The {$attribute} payload must be an array.");

                return;
            }

            foreach ($entries as $entry) {
                $path = is_string($entry) ? $entry : (is_array($entry) ? ($entry['path'] ?? null) : null);
                if (! is_string($path) || trim($path) === '' || ! self::isSafeInputPath($path, false)) {
                    $fail("The {$attribute} contains an invalid or unsafe photo path.");

                    return;
                }

                if (is_array($entry)) {
                    foreach (['caption', 'alt_text'] as $textField) {
                        if (isset($entry[$textField]) && (! is_string($entry[$textField]) || mb_strlen($entry[$textField]) > 500)) {
                            $fail("The {$attribute} {$textField} must be a string of 500 characters or fewer.");

                            return;
                        }
                    }
                }
            }
        };
    }

    /**
     * Resolve a relative path strictly inside allowed public directories and verify it is a file.
     *
     * @param  array<int, string>  $allowedDirs
     */
    public static function resolvePublicFile(string $path, array $allowedDirs = ['uploads', 'front']): ?string
    {
        if (! self::isSafeInputPath($path, false)) {
            return null;
        }

        $normalized = ltrim($path, '/');
        $candidate = public_path($normalized);
        $realCandidate = realpath($candidate);

        if (! $realCandidate || ! is_file($realCandidate)) {
            return null;
        }

        foreach ($allowedDirs as $dir) {
            $realBase = realpath(public_path(trim($dir, '/')));
            if ($realBase && str_starts_with($realCandidate, $realBase.DIRECTORY_SEPARATOR)) {
                return $realCandidate;
            }
        }

        return null;
    }

    /**
     * Safely unlink a file inside a permitted public uploads directory after realpath verification.
     */
    public static function safeUnlinkUpload(?string $path, string $allowedPrefix = 'uploads/'): bool
    {
        if (! $path || ! self::isSafeInputPath($path, false)) {
            return false;
        }

        $normalizedPrefix = trim($allowedPrefix, '/').'/';
        $normalizedPath = ltrim($path, '/');

        if (! str_starts_with($normalizedPath, $normalizedPrefix)) {
            return false;
        }

        $resolved = self::resolvePublicFile($normalizedPath, [rtrim($normalizedPrefix, '/')]);
        if (! $resolved) {
            return false;
        }

        return @unlink($resolved);
    }
}
