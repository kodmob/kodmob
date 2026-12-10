/**
 * İçerik görünümlerinin tembel yüklenmesi (6.0, K72): liste, kayıt düzenleyicisi, Medya (4c, K78) ve İşlemlerim (4f1) yönetimde ve
 * app'te aynı dosyalar, aynı şablonlar (pages/panel/_list.njk, _editor.njk, _media-library.njk). Görünüm adı → bileşenlerini döndüren yükleyici; Alpine'a kaydı
 * yüzey yapar (yönetimde views.js, app'te app/app.js).
 */

/** Modülün adı verilen dışa açımları: `{ ad: işlev }`. */
export const mod = (load, ...names) => () => load().then((m) => Object.fromEntries(names.map((name) => [name, m[name]])));
/** Birden çok yükleyiciyi birleştirir. */
export const all = (...loaders) => () => Promise.all(loaders.map((load) => load())).then((parts) => Object.assign({}, ...parts));

// Birden çok görünümün kullandığı tablo (Vite ortak dosyaya ayırır).
export const grid = mod(() => import('../ui/grid/grid.js'), 'kmGrid', 'dfGrid');

export const CONTENT_VIEWS = {
    list: all(grid, mod(() => import('./list.js'), 'kmList')),
    editor: all(mod(() => import('./editor.js'), 'kmEditor'), mod(() => import('./richtext.js'), 'kmRichText'), mod(() => import('./seo-box.js'), 'kmSeoBox')),
    media: mod(() => import('./media-page.js'), 'kmMediaPage'),
    // İşlemlerim (4f1, K89): app'te de; yüzeyi bileşen kendisi okur.
    history: all(grid, mod(() => import('./history.js'), 'kmHistory')),
    // Kılavuz (4f2, K90): app'te rehber listesi ve okuyucu; yönetim kendi `guide`'ını (tur da) views.js'te verir.
    guide: mod(() => import('../shell/guides.js'), 'kmGuides'),
    // Jarvis (4f3, K21, K92): iki yüzeyde aynı görünüm.
    jarvis: mod(() => import('./jarvis.js'), 'kmJarvis'),
};
