/**
 * Çatı dosyası koruması: ürün deposunda çatının dosyaları (kodmob.json `framework`) yalnızca `kodmob:upgrade` ile
 * değişir. Kurallar kodmob-core App\Core\Setup\FrameworkFiles ile aynıdır (desen, `!` istisnası, CRLF'den bağımsız özet);
 * PHP gerekmez, git kancası her bilgisayarda çalışsın.
 *
 *   node kodmob-frontend/scripts/framework-check.mjs            kilide (kodmob.lock.json) göre değişmiş çatı dosyaları
 *   node kodmob-frontend/scripts/framework-check.mjs --staged   commit'e alınanlar (.githooks/pre-commit bunu çalıştırır)
 *   node kodmob-frontend/scripts/framework-check.mjs --install  kancayı bu depoda açar (core.hooksPath = .githooks;
 *                                                               `npm install` bunu kendiliğinden yapar: package.json prepare)
 *   --root=<klasör>   deponun kökü (boşsa bu betiğin iki üstü)
 *
 * Neden geçer / neden durur: `kodmob:upgrade` dosyalarla birlikte kilidi de yazar, commit'teki çatı dosyaları
 * commit'teki kilitle aynı olur ve kanca geçer. Elle değiştirilmiş çatı dosyası kilitle tutmaz ve commit durur.
 * Ne yapılır: çatıya gereken değişiklik çatının deposunda yapılır, sürümle gelir; projeye özgü kalacaksa yol
 * kodmob.json `project` listesine eklenir (güncelleme korur). Acil ve bilerek: `git commit --no-verify`.
 *
 * Çatının geliştirildiği depoda (kökte `.kodmob-source`) denetim yapılmaz.
 */
import { spawnSync } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { PROJECT_DEPS, parseProjectDeps, roleOf, stripExtras } from './project-deps.mjs';

export const SOURCE_MARKER = '.kodmob-source';

/** FrameworkFiles::regex ile aynı: `**` / `**\/` klasörler dahil, `*` bir parça içinde, gerisi harfi harfine. */
export function patternRegex(pattern) {
    let out = '';
    for (let i = 0; i < pattern.length; i++) {
        const c = pattern[i];
        if (c === '*' && pattern[i + 1] === '*') {
            i++;
            if (pattern[i + 1] === '/') {
                i++;
                out += '(?:.*/)?';
            } else {
                out += '.*';
            }
        } else if (c === '*') {
            out += '[^/]*';
        } else {
            out += c.replace(/[.*+?^${}()|[\]\\#-]/g, '\\$&');
        }
    }
    return new RegExp(`^${out}$`, 's');
}

/** FrameworkFiles::matches ile aynı: `!` ile başlayan desen istisnadır. */
export function matches(file, patterns) {
    let hit = false;
    for (const pattern of patterns) {
        if (pattern.startsWith('!')) {
            if (patternRegex(pattern.slice(1)).test(file)) return false;
        } else if (!hit && patternRegex(pattern).test(file)) {
            hit = true;
        }
    }
    return hit;
}

/**
 * FrameworkFiles::owns ile aynı; üretilen dosyalar (kodmob.json `generated`, ör. resources/messages.json) da sayılmaz:
 * proje onları komutla yeniden üretir, güncelleme çakışma çıkarmaz.
 */
export function owns(file, manifest) {
    return !(manifest.merge ?? []).includes(file)
        && !(manifest.generated ?? []).includes(file)
        && matches(file, manifest.framework ?? [])
        && !matches(file, manifest.project ?? [])
        && !matches(file, manifest.exclude ?? []);
}

/** FrameworkFiles::hash ile aynı: metinde (ilk 8000 baytta NUL yoksa) CRLF → LF, sonra sha256. */
export function hashContent(buffer) {
    const binary = buffer.subarray(0, 8000).includes(0);
    const data = binary ? buffer : Buffer.from(buffer.toString('latin1').replaceAll('\r\n', '\n'), 'latin1');
    return crypto.createHash('sha256').update(data).digest('hex');
}

function git(root, args, input) {
    const r = spawnSync('git', args, { cwd: root, input, maxBuffer: 1 << 30 });
    if (r.status !== 0) return null;
    return r.stdout;
}

/** Index'teki (commit'e alınmış) dosyaların içeriği: tek `git cat-file --batch` çağrısı. */
function stagedContents(root, files) {
    const out = new Map();
    if (files.length === 0) return out;
    const buf = git(root, ['cat-file', '--batch'], files.map((f) => `:${f}\n`).join(''));
    if (!buf) return out;
    let pos = 0;
    for (const file of files) {
        const nl = buf.indexOf(0x0a, pos);
        const header = buf.subarray(pos, nl).toString();
        pos = nl + 1;
        if (header.endsWith(' missing')) continue;
        const size = Number(header.split(' ')[2]);
        out.set(file, buf.subarray(pos, pos + size));
        pos += size + 1;
    }
    return out;
}

function readJson(buffer) {
    try {
        return buffer ? JSON.parse(buffer.toString('utf8')) : null;
    } catch {
        return null;
    }
}

/**
 * Kilitle tutmayan çatı dosyaları.
 * @returns {{ skipped?: string, changed: string[], added: string[], deleted: string[] }}
 */
export function check(root, { staged = false } = {}) {
    if (fs.existsSync(path.join(root, SOURCE_MARKER))) return { skipped: 'çatının kaynağı (.kodmob-source)', changed: [], added: [], deleted: [] };
    const fromIndex = (name) => (staged ? git(root, ['cat-file', 'blob', `:${name}`]) : null);
    const fromDisk = (name) => (fs.existsSync(path.join(root, name)) ? fs.readFileSync(path.join(root, name)) : null);
    const manifest = readJson(fromIndex('kodmob.json') ?? fromDisk('kodmob.json'));
    const lock = readJson(fromIndex('kodmob.lock.json') ?? fromDisk('kodmob.lock.json'));
    if (!manifest?.framework || !lock?.files) return { skipped: 'kodmob.json ya da kodmob.lock.json yok', changed: [], added: [], deleted: [] };

    // Projenin kendi paketleri (kodmob.project.json, project-deps.mjs): bağımlılık dosyası paketler çıkarılarak
    // karşılaştırılır, projenin paketini taşıyan kilit dosyası denetlenmez.
    const deps = parseProjectDeps(fromIndex(PROJECT_DEPS) ?? fromDisk(PROJECT_DEPS));

    const result = { changed: [], added: [], deleted: [] };
    const compare = (file, content) => {
        const expected = lock.files[file];
        const role = roleOf(file);
        if (role && deps[role.target] && content !== null) {
            if (role.kind === 'lock') return;
            content = stripExtras(content, role.target, deps);
        }
        if (content === null) {
            if (expected) result.deleted.push(file);
        } else if (!expected) {
            result.added.push(file);
        } else if (hashContent(content) !== expected) {
            result.changed.push(file);
        }
    };

    if (staged) {
        const raw = git(root, ['diff', '--cached', '--name-status', '-z', '--no-renames']);
        const parts = raw ? raw.toString('utf8').split('\0').filter(Boolean) : [];
        const entries = [];
        for (let i = 0; i + 1 < parts.length; i += 2) entries.push({ status: parts[i], file: parts[i + 1] });
        const owned = entries.filter((e) => owns(e.file, manifest));
        const contents = stagedContents(root, owned.filter((e) => e.status !== 'D').map((e) => e.file));
        for (const e of owned) compare(e.file, e.status === 'D' ? null : (contents.get(e.file) ?? null));
    } else {
        const raw = git(root, ['ls-files', '-z']);
        const tracked = raw ? raw.toString('utf8').split('\0').filter(Boolean) : [];
        const seen = new Set();
        for (const file of tracked) {
            if (!owns(file, manifest)) continue;
            seen.add(file);
            compare(file, fromDisk(file));
        }
        for (const file of Object.keys(lock.files)) {
            if (!seen.has(file) && !fs.existsSync(path.join(root, file))) result.deleted.push(file);
        }
    }
    for (const list of Object.values(result)) list.sort();
    return result;
}

function install(root) {
    if (!fs.existsSync(path.join(root, '.githooks', 'pre-commit'))) return;
    const top = git(root, ['rev-parse', '--show-toplevel']);
    if (!top || path.resolve(top.toString().trim()) !== path.resolve(root)) return;
    const current = git(root, ['config', '--get', 'core.hooksPath'])?.toString().trim();
    if (current === '.githooks') return;
    if (current) {
        console.warn(`[framework-check] core.hooksPath zaten "${current}": çatı koruması açılmadı.`);
        return;
    }
    git(root, ['config', 'core.hooksPath', '.githooks']);
    console.log('[framework-check] Çatı koruması açıldı (core.hooksPath = .githooks).');
}

function main() {
    const args = process.argv.slice(2);
    const rootArg = args.find((a) => a.startsWith('--root='));
    const root = path.resolve(rootArg ? rootArg.slice(7) : path.join(path.dirname(fileURLToPath(import.meta.url)), '..', '..'));
    if (args.includes('--install')) return install(root);

    const staged = args.includes('--staged');
    const r = check(root, { staged });
    if (r.skipped) {
        if (!staged) console.log(`[framework-check] Denetim yok: ${r.skipped}.`);
        return;
    }
    const total = r.changed.length + r.added.length + r.deleted.length;
    if (total === 0) {
        if (!staged) console.log('[framework-check] Çatı dosyaları kurulu sürümle aynı.');
        return;
    }
    const show = (label, list) => {
        if (list.length === 0) return;
        console.error(`  ${label} (${list.length}):`);
        for (const f of list.slice(0, 40)) console.error(`    ${f}`);
        if (list.length > 40) console.error(`    … ${list.length - 40} dosya daha`);
    };
    console.error(staged
        ? `[framework-check] Commit durdu: ${total} çatı dosyası kurulu çatı sürümünden (kodmob.lock.json) farklı.`
        : `[framework-check] ${total} çatı dosyası kurulu çatı sürümünden (kodmob.lock.json) farklı.`);
    show('değişmiş', r.changed);
    show('çatıda yok, eklenmiş', r.added);
    show('silinmiş', r.deleted);
    console.error([
        '  Çatı dosyası yalnızca kodmob:upgrade ile değişir. Seçenekler:',
        '    - Değişiklik her projeye gerekiyorsa çatının deposunda yapın; sürümle gelir.',
        '    - Bu projeye özgü kalacaksa yolu kodmob.json "project" listesine ekleyin (güncelleme korur).',
        '    - Projenin kendi npm / composer paketi: kodmob.project.json, sonra node kodmob-frontend/scripts/project-deps.mjs apply',
        '    - Acil ve bilerek: git commit --no-verify',
    ].join('\n'));
    process.exitCode = 1;
}

if (process.argv[1] && import.meta.url === pathToFileURL(path.resolve(process.argv[1])).href) main();
