/**
 * Sağdan sola dil (Arapça; CHANGELOG "Arapça ve sağdan sola düzen"): sitenin şablon ve stillerinde yön mantıksal yazılır
 * (ms-/me-, ps-/pe-, start-/end-, text-start, border-s, margin-inline-start…), soldan sağa dilde görünüm aynıdır.
 * Panel, app (pages/app) ve ortak kabukları (shell/layout.njk; arayüz dili Türkçe ya da İngilizce, K52) ve panel bileşenleri
 * (grid, takvim, grafik) soldan sağa kalır, taranmaz. Bilerek fiziksel olanlar
 * (ortalama `left-1/2`, `rtl:` önekli karşılığı yanında `origin-top-right`) izin listesinde; CSS'teki `left:` / `right:`
 * konumları (imleç, süsleme) taranmaz, kenar boşluğu, iç boşluk, kenarlık ve hizalama taranır.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const FRONT = path.resolve(HERE, '..');
const CORE = path.resolve(FRONT, '../kodmob-core');

/** Sitenin dosyaları: çatının stilleri, bileşenleri, blokları, düzeni, site sayfaları; kurulu paketlerin site kaynakları. */
const ROOTS = [
    ...['styles', 'ui', 'blocks', 'layouts', 'shell', 'macros', 'pages'].map((d) => path.join(FRONT, 'src', d)),
    ...(fs.existsSync(path.join(CORE, 'extensions'))
        ? fs.readdirSync(path.join(CORE, 'extensions')).flatMap((m) => ['site/src', 'blocks'].map((d) => path.join(CORE, 'extensions', m, d)))
        : []),
].filter((d) => fs.existsSync(d));
const SKIPPED = new Set(['panel', '_ui-panel', 'app', 'grid', 'calendar', 'chart', 'attachments']);
const skipped = (file) => file.split(/[\\/]/).some((part) => SKIPPED.has(part)) || /shell[\\/]layout\.njk$/.test(file);

const CLASS = /(?:^|[\s"'`:])(-?(?:(?:ml|mr|pl|pr|left|right|rounded-[lr]|rounded-[tb][lr]|border-[lr])(?:-[\w./[\]%]+)?|text-left|text-right|float-left|float-right|origin-(?:top|bottom)-(?:left|right)))(?=[\s"'`;]|$)/g;
const PROP = /(?:^|[\s;{])((?:margin|padding|border)-(?:left|right)(?:-[\w-]+)?|text-align:\s*(?:left|right))\s*[:;]/g;
/** Bilerek fiziksel: yatay ortalama (iki yönde aynı), RTL karşılığı yanında yazılı köken. */
const ALLOWED = new Set(['left-1/2', 'origin-top-right']);
/** Sınıf adı gibi görünen CSS değerleri (`left`, `right` tek başına) sınıf sayılmaz: sonek ya da text-/float-/origin- gerekir. */
const isClass = (c) => c !== 'left' && c !== 'right' && c !== '-left' && c !== '-right';

const walk = (dir) => fs.readdirSync(dir, { withFileTypes: true }).flatMap((e) => {
    const file = path.join(dir, e.name);
    return e.isDirectory() ? walk(file) : [file];
});

test('sitenin şablon ve stillerinde fiziksel yön yok (sağdan sola dil)', () => {
    const problems = [];
    for (const root of ROOTS) {
        for (const file of walk(root).filter((f) => /\.(njk|html|css)$/.test(f) && !skipped(f))) {
            // Modülün derlenmiş site çıktısı kaynağıyla aynı (module:build --check); yalnızca kaynak (site/src) taranır.
            const parts = file.split(/[\\/]/);
            if (parts.includes('site') && !parts.includes('src')) continue;
            fs.readFileSync(file, 'utf-8').split('\n').forEach((line, i) => {
                // `rtl:` / `ltr:` önekli sınıf bilerek yöne özgüdür.
                const hits = [...line.matchAll(CLASS)].filter((m) => !/(?:rtl|ltr):$/.test(line.slice(0, m.index + m[0].indexOf(m[1]))))
                    .map((m) => m[1]).filter((c) => isClass(c) && !ALLOWED.has(c))
                    .concat([...line.matchAll(PROP)].map((m) => m[1]));
                if (hits.length) problems.push(`${path.relative(FRONT, file)}:${i + 1} ${hits.join(' ')}`);
            });
        }
    }
    assert.deepEqual(problems, [], 'Mantıksal karşılığı kullanın: ms-/me-, ps-/pe-, start-/end-, text-start/end, border-s/e, rounded-s/e, margin-inline-*');
});

test('yön bildiren ikonlar sağdan solda aynalanır, karusel yönü okur', () => {
    const css = fs.readFileSync(path.join(FRONT, 'src/styles/components.css'), 'utf-8');
    for (const icon of ['arrow-right', 'chevron-right', 'chevron-left']) {
        assert.ok(css.includes(`[href="#i-${icon}"]`) && css.includes('[dir="rtl"] .icon:has(> use:is('), icon);
    }
    assert.match(fs.readFileSync(path.join(FRONT, 'src/ui/carousel/carousel.js'), 'utf-8'), /direction === 'rtl'/);
});
