/**
 * Merhaba site sayfasının bileşeni (parça: merhaba.<dil>.html; tanımdaki `site.routes`). Hazır ES modülü: sitenin
 * betiğinden önce çalışır, bileşeni site SDK'sına bırakır; SDK'nın araçları (http, toast, fmt, lang) bileşenin içinde.
 */
import { component, lang } from '/sdk/site.js';

component('kmMerhabaPage', () => ({
    message: '',

    init() {
        this.message = lang() === 'tr' ? 'Merhaba! Modülün sayfası derlemesiz çalışıyor.' : 'Hello! The module page runs without a build.';
    },
}));
