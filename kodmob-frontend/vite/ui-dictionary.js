/**
 * Ortak kabuğun sözlüğünün denetimi (6.0, K24; src/shell/i18n.js): eksik çeviri derlemeyi durdurur.
 *
 * - Çatıyla gelen her dil (`src/shell/lang/<dil>.json`) aynı anahtarları taşır; değer dolu metin ya da çoğul biçimleri
 *   (`{ one, other }`); `{ad}` yer tutucuları dillerde aynı.
 * - Kaynakta kullanılan her anahtar sözlükte var: şablonlarda `x-t="…"`, `x-t:öznitelik="…"` ve tırnaklı anahtarlar
 *   (`$t('shell.menu')`, `{ a: 'x.a' }[ad]`); betiklerde, `shell/i18n.js`'i içe aktaran dosyalardaki tırnaklı anahtarlar.
 *   Tırnaklı metin, ilk parçası sözlüğün bir üst anahtarıysa (shell, pages…) anahtar sayılır.
 *
 * Derlemede sorun varsa durur; geliştirme sunucusunda uyarır. `npm test` aynı denetimi çalıştırır
 * (tests/ui-dictionary.test.mjs).
 */
import fs from 'node:fs';
import path from 'node:path';

const PLURAL = new Set(['zero', 'one', 'two', 'few', 'many', 'other']);
const isPlural = (value) => Boolean(value) && typeof value === 'object' && !Array.isArray(value)
    && typeof value.other === 'string' && Object.keys(value).every((k) => PLURAL.has(k));

/** Sözlüğün yaprakları: anahtar → değer (metin ya da çoğul nesnesi). */
export function leaves(dict, prefix = '') {
    const out = new Map();
    for (const [key, value] of Object.entries(dict || {})) {
        const full = prefix ? `${prefix}.${key}` : key;
        if (typeof value === 'string' || isPlural(value)) out.set(full, value);
        else if (value && typeof value === 'object' && !Array.isArray(value)) leaves(value, full).forEach((v, k) => out.set(k, v));
        else out.set(full, value);
    }
    return out;
}

const texts = (value) => (typeof value === 'string' ? [value] : isPlural(value) ? Object.values(value) : []);
const placeholders = (value) => [...new Set(texts(value).flatMap((text) => [...text.matchAll(/\{(\w+)\}/g)].map((m) => m[1])))].sort().join(',');

/** `çağrı(` ile başlayan ifadelerin içi (parantezler dengeli): `$t({ a: 'x.a' }[k])` → `{ a: 'x.a' }[k]`. */
function callBodies(source, opener) {
    const out = [];
    for (const m of source.matchAll(opener)) {
        let depth = 1;
        let i = m.index + m[0].length;
        const start = i;
        for (; i < source.length && depth > 0; i += 1) {
            if (source[i] === '(') depth += 1;
            else if (source[i] === ')') depth -= 1;
        }
        out.push(source.slice(start, i - 1));
    }
    return out;
}

/**
 * Dosyalardaki anahtarlar: anahtar → ilk görüldüğü dosya. Şablonda `x-t` değerleri ve `$t(…)` içindeki tırnaklı
 * anahtarlar; betikte (yalnızca shell/i18n.js'i içe aktaranlar) `t(…)` ve `$t(…)` içindekiler. Sitenin kendi sözlüğünü
 * kullanan şablonlar (`{{ t('nav.language') }}`) bu yüzden karışmaz.
 */
export function usedKeys(files, namespaces, { root = '' } = {}) {
    const ns = [...namespaces].map((n) => n.replace(/[^\w-]/g, '')).filter(Boolean);
    if (!ns.length) return new Map();
    const quoted = new RegExp(`(['"\`])((?:${ns.join('|')})\\.[A-Za-z0-9_-]+(?:\\.[A-Za-z0-9_-]+)*)\\1`, 'g');
    const directive = /\bx-t(?::[\w-]+)?="([^"]+)"/g;
    const found = new Map();
    const add = (key, file) => {
        if (!found.has(key)) found.set(key, root ? path.relative(root, file) : file);
    };
    for (const file of files) {
        const source = fs.readFileSync(file, 'utf8');
        const isScript = /\.(m?js)$/.test(file);
        if (isScript && !/shell\/i18n(\.js)?['"]/.test(source)) continue;
        if (!isScript) for (const m of source.matchAll(directive)) add(m[1].trim(), file);
        const bodies = callBodies(source, isScript ? /(?:\$t|(?<![\w$.])t)\(/g : /\$t\(/g);
        for (const body of bodies) for (const m of body.matchAll(quoted)) add(m[2], file);
    }
    return found;
}

/** Klasörlerdeki şablon ve betikler (alt klasörler dahil). */
export function sourceFiles(dirs) {
    const out = [];
    const walk = (dir) => {
        if (!fs.existsSync(dir)) return;
        for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
            const full = path.join(dir, entry.name);
            if (entry.isDirectory()) walk(full);
            else if (/\.(njk|html|m?js)$/.test(entry.name)) out.push(full);
        }
    };
    dirs.forEach(walk);
    return out.sort();
}

/** Sözlüklerin dosyası: dil → içerik. */
export function readDictionaries(langDir) {
    return Object.fromEntries(fs.readdirSync(langDir).filter((f) => f.endsWith('.json')).sort()
        .map((f) => [f.slice(0, -5), JSON.parse(fs.readFileSync(path.join(langDir, f), 'utf8'))]));
}

/** Sorunların listesi (boşsa sözlük tam). */
export function dictionaryProblems({ dictionaries, files = [], root = '' }) {
    const problems = [];
    const codes = Object.keys(dictionaries);
    const maps = Object.fromEntries(codes.map((code) => [code, leaves(dictionaries[code])]));
    const all = new Set(codes.flatMap((code) => [...maps[code].keys()]));
    for (const key of [...all].sort()) {
        const values = codes.map((code) => maps[code].get(key));
        codes.forEach((code, i) => {
            const value = values[i];
            if (value === undefined) problems.push(`${code}.json: eksik "${key}"`);
            else if (!texts(value).length || texts(value).some((text) => !text.trim())) problems.push(`${code}.json: "${key}" boş ya da geçersiz`);
        });
        const shapes = [...new Set(values.filter((v) => v !== undefined).map(placeholders))];
        if (shapes.length > 1) problems.push(`"${key}": yer tutucular dillerde farklı (${codes.map((c, i) => `${c}: {${placeholders(values[i] ?? '')}}`).join(', ')})`);
    }
    const namespaces = new Set(codes.flatMap((code) => Object.keys(dictionaries[code] || {})));
    for (const [key, file] of usedKeys(files, namespaces, { root })) {
        if (!all.has(key)) problems.push(`${file}: sözlükte olmayan anahtar "${key}"`);
    }
    return problems;
}

/** Vite eklentisi: derlemenin başında denetler. */
export function uiDictionary({ langDir, dirs, root }) {
    let isBuild = false;
    return {
        name: 'kodmob-ui-dictionary',
        configResolved(config) {
            isBuild = config.command === 'build';
        },
        buildStart() {
            const problems = dictionaryProblems({ dictionaries: readDictionaries(langDir), files: sourceFiles(dirs), root });
            if (!problems.length) return;
            const message = `[arayüz sözlüğü] ${problems.length} sorun (src/shell/lang/):\n  ${problems.join('\n  ')}`;
            if (isBuild) throw new Error(message);
            console.warn(message);
        },
    };
}
