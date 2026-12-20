/**
 * Modüllerin panel sayfaları (resmî ve topluluk; docs/modul-sozlesmesi-raporu.md, kodmob-core ExtensionAssetsController).
 * Panel açılırken (giriş dosyası, Alpine'dan önce) `GET /api/v1/extensions` okunur; sayfalar projenin sayfaları gibi
 * adres tablosuna, menüye, Tüm İşlemler'e ve tembel yüklemeye girer (project.js). Sayfa ilk açıldığında paketin hazır
 * ES modülü (`script`; dışa açtığı işlevler Alpine bileşeni olur) ve HTML şablonu (`template`)
 * indirilir; `style` varsa bir kez eklenir. Kabukta `x-km-runtime` (boot.js) yalnızca sayfa değişince çizer.
 *
 * Sayfa çatının iç dosyalarını değil panel SDK'sını içe aktarır (`/panel/sdk.js`; boot.js `window.kodmob`). Şablondaki
 * `<!--km:grid-->` tablonun, `<!--km:calendar-->` ay takviminin (kmCalendar), `<!--km:attachments-->` dosya eklerinin
 * (kmAttachments) işaretlemesiyle değişir; `uses: ["richtext"]` zengin metni (kmRichText) getirir; `tabs`
 * sekmeli adresleri (`/panel/bulten/aboneler`) tanıtır.
 * Okunamazsa (ağ, eski sunucu) panel paket sayfası olmadan açılır.
 *
 * Paketlerin içerik türleri (`types`; kodmob-tool.json `types`, profilin panel.js `TYPES` biçimi): projenin türleri
 * gibi menüye, adreslere ve düzenleyiciye girer (project.js); alanlar ve liste sunucudan (şema).
 *
 * Panelin her sayfasındaki parçalar (`shell`; kodmob-tool.json `panel_shell`): girişten sonra bir kez `loadShellParts()`
 * betiği (dışa açtığı işlevler Alpine bileşeni olur), üst bar parçasını (`topbar`) ve stili indirir; kök bileşen
 * (app.js) parçayı üst bardaki yuvaya koyar. Parça hangi sayfada olduğunu `km-page` olayından öğrenir.
 */
import { expandMarkers } from '../ui/markers.js';
import { addGuides } from '../shell/guide-registry.js';
import { withIcons } from '../shell/runtime-view.js';

// İkon çevirisi kabukla ortak (app de kullanır); testler buradan da alır.
export { withIcons };

let PAGES = [];
let SHELL = [];
let TYPES = {};
const TEMPLATES = new Map();
const STYLES = new Set();

const TIMEOUT = 4000;

/** Sayfa listesini doğrudan verir (Node testleri: paketlerin tanımından; tarayıcıda sunucu verir). */
export function useRuntimePages(pages, types = {}) {
    PAGES = pages;
    TYPES = types;
}

/** Yalnızca paketlerin içerik türleri: app aynı listeden alır (app/runtime-pages.js; içerik görünümleri iki yüzeyde, K72). */
export function useRuntimeTypes(types) {
    TYPES = types && typeof types === 'object' && !Array.isArray(types) ? types : {};
}

/** Sunucunun listesi (bir kez; panelin giriş dosyası bekler). */
export async function fetchRuntimePages() {
    if (typeof window === 'undefined' || typeof fetch !== 'function') return;
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), TIMEOUT);
    try {
        const res = await fetch('/api/v1/extensions', { headers: { Accept: 'application/json' }, signal: controller.signal });
        if (res.ok) {
            const body = await res.json();
            PAGES = body.pages || [];
            SHELL = body.shell || [];
            addGuides(body.guides);
            TYPES = body.types && typeof body.types === 'object' && !Array.isArray(body.types) ? body.types : {};
        }
    } catch {
        PAGES = [];
        SHELL = [];
        TYPES = {};
    } finally {
        clearTimeout(timer);
    }
}

/**
 * Paketlerin içerik türleri (ad → tanım), projenin tür biçiminde. `known`: projenin (profilin panel.js'i) ve çatının
 * türleri; aynı adlı paket türü alınmaz (proje özelleştirir).
 */
export function runtimeTypes(known = new Set()) {
    return Object.fromEntries(Object.entries(TYPES).filter(([name, t]) => !known.has(name) && t && typeof t === 'object')
        .map(([name, t]) => [name, { orderable: false, group: 'project', ...t, runtime: true }]));
}

/**
 * Sayfalar, projenin sayfa biçiminde (extension.js `projectPages`): `load` modülü ve şablonu birlikte indirir.
 * `known`: projenin (profilin panel.js'i) anahtarları; aynı anahtarlı modül sayfası alınmaz.
 */
export function runtimePages(known = new Set()) {
    return PAGES.filter((p) => !known.has(p.key)).map((p) => ({
        key: p.key, path: p.path, ...(p.en ? { en: p.en } : {}), label: p.label, icon: p.icon || 'package', section: p.section || 'content', can: p.can,
        guide: p.guide || '', hint: p.hint || '', tool: p.tool, group: 'project', runtime: true, tabs: p.tabs || null,
        ...(p.menu === false ? { menu: false } : {}),
        // App'te açılan sayfa (`surface: app`, K81): 4e'den beri yönetimin menüsünde yok, adresi app'e gider (K85).
        ...(p.surface === 'app' ? { surface: 'app', hidden: true } : {}),
        load: () => load(p),
    }));
}

async function load(page) {
    const { components, template } = await loadPageParts(page);
    TEMPLATES.set(page.key, template);
    return components;
}

/**
 * Paket sayfasının bileşenleri ve işaretleri genişlemiş şablonu (`{ components, template }`). App de kullanır: iş
 * sayfası (`surface: app`, 6.0 aşama 4d, K81) iki yüzeyde aynı dosyalarla açılır.
 */
export async function loadPageParts(page) {
    if (page.style && !STYLES.has(page.style)) {
        STYLES.add(page.style);
        document.head.append(Object.assign(document.createElement('link'), { rel: 'stylesheet', href: page.style }));
    }
    const uses = new Set(page.uses || []);
    const [module, grid, html, gridHtml, richtext, calendarHtml, attachmentsHtml] = await Promise.all([
        import(/* @vite-ignore */ page.script),
        // Tablo (kmGrid) her sayfada hazır; işaretlemesi şablondaki `<!--km:grid-->` yerine.
        import('../ui/grid/grid.js'),
        fetch(page.template).then((r) => (r.ok ? r.text() : Promise.reject(new Error(`Şablon indirilemedi: ${page.template}`)))),
        import('../ui/grid/grid.html?raw').then((m) => m.default),
        // Zengin metin düzenleyicisi büyük: yalnızca isteyen sayfaya (`uses: ["richtext"]`).
        uses.has('richtext') ? import('./richtext.js') : Promise.resolve({}),
        import('../ui/calendar/calendar.html?raw').then((m) => m.default),
        import('../ui/attachments/attachments.html?raw').then((m) => m.default),
    ]);
    // İş bileşenlerinin işaretleri (ısı haritası, sıralanabilir liste, günlük, renk; ui/work-ui.js) yalnızca şablonda varsa.
    const work = /<!--km:(?:heatmap|sortlist|log|color)-->/.test(html) ? await import('../ui/work-ui.js').then((m) => m.workMarkup()) : {};
    // İşaretler bileşenlerin işaretlemesiyle (sitede de aynı kural: ui/markers.js).
    const markup = expandMarkers(html, { grid: gridHtml, calendar: calendarHtml, attachments: attachmentsHtml, ...work });
    return { components: { ...grid, ...(richtext.kmRichText ? { kmRichText: richtext.kmRichText } : {}), ...module }, template: withIcons(markup) };
}

/**
 * Panelin her sayfasındaki parçalar: `[{ tool, components, topbar }]`. Biri indirilemezse (ağ, bozuk paket) atlanır,
 * panel onsuz çalışır.
 */
export async function loadShellParts(list = SHELL) {
    const parts = await Promise.all((Array.isArray(list) ? list : []).map(async (part) => {
        try {
            if (part.style && !STYLES.has(part.style)) {
                STYLES.add(part.style);
                document.head.append(Object.assign(document.createElement('link'), { rel: 'stylesheet', href: part.style }));
            }
            const [module, topbar] = await Promise.all([
                import(/* @vite-ignore */ part.script),
                part.topbar ? fetch(part.topbar).then((r) => (r.ok ? r.text() : '')) : Promise.resolve(''),
            ]);
            const components = Object.fromEntries(Object.entries(module).filter(([, value]) => typeof value === 'function'));
            return { tool: part.tool, components, topbar: topbar ? withIcons(topbar) : '' };
        } catch {
            return null;
        }
    }));
    return parts.filter(Boolean);
}

/** Görünüm derlemesiz bir paket sayfası mı. */
export const isRuntimeView = (view) => PAGES.some((p) => p.key === view);

/** Sayfanın şablonu (görünüm yüklenince hazır; index.njk `x-html`). */
export const runtimeTemplate = (view) => TEMPLATES.get(view) || '';

const FLASH = 'km_flash';

/**
 * Sunucudaki modül sayfaları ya da içerik türleri panelin açılışındakinden farklı mı (modül eklendi, kapandı, kuruldu,
 * kaldırıldı): menü, adresler ve yetkiler açılışta kurulduğu için panel yeniden açılmalı (Araç Pazarı `done`). Yalnızca
 * türü olan paket de (Oteller) sayılır.
 */
export async function runtimePagesChanged() {
    const sign = (pages, types) => JSON.stringify([
        pages.map((p) => [p.key, p.script, p.template]).sort(),
        Object.entries(types && typeof types === 'object' && !Array.isArray(types) ? types : {}).map(([name, t]) => [name, t?.slug]).sort(),
    ]);
    try {
        const res = await fetch('/api/v1/extensions', { headers: { Accept: 'application/json' } });
        if (!res.ok) return false;
        const body = await res.json();
        return sign(body.pages || [], body.types) !== sign(PAGES, TYPES);
    } catch {
        return false;
    }
}

/** Panel yeniden açıldıktan sonra gösterilecek başarı bildirimi (bir kez). */
export function flashAfterReload(message) {
    try {
        sessionStorage.setItem(FLASH, message);
    } catch {
        // Depolama kapalı: bildirim gösterilmez, işlem yine yapıldı.
    }
}

/** Açılışta bekleyen bildirim (boot.js gösterir). */
export function takeFlash() {
    try {
        const message = sessionStorage.getItem(FLASH);
        sessionStorage.removeItem(FLASH);
        return message;
    } catch {
        return null;
    }
}
