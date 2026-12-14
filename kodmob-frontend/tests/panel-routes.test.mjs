/**
 * Panel rota tablosu (src/panel/routes.js) — kodmob-core ile ortak vektörler.
 * Çalıştırma: npm test (node --test).
 *
 * Vektörler kodmob-core/tests/fixtures/panel-urls.json'dadır; PHP tarafı (PanelUrl) aynı
 * dosyayla sınanır. Ayrıca kodmob-core'nin test manifest'indeki `panel` bölümü bu tabloyla
 * aynı olmalı (iki taraf farklı tabloyla çalışmasın).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { href, match, fromLegacyHash, toPanelUrl, panelManifest, panelBaseFor, ROUTES, useSiteLocale } from '../src/panel/routes.js';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const API_TESTS = path.resolve(HERE, '../../kodmob-core/tests');
const vectors = JSON.parse(fs.readFileSync(path.join(API_TESTS, 'fixtures/panel-urls.json'), 'utf-8'));

// Konsol hatalarını (bilinmeyen rota uyarıları) test çıktısına basma.
console.error = () => {};

test('href: rota + parametre → adres', () => {
    for (const v of [...vectors.urls, ...vectors.fallbacks]) {
        assert.equal(href(v.name, v.params, v.query), v.url, `${v.name} ${JSON.stringify(v.params)}`);
    }
});

test('İngilizce site: kök /manage, İngilizce adlar (href + gidiş-dönüş)', () => {
    useSiteLocale('en');
    try {
        for (const v of vectors.urlsEn) {
            assert.equal(href(v.name, v.params, v.query), v.url, `en ${v.name} ${JSON.stringify(v.params)}`);
            const [pathname, search = ''] = v.url.split('?');
            const route = match(pathname, search);
            assert.equal(route.name, v.name, `en match ${v.url}`);
            assert.equal(route.canonical.split('?')[0], pathname, `en kanonik ${v.url}`);
        }
    } finally {
        useSiteLocale('tr');
    }
});

test('match: adres → aynı rota ve parametreler (gidiş-dönüş)', () => {
    for (const v of vectors.urls) {
        const [pathname, search = ''] = v.url.split('?');
        const route = match(pathname, search);
        assert.equal(route.name, v.name, v.url);
        assert.equal(href(route.name, route), pathname, `gidiş-dönüş: ${v.url}`);
    }
});

test('match: kenar durumları ve kanonik adres', () => {
    for (const v of vectors.matches) {
        const route = match(v.path, v.query || '');
        assert.equal(route.name, v.name, v.path);
        if (v.canonical) assert.equal(route.canonical, v.canonical, v.path);
    }
});

test('eski hash adresleri', () => {
    for (const v of vectors.legacy) {
        assert.equal(fromLegacyHash(v.hash), v.url, v.hash);
        assert.equal(toPanelUrl(v.hash), v.url, `toPanelUrl ${v.hash}`);
        assert.equal(toPanelUrl(`/panel/${v.hash}`), v.url, `toPanelUrl /panel/${v.hash}`);
    }
    // 5.x'in kökü (bildirimlerde, e-postalarda saklı): yeni köke; tanınmayan sayfa adı olduğu gibi kalır.
    assert.equal(toPanelUrl('/panel/talepler/3'), '/yonetim/talepler/3');
    assert.equal(toPanelUrl('/panel/diger-islemler'), '/yonetim/tum-islemler');
    assert.equal(toPanelUrl('/panel/kilavuz?rehber=site'), '/yonetim/kilavuz/site');
    assert.equal(toPanelUrl('https://kodmob.com/'), 'https://kodmob.com/');
});

test('her rotanın en az bir vektörü var', () => {
    const covered = new Set(vectors.urls.map((v) => v.name));
    for (const r of ROUTES) assert.ok(covered.has(r.name), `vektör yok: ${r.name}`);
});

test('kodmob-core test manifest\'i aynı rota tablosunu taşıyor', () => {
    const manifest = JSON.parse(fs.readFileSync(path.join(API_TESTS, 'fixtures/site/km-manifest.json'), 'utf-8'));
    assert.deepEqual(manifest.panel, panelManifest());
});

test('eski Ayarlar adresleri yeni sayfalara açılır (kanonik adres yenisi)', () => {
    assert.equal(match('/yonetim/ayarlar').view, 'projectSettings');
    assert.equal(match('/yonetim/ayarlar').canonical, '/yonetim/proje-ayarlari');
    const mail = match('/panel/ayarlar/e-posta');
    assert.deepEqual([mail.view, mail.tab, mail.canonical], ['settings', 'mail', '/yonetim/sistem-ayarlari/e-posta']);
});

test('eski Metinler adresi Sayfa düzenleyiciye açılır (6.0: sayfa metinleri bloklarda)', () => {
    const old = match('/panel/diller/metinler');
    assert.deepEqual([old.name, old.canonical], ['builder', '/yonetim/sayfa-duzenleyici']);
});

test('kök ve adres dili sitenin varsayılan dilinden; öbür dilin ve 5.x adresleri yenisine (K35)', () => {
    assert.deepEqual(['tr', 'en', 'de', 'ar'].map(panelBaseFor), ['/yonetim', '/manage', '/manage', '/manage']);
    useSiteLocale('en');
    try {
        assert.equal(href('languages', { tab: 'urls' }), '/manage/polyglot/urls');
        assert.equal(href('guide', { guide: 'site' }), '/manage/guide/site');
        // Dili değişen sitenin ya da 5.x'in Türkçe adresi: İngilizcesine çevrilir.
        const old = match('/panel/sistem-ayarlari/yedekleme');
        assert.deepEqual([old.name, old.tab, old.canonical], ['settings', 'backup', '/manage/system-settings/backup']);
        assert.equal(match('/manage/site-pages').canonical, '/manage/pages');
        assert.equal(match('/manage/projeler/12').canonical, '/manage/projects/12');
        assert.equal(toPanelUrl('/panel/diller/saglik'), '/manage/polyglot/health');
        assert.equal(panelManifest().base, '/manage');
        assert.equal(panelManifest().locale, 'en');
    } finally {
        useSiteLocale('tr');
    }
});

test('replaceUrl yalnızca aynı sayfanın adresini yazar (geç kalan sayfa, kişi başka sayfadayken adresi geri almaz)', async () => {
    const { replaceUrl } = await import('../src/panel/routes.js');
    const written = [];
    const saved = { window: globalThis.window, history: globalThis.history, CustomEvent: globalThis.CustomEvent };
    globalThis.window = { location: { pathname: '/yonetim/sistem-ayarlari', search: '' }, dispatchEvent() {} };
    globalThis.history = { state: null, replaceState: (state, title, url) => written.push(url) };
    globalThis.CustomEvent ??= class { constructor(type, init) { this.type = type; this.detail = init?.detail; } };
    try {
        replaceUrl('/yonetim/seo/ayarlar');
        assert.deepEqual(written, [], 'başka sayfanın adresi yazılmaz');
        replaceUrl('/yonetim/sistem-ayarlari/e-posta');
        assert.deepEqual(written, ['/yonetim/sistem-ayarlari/e-posta'], 'aynı sayfanın sekmesi yazılır');
        globalThis.window.location.pathname = '/yonetim/projeler/yeni';
        replaceUrl('/yonetim/blog/12');
        assert.equal(written.length, 1, 'başka içerik türünün düzenleyicisi de başka sayfadır');
    } finally {
        Object.assign(globalThis, saved);
    }
});
