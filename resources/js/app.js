import Alpine from 'alpinejs';
import { inlineStyler } from './alpine/inline-styler';
import { galleryApp, publicLightbox } from './alpine/lightbox';

window.inlineStyler = inlineStyler;
window.galleryApp = galleryApp;
window.publicLightbox = publicLightbox;
window.Alpine = Alpine;

Alpine.start();
