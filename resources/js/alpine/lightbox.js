export function galleryApp(allPhotos, initialAlbum, requiresServerNavigation = false, galleryIndexUrl = '/gallery') {
    return {
        allPhotos,
        currentAlbum: initialAlbum || 'all',
        requiresServerNavigation: Boolean(requiresServerNavigation),
        galleryIndexUrl,
        lightboxOpen: false,
        activePhotoIndex: 0,

        init() {
            this.$watch('lightboxOpen', (value) => {
                document.body.classList.toggle('overflow-hidden', Boolean(value));
            });
        },

        get filteredPhotos() {
            if (this.requiresServerNavigation || this.currentAlbum === 'all') {
                return this.allPhotos;
            }
            return this.allPhotos.filter((p) => p.album_slug === this.currentAlbum);
        },

        get currentPhoto() {
            if (this.filteredPhotos.length === 0) return null;
            return this.filteredPhotos[this.activePhotoIndex] || null;
        },

        setAlbum(slug) {
            if (this.requiresServerNavigation && slug !== this.currentAlbum) {
                const target = slug === 'all'
                    ? `${this.galleryIndexUrl}#photo-gallery`
                    : `${this.galleryIndexUrl}?collection=${encodeURIComponent(slug)}#photo-gallery`;
                window.location.assign(target);
                return;
            }
            this.currentAlbum = slug;
            this.activePhotoIndex = 0;
        },

        openLightboxByPhotoId(photoId) {
            const idx = this.filteredPhotos.findIndex((p) => p.id === photoId);
            if (idx !== -1) {
                this.activePhotoIndex = idx;
                this.lightboxOpen = true;
            }
        },

        openLightbox(index) {
            this.activePhotoIndex = index;
            this.lightboxOpen = true;
        },

        closeLightbox() {
            this.lightboxOpen = false;
        },

        nextPhoto() {
            if (this.filteredPhotos.length === 0) return;
            this.activePhotoIndex = (this.activePhotoIndex + 1) % this.filteredPhotos.length;
        },

        prevPhoto() {
            if (this.filteredPhotos.length === 0) return;
            this.activePhotoIndex = (this.activePhotoIndex - 1 + this.filteredPhotos.length) % this.filteredPhotos.length;
        },
    };
}

export function publicLightbox(photos = []) {
    return {
        lightboxOpen: false,
        activePhotoIndex: 0,
        photos,

        init() {
            this.$watch('lightboxOpen', (value) => {
                document.body.classList.toggle('overflow-hidden', Boolean(value));
            });
        },

        openLightbox(index) {
            this.activePhotoIndex = index;
            this.lightboxOpen = true;
        },

        closeLightbox() {
            this.lightboxOpen = false;
        },

        nextPhoto() {
            if (this.photos.length > 0) {
                this.activePhotoIndex = (this.activePhotoIndex + 1) % this.photos.length;
            }
        },

        prevPhoto() {
            if (this.photos.length > 0) {
                this.activePhotoIndex = (this.activePhotoIndex - 1 + this.photos.length) % this.photos.length;
            }
        },

        get currentPhoto() {
            return this.photos[this.activePhotoIndex] || null;
        },
    };
}
