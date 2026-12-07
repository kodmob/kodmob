/**
 * Ön yüzün katmanları.
 *
 * 1. Çatının kaynağı (src/, profiller hariç) paket bilmez: paket kendini yuvayla (`<!--km:slot …-->`), kendi panel ve
 *    site sayfasıyla, kancayla katar. PHP'deki eşi ArchitectureTest::test_core_does_not_know_optional_modules.
 *    Bilgi sayılan: paketin adresi (`'/<anahtar>…'`, `/v1/<anahtar>…`), yasal şablon verisi (`modules.<anahtar>`,
 *    `retention.<anahtar>`), yetkisi (`km_…_<anahtar>`), tanımda modülü (`"module": "<anahtar>"`) ve betikte adı
 *    (`'<anahtar>'`); yorumlar sayılmaz. Bugünkü bağlar KNOWN'da gerekçesiyle: liste küçülür, büyümez (kalkan bağ
 *    listeden silinir). Yalnızca çatının deposunda koşar (.kodmob-source): ürünlerde çatının dosyaları aynıdır (commit
 *    kancası) ve projenin kendi paketlerinin adları çatının sözcükleriyle çakışabilir.
 *
 * 2. Profillerin içe aktarmaları (`@/…`, `@profile/…`) ve şablon ekleri (`{% include %}`, `import`, `from`,
 *    `extends`) var olan dosyaya gider. Çatıdan bir dosya kalkınca yükseltilen projenin profili derlemede değil burada
 *    durur (ör. 4.13'te kalkan `@/features/contact-form.js`).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const FRONTEND = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const SRC = path.join(FRONTEND, 'src');
const ROOT = path.resolve(FRONTEND, '..');
const EXTENSIONS = path.join(ROOT, 'kodmob-core', 'extensions');

/**
 * Çatının bugün bildiği paketler: dosya (ya da `/` ile biten klasör) → paket anahtarları ve gerekçe. Yenisi eklenmez;
 * paket kendini yuvayla ya da kancayla katınca satır silinir.
 */
const KNOWN = {
    'panel/meta.js': { keys: ['briefs'], why: 'PACKAGE_PAGES: çatının metinlerinde adı geçen paket sayfası (sekme sırası, mobil alt menü adayı); paket yoksa görünmez' },
    'panel/operations.js': { keys: ['briefs'], why: 'varsayılan Hızlı İşlemler (PACKAGE_PAGES); paket yoksa görünmez' },
    'panel/guide.js': { keys: ['briefs'], why: 'Talepler rehberinin yetkisi (PACKAGE_PAGES)' },
    'panel/guides/talepler.html': { keys: ['briefs'], why: 'rehber Talepler sayfasına bağlanır; paket yoksa bağlantı düz metin (PACKAGE_PAGES)' },
    'pages/_ui-panel/index.njk': { keys: ['briefs'], why: 'geliştirici vitrin sayfası: menü rozetinin örneği Talepler\'in rozeti' },
    'panel/overview.js': { keys: ['tasks'], why: 'Genel bakış\'ta "Yeni görev" düğmesi (yetki ve sayfa yoksa görünmez)' },
    'portal/app.js': { keys: ['members'], why: 'üye arayüzü (portal): oturum, giriş, kayıt ve sayfalar Üyelik\'in uçlarında' },
    'ui/site/member.js': { keys: ['members'], why: 'sitenin üye bileşeni (başlıktaki hesap, oturum, okunmamışlar) Üyelik\'in uçlarında' },
    'ui/site/bottom-nav.js': { keys: ['messages'], why: 'sitenin alt menüsünde Mesajlar rozeti' },
    'ui/map/map.js': { keys: ['maps'], why: 'harita bileşeninin altlık adresleri ve CSP izni Harita paketinin ucundan' },
};

const isSource = fs.existsSync(path.join(ROOT, '.kodmob-source'));

function files(dir, filter, skip = new Set()) {
    if (!fs.existsSync(dir)) return [];
    return fs.readdirSync(dir, { withFileTypes: true }).flatMap((e) => {
        const full = path.join(dir, e.name);
        if (e.isDirectory()) return skip.has(e.name) ? [] : files(full, filter, skip);
        return filter.test(e.name) ? [full] : [];
    });
}

const rel = (from, file) => path.relative(from, file).replaceAll('\\', '/');

/** Yorumlar (JS, Nunjucks, HTML, yasal şablon `{{! }}`) atılır; `<!--km:…-->` işaretleri kalır. */
function stripComments(code) {
    return code
        .replace(/\/\*[\s\S]*?\*\//g, '')
        .replace(/(^|[^:'"`\\])\/\/.*$/gm, '$1')
        .replace(/\{#[\s\S]*?#\}/g, '')
        .replace(/\{\{![\s\S]*?\}\}/g, '')
        .replace(/<!--(?!\s*\/?km:)[\s\S]*?-->/g, '');
}

function packageKeys() {
    if (!fs.existsSync(EXTENSIONS)) return [];
    return fs.readdirSync(EXTENSIONS).filter((d) => fs.existsSync(path.join(EXTENSIONS, d, 'kodmob-tool.json'))).sort();
}

function patterns(key, file) {
    const name = key.replaceAll('-', '_');
    const json = file.endsWith('.json');
    return [
        new RegExp(`(?:['"\`]|/v1)/${key}(?=[/'"\`?])`),
        new RegExp(`\\b(?:modules|retention)\\.${name}\\b`),
        new RegExp(`\\bkm_(?:[a-z]+_)*${name}(?:_[a-z]+)*\\b`),
        json ? new RegExp(`"module"\\s*:\\s*"${key}"`) : new RegExp(`['"]${key}['"]`),
    ];
}

/** @returns {Map<string, Set<string>>} src'ye göre dosya → bildiği paketler */
function findPackageKnowledge(keys) {
    const found = new Map();
    for (const file of files(SRC, /\.(js|mjs|njk|html|json)$/, new Set(['profiles', 'node_modules']))) {
        const code = stripComments(fs.readFileSync(file, 'utf8'));
        const name = rel(SRC, file);
        for (const key of keys) {
            if (patterns(key, file).some((re) => re.test(code))) {
                if (!found.has(name)) found.set(name, new Set());
                found.get(name).add(key);
            }
        }
    }
    return found;
}

const knownFor = (file) => Object.entries(KNOWN).filter(([at]) => (at.endsWith('/') ? file.startsWith(at) : file === at)).flatMap(([, v]) => v.keys);

test('çatının ön yüzü paket bilmez (bilinen bağlar KNOWN\'da)', { skip: !isSource && 'yalnızca çatının deposunda (.kodmob-source)' }, () => {
    const keys = packageKeys();
    const found = findPackageKnowledge(keys);
    const fresh = [];
    for (const [file, names] of found) {
        for (const key of names) if (!knownFor(file).includes(key)) fresh.push(`${file} → ${key}`);
    }
    assert.deepEqual(fresh, [], 'Çatı paketi adıyla biliyor: paket kendini yuvayla ya da kancayla katsın (izin listesi KNOWN büyümez).');

    // Kalkan bağ listeden silinir (paket kurulu değilse o satır denetlenmez).
    const stale = [];
    for (const [at, { keys: names }] of Object.entries(KNOWN)) {
        const matching = [...found.keys()].filter((file) => (at.endsWith('/') ? file.startsWith(at) : file === at));
        for (const key of names) {
            if (keys.includes(key) && !matching.some((file) => found.get(file).has(key))) stale.push(`${at} → ${key}`);
        }
    }
    assert.deepEqual(stale, [], 'KNOWN güncel değil: kalkan bağı listeden silin.');
});

test('desen paketin adresini, yasal verisini, yetkisini ve adını yakalar; yorumu ve başka adresin parçasını saymaz', () => {
    const hit = (code, file = 'x.js') => patterns('briefs', file).some((re) => re.test(stripComments(code)));
    assert.ok(hit("http.post('/briefs', body)"));
    assert.ok(hit('fetch(`/api/v1/briefs/${id}`)'));
    assert.ok(hit('{{#modules.briefs}}<p>…</p>{{/modules.briefs}}', 'tr.html'));
    assert.ok(hit("can('km_view_briefs')"));
    assert.ok(hit("BY_KEY.get('briefs')"));
    assert.ok(hit('{ "module": "briefs" }', 'doc.json'));
    assert.ok(!hit('// POST /briefs eskiden buradaydı'));
    assert.ok(!hit('http.get(`/jarvis/${id}/briefs`)'));
    assert.ok(!hit('{ "briefs": "Talepler" }', 'tr.json'));
    assert.ok(!hit('const debriefs = 1;'));
});

/** Profilin JS içe aktarmaları ve şablon ekleri: dosya → hedef (bulunamayanlar). */
function unresolvedProfileReferences(profileDir) {
    const missing = [];
    const exists = (p) => fs.existsSync(p) || fs.existsSync(`${p}.js`);
    for (const file of files(profileDir, /\.(js|mjs)$/, new Set(['node_modules']))) {
        const code = stripComments(fs.readFileSync(file, 'utf8'));
        for (const m of code.matchAll(/(?:\bfrom\s*|\bimport\s*\(\s*|\bimport\s+)['"](@profile\/|@\/)([^'"]+)['"]/g)) {
            const base = m[1] === '@/' ? SRC : profileDir;
            if (!exists(path.join(base, m[2]))) missing.push(`${rel(profileDir, file)} → ${m[1]}${m[2]}`);
        }
    }
    for (const file of files(profileDir, /\.(njk|html)$/, new Set(['node_modules']))) {
        const code = fs.readFileSync(file, 'utf8').replace(/\{#[\s\S]*?#\}/g, '');
        for (const m of code.matchAll(/\{%-?\s*(?:include|import|from|extends)\s+['"]([^'"]+)['"]/g)) {
            if (![profileDir, SRC].some((dir) => fs.existsSync(path.join(dir, m[1])))) missing.push(`${rel(profileDir, file)} → ${m[1]}`);
        }
    }
    return missing;
}

test('profillerin içe aktarmaları ve şablon ekleri var olan dosyaya gider', () => {
    const missing = [];
    for (const dir of fs.readdirSync(path.join(SRC, 'profiles'), { withFileTypes: true }).filter((e) => e.isDirectory())) {
        for (const ref of unresolvedProfileReferences(path.join(SRC, 'profiles', dir.name))) missing.push(`profiles/${dir.name}/${ref}`);
    }
    assert.deepEqual(missing, [], 'Profil olmayan dosyayı istiyor (çatıdan kalktıysa CHANGELOG\'un Yükseltme notuna bakın).');
});
