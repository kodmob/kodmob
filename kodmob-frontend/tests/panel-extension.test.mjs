/**
 * Panel uzantı noktası (profilin panel.js'i; src/panel/extension.js, project.js): projenin içerik türleri
 * ve özel sayfaları çatının dosyalarına dokunmadan adres tablosuna, menüye ve tura girer.
 * Çalıştırma: npm test (node --test; etkin profil kodmob).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import { fileURLToPath } from 'node:url';
import { FRAMEWORK_TYPES, panelTypes, projectPages } from '../src/panel/extension.js';
import { href, match, panelManifest, usePages, ROUTES } from '../src/panel/routes.js';
import { TYPES } from '../src/panel/types.js';
import { tourSteps } from '../src/panel/guide.js';
import { buildSections } from '../src/panel/meta.js';
import { runtimePagesChanged, runtimeTypes, useRuntimePages } from '../src/panel/runtime-pages.js';

test('türler: projeninkiler önce, paketlerinki ardından, blog çatıdan; tur metni türün tanımından', () => {
    assert.deepEqual(Object.keys(panelTypes({ courses: { slug: 'kurslar' } }, { products: { slug: 'urunler' } })), ['courses', 'products', 'posts', 'pages']);
    assert.deepEqual(Object.keys(TYPES), ['projects', 'services', 'references', 'posts', 'pages']);
    assert.equal(TYPES.posts, FRAMEWORK_TYPES.posts);
    // 4e (K85): türlerin listesi ve kaydı app'te; yönetimin İçerik'inde Sayfalar kalır. Blok sayfaları menüde değil
    // (Sayfa düzenleyiciden açılır).
    const content = buildSections(() => true).find((s) => s.key === 'content').pages.map((p) => p.key);
    assert.ok(content.includes('site-pages') && !content.includes('posts') && !content.includes('projects') && !content.includes('pages'));
    const all = () => true;
    const step = tourSteps(buildSections(all), all).find((s) => s.id === 'content');
    assert.doesNotMatch(step.text, /Portföy/, 'projenin türü yönetimin turunda yok (app\'te)');
});

test('paketin içerik türü: sunucunun listesinden; projenin ve çatının aynı adlı türü önce gelir', () => {
    useRuntimePages([], { products: { label: 'Ürünler', slug: 'urunler', record: 'product', can: 'km_manage_products' }, posts: { label: 'Başka blog' }, bad: 'x' });
    try {
        const types = runtimeTypes(new Set(['posts']));
        assert.deepEqual(Object.keys(types), ['products']);
        assert.equal(types.products.group, 'project');
        assert.equal(types.products.runtime, true);
        assert.equal(types.products.slug, 'urunler');
    } finally {
        useRuntimePages([], {});
    }
});

test('paket açılıp kapanınca panel yeniden açılır: yalnızca türü olan paket de (Oteller) sayılır', async () => {
    const page = { key: 'commerce-orders', script: 'panel/commerce-orders.js', template: 'panel/commerce-orders.html' };
    const products = { label: 'Ürünler', slug: 'urunler', record: 'product', can: 'km_manage_products' };
    const hotels = { label: 'Oteller', slug: 'oteller', record: 'hotel', can: 'km_manage_hotels' };
    const saved = globalThis.fetch;
    const serve = (body) => { globalThis.fetch = async () => ({ ok: true, json: async () => body }); };
    useRuntimePages([page], { products });
    try {
        serve({ pages: [page], types: { products } });
        assert.equal(await runtimePagesChanged(), false, 'aynı sayfalar ve türler');
        serve({ pages: [page], types: { products, hotels } });
        assert.equal(await runtimePagesChanged(), true, 'yeni tür (sayfası yok)');
        serve({ pages: [page], types: {} });
        assert.equal(await runtimePagesChanged(), true, 'kalkan tür');
        serve({ pages: [], types: { products } });
        assert.equal(await runtimePagesChanged(), true, 'kalkan sayfa');
        globalThis.fetch = async () => ({ ok: false, json: async () => ({}) });
        assert.equal(await runtimePagesChanged(), false, 'sunucu yanıt vermezse panel yeniden açılmaz');
    } finally {
        globalThis.fetch = saved;
        useRuntimePages([], {});
    }
});

test('özel sayfalar: anahtar ve şablon denetlenir, boşluklar dolar', () => {
    assert.throws(() => projectPages([{ key: 'Bad-Key', path: 'x', template: 'x.njk' }]));
    assert.throws(() => projectPages([{ key: 'reports', path: 'raporlar' }]), /template/);
    const [page] = projectPages([{ key: 'reports', path: 'raporlar/:tab?', label: 'Raporlar', template: 'panel/_reports.njk' }]);
    assert.equal(page.group, 'project');
    assert.equal(page.can, null);
});

test('özel sayfa adres tablosuna içerik türlerinden önce girer; çatının sayfasıyla çakışamaz', () => {
    usePages(projectPages([{ key: 'reports', path: 'raporlar/:tab?', label: 'Raporlar', template: 'panel/_reports.njk' }]));
    usePages(projectPages([{ key: 'reports', path: 'raporlar/:tab?', label: 'Raporlar', template: 'panel/_reports.njk' }]));
    assert.equal(ROUTES.filter((r) => r.name === 'reports').length, 1, 'iki kez eklenmez');
    assert.ok(ROUTES.findIndex((r) => r.name === 'reports') < ROUTES.findIndex((r) => r.name === 'editor'));
    assert.equal(href('reports'), '/yonetim/raporlar');
    assert.equal(match('/yonetim/raporlar').view, 'reports');
    assert.equal(panelManifest().routes.reports, 'raporlar/:tab?');
    assert.throws(() => usePages(projectPages([{ key: 'settings', path: 'x', template: 'x.njk' }])), /çatının sayfası/);
});

test('modüller derlemeye girmez: ne panel sayfaları ne blokları (sunucudan, çalışma anında)', () => {
    const read = (file) => fs.readFileSync(fileURLToPath(new URL(file, import.meta.url)), 'utf8');
    assert.equal(read('../src/panel/project.js').includes('virtual:'), false);
    assert.equal(/extensions|modules_path|KM_MODULES/.test(read('../vite.config.js')), false);
    assert.equal(fs.existsSync(fileURLToPath(new URL('../vite/extensions.js', import.meta.url))), false);
});
