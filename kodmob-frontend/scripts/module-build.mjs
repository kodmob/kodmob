/**
 * Modül derleyici (docs/arac-paketi.md): modülün panel ve site kaynaklarını sunucunun doğrudan verdiği dosyalara çevirir.
 * Sitenin derlemesi modüle dokunmaz; modül yazarı (Kodmob paketleri için Kodmob) bunu bir kez çalıştırır, çıktı
 * modülle birlikte gelir.
 *
 *   npm run module:build -- <modül klasörü>            derler
 *   npm run module:build -- <modül klasörü> --check    çıktı kaynakla aynı mı (CI; derlemeden)
 *
 * Panel (tanımın `panel` sayfaları; kaynağı varsa):
 * - `panel/src/<sayfa>.js` → `script`: tek ES modülü (esbuild); `import { http } from 'kodmob'` panel SDK'sına
 *   (`/panel/sdk.js`); modülün kendi dosyaları ve npm paketleri içine alınır.
 * - `panel/src/<sayfa>.njk` → `template`: Nunjucks (parçalar `panel/src/`'den), Alpine ifadeleri olduğu gibi kalır.
 *
 * Site (tanımın `site.routes`'u ve `site.slots`'u (yuva parçaları); `page` başına, kaynağı varsa):
 * - `site/src/<page>.njk` → `site/<page>.<dil>.html`, modülün her sözlük dili için (`i18n/<dil>.json`; yoksa adreslerin
 *   dilleri). Şablonda `t('a.b')` sözlükten (dilde yoksa modülün ana dilinde, adreslerdeki ilk dil; hiç yoksa derleme durur), `url('home')` /
 *   `url('project', slug)` sitenin o dildeki adresi (çalışma anında; `km://route/…`), `zone('x.y')` Sayfa düzenleyicinin
 *   bölgesi (etiketi ve ilk blokları tanımın `zones`'unda), `locale` dil kodu.
 * - `site/src/<page>.js` → `site/<page>.js`: `import { component, http } from 'kodmob'` site SDK'sına (`/sdk/site.js`).
 *   Betiğin `t('a.b')`'si tarayıcıda sözlüğün `client.a.b`'sinden: her dilde yoksa derleme durur (checkClientKeys).
 * - `site/src/<page>.css` → `site/<page>.css` (esbuild; küçültülmüş).
 *
 * App (tanımın `app` sayfaları; 1.4, kaynağı varsa):
 * - `app/src/<betik>.js` → `script` (`app/<betik>.js`): panel sayfasınınki gibi, `kodmob` panel SDK'sına. Sayfalar aynı
 *   betiği paylaşabilir; bir kez derlenir.
 * - `app/src/<şablon>.njk` → `template`: `app/<şablon>.{lang}.html` sözlüğün her dili için (yoksa yalnızca `tr`), düz
 *   `app/<şablon>.html` Türkçe sözlükle. `t('a.b')` ve `locale` sitedeki gibi; dilde olmayan anahtar Türkçesinden.
 * - Betiğin metinleri (1.5): sözlüğün `client` dalı şablonun sonuna o dilde gömülür (`<script type="application/json"
 *   data-km-strings="<modül>">`; dilde olmayan anahtar Türkçesinden), SDK'nın `t('a.b')`'si okur. `t`'yi `kodmob`'dan
 *   alan betiğin düz anahtarı `client` dalında her dilde olmalı (sitedeki gibi; yoksa derleme durur).
 *
 * Çatının iç dosyası içe aktarılamaz (modül yalnızca SDK'ya bağlanır). Kaynağı olmayan dosyaya dokunulmaz.
 */
import fs from 'node:fs';
import path from 'node:path';
import { pathToFileURL } from 'node:url';
import * as esbuild from 'esbuild';
import nunjucks from 'nunjucks';

export const SDK_URL = '/panel/sdk.js';
export const SITE_SDK_URL = '/sdk/site.js';
const BANNER = '/* Derlendi (npm run module:build): kaynak src/; elle değiştirmeyin. */';
const LOCALE = /^[a-z]{2}(-[A-Za-z]{2,4})?$/;

/**
 * SDK adı (`kodmob`) dışarıda kalır; modülün klasörü dışındaki göreli içe aktarma reddedilir. Klasör bir bağlantıysa
 * (çatının deposunda kurulu paket kaynağa bağlantıdır) esbuild gerçek yolu çözer: sınır ikisiyle de karşılaştırılır.
 */
function sdkPlugin(root, url) {
    const roots = [...new Set([root, fs.realpathSync(root)])].map((r) => r + path.sep);
    return {
        name: 'kodmob-sdk',
        setup(build) {
            build.onResolve({ filter: /^kodmob$/ }, () => ({ path: url, external: true }));
            build.onResolve({ filter: /^\/(panel\/sdk|sdk\/site)\.js$/ }, (args) => ({ path: args.path, external: true }));
            build.onResolve({ filter: /^\.{1,2}\// }, (args) => {
                const file = path.resolve(args.resolveDir, args.path);
                if (!roots.some((r) => file.startsWith(r))) {
                    return { errors: [{ text: `Modülün dışından içe aktarma: ${args.path}. Çatının araçları SDK'dan gelir: import { … } from 'kodmob'.` }] };
                }
                return undefined;
            });
        },
    };
}

const read = (dir) => JSON.parse(fs.readFileSync(path.join(dir, 'kodmob-tool.json'), 'utf8'));
const exists = (file) => (fs.existsSync(file) ? file : null);

/** Bir modülün derlenecek panel sayfaları: `{ key, js?, njk?, script, template }`. */
export function sources(dir) {
    return (read(dir).panel || []).map((page) => {
        const base = path.join(dir, 'panel', 'src', page.key);
        return { key: page.key, js: exists(`${base}.js`), njk: exists(`${base}.njk`), script: path.join(dir, page.script), template: path.join(dir, page.template) };
    }).filter((p) => p.js || p.njk);
}

/** Bir modülün derlenecek site sayfaları: `{ page, njk?, js?, css?, locales }`. */
export function siteSources(dir) {
    const manifest = read(dir);
    const site = manifest.site || {};
    // Sayfalar ve yuva parçaları (`site.slots`: yuva → parça); parçanın dilleri sözlüğün ya da sayfaların dilleri.
    // 5.x'in `account` / `portal` sayfaları 6.0'dan beri okunmaz, derlenmez.
    const routeLocales = Object.assign({}, ...(site.routes || []).map((r) => r?.paths || {}));
    const parts = Object.values(site.slots || {});
    const routes = [...(site.routes || []), ...parts.filter(Boolean).map((page) => ({ page, paths: routeLocales }))];
    const dicts = dictionaries(dir);
    const seen = new Set();
    return routes.filter((r) => r?.page && !seen.has(r.page) && seen.add(r.page)).map((route) => {
        const base = path.join(dir, 'site', 'src', route.page);
        const locales = Object.keys(dicts).length ? Object.keys(dicts) : Object.keys(route.paths || {});
        // Yedek dil: modülün ana dili, adreslerdeki ilk dil (sözlükte yoksa ilk sözlük).
        const first = Object.keys(route.paths || {}).find((code) => dicts[code]) || Object.keys(dicts)[0];
        return { page: route.page, njk: exists(`${base}.njk`), js: exists(`${base}.js`), css: exists(`${base}.css`), locales, first };
    }).filter((p) => p.njk || p.js || p.css);
}

/**
 * Bir modülün derlenecek app dosyaları: `{ js?: [kaynak, hedef], njk?: [kaynak, hedef → dil], locales }`. Kaynağın adı
 * hedefin adından (`app/nobet.js` ← `app/src/nobet.js`, `app/takvim.{lang}.html` ← `app/src/takvim.njk`).
 */
export function appSources(dir) {
    const dicts = dictionaries(dir);
    const locales = Object.keys(dicts).length ? Object.keys(dicts) : ['tr'];
    const out = [];
    const seen = new Set();
    for (const page of read(dir).app || []) {
        for (const field of ['script', 'template']) {
            const target = typeof page?.[field] === 'string' ? page[field] : '';
            if (!target.startsWith('app/') || seen.has(target)) continue;
            seen.add(target);
            const name = path.basename(target).replace(/(\.\{lang\})?\.(js|html)$/, '');
            const source = exists(path.join(dir, 'app', 'src', `${name}.${field === 'script' ? 'js' : 'njk'}`));
            if (!source) continue;
            if (field === 'script') out.push({ js: source, script: path.join(dir, target) });
            else {
                const files = target.includes('{lang}') ? locales.map((l) => [l, path.join(dir, target.replace('{lang}', l))]) : [['tr', path.join(dir, target)]];
                out.push({ njk: source, files });
            }
        }
    }
    return out;
}

/** Modülün sözlüğü: dil → metinler (`i18n/<dil>.json`). */
export function dictionaries(dir) {
    const folder = path.join(dir, 'i18n');
    if (!fs.existsSync(folder)) return {};
    return Object.fromEntries(fs.readdirSync(folder).filter((f) => f.endsWith('.json') && LOCALE.test(f.slice(0, -5))).sort()
        .map((f) => [f.slice(0, -5), JSON.parse(fs.readFileSync(path.join(folder, f), 'utf8'))]));
}

const lookup = (dict, key) => key.split('.').reduce((node, part) => (node == null ? undefined : node[part]), dict);

/**
 * Site betiğinin düz `t('a.b')` anahtarı sözlüğün `client` dalında her dilde olmalı: tarayıcı metni sayfanın
 * `#km-i18n`'inden (`client.a.b`) okur, yoksa anahtarın kendisini gösterir. Değişkenli anahtar (`t(x)`) denetlenmez.
 */
export function checkClientKeys(dir, dicts = dictionaries(dir)) {
    if (!Object.keys(dicts).length) return;
    // Site betiği SDK'nın t'sini kullanır; app betiği (1.5) t'yi `kodmob`'dan alıyorsa (kendi t'si olan dokunulmaz).
    const usesSdkT = /import\s*\{[^}]*\bt\b[^}]*\}\s*from\s*['"]kodmob['"]/;
    for (const [area, onlySdk] of [['site', false], ['app', true]]) {
        const folder = path.join(dir, area, 'src');
        if (!fs.existsSync(folder)) continue;
        for (const file of fs.readdirSync(folder, { recursive: true }).map(String).filter((f) => f.endsWith('.js')).sort()) {
            const source = fs.readFileSync(path.join(folder, file), 'utf8');
            if (onlySdk && !usesSdkT.test(source)) continue;
            for (const [, key] of source.matchAll(/(?<![\w.$])t\(\s*['"]([\w.-]+)['"]/g)) {
                for (const [locale, dict] of Object.entries(dicts)) {
                    if (lookup(dict, `client.${key}`) === undefined) {
                        throw new Error(`[modül] istemci sözlüğünde yok: client.${key} (${locale}; ${area}/src/${file.replace(/\\/g, '/')}, i18n/${locale}.json)`);
                    }
                }
            }
        }
    }
}

/** Nesneleri derin birleştirir (sağdaki üstün; yeni nesne). */
function deepMerge(...sources) {
    const out = {};
    for (const source of sources) {
        for (const [key, value] of Object.entries(source || {})) {
            out[key] = value && typeof value === 'object' && !Array.isArray(value) && out[key] && typeof out[key] === 'object' ? deepMerge(out[key], value) : value;
        }
    }
    return out;
}

/** App şablonunun sonuna betiğin metinleri: `client` dalı o dilde (yoksa Türkçesi); dal yoksa boş. */
function clientBlock(key, dicts, locale, first) {
    const strings = deepMerge(first ? dicts[first]?.client : null, dicts[locale]?.client);
    if (!Object.keys(strings).length) return '';
    const json = JSON.stringify(strings).replace(/</g, '\\u003c');
    return `<script type="application/json" data-km-strings="${key}">${json}</script>\n`;
}

/** Site şablonunun ortamı: t, url, zone, locale. */
function siteEnv(folder, dicts, locale, first) {
    const env = new nunjucks.Environment(new nunjucks.FileSystemLoader(folder), { autoescape: true, trimBlocks: true, lstripBlocks: true });
    env.addGlobal('locale', locale);
    env.addGlobal('t', (key, params = {}) => {
        const value = lookup(dicts[locale], key) ?? lookup(dicts[first], key);
        if (value === undefined) throw new Error(`[modül] sözlükte yok: ${key} (${locale}; i18n/<dil>.json)`);
        return typeof value === 'string' ? value.replace(/\{(\w+)\}/g, (m, name) => params[name] ?? m) : value;
    });
    env.addGlobal('url', (name, slug = '') => `km://route/${name}${slug ? `/${encodeURIComponent(slug)}` : ''}`);
    // Bölgenin etiketi ve ilk blokları tanımın `site.routes[].zones`'unda (sunucu düzenleyiciye oradan verir).
    env.addGlobal('zone', (key) => {
        if (!/^[a-zA-Z][a-zA-Z0-9-]*(\.[a-zA-Z0-9-]+)+$/.test(key)) throw new Error(`[modül] bölge adı x.y olmalı: ${key}`);
        return new nunjucks.runtime.SafeString(`<!--km:zone ${key}--><!--/km:zone-->`);
    });
    return env;
}

async function bundle(entry, root, url, loader = 'js') {
    const result = await esbuild.build({
        entryPoints: [entry], bundle: true, format: 'esm', platform: 'browser', target: 'es2022', minify: true, write: false,
        charset: 'utf8', legalComments: 'none', ...(loader === 'js' ? { banner: { js: BANNER }, plugins: [sdkPlugin(root, url)] } : {}), logLevel: 'silent',
    });
    return result.outputFiles[0].text;
}

/** Derlenmiş çıktılar (dosya → içerik); yazmaz. */
export async function compile(dir) {
    const root = path.resolve(dir);
    const out = new Map();
    for (const page of sources(root)) {
        if (page.js) out.set(page.script, await bundle(page.js, root, SDK_URL));
        if (page.njk) {
            const env = new nunjucks.Environment(new nunjucks.FileSystemLoader(path.dirname(page.njk)), { autoescape: true, trimBlocks: true, lstripBlocks: true });
            out.set(page.template, `${env.render(path.basename(page.njk), {}).trim()}\n`);
        }
    }
    const dicts = dictionaries(root);
    checkClientKeys(root, dicts);
    for (const page of siteSources(root)) {
        const target = (ext) => path.join(root, 'site', `${page.page}${ext}`);
        if (page.njk) {
            for (const locale of page.locales) {
                out.set(target(`.${locale}.html`), `${siteEnv(path.dirname(page.njk), dicts, locale, page.first).render(path.basename(page.njk), {}).trim()}\n`);
            }
        }
        if (page.js) out.set(target('.js'), await bundle(page.js, root, SITE_SDK_URL));
        if (page.css) out.set(target('.css'), await bundle(page.css, root, null, 'css'));
    }
    // App sayfaları (1.4): betik panel SDK'sına, şablon dil başına (yedek dil Türkçe, yoksa ilk sözlük).
    const first = dicts.tr ? 'tr' : Object.keys(dicts)[0];
    const key = read(root).key;
    for (const item of appSources(root)) {
        if (item.js) out.set(item.script, await bundle(item.js, root, SDK_URL));
        for (const [locale, file] of item.files || []) {
            const env = siteEnv(path.dirname(item.njk), { [locale]: dicts[locale] || {}, ...(first ? { [first]: dicts[first] } : {}) }, locale, first || locale);
            out.set(file, `${env.render(path.basename(item.njk), {}).trim()}\n${clientBlock(key, dicts, locale, first)}`);
        }
    }
    return out;
}

/**
 * Derler ve yazar; `check` ise yalnızca karşılaştırır. Dönüş: değişen (ya da eskiyen) dosyalar. Satır sonu
 * karşılaştırılmaz: Windows checkout'u (core.autocrlf) derlenmiş dosyayı CRLF yazar, içerik aynıdır.
 */
export async function build(dir, { check = false } = {}) {
    const changed = [];
    const lf = (text) => text.replace(/\r\n/g, '\n');
    for (const [file, text] of await compile(dir)) {
        const current = fs.existsSync(file) ? fs.readFileSync(file, 'utf8') : null;
        if (current !== null && lf(current) === lf(text)) continue;
        changed.push(file);
        if (!check) {
            fs.mkdirSync(path.dirname(file), { recursive: true });
            fs.writeFileSync(file, text);
        }
    }
    return changed;
}

if (import.meta.url === pathToFileURL(process.argv[1]).href) {
    const args = process.argv.slice(2);
    const check = args.includes('--check');
    const dir = args.find((a) => !a.startsWith('--'));
    if (!dir || !fs.existsSync(path.join(dir, 'kodmob-tool.json'))) {
        console.error('Kullanım: npm run module:build -- <modül klasörü> [--check] (klasörde kodmob-tool.json olmalı)');
        process.exit(1);
    }
    try {
        const changed = await build(dir, { check });
        const rel = (f) => path.relative(process.cwd(), f);
        if (check && changed.length) {
            console.error(`Derlenmiş dosyalar kaynakla aynı değil: ${changed.map(rel).join(', ')}. npm run module:build -- ${dir}`);
            process.exit(1);
        }
        console.log(changed.length ? `${check ? 'Eski' : 'Yazıldı'}: ${changed.map(rel).join(', ')}` : 'Derlenmiş dosyalar güncel.');
    } catch (error) {
        console.error(error.errors?.map((e) => e.text).join('\n') || error.message);
        process.exit(1);
    }
}
