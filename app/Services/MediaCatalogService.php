<?php

namespace App\Services;

use App\Models\MediaItem;
use App\Support\SafeMediaPath;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class MediaCatalogService
{
    public function __construct(
        protected ImageOptimizerService $optimizer,
        protected MediaMetadataExtractor $extractor
    ) {}

    /**
     * Optimize an uploaded image, extract metadata, and register it idempotently in media_items.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{path: string, media_item: MediaItem}
     */
    public function optimizeAndRegister(
        UploadedFile|string $file,
        string $destinationRelativeDir,
        array $attributes = [],
        int $maxWidth = 1920,
        int $maxHeight = 1920,
        int $quality = 82,
        int $maxBytes = ImageOptimizerService::MAX_BYTES,
        bool $deleteSource = true
    ): array {
        $rawPath = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        $originalMeta = ($rawPath && file_exists($rawPath)) ? $this->extractor->extract($rawPath) : [];

        $optimizedPath = $this->optimizer->optimize(
            $file,
            $destinationRelativeDir,
            $maxWidth,
            $maxHeight,
            $quality,
            $maxBytes,
            $deleteSource
        );

        $fullPath = public_path($optimizedPath);
        $fileSize = File::exists($fullPath) ? File::size($fullPath) : ($originalMeta['file_size'] ?? 0);
        $dimensions = File::exists($fullPath) ? @getimagesize($fullPath) : false;

        $origFilename = $file instanceof UploadedFile
            ? $file->getClientOriginalName()
            : basename($file);
        $origBase = pathinfo($origFilename, PATHINFO_FILENAME);
        $humanTitle = Str::title(str_replace(['-', '_'], ' ', $origBase)) ?: basename($optimizedPath);

        $extension = strtolower(pathinfo($optimizedPath, PATHINFO_EXTENSION));
        $mimeType = match ($extension) {
            'webp' => 'image/webp',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            default => (is_array($dimensions) && ! empty($dimensions['mime']))
                ? $dimensions['mime']
                : (File::exists($fullPath) ? (File::mimeType($fullPath) ?: 'image/webp') : 'image/webp'),
        };

        $year = $attributes['year'] ?? null;
        if (! $year && ! empty($originalMeta['taken_at'])) {
            $year = $originalMeta['taken_at']->year;
        }
        if (! $year && preg_match('/\b(202[0-9]|203[0-9])\b/', $origBase, $yearMatches)) {
            $year = (int) $yearMatches[1];
        }

        $sourceType = $attributes['source_type'] ?? 'general';
        $isPublic = array_key_exists('is_public', $attributes)
            ? (bool) $attributes['is_public']
            : ($sourceType === 'gallery');

        $mediaItem = MediaItem::firstOrCreate(
            ['file_path' => $optimizedPath],
            [
                'filename' => basename($optimizedPath),
                'file_size' => $fileSize ?: 0,
                'mime_type' => $mimeType,
                'width' => is_array($dimensions) ? ($dimensions[0] ?? ($originalMeta['width'] ?? null)) : ($originalMeta['width'] ?? null),
                'height' => is_array($dimensions) ? ($dimensions[1] ?? ($originalMeta['height'] ?? null)) : ($originalMeta['height'] ?? null),
                'taken_at' => $attributes['taken_at'] ?? ($originalMeta['taken_at'] ?? null),
                'color_space' => $attributes['color_space'] ?? ($originalMeta['color_space'] ?? 'sRGB'),
                'title' => $attributes['title'] ?? $humanTitle,
                'caption' => $attributes['caption'] ?? null,
                'alt_text' => $attributes['alt_text'] ?? $humanTitle,
                'source_type' => $sourceType,
                'year' => $year,
                'gallery_album_id' => $attributes['gallery_album_id'] ?? null,
                'gallery_photo_id' => $attributes['gallery_photo_id'] ?? null,
                'is_public' => $isPublic,
            ]
        );

        $this->forgetActivePathsCache();

        return [
            'path' => $optimizedPath,
            'media_item' => $mediaItem,
        ];
    }

    /**
     * Normalize existing/selected gallery photos and append newly uploaded files for events or programmes.
     *
     * @param  array<mixed>|null  $currentPhotos
     * @return array<int, array{path: string, caption: ?string, alt_text: ?string, media_item_id: ?int}>
     */
    public function normalizeGalleryPhotosInput(
        Request $request,
        string $title,
        string $destinationRelativeDir,
        string $sourceType,
        ?array $currentPhotos = null
    ): array {
        $rawPhotos = [];

        if ($request->has('gallery_photos')) {
            $input = $request->input('gallery_photos');
            if (is_string($input)) {
                $decoded = json_decode($input, true);
                $rawPhotos = is_array($decoded) ? $decoded : [];
            } elseif (is_array($input)) {
                $rawPhotos = $input;
            }
        } elseif ($currentPhotos !== null) {
            $rawPhotos = $currentPhotos;
        }

        $photos = [];
        foreach ($rawPhotos as $entry) {
            if (is_string($entry) && $entry !== '' && SafeMediaPath::isSafeInputPath($entry, false)) {
                $photos[] = [
                    'path' => $entry,
                    'caption' => '',
                    'alt_text' => '',
                    'media_item_id' => null,
                ];
            } elseif (is_array($entry) && ! empty($entry['path']) && is_string($entry['path']) && SafeMediaPath::isSafeInputPath($entry['path'], false)) {
                $photos[] = [
                    'path' => $entry['path'],
                    'caption' => isset($entry['caption']) && is_string($entry['caption']) ? $entry['caption'] : '',
                    'alt_text' => isset($entry['alt_text']) && is_string($entry['alt_text']) ? $entry['alt_text'] : '',
                    'media_item_id' => isset($entry['media_item_id']) && is_numeric($entry['media_item_id']) ? (int) $entry['media_item_id'] : null,
                ];
            }
        }

        if ($request->hasFile('new_gallery_photos')) {
            foreach ($request->file('new_gallery_photos') as $file) {
                if (! $file || ! $file->isValid()) {
                    continue;
                }

                $registered = $this->optimizeAndRegister(
                    $file,
                    $destinationRelativeDir,
                    [
                        'source_type' => $sourceType,
                        'alt_text' => $title,
                        'year' => date('Y'),
                        'is_public' => true,
                    ],
                    1920,
                    1920,
                    82
                );

                $photos[] = [
                    'path' => $registered['path'],
                    'caption' => '',
                    'alt_text' => $title,
                    'media_item_id' => $registered['media_item']->id,
                ];
            }
        }

        return array_values($photos);
    }

    /**
     * Check whether a media path is still referenced anywhere in site content or gallery records.
     */
    public function isPathReferenced(
        string $relativePath,
        ?int $ignoreMediaItemId = null,
        ?int $ignoreGalleryPhotoId = null
    ): bool {
        $normalized = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        if ($normalized === '') {
            return false;
        }

        $like = '%'.$this->escapeLike($normalized).'%';

        $mediaQuery = DB::table('media_items')->where('file_path', $normalized);
        if ($ignoreMediaItemId !== null) {
            $mediaQuery->where('id', '!=', $ignoreMediaItemId);
        }
        if ($mediaQuery->exists()) {
            return true;
        }

        $photoQuery = DB::table('gallery_photos')->where('image_path', $normalized);
        if ($ignoreGalleryPhotoId !== null) {
            $photoQuery->where('id', '!=', $ignoreGalleryPhotoId);
        }
        if ($photoQuery->exists()) {
            return true;
        }

        return DB::table('gallery_albums')->where('cover_image', $normalized)->exists()
            || DB::table('programmes')->where('cover_image', $normalized)->exists()
            || DB::table('programmes')->whereNotNull('gallery_photos')->where('gallery_photos', 'like', $like)->exists()
            || DB::table('events')->where('banner_image', $normalized)->exists()
            || DB::table('events')->whereNotNull('gallery_photos')->where('gallery_photos', 'like', $like)->exists()
            || DB::table('event_sponsors')->where('logo_path', $normalized)->exists()
            || DB::table('posts')->where('cover_image', $normalized)->exists()
            || DB::table('team_members')->where('photo', $normalized)->exists()
            || DB::table('partners')->where('logo', $normalized)->exists()
            || DB::table('page_sections')->where('image_path', $normalized)->exists()
            || DB::table('page_sections')->whereNotNull('meta_data')->where('meta_data', 'like', $like)->exists()
            || DB::table('settings')->where('key', 'site_logo')->where('value', $normalized)->exists();
    }

    /**
     * Safely unlink a file inside uploads/ only if no database record still references it.
     */
    public function deleteFileIfUnreferenced(
        ?string $relativePath,
        string $allowedPrefix = 'uploads/',
        ?int $ignoreMediaItemId = null,
        ?int $ignoreGalleryPhotoId = null
    ): bool {
        if (! is_string($relativePath) || trim($relativePath) === '') {
            return false;
        }

        if ($this->isPathReferenced($relativePath, $ignoreMediaItemId, $ignoreGalleryPhotoId)) {
            return false;
        }

        $deleted = SafeMediaPath::safeUnlinkUpload($relativePath, $allowedPrefix);
        if ($deleted) {
            $this->forgetActivePathsCache();
        }

        return $deleted;
    }

    /**
     * Invalidate cached active site media path lookup and sitemap cache.
     */
    public function forgetActivePathsCache(): void
    {
        Cache::forget('active_site_media_paths');
        Cache::forget('sitemap_xml');
    }

    protected function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
