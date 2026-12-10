/**
 * Uçtan uca testlerin deneme profili (e2e/portfoy-profil.mjs): başlangıç profilinin kopyası + deneme türlerinin
 * sayfaları. Başlangıç profili değişince deneme profili de değişir; çatının senaryoları projenin türlerine bağlı kalmaz.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { deepMerge, portfoyProfil } from '../e2e/portfoy-profil.mjs';
import { TYPES } from '../e2e/portfoy/ek.js';

const TV = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const STARTER = path.join(TV, 'src', 'profiles', 'starter');
const load = (file) => import(`${pathToFileURL(file).href}?t=${Date.now()}`);

test('deneme profili: başlangıç profilinin rotaları + projeler 404\'ün önünde; site, sözlük ve panel ekleri', async () => {
    // Başlangıç profiliyle aynı derinlikte (göreli içe aktarımlar çalışsın), .e2e altında: git ve çatı taraması dışı.
    const dir = portfoyProfil({ dir: path.join(TV, 'e2e', '.e2e', 'birim-profil') });
    try {
        const { ROUTES } = await load(path.join(dir, 'routes.config.js'));
        const { ROUTES: STARTER_ROUTES } = await load(path.join(STARTER, 'routes.config.js'));
        const names = ROUTES.map((r) => r.name);
        for (const r of STARTER_ROUTES) assert.ok(names.includes(r.name), `başlangıç rotası: ${r.name}`);
        assert.ok(names.indexOf('project') < names.indexOf('notFound'), 'kayıt sayfası 404\'ün önünde');
        assert.equal(ROUTES.find((r) => r.name === 'project').paths.tr, '/projeler/:slug/');

        const { SITE } = await load(path.join(dir, 'site.config.js'));
        const { SITE: STARTER_SITE } = await load(path.join(STARTER, 'site.config.js'));
        assert.deepEqual(SITE.profile.modules, STARTER_SITE.profile.modules);
        assert.deepEqual(SITE.profile.contentTypes, ['projects', 'services', 'references', 'ads']);
        assert.equal(SITE.vocab.blogCategories, STARTER_SITE.vocab.blogCategories);
        assert.equal(SITE.vocab.projectCategories, 'projects.categories');

        const tr = JSON.parse(fs.readFileSync(path.join(dir, 'i18n', 'tr.json'), 'utf8'));
        assert.equal(tr.nav.projects, 'Projeler');
        assert.ok(tr.nav.blog, 'başlangıç profilinin sözlüğü yerinde');

        const { TYPES: PANEL } = await load(path.join(dir, 'panel.js'));
        assert.equal(PANEL.projects.slug, 'projeler');
        assert.ok(fs.existsSync(path.join(dir, 'pages', 'home', 'index.njk')));
        assert.ok(fs.existsSync(path.join(dir, 'pages', 'project', 'index.njk')));
        assert.ok(!fs.existsSync(path.join(dir, 'tests')), 'başlangıç profilinin birim testleri kopyalanmaz');
    } finally {
        fs.rmSync(dir, { recursive: true, force: true });
    }
});

test('deneme türleri çatının test türleri (kodmob-core tests/Support/Portfolio)', () => {
    for (const cls of TYPES) {
        const file = path.join(TV, '..', 'kodmob-core', `${cls.replace(/^Tests\\/, 'tests/').replace(/\\/g, '/')}.php`);
        assert.ok(fs.existsSync(file), file);
    }
});

test('deepMerge: nesneler derin, dizi ve düz değer üstteki', () => {
    assert.deepEqual(deepMerge({ a: { b: 1, c: [1] }, d: 1 }, { a: { c: [2], e: 3 } }), { a: { b: 1, c: [2], e: 3 }, d: 1 });
});

test('uçtan uca ortamı yalnızca senaryoların andığı paketleri kurar (requires: modules / packages)', async () => {
    const { scenarioKeys } = await import('../e2e/scenario-keys.mjs');
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'km-specs-'));
    fs.mkdirSync(path.join(dir, 'alt'));
    fs.writeFileSync(path.join(dir, 'a.spec.js'), "test('x', async ({ request }) => {\n    await requires(request, { packages: ['briefs'], modules: ['briefs', \"tasks\"] });\n    const seed = { packages: [{ key: 'standart' }] };\n});\n");
    fs.writeFileSync(path.join(dir, 'alt', 'b.spec.js'), "await requires(request, { modules: ['members'] });\n");
    fs.writeFileSync(path.join(dir, 'yardimci.js'), "await requires(request, { modules: ['social'] });\n");
    assert.deepEqual([...scenarioKeys([dir, path.join(dir, 'yok')])].sort(), ['briefs', 'members', 'tasks'], 'requires dışındaki dizi ve senaryo olmayan dosya sayılmaz');
    fs.rmSync(dir, { recursive: true, force: true });

    const real = scenarioKeys([fileURLToPath(new URL('../e2e/specs', import.meta.url))]);
    for (const key of ['briefs', 'collab', 'newsletter', 'orgs', 'tasks']) assert.ok(real.has(key), `${key}: senaryosu var`);
    for (const key of ['stripe', 'paytr']) assert.ok(!real.has(key), `${key}: senaryosu yok, ortama girmez (Mağaza'ya bağlı)`);
});
