<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProgrammeRequest;
use App\Http\Requests\Admin\UpdateProgrammeRequest;
use App\Models\GalleryAlbum;
use App\Models\Programme;
use App\Services\ImageOptimizerService;
use App\Services\MediaCatalogService;
use App\Support\SafeMediaPath;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProgrammeController extends Controller
{
    public function __construct(
        protected ImageOptimizerService $optimizer
    ) {}

    /**
     * Display a listing of foundation programmes.
     */
    public function index(): View
    {
        $programmes = Programme::orderBy('sort_order', 'asc')->orderBy('id', 'asc')->get();

        return view('admin.programmes.index', compact('programmes'));
    }

    /**
     * Show the form for creating a new programme.
     */
    public function create(): View
    {
        $albums = GalleryAlbum::active()->withCount('photos')->orderBy('title', 'asc')->get();

        return view('admin.programmes.create', compact('albums'));
    }

    /**
     * Store a newly created programme in storage.
     */
    public function store(StoreProgrammeRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $slug = $validated['slug'] ?? null;
        if (! $slug) {
            $baseSlug = Str::slug($validated['title']);
            $slug = $baseSlug;
            $counter = 1;
            while (Programme::where('slug', $slug)->exists()) {
                $slug = $baseSlug.'-'.$counter;
                $counter++;
            }
        }
        $validated['slug'] = $slug;

        $catalog = app(MediaCatalogService::class);

        DB::transaction(function () use ($request, &$validated, $catalog): void {
            if ($request->hasFile('cover_image')) {
                $registered = $catalog->optimizeAndRegister(
                    $request->file('cover_image'),
                    'uploads/programmes',
                    [
                        'source_type' => 'programme',
                        'title' => $validated['title'],
                        'is_public' => false,
                    ],
                    1600,
                    1200
                );
                $validated['cover_image'] = $registered['path'];
            } elseif ($request->filled('cover_image')) {
                $validated['cover_image'] = $request->input('cover_image');
            } else {
                $validated['cover_image'] = null;
            }

            $validated['gallery_photos'] = $catalog->normalizeGalleryPhotosInput($request, $validated['title'], 'uploads/programmes', 'programme');
            $validated['gallery_album_id'] = $request->filled('gallery_album_id') ? (int) $request->input('gallery_album_id') : null;
            $validated['is_featured'] = $request->boolean('is_featured');
            $validated['is_active'] = $request->boolean('is_active');
            $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);

            Programme::create($validated);
        });

        $catalog->forgetActivePathsCache();

        return redirect()->route('admin.programmes.index')
            ->with('success', 'Programme created successfully.');
    }

    /**
     * Show the form for editing the specified programme.
     */
    public function edit(Programme $programme): View
    {
        $albums = GalleryAlbum::active()->withCount('photos')->orderBy('title', 'asc')->get();

        return view('admin.programmes.edit', compact('programme', 'albums'));
    }

    /**
     * Update the specified programme in storage.
     */
    public function update(UpdateProgrammeRequest $request, Programme $programme): RedirectResponse
    {
        $validated = $request->validated();

        if (empty($validated['slug'])) {
            $baseSlug = Str::slug($validated['title']);
            $slug = $baseSlug;
            $counter = 1;
            while (Programme::where('slug', $slug)->where('id', '!=', $programme->id)->exists()) {
                $slug = $baseSlug.'-'.$counter++;
            }
            $validated['slug'] = $slug;
        }

        $catalog = app(MediaCatalogService::class);
        $oldImageToDelete = null;

        DB::transaction(function () use ($request, $programme, &$validated, $catalog, &$oldImageToDelete): void {
            if ($request->hasFile('cover_image')) {
                $registered = $catalog->optimizeAndRegister(
                    $request->file('cover_image'),
                    'uploads/programmes',
                    [
                        'source_type' => 'programme',
                        'title' => $validated['title'],
                        'is_public' => false,
                    ],
                    1600,
                    1200
                );

                if ($programme->cover_image && SafeMediaPath::resolvePublicFile($programme->cover_image, ['uploads/programmes'])) {
                    $oldImageToDelete = $programme->cover_image;
                }

                $validated['cover_image'] = $registered['path'];
            } elseif ($request->filled('cover_image')) {
                $newCover = $request->input('cover_image');
                if ($programme->cover_image && $programme->cover_image !== $newCover && SafeMediaPath::resolvePublicFile($programme->cover_image, ['uploads/programmes'])) {
                    $oldImageToDelete = $programme->cover_image;
                }
                $validated['cover_image'] = $newCover;
            } elseif ($request->boolean('remove_cover_image') || ($request->has('cover_image') && $request->input('cover_image') === null)) {
                if ($programme->cover_image && SafeMediaPath::resolvePublicFile($programme->cover_image, ['uploads/programmes'])) {
                    $oldImageToDelete = $programme->cover_image;
                }
                $validated['cover_image'] = null;
            } else {
                unset($validated['cover_image']);
            }

            $validated['gallery_photos'] = $catalog->normalizeGalleryPhotosInput($request, $validated['title'], 'uploads/programmes', 'programme', $programme->gallery_photos);
            $validated['gallery_album_id'] = $request->filled('gallery_album_id') ? (int) $request->input('gallery_album_id') : null;
            $validated['is_featured'] = $request->boolean('is_featured');
            $validated['is_active'] = $request->boolean('is_active');
            $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);

            $programme->update($validated);
        });

        if ($oldImageToDelete) {
            $catalog->deleteFileIfUnreferenced($oldImageToDelete, 'uploads/programmes/');
        }
        $catalog->forgetActivePathsCache();

        return redirect()->route('admin.programmes.index')
            ->with('success', 'Programme updated successfully.');
    }

    /**
     * Remove the specified programme from storage.
     */
    public function destroy(Programme $programme): RedirectResponse
    {
        $catalog = app(MediaCatalogService::class);
        $cover = $programme->cover_image;

        DB::transaction(function () use ($programme): void {
            $programme->delete();
        });

        $catalog->deleteFileIfUnreferenced($cover, 'uploads/programmes/');
        $catalog->forgetActivePathsCache();

        return redirect()->route('admin.programmes.index')
            ->with('success', 'Programme deleted successfully.');
    }

    /**
     * Toggle the active status of a programme.
     */
    public function toggleActive(Programme $programme): RedirectResponse
    {
        $programme->update([
            'is_active' => ! $programme->is_active,
        ]);

        $status = $programme->is_active ? 'activated' : 'deactivated';

        return redirect()->route('admin.programmes.index')
            ->with('success', "Programme '{$programme->title}' was {$status}.");
    }
}
