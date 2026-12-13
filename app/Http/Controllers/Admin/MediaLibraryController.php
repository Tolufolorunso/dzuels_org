<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkMediaActionRequest;
use App\Http\Requests\Admin\BulkMediaIdsRequest;
use App\Http\Requests\Admin\BulkMediaVisibilityRequest;
use App\Http\Requests\Admin\StoreMediaCollectionRequest;
use App\Http\Requests\Admin\UpdateMediaItemRequest;
use App\Http\Requests\Admin\UploadMediaRequest;
use App\Models\GalleryAlbum;
use App\Models\GalleryPhoto;
use App\Models\MediaItem;
use App\Services\MediaCatalogService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class MediaLibraryController extends Controller
{
    /**
     * Display the Central Media Hub index page.
     */
    public function index(Request $request): View
    {
        $search = $request->query('search');
        $rawDateFilter = $request->query('date_filter', 'all');
        $dateFilter = is_string($rawDateFilter) && (in_array($rawDateFilter, ['all', 'today', 'this_week', 'this_month', 'past_year'], true) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDateFilter))
            ? $rawDateFilter
            : 'all';

        $collections = GalleryAlbum::ordered()
            ->with('firstPublicPhoto')
            ->withCount('photos')
            ->get();
        $allowedCategories = array_merge(
            ['all', 'site', 'site-assets', 'gallery', 'events', 'event', 'programmes', 'programme', 'news', 'post', 'cms', 'general', 'partner', 'team'],
            $collections->pluck('slug')->all(),
            MediaItem::whereNotNull('source_type')->distinct()->pluck('source_type')->all()
        );
        $rawCategory = $request->query('category', 'all');
        $category = is_string($rawCategory) && (in_array($rawCategory, $allowedCategories, true) || ctype_digit($rawCategory))
            ? $rawCategory
            : 'all';

        $rawYear = $request->query('year', 'all');
        $yearFilter = (is_string($rawYear) || is_int($rawYear)) && ($rawYear === 'all' || preg_match('/^\d{4}$/', (string) $rawYear))
            ? (string) $rawYear
            : 'all';

        $rawVisibility = $request->query('visibility', 'all');
        $visibility = is_string($rawVisibility) && in_array($rawVisibility, ['all', 'public', 'archive'], true)
            ? $rawVisibility
            : 'all';

        $rawSort = $request->query('sort', 'newest');
        $allowedSorts = ['newest', 'oldest', 'captured_desc', 'captured_asc', 'year_desc', 'year_asc', 'name_asc', 'name_desc', 'size_asc', 'size_desc', 'dimensions_desc', 'dimensions_asc'];
        $sort = is_string($rawSort) && in_array($rawSort, $allowedSorts, true)
            ? $rawSort
            : 'newest';

        $perPage = (int) $request->query('per_page', 80);
        if (! in_array($perPage, [80, 150, 250, 500], true)) {
            $perPage = 80;
        }

        $query = MediaItem::query()
            ->search($search)
            ->byDateFilter($dateFilter)
            ->bySourceType($category)
            ->byYear($yearFilter)
            ->byVisibility($visibility)
            ->ordered($sort);

        $mediaItems = $query->paginate($perPage)->withQueryString();

        // Calculate library metrics in a single aggregate query
        $metrics = MediaItem::query()
            ->selectRaw('COUNT(*) as total_count')
            ->selectRaw('COALESCE(SUM(file_size), 0) as total_bytes')
            ->selectRaw("COALESCE(SUM(CASE WHEN mime_type = 'image/webp' THEN 1 ELSE 0 END), 0) as webp_count")
            ->selectRaw('COALESCE(SUM(CASE WHEN is_public = 1 THEN 1 ELSE 0 END), 0) as public_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_public = 0 THEN 1 ELSE 0 END), 0) as archive_count')
            ->first();

        $totalCount = (int) ($metrics->total_count ?? 0);
        $totalBytes = (int) ($metrics->total_bytes ?? 0);
        $webpCount = (int) ($metrics->webp_count ?? 0);
        $webpRate = $totalCount > 0 ? (int) round(($webpCount / $totalCount) * 100) : 100;
        $publicCount = (int) ($metrics->public_count ?? 0);
        $archiveCount = (int) ($metrics->archive_count ?? 0);

        // Retrieve active website paths for usage badges
        $activeSitePaths = static::getActiveSitePaths();

        $totalSizeFormatted = '0 KB';
        if ($totalBytes >= 1048576) {
            $totalSizeFormatted = number_format($totalBytes / 1048576, 1).' MB';
        } elseif ($totalBytes > 0) {
            $totalSizeFormatted = number_format($totalBytes / 1024, 0).' KB';
        }

        // Retrieve distinct years present in the media library with defaults
        $dbYears = MediaItem::whereNotNull('year')->distinct()->orderBy('year', 'desc')->pluck('year')->all();
        $availableYears = array_values(array_unique(array_merge([2026, 2025, 2024], $dbYears)));
        rsort($availableYears);

        return view('admin.media.index', [
            'mediaItems' => $mediaItems,
            'collections' => $collections,
            'availableYears' => $availableYears,
            'totalCount' => $totalCount,
            'totalSizeFormatted' => $totalSizeFormatted,
            'webpRate' => $webpRate,
            'publicCount' => $publicCount,
            'archiveCount' => $archiveCount,
            'activeSitePaths' => $activeSitePaths,
            'currentSearch' => $search,
            'currentDateFilter' => $dateFilter,
            'currentCategory' => $category,
            'currentYear' => $yearFilter,
            'currentVisibility' => $visibility,
            'currentSort' => $sort,
            'currentPerPage' => $perPage,
            'availablePerPage' => [80, 150, 250, 500],
            'effectiveMaxUploadSize' => ini_get('upload_max_filesize') ?: '16M',
        ]);
    }

    /**
     * Create a new media collection / gallery album on the fly from the dashboard.
     */
    public function storeCollection(StoreMediaCollectionRequest $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();

        $slug = Str::slug($validated['title']);
        $originalSlug = $slug;
        $counter = 1;
        while (GalleryAlbum::where('slug', $slug)->exists()) {
            $slug = $originalSlug.'-'.$counter++;
        }

        $maxOrder = GalleryAlbum::max('sort_order') ?? 0;

        $album = GalleryAlbum::create([
            'title' => $validated['title'],
            'slug' => $slug,
            'kicker' => $validated['kicker'] ?? 'Foundation Programme',
            'description' => $validated['description'] ?? null,
            'is_active' => true,
            'is_public' => $request->boolean('is_public', true),
            'sort_order' => $maxOrder + 10,
            'cover_image' => $validated['cover_image'] ?? null,
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Collection '{$album->title}' created successfully.",
                'collection' => $album,
            ], 201);
        }

        return redirect()->route('admin.media.index', ['category' => $album->slug])
            ->with('success', "Collection '{$album->title}' created successfully.");
    }

    /**
     * Handle single or batch drag-and-drop file uploads into the library.
     */
    public function upload(UploadMediaRequest $request): JsonResponse
    {
        $request->validated();

        $uploadedFiles = [];
        if ($request->hasFile('images')) {
            $uploadedFiles = $request->file('images');
        } elseif ($request->hasFile('image')) {
            $uploadedFiles = [$request->file('image')];
        }

        if (empty($uploadedFiles)) {
            return response()->json([
                'success' => false,
                'message' => 'No valid image file was uploaded.',
                'errors' => [
                    'image' => ['No valid image file was uploaded.'],
                ],
            ], 422);
        }

        $albumId = $request->input('gallery_album_id') ?: $request->input('collection_id');
        $sourceType = $albumId ? 'gallery' : ($request->input('source_type') ?: 'general');
        $inputYear = $request->filled('year') ? (int) $request->input('year') : null;
        $catalog = app(MediaCatalogService::class);

        $createdItems = DB::transaction(function () use ($uploadedFiles, $albumId, $sourceType, $inputYear, $catalog) {
            $items = [];

            foreach ($uploadedFiles as $file) {
                $registered = $catalog->optimizeAndRegister(
                    $file,
                    'uploads/media',
                    [
                        'source_type' => $sourceType,
                        'year' => $inputYear,
                        'gallery_album_id' => $albumId ? (int) $albumId : null,
                        'gallery_photo_id' => null,
                        'is_public' => true,
                    ],
                    1920,
                    1920,
                    82
                );

                $item = $registered['media_item'];

                $items[] = [
                    'id' => $item->id,
                    'filename' => $item->filename,
                    'file_path' => $item->file_path,
                    'image_url' => $item->image_url,
                    'title' => $item->title,
                    'caption' => $item->caption,
                    'alt_text' => $item->alt_text,
                    'formatted_size' => $item->formatted_size,
                    'dimensions' => $item->dimensions,
                    'aspect_ratio' => $item->aspect_ratio,
                    'taken_at' => $item->taken_at?->toIso8601String(),
                    'formatted_taken_at' => $item->formatted_taken_at,
                    'color_space' => $item->color_space,
                    'date_formatted' => $item->formatted_date,
                    'source_type' => $item->source_type,
                    'year' => $item->year,
                    'gallery_album_id' => $item->gallery_album_id,
                ];
            }

            return $items;
        });

        return response()->json([
            'success' => true,
            'message' => count($createdItems) === 1
                ? 'Image optimized and cataloged in Media Library.'
                : count($createdItems).' images optimized and cataloged in Media Library.',
            'item' => $createdItems[0],
            'items' => $createdItems,
            'image_path' => $createdItems[0]['file_path'],
            'image_url' => $createdItems[0]['image_url'],
        ]);
    }

    /**
     * Retrieve a cached lookup set of all asset paths actively referenced across the site.
     *
     * @return array<string, bool>
     */
    public static function getActiveSitePaths(): array
    {
        if (app()->environment('testing')) {
            return static::queryActiveSitePaths();
        }

        return Cache::remember('active_site_media_paths', 60, function () {
            return static::queryActiveSitePaths();
        });
    }

    /**
     * Query all referenced image paths across all site content tables.
     *
     * @return array<string, bool>
     */
    protected static function queryActiveSitePaths(): array
    {
        $paths = [];
        $paths = array_merge($paths, DB::table('page_sections')->whereNotNull('image_path')->pluck('image_path')->all());
        $paths = array_merge($paths, DB::table('programmes')->whereNotNull('cover_image')->pluck('cover_image')->all());
        $paths = array_merge($paths, DB::table('events')->whereNotNull('banner_image')->pluck('banner_image')->all());
        $paths = array_merge($paths, DB::table('event_sponsors')->whereNotNull('logo_path')->pluck('logo_path')->all());
        $paths = array_merge($paths, DB::table('team_members')->whereNotNull('photo')->pluck('photo')->all());
        $paths = array_merge($paths, DB::table('partners')->whereNotNull('logo')->pluck('logo')->all());
        $paths = array_merge($paths, DB::table('gallery_albums')->whereNotNull('cover_image')->pluck('cover_image')->all());
        $paths = array_merge($paths, DB::table('settings')->whereIn('key', ['site_logo'])->whereNotNull('value')->pluck('value')->all());

        $lookup = [];
        foreach ($paths as $p) {
            if (empty($p)) {
                continue;
            }
            $clean = ltrim(parse_url($p, PHP_URL_PATH) ?? $p, '/');
            $lookup[$clean] = true;
            $lookup[basename($clean)] = true;
        }

        return $lookup;
    }

    /**
     * Toggle or update the public gallery visibility of a media item.
     */
    public function toggleVisibility(Request $request, MediaItem $mediaItem): JsonResponse|RedirectResponse
    {
        $newStatus = $request->has('is_public')
            ? $request->boolean('is_public')
            : ! $mediaItem->is_public;

        $mediaItem->update(['is_public' => $newStatus]);

        if ($mediaItem->gallery_photo_id) {
            GalleryPhoto::where('id', $mediaItem->gallery_photo_id)->update(['is_public' => $newStatus]);
        }

        $label = $newStatus ? 'marked as Public in Gallery' : 'moved to Archive';

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'is_public' => $newStatus,
                'message' => "Photo successfully {$label}.",
                'item' => $mediaItem,
            ]);
        }

        return back()->with('success', "Photo successfully {$label}.");
    }

    /**
     * Batch toggle visibility for multiple media items.
     */
    public function bulkVisibility(BulkMediaVisibilityRequest $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();

        $result = $this->performBulkOperation(
            $validated['ids'],
            'set_visibility',
            ['is_public' => (bool) $validated['is_public']]
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'count' => $result['affected'],
                'is_public' => (bool) $validated['is_public'],
                'message' => $result['legacy_visibility_message'],
            ]);
        }

        return back()->with('success', $result['legacy_visibility_message']);
    }

    /**
     * Update metadata (title, caption, alt_text, gallery_album_id, year, taken_at, is_public) for a media item.
     */
    public function update(UpdateMediaItemRequest $request, MediaItem $mediaItem): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();

        if (array_key_exists('gallery_album_id', $validated)) {
            $validated['source_type'] = $validated['gallery_album_id'] ? 'gallery' : 'general';
        }

        if (array_key_exists('taken_at', $validated)) {
            if (! empty($validated['taken_at'])) {
                $takenAt = Carbon::parse($validated['taken_at']);
                $validated['taken_at'] = $takenAt;
                $validated['year'] = $takenAt->year;
            } else {
                $validated['taken_at'] = null;
            }
        }

        $mediaItem->update($validated);

        if ($mediaItem->gallery_photo_id) {
            $photoUpdates = [];
            if (array_key_exists('is_public', $validated)) {
                $photoUpdates['is_public'] = (bool) $validated['is_public'];
            }
            if (isset($validated['year'])) {
                $photoUpdates['year'] = $validated['year'];
            }
            if (! empty($photoUpdates)) {
                GalleryPhoto::where('id', $mediaItem->gallery_photo_id)->update($photoUpdates);
            }
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Media details updated successfully.',
                'item' => $mediaItem,
            ]);
        }

        return back()->with('success', 'Media details updated successfully.');
    }

    /**
     * Delete a single media item and its unreferenced physical file.
     */
    public function destroy(Request $request, MediaItem $mediaItem): JsonResponse|RedirectResponse
    {
        $this->performBulkOperation([$mediaItem->id], 'delete');

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Media item permanently removed from library.',
            ]);
        }

        return back()->with('success', 'Media item permanently removed from library.');
    }

    /**
     * Perform bulk operations (assign_album, set_visibility, update_date, delete) across multiple media items.
     */
    public function bulkAction(BulkMediaActionRequest $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();

        $result = $this->performBulkOperation(
            $validated['media_ids'],
            $validated['action'],
            [
                'gallery_album_id' => $validated['gallery_album_id'] ?? null,
                'is_public' => $request->boolean('is_public'),
                'taken_at' => $validated['taken_at'] ?? null,
                'year' => $validated['year'] ?? null,
            ]
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'action' => $validated['action'],
                'affected' => $result['affected'],
                'message' => $result['message'],
            ]);
        }

        return back()->with('success', $result['message']);
    }

    /**
     * Batch delete multiple media items.
     */
    public function bulkDestroy(BulkMediaIdsRequest $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();

        $result = $this->performBulkOperation($validated['ids'], 'delete');
        $count = $result['affected'];

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Successfully removed {$count} media items from library.",
            ]);
        }

        return back()->with('success', "Successfully removed {$count} media items from library.");
    }

    /**
     * Shared transactional handler for bulk and single media lifecycle operations.
     *
     * @param  array<int, int>  $mediaIds
     * @param  array<string, mixed>  $params
     * @return array{affected: int, message: string, legacy_visibility_message?: string}
     */
    protected function performBulkOperation(array $mediaIds, string $action, array $params = []): array
    {
        $catalog = app(MediaCatalogService::class);
        $pathsToCleanup = [];
        $affected = 0;
        $message = '';
        $legacyVisibilityMessage = '';

        DB::transaction(function () use ($mediaIds, $action, $params, &$pathsToCleanup, &$affected, &$message, &$legacyVisibilityMessage): void {
            switch ($action) {
                case 'assign_album':
                    $albumId = ! empty($params['gallery_album_id']) ? (int) $params['gallery_album_id'] : null;
                    $album = $albumId ? GalleryAlbum::find($albumId) : null;
                    $resolvedAlbumId = $album?->id;
                    $sourceType = $album ? 'gallery' : 'general';

                    $affected = MediaItem::whereIn('id', $mediaIds)->update([
                        'gallery_album_id' => $resolvedAlbumId,
                        'source_type' => $sourceType,
                    ]);

                    $message = $album
                        ? "Successfully assigned {$affected} photo(s) to collection '{$album->title}'."
                        : "Successfully unassigned {$affected} photo(s) from collections.";
                    break;

                case 'set_visibility':
                    $isPublic = (bool) ($params['is_public'] ?? false);
                    $affected = MediaItem::whereIn('id', $mediaIds)->update([
                        'is_public' => $isPublic,
                    ]);

                    $linkedPhotoIds = MediaItem::whereIn('id', $mediaIds)
                        ->whereNotNull('gallery_photo_id')
                        ->pluck('gallery_photo_id')
                        ->all();

                    if (! empty($linkedPhotoIds)) {
                        GalleryPhoto::whereIn('id', $linkedPhotoIds)->update(['is_public' => $isPublic]);
                    }

                    $label = $isPublic ? 'Public in Gallery' : 'Archive (Hidden from Public Gallery)';
                    $message = "Successfully marked {$affected} photo(s) as {$label}.";
                    $legacyVisibilityMessage = "Successfully marked {$affected} items as {$label}.";
                    break;

                case 'update_date':
                    $updates = [];
                    $takenAt = ! empty($params['taken_at']) ? Carbon::parse($params['taken_at']) : null;
                    $year = ! empty($params['year']) ? (int) $params['year'] : ($takenAt?->year ?? null);

                    if ($takenAt !== null) {
                        $updates['taken_at'] = $takenAt;
                    }
                    if ($year !== null) {
                        $updates['year'] = $year;
                    }

                    if (! empty($updates)) {
                        $affected = MediaItem::whereIn('id', $mediaIds)->update($updates);

                        if (isset($updates['year'])) {
                            $linkedPhotoIds = MediaItem::whereIn('id', $mediaIds)
                                ->whereNotNull('gallery_photo_id')
                                ->pluck('gallery_photo_id')
                                ->all();

                            if (! empty($linkedPhotoIds)) {
                                GalleryPhoto::whereIn('id', $linkedPhotoIds)->update(['year' => $updates['year']]);
                            }
                        }
                    }

                    $dateLabel = $takenAt ? $takenAt->format('d M Y') : "Year {$year}";
                    $message = "Successfully updated date to '{$dateLabel}' across {$affected} photo(s).";
                    break;

                case 'delete':
                    $items = MediaItem::whereIn('id', $mediaIds)->get();
                    if ($items->isNotEmpty()) {
                        $paths = $items->pluck('file_path')->filter()->unique()->values()->all();
                        $linkedPhotoIds = $items->pluck('gallery_photo_id')->filter()->values()->all();

                        if (! empty($linkedPhotoIds)) {
                            GalleryPhoto::whereIn('id', $linkedPhotoIds)->delete();
                        }
                        if (! empty($paths)) {
                            GalleryPhoto::whereIn('image_path', $paths)->delete();
                        }

                        $affected = MediaItem::whereIn('id', $items->pluck('id')->all())->delete();
                        $pathsToCleanup = $paths;
                    }

                    $message = "Successfully deleted {$affected} photo(s).";
                    break;
            }
        });

        foreach ($pathsToCleanup as $path) {
            $catalog->deleteFileIfUnreferenced($path);
        }

        $catalog->forgetActivePathsCache();

        return [
            'affected' => $affected,
            'message' => $message,
            'legacy_visibility_message' => $legacyVisibilityMessage,
        ];
    }

    /**
     * JSON API powering universal modal picker (<x-admin.media-picker>).
     */
    public function pickerItems(Request $request): JsonResponse
    {
        $yearFilter = $request->input('year', 'all');
        $visibility = $request->input('visibility', 'all');
        $perPage = (int) $request->input('per_page', 60);
        if ($perPage < 1 || $perPage > 250) {
            $perPage = 60;
        }

        $query = MediaItem::query()
            ->search($request->input('search'))
            ->byDateFilter($request->input('date_filter'))
            ->bySourceType($request->input('category'))
            ->byYear($yearFilter)
            ->byVisibility($visibility)
            ->ordered($request->input('sort', 'newest'));

        $activeSitePaths = static::getActiveSitePaths();

        $paginator = $query->paginate($perPage);

        $items = collect($paginator->items())->map(function (MediaItem $item) use ($activeSitePaths) {
            $isUsedOnSite = isset($activeSitePaths[$item->file_path]) || isset($activeSitePaths[basename($item->file_path)]);
            $isDisplayedInGallery = (bool) $item->is_public && ($item->source_type === 'gallery' || ! empty($item->gallery_album_id) || ! empty($item->gallery_photo_id));

            return [
                'id' => $item->id,
                'filename' => $item->filename,
                'file_path' => $item->file_path,
                'image_url' => $item->image_url,
                'title' => $item->title ?: $item->filename,
                'caption' => $item->caption,
                'alt_text' => $item->alt_text,
                'formatted_size' => $item->formatted_size,
                'dimensions' => $item->dimensions,
                'aspect_ratio' => $item->aspect_ratio,
                'taken_at' => $item->taken_at?->toIso8601String(),
                'formatted_taken_at' => $item->formatted_taken_at,
                'color_space' => $item->color_space ?: 'sRGB',
                'date_formatted' => $item->formatted_date,
                'source_type' => $item->source_type,
                'year' => $item->year,
                'is_public' => (bool) $item->is_public,
                'is_used_on_site' => $isUsedOnSite,
                'is_displayed_in_gallery' => $isDisplayedInGallery,
                'gallery_album_id' => $item->gallery_album_id,
            ];
        });

        $collections = GalleryAlbum::ordered()->get(['id', 'title', 'slug', 'is_public']);

        $dbYears = MediaItem::whereNotNull('year')->distinct()->orderBy('year', 'desc')->pluck('year')->all();
        $availableYears = array_values(array_unique(array_merge([2026, 2025, 2024], $dbYears)));
        rsort($availableYears);

        return response()->json([
            'items' => $items,
            'total' => $paginator->total(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'has_more' => $paginator->hasMorePages(),
            'collections' => $collections,
            'years' => $availableYears,
        ]);
    }
}
