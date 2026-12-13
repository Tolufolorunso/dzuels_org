<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AttachGalleryMediaRequest;
use App\Http\Requests\Admin\BulkDestroyGalleryPhotosRequest;
use App\Http\Requests\Admin\ReorderGalleryAlbumsRequest;
use App\Http\Requests\Admin\StoreGalleryAlbumRequest;
use App\Http\Requests\Admin\StoreGalleryPhotoRequest;
use App\Http\Requests\Admin\UpdateGalleryAlbumRequest;
use App\Http\Requests\Admin\UpdateGalleryPhotoRequest;
use App\Models\GalleryAlbum;
use App\Models\GalleryPhoto;
use App\Models\MediaItem;
use App\Services\ImageOptimizerService;
use App\Services\MediaCatalogService;
use App\Support\SafeMediaPath;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GalleryAlbumController extends Controller
{
    public function __construct(
        protected ImageOptimizerService $optimizer
    ) {}

    /**
     * Display a listing of gallery albums.
     */
    public function index(): View
    {
        $albums = GalleryAlbum::with('firstPublicPhoto')
            ->withCount('photos')
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        return view('admin.gallery.index', compact('albums'));
    }

    /**
     * Show the form for creating a new gallery album.
     */
    public function create(): View
    {
        return view('admin.gallery.create');
    }

    /**
     * Store a newly created gallery album in storage.
     */
    public function store(StoreGalleryAlbumRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $slug = $validated['slug'] ?? null;
        if (! $slug) {
            $baseSlug = Str::slug($validated['title']);
            $slug = $baseSlug;
            $counter = 1;
            while (GalleryAlbum::where('slug', $slug)->exists()) {
                $slug = $baseSlug.'-'.$counter;
                $counter++;
            }
        }
        $validated['slug'] = $slug;

        $catalog = app(MediaCatalogService::class);
        $validated['is_active'] = $request->boolean('is_active');
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);

        $album = DB::transaction(function () use ($request, &$validated, $catalog): GalleryAlbum {
            $coverMediaItem = null;

            if ($request->hasFile('cover_image')) {
                $registered = $catalog->optimizeAndRegister(
                    $request->file('cover_image'),
                    'uploads/gallery/covers',
                    [
                        'source_type' => 'gallery',
                        'title' => $validated['title'],
                        'is_public' => false,
                    ],
                    1200,
                    800
                );
                $validated['cover_image'] = $registered['path'];
                $coverMediaItem = $registered['media_item'];
            } elseif ($request->filled('cover_image')) {
                $validated['cover_image'] = $request->input('cover_image');
            } else {
                $validated['cover_image'] = null;
            }

            $album = GalleryAlbum::create($validated);

            if ($coverMediaItem) {
                $coverMediaItem->update(['gallery_album_id' => $album->id]);
            }

            return $album;
        });

        $catalog->forgetActivePathsCache();

        return redirect()->route('admin.gallery.index')
            ->with('success', "Album '{$album->title}' created successfully.");
    }

    /**
     * Show the form for editing the specified gallery album.
     */
    public function edit(GalleryAlbum $album): View
    {
        return view('admin.gallery.edit', compact('album'));
    }

    /**
     * Update the specified gallery album in storage.
     */
    public function update(UpdateGalleryAlbumRequest $request, GalleryAlbum $album): RedirectResponse
    {
        $validated = $request->validated();

        if (empty($validated['slug'])) {
            $baseSlug = Str::slug($validated['title']);
            $slug = $baseSlug;
            $counter = 1;
            while (GalleryAlbum::where('slug', $slug)->where('id', '!=', $album->id)->exists()) {
                $slug = $baseSlug.'-'.$counter++;
            }
            $validated['slug'] = $slug;
        }

        $catalog = app(MediaCatalogService::class);
        $oldCoverToDelete = null;

        $validated['is_active'] = $request->boolean('is_active');
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);

        DB::transaction(function () use ($request, $album, &$validated, $catalog, &$oldCoverToDelete): void {
            if ($request->hasFile('cover_image')) {
                $registered = $catalog->optimizeAndRegister(
                    $request->file('cover_image'),
                    'uploads/gallery/covers',
                    [
                        'source_type' => 'gallery',
                        'title' => $validated['title'],
                        'gallery_album_id' => $album->id,
                        'is_public' => false,
                    ],
                    1200,
                    800
                );

                if ($album->cover_image && SafeMediaPath::resolvePublicFile($album->cover_image, ['uploads'])) {
                    $oldCoverToDelete = $album->cover_image;
                }

                $validated['cover_image'] = $registered['path'];
            } elseif ($request->filled('cover_image')) {
                $newCover = $request->input('cover_image');
                if ($album->cover_image && $album->cover_image !== $newCover && str_starts_with($album->cover_image, 'uploads/gallery/covers/') && SafeMediaPath::resolvePublicFile($album->cover_image, ['uploads'])) {
                    $oldCoverToDelete = $album->cover_image;
                }
                $validated['cover_image'] = $newCover;
            } elseif ($request->boolean('remove_cover_image') || ($request->has('cover_image') && $request->input('cover_image') === null)) {
                if ($album->cover_image && SafeMediaPath::resolvePublicFile($album->cover_image, ['uploads'])) {
                    $oldCoverToDelete = $album->cover_image;
                }
                $validated['cover_image'] = null;
            } else {
                unset($validated['cover_image']);
            }

            $album->update($validated);
        });

        if ($oldCoverToDelete) {
            $catalog->deleteFileIfUnreferenced($oldCoverToDelete);
        }
        $catalog->forgetActivePathsCache();

        return redirect()->route('admin.gallery.index')
            ->with('success', "Album '{$album->title}' updated successfully.");
    }

    /**
     * Remove the specified gallery album from storage without deleting shared Media Hub assets.
     */
    public function destroy(GalleryAlbum $album): RedirectResponse
    {
        $catalog = app(MediaCatalogService::class);
        $coverPath = $album->cover_image;
        $photoPaths = $album->photos()->pluck('image_path')->filter()->unique()->values()->all();
        $photoIds = $album->photos()->pluck('id')->all();

        DB::transaction(function () use ($album, $photoIds): void {
            if (! empty($photoIds)) {
                MediaItem::whereIn('gallery_photo_id', $photoIds)->update([
                    'gallery_photo_id' => null,
                    'gallery_album_id' => null,
                    'source_type' => 'general',
                ]);
            }

            MediaItem::where('gallery_album_id', $album->id)->update([
                'gallery_album_id' => null,
                'source_type' => 'general',
            ]);

            $album->delete();
        });

        $catalog->deleteFileIfUnreferenced($coverPath);
        foreach ($photoPaths as $photoPath) {
            $catalog->deleteFileIfUnreferenced($photoPath);
        }
        $catalog->forgetActivePathsCache();

        return redirect()->route('admin.gallery.index')
            ->with('success', 'Album and associated photos deleted successfully.');
    }

    /**
     * Toggle the active visibility status of an album.
     */
    public function toggleActive(GalleryAlbum $album): RedirectResponse
    {
        $album->update([
            'is_active' => ! $album->is_active,
        ]);

        $status = $album->is_active ? 'published' : 'hidden';

        return redirect()->route('admin.gallery.index')
            ->with('success', "Album '{$album->title}' is now {$status}.");
    }

    /**
     * Reorder albums sort_order.
     */
    public function reorderAlbums(ReorderGalleryAlbumsRequest $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();

        foreach ($validated['album_ids'] as $index => $albumId) {
            GalleryAlbum::where('id', $albumId)->update(['sort_order' => $index + 1]);
        }

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Albums reordered successfully.']);
        }

        return redirect()->route('admin.gallery.index')
            ->with('success', 'Albums reordered successfully.');
    }

    /**
     * View photos in a gallery album.
     */
    public function photos(GalleryAlbum $album): View
    {
        $photos = $album->photos()
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc')
            ->paginate(60);

        return view('admin.gallery.photos', compact('album', 'photos'));
    }

    /**
     * Attach existing media items from the Central Media Hub to this album.
     */
    public function attachMedia(AttachGalleryMediaRequest $request, GalleryAlbum $album): RedirectResponse
    {
        $validated = $request->validated();

        $attachedCount = DB::transaction(function () use ($validated, $album): int {
            $maxSortOrder = (int) $album->photos()->max('sort_order');
            $count = 0;
            $mediaItems = MediaItem::whereIn('id', $validated['media_item_ids'])->get();

            foreach ($mediaItems as $item) {
                $maxSortOrder++;

                $photo = GalleryPhoto::create([
                    'gallery_album_id' => $album->id,
                    'image_path' => $item->file_path,
                    'caption' => $item->caption ?: $item->title,
                    'alt_text' => $item->alt_text ?: $album->title,
                    'year' => $item->year ?: ($item->taken_at?->year ?? null),
                    'sort_order' => $maxSortOrder,
                    'is_public' => true,
                ]);

                $item->update([
                    'gallery_album_id' => $album->id,
                    'gallery_photo_id' => $photo->id,
                    'is_public' => true,
                ]);

                $count++;
            }

            return $count;
        });

        return redirect()->route('admin.gallery.photos', $album)
            ->with('success', "{$attachedCount} ".Str::plural('photo', $attachedCount).' attached from Media Library successfully.');
    }

    /**
     * Upload photos to a gallery album.
     */
    public function uploadPhotos(StoreGalleryPhotoRequest $request, GalleryAlbum $album): RedirectResponse
    {
        $uploadedCount = 0;
        $failedCount = 0;
        $maxSortOrder = (int) $album->photos()->max('sort_order');
        $catalog = app(MediaCatalogService::class);

        $files = [];
        if ($request->hasFile('photos')) {
            $files = $request->file('photos');
        } elseif ($request->hasFile('photo')) {
            $files = [$request->file('photo')];
        }

        $caption = $request->input('caption');
        $altText = $request->input('alt_text') ?: $album->title;
        $inputYear = $request->input('year');

        foreach ($files as $file) {
            if (! $file || ! $file->isValid()) {
                $failedCount++;

                continue;
            }

            try {
                DB::transaction(function () use ($file, $album, $caption, $altText, $inputYear, $catalog, &$maxSortOrder): void {
                    $registered = $catalog->optimizeAndRegister(
                        $file,
                        'uploads/gallery/photos',
                        [
                            'source_type' => 'gallery',
                            'caption' => $caption,
                            'alt_text' => $altText,
                            'year' => $inputYear ? (int) $inputYear : null,
                            'gallery_album_id' => $album->id,
                            'is_public' => true,
                        ],
                        1920,
                        1920,
                        82
                    );

                    $mediaItem = $registered['media_item'];
                    $maxSortOrder++;
                    $photoYear = $inputYear ?: ($mediaItem->year ?: $mediaItem->taken_at?->year);

                    $photo = $album->photos()->create([
                        'image_path' => $registered['path'],
                        'caption' => $caption,
                        'alt_text' => $altText,
                        'year' => $photoYear,
                        'sort_order' => $maxSortOrder,
                        'is_public' => true,
                    ]);

                    $mediaItem->update([
                        'gallery_photo_id' => $photo->id,
                        'gallery_album_id' => $album->id,
                        'source_type' => 'gallery',
                    ]);
                });

                $uploadedCount++;
            } catch (\Throwable $e) {
                Log::error('Failed to upload gallery photo: '.$e->getMessage());
                $failedCount++;
            }
        }

        if ($uploadedCount === 0 && $failedCount > 0) {
            return redirect()->route('admin.gallery.photos', $album)
                ->with('error', 'Failed to upload selected photo(s). Please verify the file formats and try again.');
        }

        $message = "{$uploadedCount} photo(s) uploaded successfully.";
        if ($failedCount > 0) {
            $message .= " ({$failedCount} photo(s) failed to process).";
        }

        return redirect()->route('admin.gallery.photos', $album)
            ->with('success', $message);
    }

    /**
     * Update an individual photo metadata in a gallery album.
     */
    public function updatePhoto(UpdateGalleryPhotoRequest $request, GalleryAlbum $album, GalleryPhoto $photo): RedirectResponse
    {
        if ($photo->gallery_album_id !== $album->id) {
            abort(404);
        }

        $validated = $request->validated();
        if (isset($validated['sort_order'])) {
            $validated['sort_order'] = (int) $validated['sort_order'];
        }

        $photo->update($validated);

        if (array_key_exists('is_public', $validated)) {
            MediaItem::where('gallery_photo_id', $photo->id)->update(['is_public' => (bool) $photo->is_public]);
        }

        return redirect()->route('admin.gallery.photos', $album)
            ->with('success', 'Photo metadata updated successfully.');
    }

    /**
     * Detach and remove an individual photo from a gallery album without destroying shared Media Hub assets.
     */
    public function destroyPhoto(GalleryAlbum $album, GalleryPhoto $photo): RedirectResponse
    {
        if ($photo->gallery_album_id !== $album->id) {
            abort(404);
        }

        $catalog = app(MediaCatalogService::class);
        $path = $photo->image_path;

        DB::transaction(function () use ($photo): void {
            MediaItem::where('gallery_photo_id', $photo->id)->update([
                'gallery_photo_id' => null,
                'gallery_album_id' => null,
                'source_type' => 'general',
            ]);

            $photo->delete();
        });

        $catalog->deleteFileIfUnreferenced($path);

        return redirect()->route('admin.gallery.photos', $album)
            ->with('success', 'Photo removed successfully.');
    }

    /**
     * Detach and remove multiple photos in bulk from a gallery album without destroying shared Media Hub assets.
     */
    public function bulkDestroyPhotos(BulkDestroyGalleryPhotosRequest $request, GalleryAlbum $album): RedirectResponse
    {
        $validated = $request->validated();

        $catalog = app(MediaCatalogService::class);
        $deletedCount = 0;
        $paths = [];

        DB::transaction(function () use ($album, $validated, &$deletedCount, &$paths): void {
            $photos = $album->photos()->whereIn('id', $validated['photo_ids'])->get();
            $photoIds = $photos->pluck('id')->all();
            $paths = $photos->pluck('image_path')->filter()->unique()->values()->all();

            if (! empty($photoIds)) {
                MediaItem::whereIn('gallery_photo_id', $photoIds)->update([
                    'gallery_photo_id' => null,
                    'gallery_album_id' => null,
                    'source_type' => 'general',
                ]);

                $deletedCount = GalleryPhoto::whereIn('id', $photoIds)->delete();
            }
        });

        foreach ($paths as $path) {
            $catalog->deleteFileIfUnreferenced($path);
        }

        return redirect()->route('admin.gallery.photos', $album)
            ->with('success', "{$deletedCount} photo(s) removed successfully.");
    }
}
