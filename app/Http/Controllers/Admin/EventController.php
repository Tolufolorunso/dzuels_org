<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreEventRequest;
use App\Http\Requests\Admin\UpdateEventRequest;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\GalleryAlbum;
use App\Services\ImageOptimizerService;
use App\Services\MediaCatalogService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EventController extends Controller
{
    public function __construct(
        protected ImageOptimizerService $optimizer
    ) {}

    /**
     * Display a listing of foundation events.
     */
    public function index(): View
    {
        $events = Event::withCount('registrations')
            ->orderBy('sort_order', 'asc')
            ->orderBy('event_date', 'desc')
            ->orderBy('id', 'asc')
            ->get();

        return view('admin.events.index', compact('events'));
    }

    /**
     * Show the form for creating a new event.
     */
    public function create(): View
    {
        $albums = GalleryAlbum::active()->withCount('photos')->orderBy('title', 'asc')->get();

        return view('admin.events.create', compact('albums'));
    }

    /**
     * Store a newly created event in storage.
     */
    public function store(StoreEventRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $slug = $validated['slug'] ?? null;
        if (! $slug) {
            $baseSlug = Str::slug($validated['title']);
            $slug = $baseSlug;
            $counter = 1;
            while (Event::where('slug', $slug)->exists()) {
                $slug = $baseSlug.'-'.$counter;
                $counter++;
            }
        }
        $validated['slug'] = $slug;

        $catalog = app(MediaCatalogService::class);

        DB::transaction(function () use ($request, &$validated, $catalog): void {
            if ($request->hasFile('banner_image')) {
                $registered = $catalog->optimizeAndRegister(
                    $request->file('banner_image'),
                    'uploads/events',
                    [
                        'source_type' => 'event',
                        'title' => $validated['title'],
                        'is_public' => false,
                    ],
                    1920,
                    1080,
                    82
                );
                $validated['banner_image'] = $registered['path'];
            } elseif ($request->filled('banner_image')) {
                $validated['banner_image'] = $request->input('banner_image');
            } elseif ($request->filled('banner_image_path')) {
                $validated['banner_image'] = $request->input('banner_image_path');
            }

            $validated['gallery_photos'] = $catalog->normalizeGalleryPhotosInput($request, $validated['title'], 'uploads/events', 'event');
            $validated['gallery_album_id'] = $request->filled('gallery_album_id') ? (int) $request->input('gallery_album_id') : null;
            $validated['schedule'] = $this->normalizeSchedule($request);
            $validated['is_registration_open'] = $request->boolean('is_registration_open');
            $validated['is_active'] = $request->boolean('is_active');
            $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);

            Event::create($validated);
        });

        $catalog->forgetActivePathsCache();

        return redirect()->route('admin.events.index')
            ->with('success', 'Event created successfully.');
    }

    /**
     * Show the form for editing the specified event.
     */
    public function edit(Event $event): View
    {
        $albums = GalleryAlbum::active()->withCount('photos')->orderBy('title', 'asc')->get();

        return view('admin.events.edit', compact('event', 'albums'));
    }

    /**
     * Update the specified event in storage.
     */
    public function update(UpdateEventRequest $request, Event $event): RedirectResponse
    {
        $validated = $request->validated();

        if (empty($validated['slug'])) {
            $baseSlug = Str::slug($validated['title']);
            $slug = $baseSlug;
            $counter = 1;
            while (Event::where('slug', $slug)->where('id', '!=', $event->id)->exists()) {
                $slug = $baseSlug.'-'.$counter++;
            }
            $validated['slug'] = $slug;
        }

        $catalog = app(MediaCatalogService::class);
        $oldBannerToDelete = null;

        DB::transaction(function () use ($request, $event, &$validated, $catalog, &$oldBannerToDelete): void {
            if ($request->hasFile('banner_image')) {
                $registered = $catalog->optimizeAndRegister(
                    $request->file('banner_image'),
                    'uploads/events',
                    [
                        'source_type' => 'event',
                        'title' => $validated['title'],
                        'is_public' => false,
                    ],
                    1920,
                    1080,
                    82
                );
                if ($event->banner_image && str_starts_with($event->banner_image, 'uploads/events/')) {
                    $oldBannerToDelete = $event->banner_image;
                }
                $validated['banner_image'] = $registered['path'];
            } elseif ($request->has('banner_image')) {
                $newBanner = $request->input('banner_image') ?: null;
                if ($event->banner_image && $event->banner_image !== $newBanner && str_starts_with($event->banner_image, 'uploads/events/')) {
                    $oldBannerToDelete = $event->banner_image;
                }
                $validated['banner_image'] = $newBanner;
            } elseif ($request->has('banner_image_path')) {
                $newBanner = $request->input('banner_image_path') ?: null;
                if ($event->banner_image && $event->banner_image !== $newBanner && str_starts_with($event->banner_image, 'uploads/events/')) {
                    $oldBannerToDelete = $event->banner_image;
                }
                $validated['banner_image'] = $newBanner;
            }

            $validated['gallery_photos'] = $catalog->normalizeGalleryPhotosInput($request, $validated['title'], 'uploads/events', 'event', $event->gallery_photos);
            $validated['gallery_album_id'] = $request->filled('gallery_album_id') ? (int) $request->input('gallery_album_id') : null;
            $validated['schedule'] = $this->normalizeSchedule($request);
            $validated['is_registration_open'] = $request->boolean('is_registration_open');
            $validated['is_active'] = $request->boolean('is_active');
            $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);

            $event->update($validated);
        });

        if ($oldBannerToDelete) {
            $catalog->deleteFileIfUnreferenced($oldBannerToDelete, 'uploads/events/');
        }
        $catalog->forgetActivePathsCache();

        return redirect()->route('admin.events.index')
            ->with('success', 'Event updated successfully.');
    }

    /**
     * Remove the specified event from storage.
     */
    public function destroy(Event $event): RedirectResponse
    {
        $catalog = app(MediaCatalogService::class);
        $banner = $event->banner_image;

        DB::transaction(function () use ($event): void {
            $event->delete();
        });

        if ($banner && str_starts_with($banner, 'uploads/events/')) {
            $catalog->deleteFileIfUnreferenced($banner, 'uploads/events/');
        }
        $catalog->forgetActivePathsCache();

        return redirect()->route('admin.events.index')
            ->with('success', 'Event deleted successfully.');
    }

    /**
     * Toggle the active visibility status of an event.
     */
    public function toggleActive(Event $event): RedirectResponse
    {
        $event->update([
            'is_active' => ! $event->is_active,
        ]);

        $status = $event->is_active ? 'published' : 'hidden';

        return redirect()->route('admin.events.index')
            ->with('success', "Event '{$event->title}' is now {$status}.");
    }

    /**
     * Toggle the registration status of an event.
     */
    public function toggleRegistration(Event $event): RedirectResponse
    {
        $event->update([
            'is_registration_open' => ! $event->is_registration_open,
        ]);

        $status = $event->is_registration_open ? 'open' : 'closed';

        return redirect()->route('admin.events.index')
            ->with('success', "Registration for '{$event->title}' is now {$status}.");
    }

    /**
     * View registrations list for a given event.
     */
    public function registrations(Event $event): View
    {
        $registrations = $event->registrations()->latest()->paginate(50);

        return view('admin.events.registrations', compact('event', 'registrations'));
    }

    /**
     * Delete an attendee registration.
     */
    public function destroyRegistration(Event $event, EventRegistration $registration): RedirectResponse
    {
        abort_if($registration->event_id !== $event->id, 404);

        $registration->delete();

        return redirect()->route('admin.events.registrations', $event)
            ->with('success', 'Attendee registration deleted successfully.');
    }

    /**
     * Normalize schedule input (support array rows or raw JSON).
     */
    protected function normalizeSchedule(Request $request): ?array
    {
        $schedule = $request->input('schedule');

        if (is_string($schedule)) {
            $decoded = json_decode($schedule, true);

            return is_array($decoded) ? $decoded : null;
        }

        if (is_array($schedule)) {
            $cleaned = [];
            foreach ($schedule as $item) {
                if (! empty($item['title'])) {
                    $cleaned[] = [
                        'time' => $item['time'] ?? '',
                        'title' => $item['title'] ?? '',
                        'speaker' => $item['speaker'] ?? '',
                    ];
                }
            }

            return ! empty($cleaned) ? $cleaned : null;
        }

        return null;
    }
}
