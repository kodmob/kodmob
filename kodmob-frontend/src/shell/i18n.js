/**
 * Ortak kabuğun sözlüğü (6.0, K24; yönetim ve app): arayüz metinleri anahtarla yazılır. Türkçe ve İngilizce çatıyla
 * gelir (`src/shell/lang/tr.json`, `en.json`); iki dosyada aynı anahtarlar, kullanılan her anahtar ikisinde de olmalı:
 * derleme denetler, eksik çeviri derlemeyi durdurur (vite/ui-dictionary.js).
 *
 *   şablon:  <span x-t="shell.user.profile"></span>   <button x-t:aria-label="shell.menu">…</button>
 *   ifade:   :aria-label="$t('shell.notifications.unread', { count })"
 *   betik:   import { t } from '@/shell/i18n.js';  toast.info(t('shell.notifications.empty'));
 *
 * Değer düz metin ya da çoğul biçimleri (`{ "one": "…", "other": "…" }`; `count` parametresiyle seçilir,
 * Intl.PluralRules). `{ad}` parametreyle dolar. Değişken anahtar (`$t('x.' + ad)`) yazılmaz: derleme göremez; seçenekler
 * nesneyle yazılır (`$t({ a: 'x.a', b: 'x.b' }[ad])`).
 *
 * Dil kişinin seçimi (yönetimin kullanıcı menüsü; sunucuda `panel_language`). Açılışta son seçilen (bu tarayıcıda) ya da sitenin
 * varsayılan dili (Türkçe sitede tr, diğerlerinde en); oturum gelince kişinin dili farklıysa sözlük değişir, ekran
 * kendiliğinden güncellenir (Alpine eklentisi). Bilinmeyen anahtarın yerine anahtarın kendisi yazılır.
 *
 * Başka diller Sistem Ayarları › Panel dili ile içe aktarılır (frontend-lang.json; kodmob-core
 * Modules\System\PanelLanguage): çevirileri anahtarlıdır, çatının sözlüğünün (yoksa İngilizcenin) üstüne yazılır
 * (useImportedLanguage); çevrilmeyen anahtar İngilizce kalır.
 */
const BUILT_IN = {
    tr: () => import('./lang/tr.json'),
    en: () => import('./lang/en.json'),
};
const STORE = 'km_ui_lang';
const IMPORTED = 'km_ui_lang_strings';
const PLURAL = new Set(['zero', 'one', 'two', 'few', 'many', 'other']);

let current = { code: 'tr', dict: {} };
const listeners = new Set();

/** Çatıyla gelen arayüz dilleri. */
export const builtInLanguages = () => Object.keys(BUILT_IN);

/** Arayüzün şu anki dili. */
export const uiLanguage = () => current.code;

/** Çoğul biçimler nesnesi mi (`{ one, other }`): sözlükte yaprak sayılır. */
export const isPlural = (value) => Boolean(value) && typeof value === 'object' && !Array.isArray(value)
    && typeof value.other === 'string' && Object.keys(value).every((k) => PLURAL.has(k));

const lookup = (dict, key) => key.split('.').reduce((node, part) => (node == null ? undefined : node[part]), dict);

/** Sözlüğü kurar (testler ve içe aktarılan diller için de); dinleyenlere haber verir. */
export function useDictionary(code, dict) {
    current = { code, dict: dict && typeof dict === 'object' ? dict : {} };
    listeners.forEach((fn) => fn(code));
}

/** Dil değişince çağrılır; bırakmak için dönen işlevi çağırın. */
export function onLanguage(fn) {
    listeners.add(fn);
    return () => listeners.delete(fn);
}

/** Sözlükte bu anahtar var mı (ortak bileşenler: kabukta kabuğun, sitede sitenin sözlüğü; ui/confirm). */
export function has(key) {
    const value = lookup(current.dict, String(key));
    return typeof value === 'string' || isPlural(value);
}

/** Anahtarın bu dildeki metni; `{ad}` parametreyle, çoğul biçim `count` ile. */
export function t(key, params = {}) {
    let value = lookup(current.dict, String(key));
    if (isPlural(value)) {
        const count = Number(params.count ?? 0);
        value = value[new Intl.PluralRules(current.code).select(count)] ?? value.other;
    }
    if (typeof value !== 'string') {
        if (import.meta.env?.DEV) console.warn(`[arayüz] tanımsız anahtar: ${key} (${current.code})`);
        return String(key);
    }
    return value.replace(/\{(\w+)\}/g, (match, name) => (params[name] ?? match));
}

/** Açılıştaki dil: bu tarayıcıda son seçilen, yoksa sitenin varsayılan dilinden (Türkçe sitede tr, diğerlerinde en). */
export function initialLanguage() {
    try {
        const saved = globalThis.localStorage?.getItem(STORE);
        if (saved) return saved;
    } catch {
        // gizli pencere: saklanmaz
    }
    return globalThis.document?.documentElement?.dataset?.siteLocale === 'tr' ? 'tr' : 'en';
}

/** Seçilen dili bu tarayıcıda hatırlar (sonraki açılış doğrudan o dilde). */
export function rememberLanguage(code) {
    try {
        globalThis.localStorage?.setItem(STORE, code);
    } catch {
        // gizli pencere
    }
}

const RELOADED = 'km_ui_lang_reload';

/**
 * Oturumla gelen dil (kişinin seçimi): hatırlanır; açılıştaki dilden farklıysa sayfa bir kez yenilenir, çünkü
 * yüklenirken kurulan adlar (menü, sayfa adları; panel/meta.js) yeni dille kurulmalı. Yenilenecekse true döner.
 * Yenilemeden sonra yine farklıysa (sözlük inmedi) döngüye girmez: sözlük yerinde değişir.
 */
export function switchLanguage(code) {
    if (!code) return false;
    rememberLanguage(code);
    const session = globalThis.sessionStorage;
    if (code === current.code) {
        try {
            session?.removeItem(RELOADED);
        } catch {
            // gizli pencere
        }
        return false;
    }
    try {
        if (session && session.getItem(RELOADED) !== code) {
            session.setItem(RELOADED, code);
            globalThis.location.reload();
            return true;
        }
    } catch {
        // gizli pencere: yerinde değiştir
    }
    loadLanguage(code);
    return false;
}

/**
 * Dilin sözlüğünü yükleyip kurar: çatıyla gelen dil ya da (içe aktarılan dilde) İngilizce, üstüne bu tarayıcıda saklanan
 * çeviriler (useImportedLanguage). Sitede (`page: false`, ui/site-widgets.js) yalnızca çatının sözlüğü.
 */
export async function loadLanguage(code, { page = true } = {}) {
    const load = BUILT_IN[code] || BUILT_IN.en;
    try {
        const base = (await load()).default;
        useDictionary(code, page && code !== 'tr' ? mergeDictionary(base, savedStrings(code)) : base);
    } catch {
        // sözlük inmedi (bağlantı): anahtarlar görünür, sayfa yenilenince düzelir
    }
    // Sitede bileşen yüklenirken (ui/site-widgets.js) sayfanın dili değişmez.
    if (page && globalThis.document) document.documentElement.lang = code;
    return code;
}

/**
 * Sözlük ağaçlarını birleştirir: `over`'ın metinleri `base`'deki aynı anahtarın yerine (çoğul biçim nesnesi tek metindir).
 * Yalnızca `base`'de olan metinler değişir: dalın yerine metin, metnin yerine dal yazılmaz.
 */
export function mergeDictionary(base, over) {
    if (!over || typeof over !== 'object' || Array.isArray(over)) return base;
    const out = { ...base };
    for (const [key, value] of Object.entries(over)) {
        const below = out[key];
        const leaf = typeof below === 'string' || isPlural(below);
        if (leaf && (typeof value === 'string' || isPlural(value))) out[key] = value;
        else if (!leaf && below && typeof below === 'object' && value && typeof value === 'object' && !isPlural(value)) out[key] = mergeDictionary(below, value);
    }
    return out;
}

/** Bu tarayıcıda saklanan içe aktarılan dil (tek dil): `{ code, strings }`. */
function savedStrings(code) {
    try {
        const saved = JSON.parse(globalThis.localStorage?.getItem(IMPORTED) || 'null');
        return saved && saved.code === code && saved.strings && typeof saved.strings === 'object' ? saved.strings : null;
    } catch {
        return null;
    }
}

/**
 * İçe aktarılan dilin çevirileri (Sistem Ayarları › Panel dili): oturum açılınca sunucudan iner (`fetchStrings(code)`,
 * anahtar ağacı), bu tarayıcıda saklanır ve çatının sözlüğünün üstüne yazılır; sonraki açılış doğrudan çevrili çizilir.
 * Değişmediyse bir şey yapılmaz. Yüklenirken kurulan adlar (menü; panel/meta.js) yeni çeviriyi sonraki açılışta alır.
 * Türkçe kaynaktır, içe aktarılmaz.
 */
export async function useImportedLanguage(code, fetchStrings) {
    if (!code || code === 'tr') return false;
    let strings;
    try {
        strings = await fetchStrings(code);
    } catch {
        return false; // inmedi: saklanan kopya kalır
    }
    const fresh = strings && typeof strings === 'object' && Object.keys(strings).length ? strings : null;
    if (JSON.stringify(fresh) === JSON.stringify(savedStrings(code))) return false;
    try {
        if (fresh) globalThis.localStorage?.setItem(IMPORTED, JSON.stringify({ code, strings: fresh }));
        else globalThis.localStorage?.removeItem(IMPORTED);
    } catch {
        // gizli pencere ya da yer yok: yalnızca bu açılışta
        if (fresh) useDictionary(code, mergeDictionary(current.dict, fresh));
        return true;
    }
    await loadLanguage(code);
    return true;
}

/**
 * Alpine eklentisi: `x-t="anahtar"` (yazı), `x-t:öznitelik="anahtar"` (ör. aria-label, title, placeholder) ve ifadelerde
 * `$t(anahtar, parametreler)`. Dil değişince hepsi kendiliğinden yenilenir.
 */
export function i18nPlugin(Alpine) {
    const state = Alpine.reactive({ version: 0 });
    onLanguage(() => {
        state.version += 1;
    });
    const translate = (key, params) => {
        void state.version; // etkinin dile bağımlılığı
        return t(key, params);
    };
    Alpine.magic('t', () => translate);
    Alpine.directive('t', (el, { value, expression }, { effect }) => {
        effect(() => {
            const text = translate(expression);
            if (value) el.setAttribute(value, text);
            else el.textContent = text;
        });
    });
}
