/**
 * Yönetimin stil paketi (styles/panel/index.css) sınıfları `@source` ile taradığı dosyalardan üretir (Tailwind 4): sayfanın
 * kullandığı bir şablon taranmıyorsa yalnızca orada geçen sınıflar (ör. `lg:flex`) pakete girmez, öğe görünmez kalır
 * (6.0 3f1: ortak kabuk shell/layout.njk'ye taşınınca üst çubuktaki ad ve rol geniş ekranda gizli kaldı). Bu test
 * yönetimin sayfasından (`extends` / `include`) ulaşılan her şablonun taranan bir yerde olduğunu denetler. Sitenin
 * paketi (styles/app.css) ortak kabuğu taramaz: sitenin stiline yönetimin sınıfları girmesin.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const SRC = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../src');
const rel = (file) => path.relative(SRC, file).split(path.sep).join('/');

/** CSS dosyasının `@source` / `@source not` yolları (src'ye göre). */
function sources(cssFile) {
    const dir = path.dirname(cssFile);
    const css = fs.readFileSync(cssFile, 'utf-8');
    const read = (re) => [...css.matchAll(re)].map((m) => rel(path.resolve(dir, m[1])));
    return { include: read(/@source\s+"([^"]+)"/g), exclude: read(/@source\s+not\s+"([^"]+)"/g) };
}

const covers = (list, file) => list.some((p) => file === p || file.startsWith(`${p}/`));

/** Şablondan `extends` / `include` ile ulaşılan çatı şablonları (değişkenli yollar atlanır). */
function templates(entry, seen = new Set()) {
    if (seen.has(entry)) return seen;
    seen.add(entry);
    const source = fs.readFileSync(path.join(SRC, entry), 'utf-8');
    for (const m of source.matchAll(/\{%-?\s*(?:extends|include)\s+"([^"]+)"/g)) {
        if (fs.existsSync(path.join(SRC, m[1]))) templates(m[1], seen);
    }
    return seen;
}

test("yönetimin stil paketi yönetimin ve app'in bütün şablonlarını tarar", () => {
    const { include } = sources(path.join(SRC, 'styles/panel/index.css'));
    const used = new Set([...templates('pages/panel/index.njk'), ...templates('pages/app/index.njk')]);
    const missing = [...used].filter((file) => !covers(include, file));
    assert.deepEqual(missing, [], `styles/panel/index.css'e @source ekleyin:\n${missing.join('\n')}`);
});

test("sitenin stil paketi ortak kabuğu ve app'i taramaz", () => {
    const { exclude } = sources(path.join(SRC, 'styles/app.css'));
    for (const file of ['shell/layout.njk', 'pages/app/index.njk', 'app/app.js']) assert.ok(covers(exclude, file), `styles/app.css: @source not → ${file}`);
});
