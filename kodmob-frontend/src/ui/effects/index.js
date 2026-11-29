/**
 * Sayfa efektleri: kaydırınca belirme, parallax, özel imleç, sayfa geçişleri.
 * `app.js` Alpine başladıktan sonra bir kez çağırır (x-for içerikleri hazır olur).
 */
import { initReveal } from './reveal.js';
import { initParallax } from './parallax.js';
import { initCursor } from './cursor.js';
import { initPageTransitions } from './page-transitions.js';

// Profilin imleci (varsa): src/profiles/<ad>/effects/cursor.js, `initCursor` dışa aktarır; yoksa çatınınki.
const PROFILE_CURSOR = Object.values(import.meta.glob('@profile/effects/cursor.js', { eager: true }))[0];

export function initEffects() {
    initReveal();
    initParallax();
    (PROFILE_CURSOR?.initCursor ?? initCursor)();
    initPageTransitions();
}
