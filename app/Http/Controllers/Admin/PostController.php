<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePostRequest;
use App\Http\Requests\Admin\UpdatePostRequest;
use App\Models\Post;
use App\Models\Programme;
use App\Services\ImageOptimizerService;
use App\Services\MediaCatalogService;
use App\Support\SafeMediaPath;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PostController extends Controller
{
    public function __construct(
        protected ImageOptimizerService $optimizer
    ) {}

    /**
     * Display a listing of news articles in admin panel.
     */
    public function index(): View
    {
        $posts = Post::with('programme')
            ->latest('id')
            ->paginate(15);

        return view('admin.news.index', compact('posts'));
    }

    /**
     * Show the form for creating a new post.
     */
    public function create(): View
    {
        $programmes = Programme::orderBy('title')->get();

        return view('admin.news.create', compact('programmes'));
    }

    /**
     * Store a newly created post in storage.
     */
    public function store(StorePostRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $slug = $validated['slug'] ?? null;
        if (! $slug) {
            $baseSlug = Str::slug($validated['title']);
            $slug = $baseSlug;
            $counter = 1;
            while (Post::where('slug', $slug)->exists()) {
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
                    'uploads/news',
                    [
                        'source_type' => 'news',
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

            if ($validated['status'] === 'published' && empty($validated['published_at'])) {
                $validated['published_at'] = now();
            }

            Post::create($validated);
        });

        $catalog->forgetActivePathsCache();

        return redirect()->route('admin.news.index')
            ->with('success', 'News article created successfully.');
    }

    /**
     * Show the form for editing the specified post.
     */
    public function edit(Post $news): View
    {
        $post = $news;
        $programmes = Programme::orderBy('title')->get();

        return view('admin.news.edit', compact('post', 'programmes'));
    }

    /**
     * Update the specified post in storage.
     */
    public function update(UpdatePostRequest $request, Post $news): RedirectResponse
    {
        $validated = $request->validated();

        if (empty($validated['slug'])) {
            $baseSlug = Str::slug($validated['title']);
            $slug = $baseSlug;
            $counter = 1;
            while (Post::where('slug', $slug)->where('id', '!=', $news->id)->exists()) {
                $slug = $baseSlug.'-'.$counter++;
            }
            $validated['slug'] = $slug;
        }

        $catalog = app(MediaCatalogService::class);
        $oldCoverToDelete = null;

        DB::transaction(function () use ($request, $news, &$validated, $catalog, &$oldCoverToDelete): void {
            if ($request->hasFile('cover_image')) {
                $registered = $catalog->optimizeAndRegister(
                    $request->file('cover_image'),
                    'uploads/news',
                    [
                        'source_type' => 'news',
                        'title' => $validated['title'],
                        'is_public' => false,
                    ],
                    1600,
                    1200
                );
                if ($news->cover_image && $news->cover_image !== $registered['path'] && SafeMediaPath::resolvePublicFile($news->cover_image, ['uploads/news'])) {
                    $oldCoverToDelete = $news->cover_image;
                }
                $validated['cover_image'] = $registered['path'];
            } elseif ($request->filled('cover_image')) {
                $newCover = $request->input('cover_image');
                if ($news->cover_image && $news->cover_image !== $newCover && SafeMediaPath::resolvePublicFile($news->cover_image, ['uploads/news'])) {
                    $oldCoverToDelete = $news->cover_image;
                }
                $validated['cover_image'] = $newCover;
            } elseif ($request->boolean('remove_cover_image') || ($request->has('cover_image') && $request->input('cover_image') === null)) {
                if ($news->cover_image && SafeMediaPath::resolvePublicFile($news->cover_image, ['uploads/news'])) {
                    $oldCoverToDelete = $news->cover_image;
                }
                $validated['cover_image'] = null;
            } else {
                unset($validated['cover_image']);
            }

            if ($validated['status'] === 'published' && empty($validated['published_at'])) {
                $validated['published_at'] = $news->published_at ?? now();
            }

            $news->update($validated);
        });

        if ($oldCoverToDelete) {
            $catalog->deleteFileIfUnreferenced($oldCoverToDelete, 'uploads/news/');
        }
        $catalog->forgetActivePathsCache();

        return redirect()->route('admin.news.index')
            ->with('success', 'News article updated successfully.');
    }

    /**
     * Toggle the publish status of the specified post.
     */
    public function togglePublish(Post $news): RedirectResponse
    {
        if ($news->status === 'published') {
            $news->update(['status' => 'draft']);
            $message = 'Post set to draft status.';
        } else {
            $news->update([
                'status' => 'published',
                'published_at' => $news->published_at ?? now(),
            ]);
            $message = 'Post published successfully.';
        }

        return back()->with('success', $message);
    }

    /**
     * Remove the specified post from storage.
     */
    public function destroy(Post $news): RedirectResponse
    {
        $catalog = app(MediaCatalogService::class);
        $cover = $news->cover_image;

        DB::transaction(function () use ($news): void {
            $news->delete();
        });

        $catalog->deleteFileIfUnreferenced($cover, 'uploads/news/');
        $catalog->forgetActivePathsCache();

        return redirect()->route('admin.news.index')
            ->with('success', 'News article deleted successfully.');
    }
}
