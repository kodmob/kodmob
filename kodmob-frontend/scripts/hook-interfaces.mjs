#!/usr/bin/env node
/**
 * Kodmob 5.0 geçişi: 4.x modül sınıfını (taban sınıfın yöntemlerini ezen) kanca arayüzlerine geçirir
 * (docs/rehber/gecis-5.md).
 *
 *   node kodmob-frontend/scripts/hook-interfaces.mjs <dosya|klasör>... [--check]
 *
 * `class X extends Module` olan her PHP dosyasında sınıfın açık kanca yöntemleri (settings(), boot()…) bulunur;
 * karşılık gelen App\Core\Hooks arayüzleri `implements`'e ve `use` satırlarına eklenir (içe aktarımlar pint sırasıyla
 * araya girer, var olan sıraya dokunulmaz). Eşleme çatının kendisinden okunur (`App\Core\Module::HOOKS`). `--check`:
 * yazmaz, eksik olanları listeler (eksik varsa çıkış kodu 1). Dosyada birden çok sınıf varsa dokunmaz, elle çevrilmesi
 * için yazar.
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
const MODULE = path.join(ROOT, 'kodmob-core', 'app', 'Core', 'Module.php');
const NS = 'App\\Core\\Hooks\\';

/** Yöntem → arayüzün kısa adı, `Module::HOOKS`'tan (ör. settings → ProvidesSettings). */
export function hooks(source = fs.readFileSync(MODULE, 'utf8')) {
    const map = {};
    for (const m of source.matchAll(/'(\w+)'\s*=>\s*Hooks\\(\w+)::class/g)) map[m[1]] = m[2];
    if (!Object.keys(map).length) throw new Error(`Module::HOOKS okunamadı: ${MODULE}`);

    return map;
}

/** PHP-CS-Fixer `ordered_imports` (alpha): ters eğik çizgi boşluk sayılır, büyük / küçük harf ayrılmaz. */
const key = (name) => name.replace(/\\/g, ' ').toLowerCase();

/** @returns {{changed: boolean, added: string[], skipped?: string, source: string}} */
export function convert(source, map = hooks()) {
    const classes = source.match(/^\s*(?:final\s+|abstract\s+)?class\s+\w+/gm) ?? [];
    const header = source.match(/^((?:final\s+|abstract\s+)?class\s+\w+\s+extends\s+Module)(?:\s+implements\s+([^{]+?))?(\s*\{)/m);
    if (!header) return { changed: false, added: [], source };
    if (classes.length > 1) return { changed: false, added: [], skipped: 'dosyada birden çok sınıf', source };

    const methods = [...source.matchAll(/^\s*public\s+function\s+(\w+)\s*\(/gm)].map((m) => m[1]);
    const existing = (header[2] ?? '').split(',').map((s) => s.trim()).filter(Boolean);
    const short = new Set(existing.map((s) => s.replace(/^.*\\/, '')));
    const added = [...new Set(methods.filter((m) => map[m]).map((m) => map[m]))].filter((i) => !short.has(i)).sort();
    if (!added.length) return { changed: false, added, source };

    const list = [...existing, ...added].join(', ');
    let out = source.replace(header[0], `${header[1]} implements ${list}${header[3]}`);

    // İçe aktarımlar: sınıftan önceki `use X;` satırları arasına, sırasıyla.
    const lines = out.split(/\r?\n/);
    const eol = out.includes('\r\n') ? '\r\n' : '\n';
    const classLine = lines.findIndex((l) => /^(?:final\s+|abstract\s+)?class\s+\w+/.test(l));
    const uses = [];
    for (let i = 0; i < classLine; i++) {
        const m = lines[i].match(/^use\s+([A-Za-z0-9_\\]+)(?:\s+as\s+\w+)?;$/);
        if (m) uses.push({ i, name: m[1] });
    }
    if (!uses.length) throw new Error('içe aktarım satırı yok (en az App\\Core\\Module olmalı)');
    for (const iface of added) {
        const name = NS + iface;
        if (uses.some((u) => u.name === name)) continue;
        const after = uses.find((u) => key(u.name) > key(name));
        const at = after ? after.i : uses[uses.length - 1].i + 1;
        lines.splice(at, 0, `use ${name};`);
        for (const u of uses) if (u.i >= at) u.i++;
        uses.push({ i: at, name });
    }
    out = lines.join(eol);

    return { changed: true, added, source: out };
}

function* phpFiles(target) {
    const stat = fs.statSync(target);
    if (stat.isFile()) {
        if (target.endsWith('.php')) yield target;
        return;
    }
    for (const entry of fs.readdirSync(target, { withFileTypes: true })) {
        if (['vendor', 'node_modules', '.git'].includes(entry.name)) continue;
        yield* phpFiles(path.join(target, entry.name));
    }
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const args = process.argv.slice(2);
    const check = args.includes('--check');
    const targets = args.filter((a) => !a.startsWith('--'));
    if (!targets.length) {
        console.error('Kullanım: node kodmob-frontend/scripts/hook-interfaces.mjs <dosya|klasör>... [--check]');
        process.exit(2);
    }
    const map = hooks();
    let pending = 0;
    for (const target of targets) {
        for (const file of phpFiles(target)) {
            const result = convert(fs.readFileSync(file, 'utf8'), map);
            if (result.skipped) {
                console.log(`[kanca] ${file}: ${result.skipped}; elle çevirin`);
                pending++;
            } else if (result.changed) {
                pending++;
                console.log(`[kanca] ${file}: ${result.added.join(', ')}`);
                if (!check) fs.writeFileSync(file, result.source);
            }
        }
    }
    console.log(check ? `[kanca] ${pending} dosyada eksik arayüz` : `[kanca] ${pending} dosya`);
    process.exit(check && pending ? 1 : 0);
}
