<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEventRegistrationRequest;
use App\Models\Event;
use App\Models\GalleryAlbum;
use App\Models\MediaItem;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;

class EventController extends Controller
{
    /**
     * Display a listing of upcoming and past events.
     */
    public function index(): View
    {
        $upcomingEvents = Event::active()
            ->upcoming()
            ->ordered()
            ->with('sponsors')
            ->get();

        $pastEvents = Event::active()
            ->where('event_date', '<', now()->startOfDay())
            ->orderBy('event_date', 'desc')
            ->with('sponsors')
            ->get();

        // Flagship or next major event
        $featuredEvent = $upcomingEvents->first() ?? $pastEvents->first();

        // All Tech Day annual editions for multi-year navigation
        $techDayEditions = Event::active()
            ->where(function ($q) {
                $q->where('slug', 'like', '%tech-day%')
                    ->orWhere('slug', 'like', '%itd%');
            })
            ->orderBy('event_date', 'desc')
            ->get();

        return view('events.index', compact('upcomingEvents', 'pastEvents', 'featuredEvent', 'techDayEditions'));
    }

    /**
     * Display the specified event.
     */
    public function show(string $slug): View
    {
        $event = Event::active()
            ->where('slug', $slug)
            ->with('sponsors')
            ->firstOrFail();

        $otherEvents = Event::active()
            ->where('id', '!=', $event->id)
            ->ordered()
            ->take(3)
            ->get();

        $isTechDay = str_contains($event->slug, 'tech-day') || str_contains($event->slug, 'itd');
        $eventYear = $event->event_date?->year ?: 2026;

        $techDayEditions = $isTechDay
            ? Event::active()
                ->where(function ($q) {
                    $q->where('slug', 'like', '%tech-day%')
                        ->orWhere('slug', 'like', '%itd%');
                })
                ->orderBy('event_date', 'desc')
                ->get()
            : collect();

        // Fetch authentic curated photos for this edition
        $editionPhotos = $event->getResolvedGalleryPhotos();

        if ($editionPhotos->isEmpty() && $isTechDay) {
            $albumSlug = "itd-{$eventYear}";
            $albumExists = GalleryAlbum::where('slug', $albumSlug)->exists();

            if ($albumExists) {
                $album = GalleryAlbum::active()
                    ->public()
                    ->where('slug', $albumSlug)
                    ->with(['photos' => function ($q) {
                        $q->where('is_public', true)
                            ->orderBy('sort_order', 'asc');
                    }])
                    ->first();

                if ($album && $album->photos->isNotEmpty()) {
                    $editionPhotos = $album->photos;
                }
            } else {
                $editionPhotos = MediaItem::public()
                    ->withPublicAlbum()
                    ->where('year', $eventYear)
                    ->where('source_type', 'gallery')
                    ->orderBy('created_at', 'asc')
                    ->get();
            }
        }

        return view('events.show', compact('event', 'otherEvents', 'isTechDay', 'techDayEditions', 'editionPhotos', 'eventYear'));
    }

    /**
     * Handle public attendee registration for an event.
     */
    public function register(StoreEventRegistrationRequest $request, string $slug): RedirectResponse
    {
        $event = Event::active()
            ->where('slug', $slug)
            ->firstOrFail();

        if (! $event->is_registration_open) {
            return redirect()->route('events.show', $event->slug)
                ->with('error', 'Registration for this event is currently closed.');
        }

        $validated = $request->validated();

        if ($event->registrations()->where('email', $validated['email'])->exists()) {
            return redirect()->route('events.show', $event->slug)
                ->withInput()
                ->with('error', "You have already registered for this event with {$validated['email']}. We look forward to seeing you!");
        }

        try {
            $event->registrations()->create($validated);
        } catch (QueryException) {
            return redirect()->route('events.show', $event->slug)
                ->withInput()
                ->with('error', "You have already registered for this event with {$validated['email']}. We look forward to seeing you!");
        }

        return redirect()->route('events.show', $event->slug)
            ->with('success', "Thank you for registering, {$validated['full_name']}! We have reserved your spot and look forward to welcoming you.");
    }
}
