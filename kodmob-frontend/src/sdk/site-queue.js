/**
 * Site SDK'sının (public/sdk/site.js) sitedeki karşılığı (app.js `startPage` çağırır, her sayfada): araçlar
 * `globalThis.kodmobSite`'a konur, modülün betiğinin kuyruğa bıraktığı Alpine bileşenleri döner. Modülün sayfa betiği
 * sitenin betiğinden önce çalışır (`component()` kuyruğa); blok betiği blok başlatılırken (araçlar o anda hazır).
 *
 * Modülün istemci metinleri sayfaya JSON olarak gelir (kodmob-core ModulePages: `<script type="application/json"
 * data-km-strings="<modül>">`, modülün `i18n/<dil>.json` `client`'ı); `t()` önce onlara, sonra temanın metinlerine bakar.
 */
import { http } from '@/services/http.js';
import { fmt } from '@/domain/format.js';
import { fieldErrors } from '@/domain/errors.js';
import { fromMinor, toMinor } from '@/domain/money.js';
import { toast } from '@/ui/toast.js';
import { lang, alternates, intlLocale, t as themeT } from '@/i18n/client.js';
import { pushPermission, subscribePush, unsubscribePush } from '@/services/sw.js';
import { modelContext, registerTool } from '@/services/webmcp.js';
import { localSource } from '@/ui/grid/local-source.js';
import { widgetLoader } from '@/ui/markers.js';

export const QUEUE = '__kodmobSiteComponents';

/** SDK sürümü: araç eklenebilir; kaldırma ya da imza değişikliği sürümü artırır (public/sdk/site.js aynı). */
export const VERSION = 1;

let moduleStrings = null;

/** Sayfadaki modüllerin istemci metinleri (birleşik). */
function strings() {
    if (moduleStrings) return moduleStrings;
    moduleStrings = {};
    document.querySelectorAll('script[type="application/json"][data-km-strings]').forEach((node) => {
        try {
            merge(moduleStrings, JSON.parse(node.textContent || '{}'));
        } catch {
            // Bozuk blok: o modülün metni yok sayılır (anahtar görünür).
        }
    });
    return moduleStrings;
}

function merge(target, source) {
    for (const [key, value] of Object.entries(source || {})) {
        if (value && typeof value === 'object' && !Array.isArray(value)) merge((target[key] ||= {}), value);
        else target[key] = value;
    }
}

/** Metin: modüllerin sözlüğünde, yoksa temanınkinde; `{ad}` yer tutucuları doldurulur. */
export function t(key, params = {}) {
    const value = key.split('.').reduce((node, part) => (node == null ? undefined : node[part]), strings());
    if (typeof value !== 'string') return value ?? themeT(key, params);
    return value.replace(/\{(\w+)\}/g, (match, name) => (params[name] ?? match));
}

/**
 * Sunucudan gelen parçadaki ikon başvuruları (`#i-ad`, Alpine ifadelerindeki `'#i-' + …` dahil): derlenmiş sitede ikon
 * seti ayrı dosyadadır (`<html data-icons>`, vite/plugins.js iconSprite), derlemeden geçmeyen parça onu bilmez.
 */
export function withIcons(html, sprite) {
    return sprite ? html.replace(/(["'`])#i-/g, `$1${sprite}#i-`) : html;
}

/** Sonradan gelen parçanın metinleri (mount): sayfadakilerle birleşir. */
export function addStrings(source) {
    if (source && typeof source === 'object') merge(strings(), source);
}

/**
 * Parçada tablo / takvim / grafik varsa (panelin işaretlemesi: `<!--km:grid-->`, `kmChart(…)`) bileşenler ve stilleri
 * bir kez iner (ui/site-widgets.js), Alpine'a kaydolur, işaretler açılır. Yoksa hiçbir şey inmez.
 */
const withWidgets = widgetLoader(() => import('@/ui/site-widgets.js'));

/**
 * Parçayı öğeye yerleştirir (SDK `mount`): metinler, stil (bir kez), betik (bileşenlerini `define` ile kaydeder),
 * panel bileşenleri (işaret varsa), sonra HTML. Önceki içerik Alpine'dan sökülür, yenisi başlatılır.
 */
async function mountPart(Alpine, element, part) {
    if (!element || !part || typeof part.html !== 'string') throw new TypeError('mount(öğe, { html })');
    const html = await withWidgets(Alpine, part.html);
    addStrings(part.strings);
    if (part.style && ![...document.querySelectorAll('link[data-km-part]')].some((l) => l.dataset.kmPart === part.style)) {
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = part.style;
        link.dataset.kmPart = part.style;
        document.head.append(link);
    }
    if (part.script) await import(/* @vite-ignore */ part.script);
    [...element.children].forEach((child) => Alpine.destroyTree(child));
    Alpine.mutateDom(() => {
        element.innerHTML = withIcons(html, document.documentElement.dataset.icons || '');
    });
    [...element.children].forEach((child) => Alpine.initTree(child));
}

/** Araçları kurar; kuyruktaki bileşenler (ad → işlev). `Alpine`: sonradan kayıt ve parça yerleştirme için. */
export function installSiteSdk(Alpine = null) {
    globalThis.kodmobSite ||= Object.freeze({
        VERSION, http, fmt, toast, lang, alternates, intlLocale, t, fieldErrors, fromMinor, toMinor, localSource,
        push: Object.freeze({ permission: pushPermission, subscribe: subscribePush, unsubscribe: unsubscribePush }),
        webmcp: Object.freeze({ register: registerTool, supported: () => !!modelContext() }),
        // Harita (1.6): Leaflet ve altlık ilk çağrıda iner (site-map.js).
        map: (element, options) => import('./site-map.js').then((m) => m.mountMap(element, options)),
        // Adres seçici (1.7): il › ilçe › mahalle › cadde / sokak; ilk çağrıda iner (ui/address/address.js).
        address: (element, options) => import('@/ui/address/address.js').then((m) => m.mountAddress(element, options)),
        ...(Alpine ? {
            define: (name, factory) => Alpine.data(name, factory),
            mount: (element, part) => mountPart(Alpine, element, part),
        } : {}),
    });
    const out = {};
    for (const item of globalThis[QUEUE] || []) {
        if (Array.isArray(item) && typeof item[0] === 'string' && typeof item[1] === 'function') out[item[0]] = item[1];
    }
    return out;
}
