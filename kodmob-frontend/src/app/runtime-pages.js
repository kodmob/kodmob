/**
 * Paketlerin app sayfaları (6.0, K63; tanımın `app`'i, kodmob-core ToolManifest): app açılırken (pages/app/main.js,
 * Alpine'dan önce) `GET /api/v1/extensions`'ın `app`'i okunur; sayfalar app'in adres tablosuna (routes.js
 * `addPages`) ve menüsüne (meta.js) girer. Sayfa ilk açıldığında paketin hazır ES modülü (`script`; dışa açtığı
 * işlevler Alpine bileşeni olur) ve dilin şablonu (`template.tr` / `template.en`) indirilir; `style` varsa bir kez
 * eklenir. Kabukta `x-km-runtime` (shell/runtime-view.js) yalnızca sayfa değişince çizer.
 *
 * Sayfa çatının iç dosyalarını değil SDK'yı içe aktarır (`/panel/sdk.js`; app/boot.js `window.kodmob`, yönetimdekiyle
 * aynı sürüm). Koşul (`can`) menüyü süzer: boş herkes, `verified` e-postası ya da telefonu doğrulanmış kişi, öbürü yetki
 * adı; verinin korunması paketin uçlarında. Liste okunamazsa (ağ, eski sunucu) app paket sayfası olmadan açılır.
 *
 * İş sayfaları (6.0 aşama 4d, K81): paketin yönetim sayfası `surface: app` ise app'te de açılır: aynı betik ve şablon
 * (yönetimin yükleyicisi: tablo, takvim, ekler), adres `path` / `en`'den (`talepler/:id?` → `/app/talepler/12`),
 * bölümü `section` (Gelenler, İş), koşulu sayfanın yetkisi.
 */
import { componentsOf, withIcons } from '../shell/runtime-view.js';
import { addGuides } from '../shell/guide-registry.js';
import { loadPageParts, useRuntimeTypes } from '../panel/runtime-pages.js';

let PAGES = [];
let SHELL = [];
/** Paketlerin yalnızca yönetimdeki sayfaları: anahtar → { tr, en, param } (app'ten oraya bağlantı; ör. Harita araçları). */
let MANAGE = new Map();
const TEMPLATES = new Map();
const STYLES = new Set();

const TIMEOUT = 4000;

/** Yönetim sayfasının yolu: parça ve parametre (`talepler/:id?` → `['talepler', 'id']`). */
function splitPath(path) {
    const [segment, ...rest] = String(path || '').split('/:');
    return [segment, rest.length ? rest[0].replace(/\?$/, '') : null];
}

/** Yönetimin iş sayfası, app'in sayfa biçiminde (`panel` kaynak tanım; yükleme yönetiminkiyle). */
export function workPage(p) {
    const [tr, param] = splitPath(p.path);
    const [en] = splitPath(p.en || p.path);
    return {
        key: p.key, path: { tr, en }, param, label: { tr: p.label }, icon: p.icon || 'package', section: p.section || p.key,
        can: p.can || '', tool: p.tool, panel: p, ...(p.menu === false ? { menu: false } : {}),
    };
}

/** Sayfa listesini doğrudan verir (Node testleri; tarayıcıda sunucu verir). `work`: yönetimin `surface: app` sayfaları. */
export function useAppPages(pages, work = []) {
    const all = Array.isArray(work) ? work : [];
    PAGES = [...(Array.isArray(pages) ? pages : []), ...all.filter((p) => p?.surface === 'app').map(workPage)];
    MANAGE = new Map(all.filter((p) => p?.key && p.path && p.surface !== 'app').map((p) => {
        const [tr, param] = splitPath(p.path);
        return [p.key, { tr, en: splitPath(p.en || p.path)[0], param }];
    }));
}

/** Paketin yönetimdeki sayfası (app'te karşılığı yoksa; yoksa undefined). */
export const managePage = (key) => MANAGE.get(key);

/** Sunucunun listesi (bir kez; app'in giriş dosyası bekler). */
export async function fetchAppPages() {
    if (typeof window === 'undefined' || typeof fetch !== 'function') return;
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), TIMEOUT);
    try {
        const res = await fetch('/api/v1/extensions', { headers: { Accept: 'application/json' }, signal: controller.signal });
        if (res.ok) {
            const body = await res.json();
            useAppPages(body.app, body.pages);
            addGuides(body.guides);
            // Paketlerin her sayfadaki parçaları (`panel_shell`; ör. Birlikte çalışma): yönetime girebilene (K86).
            SHELL = Array.isArray(body.shell) ? body.shell : [];
            // Paketlerin içerik türleri (Mağaza'nın ürünleri gibi): app'in içerik görünümleri de bilsin (4b, K72).
            useRuntimeTypes(body.types);
        }
    } catch {
        PAGES = [];
    } finally {
        clearTimeout(timer);
    }
}

/** Paketlerin sayfaları (sunucunun sırasıyla). */
export const appPages = () => PAGES;

/** Paketlerin her sayfadaki parçaları (`/extensions` `shell`; yükleyici yönetiminki: panel/runtime-pages.js). */
export const appShellParts = () => SHELL;

/** Görünüm bir paketin sayfası mı. */
export const isAppRuntime = (view) => PAGES.some((p) => p.key === view);

/** Sayfanın koşulu kişiye uyuyor mu (`me`: `/auth/me`; `app_pages`: paketin kişiye göre koşulu, 5c). */
export function allowedFor(page, me) {
    if (me?.app_pages && me.app_pages[page?.key] === false) return false;
    const can = page?.can || '';
    if (!can) return true;
    if (!me) return false;
    if (can === 'verified') return !!(me.email_verified || me.phone_verified);
    return Array.isArray(me.capabilities) && me.capabilities.includes(can);
}

/** Sayfanın modülünü ve şablonunu indirir; bileşenleri döndürür (kabuk Alpine'a kaydeder). */
export async function loadAppPage(view, lang = 'tr') {
    const page = PAGES.find((p) => p.key === view);
    if (!page) return {};
    if (page.panel) {
        const { components, template } = await loadPageParts(page.panel);
        TEMPLATES.set(view, template);
        return components;
    }
    if (page.style && !STYLES.has(page.style)) {
        STYLES.add(page.style);
        document.head.append(Object.assign(document.createElement('link'), { rel: 'stylesheet', href: page.style }));
    }
    const template = (page.template && (page.template[lang] || page.template.tr)) || '';
    const [module, html] = await Promise.all([
        import(/* @vite-ignore */ page.script),
        fetch(template).then((r) => (r.ok ? r.text() : Promise.reject(new Error(`Şablon indirilemedi: ${template}`)))),
    ]);
    TEMPLATES.set(view, withIcons(html));
    return componentsOf(module);
}

/** Sayfanın şablonu (görünüm yüklenince hazır). */
export const appTemplate = (view) => TEMPLATES.get(view) || '';
