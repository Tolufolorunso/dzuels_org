@props([
    'badgeText' => null,
    'countExpression' => 'photos.length',
    'showAlbumMeta' => false,
])

<div x-show="lightboxOpen"
     x-cloak
     x-transition:enter="transition ease-out duration-200"
     x-transition:enter-start="opacity-0"
     x-transition:enter-end="opacity-100"
     x-transition:leave="transition ease-in duration-150"
     x-transition:leave-start="opacity-100"
     x-transition:leave-end="opacity-0"
     @keydown.escape.window="if (lightboxOpen) closeLightbox()"
     @keydown.arrow-left.window="if (lightboxOpen) prevPhoto()"
     @keydown.arrow-right.window="if (lightboxOpen) nextPhoto()"
     class="fixed inset-0 z-50 bg-black/95 backdrop-blur-md flex flex-col justify-between p-4 sm:p-6 select-none"
     aria-modal="true"
     aria-label="Photo lightbox"
     role="dialog">

    {{-- Top Controls Bar --}}
    <div class="flex items-center justify-between text-white z-10">
        <div class="flex items-center gap-2">
            @if ($showAlbumMeta)
                <span class="px-3 py-1 rounded-full text-xs font-bold bg-white/10 backdrop-blur-xs text-[var(--accent-cream)] border border-white/10"
                      x-text="currentPhoto ? currentPhoto.album_title : ''">
                </span>
                <template x-if="currentPhoto && currentPhoto.year">
                    <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-maroon text-white"
                          x-text="currentPhoto.year">
                    </span>
                </template>
            @else
                <span class="px-3 py-1 rounded-full text-xs font-bold bg-white/10 backdrop-blur-xs text-[var(--accent-cream)] border border-white/10">
                    {{ $badgeText }}
                </span>
            @endif
            <span class="text-xs text-stone-400 ml-2">
                Photo <strong class="text-white" x-text="activePhotoIndex + 1"></strong> of <strong class="text-white" x-text="{{ $countExpression }}"></strong>
            </span>
        </div>

        <button type="button"
                @click="closeLightbox()"
                class="p-2 rounded-full bg-white/10 hover:bg-white/20 text-stone-300 hover:text-white transition-colors cursor-pointer"
                aria-label="Close lightbox"
                title="Close (Esc)">
            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>
    </div>

    {{-- Center Photo Container with Navigation Arrows --}}
    <div class="relative flex-1 flex items-center justify-center my-4 overflow-hidden"
         @click.self="closeLightbox()">
        <button type="button"
                @click="prevPhoto()"
                class="absolute left-2 sm:left-6 z-20 p-3 rounded-full bg-black/50 hover:bg-black/80 text-white transition-all hover:scale-110 cursor-pointer border border-white/10"
                aria-label="Previous photo"
                title="Previous Photo (Left Arrow)">
            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
            </svg>
        </button>

        <template x-if="currentPhoto">
            <img :src="currentPhoto.url"
                 :alt="currentPhoto.alt || currentPhoto.caption"
                 class="{{ $showAlbumMeta ? 'max-h-[78vh] w-auto max-w-full object-contain rounded-xl shadow-2xl transition-all duration-300' : 'max-h-[75vh] max-w-full object-contain rounded-lg shadow-2xl transition-all duration-300' }}">
        </template>

        <button type="button"
                @click="nextPhoto()"
                class="absolute right-2 sm:right-6 z-20 p-3 rounded-full bg-black/50 hover:bg-black/80 text-white transition-all hover:scale-110 cursor-pointer border border-white/10"
                aria-label="Next photo"
                title="Next Photo (Right Arrow)">
            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
            </svg>
        </button>
    </div>

    {{-- Bottom Caption Bar --}}
    @if ($showAlbumMeta)
        <div class="text-center text-white z-10 max-w-3xl mx-auto px-4">
            <p class="text-sm font-semibold text-stone-100" x-text="currentPhoto ? (currentPhoto.display_label || currentPhoto.caption || currentPhoto.alt) : ''"></p>
            <p class="text-xs text-stone-400 mt-1">
                <span x-text="currentPhoto ? currentPhoto.album_kicker : ''"></span>
                <template x-if="currentPhoto && currentPhoto.year">
                    <span> &bull; <span x-text="currentPhoto.year"></span></span>
                </template>
                <span> &bull; Use &larr; and &rarr; keys to navigate, Esc to close</span>
            </p>
        </div>
    @else
        <div class="text-center text-white z-10 max-w-2xl mx-auto px-4">
            <p class="text-sm font-medium text-stone-200 line-clamp-2"
               x-text="currentPhoto ? currentPhoto.caption : ''">
            </p>
        </div>
    @endif
</div>
