<?php

namespace App\Http\Controllers;

use App\Models\GalleryAlbum;
use App\Models\GalleryPhoto;
use App\Models\MediaItem;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

class GalleryController extends Controller
{
    /**
     * Display the public gallery index with interactive collections and photo masonry.
     */
    public function index(Request $request): View
    {
        $albums = $this->loadPublicAlbums();

        $rawActiveSlug = $request->query('collection') ?: $request->query('album');
        $activeSlug = is_string($rawActiveSlug) && ($rawActiveSlug === 'all' || $albums->contains('slug', $rawActiveSlug))
            ? $rawActiveSlug
            : null;
        $selectedAlbum = ($activeSlug && $activeSlug !== 'all')
            ? $albums->firstWhere('slug', $activeSlug)
            : null;

        return view('gallery.index', $this->buildGalleryViewData($albums, $activeSlug, $selectedAlbum));
    }

    /**
     * Display a specific gallery album / collection.
     */
    public function album(string $slug): View
    {
        $albums = $this->loadPublicAlbums();
        $selectedAlbum = $albums->firstWhere('slug', $slug);

        abort_if(! $selectedAlbum, 404);

        return view('gallery.index', $this->buildGalleryViewData($albums, $selectedAlbum->slug, $selectedAlbum));
    }

    /**
     * Load active public gallery albums with precomputed public photo counts.
     *
     * @return Collection<int, GalleryAlbum>
     */
    protected function loadPublicAlbums()
    {
        return GalleryAlbum::active()
            ->public()
            ->ordered()
            ->withCount([
                'photos as public_photos_count' => fn ($query) => $query->where('is_public', true),
            ])
            ->get();
    }

    /**
     * Build shared paginated gallery payload without per-photo N+1 album queries.
     *
     * @return array<string, mixed>
     */
    protected function buildGalleryViewData($albums, ?string $activeSlug, ?GalleryAlbum $selectedAlbum): array
    {
        $totalPhotos = (int) $albums->sum('public_photos_count');
        $requiresServerNavigation = $totalPhotos > 48;

        $photosPaginator = GalleryPhoto::query()
            ->public()
            ->whereIn('gallery_album_id', $albums->pluck('id'))
            ->when(
                $requiresServerNavigation && $selectedAlbum !== null,
                fn ($query) => $query->where('gallery_album_id', $selectedAlbum->id)
            )
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc')
            ->paginate(48)
            ->withQueryString();

        $albumsById = $albums->keyBy('id');
        $allPhotos = $photosPaginator->getCollection()->map(function (GalleryPhoto $photo) use ($albumsById) {
            $album = $albumsById->get($photo->gallery_album_id);
            $albumTitle = $album?->title ?? 'Gallery Collection';
            $label = $photo->displayLabelFor($albumTitle);

            return [
                'id' => $photo->id,
                'album_id' => $photo->gallery_album_id,
                'album_slug' => $album?->slug ?? '',
                'album_title' => $albumTitle,
                'album_kicker' => $album?->kicker ?? 'Dzuels Outreach',
                'url' => $photo->image_url,
                'caption' => $photo->caption,
                'year' => $photo->year,
                'display_label' => $label,
                'alt' => $photo->alt_text ?: $label,
            ];
        })->values()->all();

        $featureCardPhoto = $this->resolveFeatureCardPhoto();

        return compact(
            'albums',
            'activeSlug',
            'selectedAlbum',
            'featureCardPhoto',
            'allPhotos',
            'totalPhotos',
            'photosPaginator',
            'requiresServerNavigation'
        );
    }

    /**
     * Resolve a safe public highlight image for the gallery hero feature card.
     */
    protected function resolveFeatureCardPhoto(): string
    {
        return MediaItem::public()->withPublicAlbum()->where('year', 2025)->first()?->file_path
            ?? MediaItem::public()->withPublicAlbum()->first()?->file_path
            ?? 'front/images/dzuelsCollage.webp';
    }
}
