/**
 * Çok dilli sayfa kabukları (Nunjucks + Vite).
 *
 * Profilin routes.config.js'indeki (ve çatının) her rota, her dil için ayrı bir HTML olarak üretilir. Adres =
 * dil öneki + yol (varsayılan dil öneksiz): `/projeler/` → dist/_pages/tr/projeler/index.html,
 * `/en/projects/` → dist/_pages/en/projects/index.html (vite/site-urls.js). Sayfalarda içerik yoktur:
 * metinler, menüler ve sabit bölümler HTML'dedir; projeler, yazılar,
 * hizmetler, referanslar ve site bilgileri ziyaret anında gelir.
 *
 * Canlıda (Hostinger) her sayfa isteği api/render.php (kodmob-core/public/render.php)
 * üzerinden geçer: kabuğa `#km-data` (sayfanın verisi) gömülür, detay
 * sayfalarına SEO etiketleri eklenir. Bunun için derleme `km-manifest.json`
 * yazar (rotalar, kabuk dosyaları, başlık metinleri). Veri gömülmemişse
 * (geliştirme sunucusu) tarayıcı `GET /page-data` ile ister.
 *
 * Dinamik rotalar (`dynamic: 'project' | 'post'`) her dilde tek kabuk üretir:
 * `/projeler/:slug/` → dist/_pages/tr/projeler/__entry/index.html.
 *
 * Şablonda kullanılabilenler:
 *   t('nav.projects'), t('x', { name })   → çeviri (dizi/nesne de dönebilir)
 *   tx('home.hero.title')                  → panelden değiştirilebilen metin (yalnızca
 *                                            etiket içeriğinde; öznitelikte/JSON'da t())
 *   zone('home.main', 'Etiket')            → sayfa düzenleyicinin bölgesi: varsayılan blokları (profilin
 *                                            site.config.js `zones`) yazılır; sunucu yayındaki düzeni koyar
 *                                            (vite/blocks.js, km-blocks.json)
 *   url('projects')                        → geçerli dildeki adres (yoksa null)
 *   locale, localeInfo, locales, defaultLocale, page ({ name, path, dynamic, needs }), alternates,
 *   switcher, siteUrl, canonical
 */
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import nunjucks from 'nunjucks';
import { normalizePath } from 'vite';
import { panelManifest } from '../src/panel/routes.js';
import { pathFor as sitePath, entryOf, shellPath, localeProblems, updateHistory, withPrefix } from './site-urls.js';
import { CATEGORIES, ZONE_KEY, applyVariants, blockEntry, instanceOf, readBlocks, renderInstance, spriteIcons } from './blocks.js';
import { legalManifest } from './legal.js';
import { modulePathOf, moduleRoutePaths, siteNav } from './site-nav.js';

/** Dinamik rotanın kabuk adresindeki yer tutucu. */
const ENTRY = '__entry';


/**
 * Çok site: `overlay` = kodmob-frontend/sites/<anahtar> (KM_SITE). Alt sitenin derlemesi ana kaynağın üstüne:
 * `i18n/<dil>.json` sözlüğe derin birleşir, `templates/` aynı yoldaki şablonun yerine geçer
 * (ör. templates/shell/site-header.njk), `site.config.js` vite.config.js'te birleşir (`exclude`:
 * derlenmeyecek rotalar). Panel ve render.php'den geçmeyen rotalar (prefix: false) alt sitede üretilmez:
 * panel ortaktır. Adres geçmişi sitenin kendi klasöründe (url-history.json).
 */
export const deepMerge = (base, extra) => Object.fromEntries([...new Set([...Object.keys(base), ...Object.keys(extra)])].map((key) => {
    const [a, b] = [base[key], extra[key]];
    const objects = a && b && typeof a === 'object' && typeof b === 'object' && !Array.isArray(a) && !Array.isArray(b);
    return [key, objects ? deepMerge(a, b) : (b === undefined ? a : b)];
}));

export function i18nPages({ srcDir, routes: allRoutes, site = {}, locales, defaultLocale, cookie, siteUrl, indexable = false, overlay = null, profile, profileDir, panelPages = [], blockSources = [], iconsFile = null, legal = {} }) {
    const codes = Object.keys(locales);
    // Sözlük: çatınınki (kodmob-frontend/src/i18n: ortak bileşenlerin metinleri) + profilinki üstüne (+ alt sitenin katmanı).
    const i18nDir = path.join(srcDir, 'i18n');
    const profileI18n = path.join(profileDir, 'i18n');
    /**
     * Profil rotasının göreli betiği profilin klasöründen (çatının rotaları `/pages/…` ile mutlak). Yol kökten (src)
     * görelidir: profil src/profiles altında değilse de (KM_PROFILE_DIR; uçtan uca deneme profili) derleme çözer.
     */
    const profileBase = `/${path.relative(srcDir, profileDir).split(path.sep).join('/')}`;
    const scriptOf = (route) => (route.script.startsWith('/') ? route.script : `${profileBase}/${route.script}`);
    const exclude = new Set(site.exclude || []);
    const routes = overlay ? allRoutes.filter((r) => r.prefix !== false && !exclude.has(r.name)) : allRoutes;
    const routeByName = new Map(routes.map((r) => [r.name, r]));
    let dicts = {};
    let isDev = false;
    let includeDev = false;
    let pages = [];
    let pagesByUrl = new Map();
    let pagesByFile = new Map();
    /** tx() ile basılan anahtarlar → kullanıldığı rotalar (manifest'e yazılır). */
    const editable = new Map();
    /** Metnin kendi sayfasındaki sırası (panelde sayfadaki sırayla listelenir). */
    const editableOrder = new Map();
    /** zone() ile açılan bölgeler → { label, routes } ve rotanın bölgeleri (sayfadaki sırayla): km-blocks.json. */
    const zoneUse = new Map();
    const routeZones = new Map();
    /** Bölgelerin varsayılan blokları (profilin `zones`'u; her dilde çözülmüş örnekler), bir kez kurulur. */
    const zoneDefaultsCache = new Map();
    // Şablonun verdiği ilk bloklar (profil `zones`'unda yoksa).
    const zoneFallbacks = new Map();
    /** Bloklar (vite/blocks.js): çatı, profil (aynı adla çatınınkinin yerine geçer), araç paketleri. */
    let blocks = {};

    function loadBlocks() {
        blocks = {};
        for (const { dir, source } of blockSources) {
            for (const [name, block] of Object.entries(readBlocks(dir, source))) {
                if (blocks[name] && source !== 'profile') throw new Error(`[blok] ${name} iki kez: ${blocks[name].source} ve ${source}`);
                blocks[name] = block;
            }
        }
        // Profilin blok görünümleri (çatının bloğuna seçenek; stil profilin site.css'inde).
        const variants = path.join(profileDir, 'block-variants.json');
        if (fs.existsSync(variants)) applyVariants(blocks, JSON.parse(fs.readFileSync(variants, 'utf-8')), `${profile}/block-variants.json`);
        zoneDefaultsCache.clear();
    }

    // ------------------------------------------------------------ sözlük
    function loadDicts() {
        const read = (file) => (fs.existsSync(file) ? JSON.parse(fs.readFileSync(file, 'utf-8')) : {});
        dicts = Object.fromEntries(codes.map((code) => {
            const base = deepMerge(read(path.join(i18nDir, `${code}.json`)), read(path.join(profileI18n, `${code}.json`)));
            return [code, overlay ? deepMerge(base, read(path.join(overlay, 'i18n', `${code}.json`))) : base];
        }));
    }

    function leafKeys(obj, prefix = '') {
        return Object.entries(obj).flatMap(([key, value]) => {
            const full = prefix ? `${prefix}.${key}` : key;
            return value && typeof value === 'object' && !Array.isArray(value) ? leafKeys(value, full) : [full];
        });
    }

    /** Varsayılan dildeki her anahtar diğer dillerde de olmalı (ve tersi). */
    function translationProblems() {
        const base = new Set(leafKeys(dicts[defaultLocale]));
        return codes.filter((c) => c !== defaultLocale).flatMap((code) => {
            const keys = new Set(leafKeys(dicts[code]));
            return [
                ...[...base].filter((k) => !keys.has(k)).map((k) => `${code}.json: eksik "${k}"`),
                ...[...keys].filter((k) => !base.has(k)).map((k) => `${code}.json: fazla "${k}" (${defaultLocale}.json'da yok)`),
            ];
        });
    }

    const lookup = (dict, key) => key.split('.').reduce((node, part) => (node == null ? undefined : node[part]), dict);
    const interpolate = (text, params) => text.replace(/\{(\w+)\}/g, (match, name) => (params[name] ?? match));

    function translator(locale) {
        return (key, params = {}) => {
            let value = lookup(dicts[locale], key);
            if (value === undefined) value = lookup(dicts[defaultLocale], key);
            if (value === undefined) {
                const message = `[i18n] tanımsız anahtar: ${key} (${locale})`;
                if (!isDev) throw new Error(message);
                console.warn(message);
                return `⟦${key}⟧`;
            }
            return typeof value === 'string' ? interpolate(value, params) : value;
        };
    }

    // ------------------------------------------------------------ rotalar
    /** Rotanın dildeki adresi; dinamik rotada `:slug` verilmezse kalıp döner. */
    function pathFor(route, locale, params = null) {
        return sitePath(route, locale, locales, params);
    }

    /**
     * Rotanın `list`'i manifest'te: `type` (içerik türü ya da `posts`), `perPage`, `terms` (kategori alanı; `/ilanlar/meyve/`),
     * `facets` (sayımı verilecek filtre alanları), `page` (adresteki sayfa sözcüğü: rotada dil → sözcük, yoksa `pager.segment`).
     */
    function listOf(list, locale) {
        const word = (typeof list.page === 'object' && list.page?.[locale]) || translator(locale)('pager.segment');
        if (!/^[a-z0-9-]+$/.test(word)) throw new Error(`[routes] list.page "${word}" (${locale}): küçük harf, rakam ve tire`);
        return {
            type: list.type,
            perPage: Math.max(1, Math.min(100, Number(list.perPage) || 24)),
            ...(list.terms ? { terms: list.terms } : {}),
            ...(list.facets?.length ? { facets: list.facets } : {}),
            page: word,
        };
    }

    /** Dilin ana sayfası (`/`, `/en/`). */
    const homeOf = (locale) => withPrefix(locales[locale]?.prefix || '', '/');
    // Modüllerin site sayfaları (paketin kodmob-tool.json `site.routes`'u, ör. Teklif hesaplayıcı, Hesabım): derlemenin
    // rotaları arasında değiller, sunucu ekler. Menü, şablonun url()'si ve blokların `route:` bağlantısı profilde o adda
    // rota yoksa adresi buradan alır; modül kapalıysa sunucu 404 verir.
    const core = path.resolve(srcDir, '../../kodmob-core');
    const moduleRoutes = moduleRoutePaths([path.join(core, 'app', 'Modules'), process.env.KODMOB_EXTENSIONS || path.join(core, 'extensions')]);
    const modulePath = (name, locale, params = {}) => modulePathOf(moduleRoutes, name, locale, locales[locale]?.prefix || '', params);
    // Önceden yüklenen yazı tipleri (shell/head.html): profilin site.config.js `fonts.preload`'u, yoksa çatınınki.
    // Temanın kendi yazı tipi varsa çatınınki boşuna inmesin; panel her zaman çatının yazı tipiyle.
    const FRAMEWORK_FONTS = ['/assets/fonts/GoogleSansFlex-Variable.woff2'];
    const siteFonts = site.fonts?.preload === undefined ? FRAMEWORK_FONTS : [].concat(site.fonts.preload).map(String);
    for (const font of siteFonts) {
        if (!/^\/[\w./-]+\.woff2$/.test(font)) throw new Error(`[site.config] fonts.preload kök-göreli .woff2 adresi olmalı: ${font}`);
    }
    // Panelin yoğunluğu (site.config.js `panel.density`; ui/theme/density.js, styles/panel/compact.css): `<html
    // data-density>`. Sık görünüm sistem yazı tipiyle çizilir: panelde çatının yazı tipi önden yüklenmez.
    const panelDensity = site.panel?.density ?? 'comfortable';
    if (!['comfortable', 'compact'].includes(panelDensity)) throw new Error(`[site.config] panel.density comfortable ya da compact olmalı: ${panelDensity}`);
    const fontPreloadFor = (route) => {
        if (route.name === 'panel') return panelDensity === 'compact' ? [] : FRAMEWORK_FONTS;
        return route.name === 'uiPanel' ? FRAMEWORK_FONTS : siteFonts;
    };
    const navFor = (locale) => siteNav(site, {
        locale,
        t: translator(locale),
        // Profilin rotası, yoksa modülün site sayfası (ör. bir paketin `site.routes`'u): adresi o dilde.
        routeHref: (name) => (routeByName.has(name) ? pathFor(routeByName.get(name), locale, {}) : modulePath(name, locale)),
        // Hesap çekirdekte (6.0, 3g5b): menünün bağlantıları app'e, giriş ve kayıt sayfalarına, herkese açık profile.
        appHref: (routeByName.has('app') && pathFor(routeByName.get('app'), locale)) || withPrefix(locales[locale]?.prefix || '', '/app/'),
        loginHref: (routeByName.has('authLogin') && pathFor(routeByName.get('authLogin'), locale)) || withPrefix(locales[locale]?.prefix || '', '/login/'),
        registerHref: (routeByName.has('authRegister') && pathFor(routeByName.get('authRegister'), locale)) || null,
        profileHref: (routeByName.has('profile') && pathFor(routeByName.get('profile'), locale)?.replace(':slug', '{slug}')) || null,
    });

    // ------------------------------------------------------------ bloklar ve bölgeler
    const blockContext = () => ({ codes, defaultLocale, translators: Object.fromEntries(codes.map((code) => [code, translator(code)])) });

    /**
     * Bölgenin varsayılan blokları: profilin site.config.js `zones[anahtar]` listesi, yoksa şablonun verdiği
     * (`zone('tour.sections', 'Etiket', ['entry-highlights', …])`) → örnekler (`d1`, `d2`…).
     */
    function zoneDefaults(key) {
        if (!zoneDefaultsCache.has(key)) {
            const list = (site.zones || {})[key] || zoneFallbacks.get(key) || [];
            zoneDefaultsCache.set(key, list.map((raw, i) => {
                const item = typeof raw === 'string' ? { type: raw } : raw;
                if (!blocks[item.type]) throw new Error(`[blok] site.config.js zones['${key}']: blok yok: ${item.type}`);
                return instanceOf(blocks[item.type], item, { id: `d${i + 1}`, ...blockContext() });
            }));
        }
        return zoneDefaultsCache.get(key);
    }

    /** Sunucunun blok kitaplığı (kodmob-core Site\Blocks\BlockLibrary): bloklar, bölgeler, düzenlenebilir sayfalar. */
    function blocksManifest() {
        const context = blockContext();
        // Sayfanın adı sitenin her dilinde (`names`; panel kişinin dilindekini gösterir: kodmob-core LayoutsController):
        // menüdeki kısa adı; kayıt sayfasında listesinin adı (`entry`: sunucu "· kayıt sayfası"nı panelin dilinde
        // ekler); yoksa başlığın ilk parçası. `label` varsayılan dilde, eksiksiz.
        const navOf = (code, key) => lookup(dicts[code], `nav.${key}`) ?? lookup(dicts[defaultLocale], `nav.${key}`);
        const entry = (route) => route.entry !== false && typeof navOf(defaultLocale, route.name) !== 'string' && Boolean(route.dynamic) && typeof navOf(defaultLocale, route.fallback) === 'string';
        const name = (route, code) => {
            if (typeof navOf(code, route.name) === 'string') return navOf(code, route.name);
            if (entry(route)) return navOf(code, route.fallback);
            const title = route.titleKey ? translator(code)(route.titleKey) : '';
            return typeof title === 'string' && title ? title.split(' · ')[0] : route.name;
        };
        const label = (route) => (route.last ? 'Blok sayfası' : entry(route) ? `${name(route, defaultLocale)} · kayıt sayfası` : name(route, defaultLocale));
        return {
            version: 1,
            built: new Date().toISOString(),
            categories: CATEGORIES,
            icons: spriteIcons(iconsFile),
            blocks: Object.fromEntries(Object.entries(blocks).map(([name, block]) => [name, blockEntry(name, block, context)])),
            zones: Object.fromEntries([...zoneUse].map(([key, use]) => [key, { label: use.label || key, routes: [...use.routes], blocks: zoneDefaults(key) }])),
            pages: routes.filter((r) => !r.dev && !r.shellOnly && r.prefix !== false).map((r) => ({
                name: r.name,
                label: label(r),
                ...(r.last ? {} : { names: Object.fromEntries(codes.map((code) => [code, name(r, code)])) }),
                ...(!r.last && entry(r) ? { entry: true } : {}),
                dynamic: r.dynamic || null,
                ...(r.module ? { module: r.module } : {}),
                // Blok sayfası: düzenleyicide sayfa listesinde değil, kayıtlarıyla (Blok sayfaları).
                ...(r.last ? { records: true } : {}),
                paths: Object.fromEntries(codes.map((code) => [code, pathFor(r, code)]).filter(([, p]) => p)),
                zones: routeZones.get(r.name) || [],
            })),
        };
    }

    function collectPages() {
        pages = routes
            .filter((route) => includeDev || !route.dev)
            .flatMap((route) => Object.keys(route.paths).map((locale) => {
                const urlPath = pathFor(route, locale, route.dynamic ? { slug: entryOf(route, ENTRY) } : {});
                // Kabuk adresten bağımsız yerde (_pages/<dil>/…): adres değişse de dosya yeri sabit.
                const file = normalizePath(path.join(srcDir, shellPath(route, locale, ENTRY)));
                return { route, locale, urlPath, file, name: `${route.name}-${locale}`.replace(/[^\w-]/g, '_') };
            }));
        pagesByUrl = new Map(pages.map((p) => [p.urlPath, p]));
        pagesByFile = new Map(pages.map((p) => [p.file, p]));
    }

    /** Geliştirme sunucusu: adres → sayfa (dinamik rotalar kalıpla eşlenir). */
    function pageForUrl(url) {
        if (pagesByUrl.has(url)) return pagesByUrl.get(url);
        return pages.find((p) => {
            if (!p.route.dynamic) return false;
            const pattern = pathFor(p.route, p.locale).replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
                // Çok parçalı adres (`deep`): /hizmet/il/ilce/.
                .replace(':slug', p.route.deep ? '[^/]+(?:/[^/]+)*' : '[^/]+');
            return new RegExp(`^${pattern}$`).test(url);
        });
    }

    // ------------------------------------------------------------ şablon
    function envFor(locale, routeName = '') {
        // Şablon arama sırası: alt sitenin katmanı → profil → çatı (kodmob-frontend/src).
        const dirs = [...(overlay && fs.existsSync(path.join(overlay, 'templates')) ? [path.join(overlay, 'templates')] : []), profileDir, srcDir];
        const env = new nunjucks.Environment(new nunjucks.FileSystemLoader(dirs, { noCache: isDev }), {
            autoescape: true,
            trimBlocks: true,
            lstripBlocks: true,
        });
        env.addGlobal('t', translator(locale));
        // Panelden değiştirilebilen metin: render.php işaretlerin arasını kayıtlı metinle değiştirir.
        env.addGlobal('tx', (key) => {
            const value = translator(locale)(key);
            if (typeof value !== 'string') throw new Error(`[i18n] tx() yalnızca metin alır: ${key}`);
            if (!editable.has(key)) editable.set(key, new Set());
            if (routeName) editable.get(key).add(routeName);
            if (routeName === key.split('.')[0] && !editableOrder.has(key)) editableOrder.set(key, editableOrder.size);
            return new nunjucks.runtime.SafeString(`<!--km:t ${key}-->${nunjucks.lib.escape(value)}<!--/km:t-->`);
        });
        // Sayfa düzenleyicinin bölgesi: varsayılan bloklar işaretlerin arasına; sunucu yayındaki düzenle değiştirir.
        env.addGlobal('zone', (key, label = '', defaults = null) => {
            if (!ZONE_KEY.test(key)) throw new Error(`[blok] bölge adı geçersiz: ${key} (ör. home.main)`);
            if (Array.isArray(defaults) && !zoneFallbacks.has(key)) zoneFallbacks.set(key, defaults);
            const use = zoneUse.get(key) || { label: '', routes: new Set() };
            if (label && !use.label) use.label = label;
            if (routeName) {
                use.routes.add(routeName);
                const list = routeZones.get(routeName) || [];
                if (!list.includes(key)) list.push(key);
                routeZones.set(routeName, list);
            }
            zoneUse.set(key, use);
            const href = (name) => (routeByName.has(name) ? pathFor(routeByName.get(name), locale, {}) : modulePath(name, locale));
            const html = zoneDefaults(key).map((instance) => renderInstance(blocks[instance.type], instance, locale, href)).join('');
            return new nunjucks.runtime.SafeString(`<!--km:zone ${key}-->${html}<!--/km:zone-->`);
        });
        // Profilde böyle bir rota var mı (çatının şablonu profilin rotasına, ör. blog'a, koşulsuz bağlanmasın).
        env.addGlobal('hasRoute', (name) => routeByName.has(name));
        env.addGlobal('url', (name, params = {}) => {
            const route = routeByName.get(name);
            // Alt sitede derlenmeyen rota (exclude, panel): bağlantı yok; şablon {% if url(...) %} ile gizler.
            if (!route && allRoutes.some((r) => r.name === name)) return null;
            if (route) return pathFor(route, locale, params);
            // Profilde yoksa modülün site sayfası (ör. Teklif hesaplayıcı paketinin `estimate`'i).
            const own = modulePath(name, locale, params);
            if (!own) throw new Error(`[i18n] tanımsız rota: ${name}`);
            return own;
        });
        // <script type="application/json|ld+json"> içine güvenli JSON (</script> kapanmasın).
        env.addFilter('json', (value) => new nunjucks.runtime.SafeString(JSON.stringify(value).replace(/</g, '\\u003c')));
        // ISO tarih → "5 Eylül 2026" (sayfanın dilinde; ör. yasal metinlerin güncelleme tarihi)
        env.addFilter('date', (value) => new Intl.DateTimeFormat(locales[locale].intl, { day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(value)));
        return env;
    }

    function organization(locale) {
        const t = translator(locale);
        const org = site.organization || {};
        return {
            '@context': 'https://schema.org',
            '@type': org.type || 'Organization',
            '@id': `${siteUrl}/#organization`,
            name: t('meta.siteName'),
            url: `${siteUrl}${homeOf(locale)}`,
            logo: `${siteUrl}/assets/favicon/favicon.svg`,
            description: t('meta.description'),
            ...(org.address ? { address: { '@type': 'PostalAddress', ...org.address } } : {}),
            ...(org.areaServed?.length ? { areaServed: org.areaServed } : {}),
        };
    }

    /**
     * Tarayıcıya giden sayfa bilgisi (#km-i18n): istemci metinleri, rota
     * adresleri (içerik bağlantıları tarayıcıda kurulur), etiket sözlükleri,
     * dil önerisi bandı ve arama dizininin sayfa kısmı.
     */
    function clientPayload(page, alternates) {
        const { locale } = page;
        const t = translator(locale);
        const patterns = {};
        for (const route of routes) {
            if (route.dynamic) patterns[route.name] = Object.fromEntries(codes.map((code) => [code, pathFor(route, code)]).filter(([, p]) => p));
        }
        const routeUrls = Object.fromEntries(routes.filter((r) => !r.dev).map((r) => [r.name, pathFor(r, locale)]).filter(([, p]) => p));
        return {
            locale,
            strings: lookup(dicts[locale], 'client') ?? {},
            routes: routeUrls,
            patterns,
            // Kayıt sayfaları: kayıt adı (rotanın `dynamic`'i: post, project…) → rota adı (patterns anahtarı).
            records: Object.fromEntries(routes.filter((r) => r.dynamic).reverse().map((r) => [r.dynamic, r.name])),
            // Etiket sözlükleri profilin vocab listesinden (ör. blogCategories, projectCategories) + okuma süresi.
            labels: {
                ...Object.fromEntries(Object.entries(site.vocab || {}).map(([name, key]) => [name, lookup(dicts[locale], key) ?? {}])),
                readTime: lookup(dicts[locale], 'blog.readTime') ?? '',
            },
            alternates: Object.fromEntries(alternates.map((a) => [a.locale, a.href])),
            banner: Object.fromEntries(codes.map((code) => [code, dicts[code].langBanner])),
            searchPages: (site.searchPages || ['home'])
                .filter((name) => routeByName.has(name) || modulePath(name, locale))
                .map((name) => ({ title: t(`nav.${name}`), url: routeByName.has(name) ? pathFor(routeByName.get(name), locale) : modulePath(name, locale) }))
                .filter((item) => item.url),
        };
    }

    async function render(page) {
        const { route, locale } = page;
        const t = translator(locale);
        const home = routeByName.get('home');
        const abs = (p) => `${siteUrl}${p}`;
        // Dinamik kabukta dil karşılıkları kayda göre değişir: tarayıcı ve render.php doldurur.
        const alternates = route.dynamic || route.noindex ? [] : Object.keys(route.paths)
            .map((code) => ({ locale: code, href: pathFor(route, code, {}), abs: abs(pathFor(route, code, {})) }));
        // Dil seçici: sayfanın o dildeki karşılığı yoksa rotanın yedeğine (ör. proje listesi), o da yoksa ana sayfaya.
        // Dizinlenmeyen sayfalar (404) diğer dillerin aynı sayfasına değil ana sayfasına gider; her dilde karşılığı olan
        // dizinlenmeyen sayfa (giriş sayfaları) `langSwitch: true` ile karşılığına.
        const fallback = route.fallback ? routeByName.get(route.fallback) : home;
        const switcher = codes.map((code) => ({
            locale: code,
            ...locales[code],
            // Modül kabuğunun adresi yok: betiksiz bağlantı ana sayfaya, betik sayfanın karşılığına götürür (`available`).
            href: (!route.dynamic && (!route.noindex || route.langSwitch) && !route.shellOnly && pathFor(route, code, {})) || pathFor(fallback, code) || pathFor(home, code),
            current: code === locale,
        }));
        const context = {
            // Projenin özel panel sayfaları (panel kabuğu şablonlarını içerir; profilin panel.js PAGES).
            panelPages,
            panelDensity,
            locale,
            localeInfo: locales[locale],
            locales,
            defaultLocale,
            page: { name: route.name, path: page.urlPath, script: scriptOf(route), dynamic: route.dynamic || null, needs: route.needs || [], shellOnly: !!route.shellOnly },
            title: route.titleKey ? t(route.titleKey) : t('meta.siteName'),
            description: route.descriptionKey ? t(route.descriptionKey) : t('meta.description'),
            siteUrl,
            canonical: abs(page.urlPath),
            alternates,
            switcher,
            robots: indexable && !route.noindex ? 'index, follow' : 'noindex, nofollow',
            year: new Date().getFullYear(),
            // Alt bilgideki "Kodmob Core ile geliştirildi" rozeti (ui/site/built-with.njk); profil `builtWith: false` ile kapatır.
            builtWith: site.builtWith !== false,
            fontPreload: fontPreloadFor(route),
            // Kullanıcı menüsü (ui/site/user-menu.njk) ve mobil alt menü (ui/site/bottom-nav.njk).
            ...navFor(locale),
            organization: organization(locale),
            clientPayload: clientPayload(page, alternates),
        };
        if (route.data) Object.assign(context, await route.data(locale));
        return envFor(locale, route.name).render(route.template, context);
    }

    // ------------------------------------------------------------ üretilen dosyalar
    /** render.php'nin rota tablosu (site kökünde km-manifest.json). */
    function manifest() {
        return {
            built: new Date().toISOString(),
            siteUrl,
            indexable,
            // Dil yapısı (karar A: build ile değişir). Sunucudaki dil kaydı önek ve varsayılanı buradan alır.
            default: defaultLocale,
            locales: Object.fromEntries(codes.map((code) => [code, {
                prefix: locales[code].prefix || '', label: locales[code].label, short: locales[code].short,
                intl: locales[code].intl, og: locales[code].og, dir: locales[code].dir || 'ltr', flag: locales[code].flag,
            }])),
            strings: Object.fromEntries(codes.map((code) => {
                const t = translator(code);
                // Modüle ya da profile bağlı metinler: profilde yoksa boş (ör. projeler türü olmayan site).
                const opt = (key) => (lookup(dicts[code], key) ?? lookup(dicts[defaultLocale], key) ?? '');
                return [code, {
                    siteName: t('meta.siteName'),
                    titleSuffix: t('meta.titleSuffix'),
                    // Logo yazısı (üst bar ve alt bilgi); sunucu panelde değiştirilmişse kabukta değiştirir.
                    brand: t('nav.brand'),
                    brandSub: t('nav.brandSub'),
                    home: t('nav.home'),
                    projects: opt('nav.projects'),
                    blog: opt('nav.blog'),
                    // Kayıt sayfalarının listesi (rotanın `fallback`'i) → menüdeki adı: kırıntı yolu, llms.txt.
                    lists: Object.fromEntries([...new Set(routes.filter((r) => r.dynamic).map((r) => r.fallback || 'home'))].map((name) => [name, opt(`nav.${name}`)])),
                    blogTitle: `${opt('nav.blog')} · ${t('meta.siteName')}`,
                    blogDescription: opt('blog.meta.description'),
                    // Sunucunun bastığı metinler (kodmob-core SiteManifest::string).
                    description: t('meta.description'),
                    toc: opt('post.toc'),
                    briefReplySubject: opt('brief.reply.subject'),
                    briefReplyBody: opt('brief.reply.body'),
                    // Üyenin kaydı: anlık bildirim başlıkları (kodmob-core MembersModule::tell).
                    memberApproved: opt('account.push.approved'),
                    memberRejected: opt('account.push.rejected'),
                    memberExpired: opt('account.push.expired'),
                }];
            })),
            // Sözlükler (site.config.js vocab): dil → anahtar → etiket. Sunucu panel seçeneklerini ve doğrulamayı buradan alır.
            vocab: Object.fromEntries(Object.entries(site.vocab || {}).map(([name, key]) => [name, Object.fromEntries(codes.map((code) => {
                const value = translator(code)(key);
                return [code, value && typeof value === 'object' ? value : {}];
            }))])),
            // Projenin profili (site.config.js `profile`): açık modüller ve içerik türleri (kodmob-core Modules, Types).
            ...(site.profile ? { profile: { name: profile, modules: site.profile.modules, contentTypes: site.profile.contentTypes, needs: site.profile.needs || [] } } : {}),
            // Panelin "Sayfa metinleri": anahtar → { on: [rotalar], tr, en, de } (sözlükteki hali; sayfadaki sırayla)
            texts: Object.fromEntries([...editable.keys()].sort((a, b) => (editableOrder.get(a) ?? Infinity) - (editableOrder.get(b) ?? Infinity)).map((key) => [key, {
                on: [...editable.get(key)],
                ...Object.fromEntries(codes.map((code) => [code, translator(code)(key)])),
            }])),
            // Modüllerin sayfa kabuğu, dil başına (pages/module; kodmob-core ModulePages).
            moduleShells: Object.fromEntries(pages.filter((p) => p.route.shellOnly && p.route.name === 'module').map((p) => [p.locale, path.posix.relative(normalizePath(srcDir), p.file)])),
            // Paketlerin yasal belgelerinin kabuğu, dil başına (vite/legal.js legalShellRoute; kodmob-core Site\Legal\LegalRoutes).
            legalShells: Object.fromEntries(pages.filter((p) => p.route.shellOnly && p.route.name === 'legalShell').map((p) => [p.locale, path.posix.relative(normalizePath(srcDir), p.file)])),
            routes: pages.filter((p) => !p.route.dev && !p.route.shellOnly && p.route.prefix !== false).map((p) => ({
                name: p.route.name,
                locale: p.locale,
                ...(p.route.dynamic ? { pattern: pathFor(p.route, p.locale), dynamic: p.route.dynamic, fallback: p.route.fallback || 'home' } : { path: p.urlPath }),
                // En son denenen kalıp (blok sayfaları `/:slug/`; kodmob-core Router::findLast).
                ...(p.route.last ? { last: true } : {}),
                // Çok parçalı adres (`/:slug/` → hizmet/il/ilçe; kodmob-core Router::routeRegex, Text::path).
                ...(p.route.deep ? { deep: true } : {}),
                // Tek sayfa (app, 6.0): kökün altındaki her adres bu kabuk (kodmob-core Router::find, render.php).
                ...(p.route.spa ? { spa: true } : {}),
                shell: path.posix.relative(normalizePath(srcDir), p.file),
                needs: p.route.needs || [],
                // Sayfalı liste (kodmob-core Router::listed, PageData): sayfa sözcüğü dilin sözlüğünden (`/ilanlar/sayfa/2/`).
                ...(p.route.list && !p.route.dynamic ? { list: listOf(p.route.list, p.locale) } : {}),
                // Rotanın ait olduğu isteğe bağlı modül: projede kapalıysa sayfa 404 (kodmob-core Renderer::moduleOff).
                ...(p.route.module ? { module: p.route.module } : {}),
                // Yasal belge (vite/legal.js; gövdesini sunucu yazar: Site\Legal\LegalSsr).
                ...(p.route.legal ? { legal: p.route.legal } : {}),
                sitemap: !p.route.dynamic && p.route.sitemap !== false,
                ...(p.route.name === 'notFound' ? { status: 404 } : {}),
            })),
            // Panel adresleri (src/panel/routes.js): kodmob-core PanelUrl bildirim, e-posta ve işlem kaydı bağlantılarını buradan üretir.
            panel: panelManifest(),
            // Eski adresler (profilin i18n/url-history.json): render.php 301 ile yenisine yönlendirir.
            legacy: history.legacy,
        };
    }

    // ------------------------------------------------------------ adres geçmişi
    const historyFile = overlay ? path.join(overlay, 'url-history.json') : path.join(profileI18n, 'url-history.json');
    let history = { legacy: { prefixes: {}, paths: [] } };

    /** Bugünkü adresler önceki build'inkilerle karşılaştırılır; değişenler legacy'ye girer. Dosyayı build yazar. */
    function refreshHistory(write) {
        const before = fs.existsSync(historyFile) ? JSON.parse(fs.readFileSync(historyFile, 'utf-8')) : null;
        const current = Object.fromEntries(pages.filter((p) => !p.route.dev && !p.route.shellOnly && p.route.prefix !== false).map((p) => [`${p.route.name}|${p.locale}`, p.route.dynamic ? pathFor(p.route, p.locale) : p.urlPath]));
        const prefixes = Object.fromEntries(codes.map((code) => [code, locales[code].prefix || '']));
        const result = updateHistory(before, current, prefixes);
        history = result.history;
        if (write && result.changed) fs.writeFileSync(historyFile, `${JSON.stringify(history, null, 2)}\n`);
    }

    return {
        name: 'km-i18n-pages',
        enforce: 'pre',

        config(_, { command, mode }) {
            isDev = command === 'serve';
            includeDev = isDev || mode !== 'production';
            const problems = localeProblems(locales, defaultLocale);
            if (problems.length) throw new Error(`[i18n] locales.js:\n  ${problems.join('\n  ')}`);
            loadDicts();
            loadBlocks();
            collectPages();
            refreshHistory(false);
            if (isDev) return undefined;
            return { build: { rollupOptions: { input: Object.fromEntries(pages.map((p) => [p.name, p.file])) } } };
        },

        buildStart() {
            const problems = translationProblems();
            if (!problems.length) return;
            const message = `Eksik ya da fazla çeviri:\n  ${problems.join('\n  ')}`;
            if (isDev) this.warn(message);
            else this.error(message);
        },

        resolveId(id) {
            return pagesByFile.has(normalizePath(id)) ? normalizePath(id) : null;
        },

        load(id) {
            const page = pagesByFile.get(normalizePath(id));
            return page ? render(page) : null;
        },

        configureServer(server) {
            server.middlewares.use(async (req, res, next) => {
                if (req.method !== 'GET' && req.method !== 'HEAD') return next();
                let url = decodeURI(req.url.split('?')[0]);
                if (url.startsWith('/api') || url.startsWith('/@') || url.startsWith('/node_modules')) return next();

                if (path.extname(url) && !url.endsWith('.html')) return next();
                // Yönetim tek sayfa: kökün altındaki her adres yönetimin kendisi (yönlendirme src/panel/routes.js); 5.x'in
                // /panel/'i köke (sunucuda render.php 301 verir).
                const admin = panelManifest().base;
                if (/^\/panel(\/|$)/.test(url) && !path.extname(url)) url = `${admin}/`;
                if (url.startsWith(`${admin}/`) && !path.extname(url)) url = `${admin}/`;
                // Tek sayfa (`spa`; app): kökün altındaki her adres o dilin sayfası (sunucuda Router::find).
                const spa = !path.extname(url) && pages.find((p) => p.route.spa && url.startsWith(p.urlPath));
                if (spa) url = spa.urlPath;

                let page = pageForUrl(url);
                if (!page && !path.extname(url) && pageForUrl(`${url}/`)) {
                    res.writeHead(302, { Location: `${url}/` });
                    return res.end();
                }
                let status = 200;
                if (!page) {
                    if (!(req.headers.accept || '').includes('text/html')) return next();
                    // 404 sayfasının dili adresin önekinden (yoksa varsayılan dil).
                    const locale = codes.find((code) => locales[code].prefix && url.startsWith(`/${locales[code].prefix}/`)) || defaultLocale;
                    page = pages.find((p) => p.route.name === 'notFound' && p.locale === locale);
                    status = 404;
                }
                try {
                    const html = await server.transformIndexHtml(req.url, await render(page), req.originalUrl);
                    res.writeHead(status, { 'Content-Type': 'text/html; charset=utf-8' });
                    res.end(html);
                } catch (error) {
                    server.config.logger.error(error.stack || String(error));
                    res.writeHead(500, { 'Content-Type': 'text/plain; charset=utf-8' });
                    res.end(`Şablon hatası (${page.route.template}):\n\n${error.message}`);
                }
            });
        },

        handleHotUpdate({ file, server }) {
            const f = normalizePath(file);
            const isDict = (f.startsWith(normalizePath(i18nDir)) || f.startsWith(normalizePath(profileI18n))) && f.endsWith('.json');
            if (isDict) {
                loadDicts();
                const problems = translationProblems();
                if (problems.length) server.config.logger.warn(`Eksik ya da fazla çeviri:\n  ${problems.join('\n  ')}`);
            }
            const isBlock = /\/blocks\/[^/]+\/block\.(json|html)$/.test(f) || f.endsWith('/block-variants.json');
            if (isBlock) loadBlocks();
            if (isDict || isBlock || f.endsWith('.njk') || (f.endsWith('.html') && f.startsWith(normalizePath(srcDir)))) {
                server.ws.send({ type: 'full-reload' });
                return [];
            }
            return undefined;
        },

        generateBundle() {
            refreshHistory(true);
            this.emitFile({ type: 'asset', fileName: 'km-manifest.json', source: JSON.stringify(manifest(), null, 1) });
            // Blokların küçük resimleri ayrı dosya: km-blocks.json (sunucu her sayfada okur) küçük kalır.
            for (const [name, block] of Object.entries(blocks)) {
                if (!block.previewFile) continue;
                const source = fs.readFileSync(block.previewFile);
                const hash = crypto.createHash('sha256').update(source).digest('hex').slice(0, 8);
                const fileName = `assets/blocks/${name}-${hash}${path.extname(block.previewFile)}`;
                this.emitFile({ type: 'asset', fileName, source });
                block.preview = `/${fileName}`;
            }
            this.emitFile({ type: 'asset', fileName: 'km-blocks.json', source: JSON.stringify(blocksManifest()) });
            this.emitFile({ type: 'asset', fileName: 'km-legal.json', source: JSON.stringify(legalManifest(legal, codes, translator)) });
        },
    };
}
