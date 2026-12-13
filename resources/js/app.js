import Alpine from 'alpinejs';
import { galleryApp, publicLightbox } from './alpine/lightbox';

window.galleryApp = galleryApp;
window.publicLightbox = publicLightbox;
window.Alpine = Alpine;

Alpine.start();
