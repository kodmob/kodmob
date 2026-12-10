/**
 * Sayfalar listesi (src/domain/site-pages.js `sitePageRows`): Sayfa düzenleyicinin verisinden (GET /admin/layouts)
 * tablo satırları. Üç tür: site sayfası, kayıt şablonu (örnek kaydın adresi), blok sayfası (taslak / yayında);
 * blok sayfalarının ortak şablonu listede değil. Yayımlanmamış değişiklik ve son değişiklik sayfanın bölgelerinden.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { sitePageRows } from '../src/domain/site-pages.js';

const data = {
    defaultLocale: 'tr',
    locales: ['tr', 'en', 'de'],
    pages: [
        { name: 'home', label: 'Ana Sayfa', dynamic: null, paths: { tr: '/', en: '/en/' }, zones: ['home.hero', 'site.footer'] },
        { name: 'post', label: 'Blog · kayıt sayfası', dynamic: 'post', paths: { tr: '/blog/:slug/' }, zones: ['post.after'], samples: { tr: '/blog/merhaba/' } },
        { name: 'product', label: 'Mağaza', dynamic: 'product', paths: { tr: '/magaza/:slug/' }, zones: [], samples: {} },
        { name: 'page', label: 'Blok sayfası', dynamic: 'page', records: true, paths: { tr: '/:slug/' }, zones: ['page.main'] },
        { name: 'page@7', label: 'Kampanya', dynamic: null, record: { id: 7, status: 'draft', locales: { tr: 'draft', en: 'publish' } }, paths: { tr: '/kampanya/', en: '/en/campaign/' }, zones: ['page.main@7'] },
    ],
    zones: {
        'home.hero': { draft: null, publishedAt: '2026-11-30T10:00:00Z' },
        'site.footer': { draft: [{}], draftAt: '2026-12-01T09:00:00Z', publishedAt: '2026-11-01T10:00:00Z' },
        'post.after': { draft: null, publishedAt: null },
        'page.main@7': { draft: [{}], draftAt: '2026-12-02T08:00:00Z' },
    },
};

test('türler, adresler, durum; blok sayfalarının ortak şablonu listede yok', () => {
    const rows = Object.fromEntries(sitePageRows(data).map((r) => [r.name, r]));
    assert.deepEqual(Object.keys(rows), ['home', 'post', 'product', 'page@7']);
    assert.equal(rows.home.kind, 'site');
    assert.equal(rows.home.url, '/');
    assert.deepEqual(rows.home.languages, [{ code: 'tr', ok: true }, { code: 'en', ok: true }, { code: 'de', ok: false }], 'sitenin her dili; sayfanın adresi olmayan dil eksik');
    assert.deepEqual(rows['page@7'].languages, [{ code: 'tr', ok: false }, { code: 'en', ok: true }, { code: 'de', ok: false }], 'blok sayfasında dil yayındaysa var');
    assert.equal(rows.post.kind, 'template');
    assert.equal(rows.post.url, '/blog/merhaba/', 'kayıt şablonu sitede örnek kaydın adresiyle');
    assert.equal(rows.product.url, '', 'örnek kayıt yoksa Sitede gör yok (adreste :slug var)');
    assert.equal(rows['page@7'].kind, 'block');
    assert.equal(rows['page@7'].status, 'draft');
    assert.equal(rows['page@7'].recordId, 7);
});

test('yayımlanmamış değişiklik ve son değişiklik sayfanın bölgelerinden', () => {
    const rows = Object.fromEntries(sitePageRows(data).map((r) => [r.name, r]));
    assert.equal(rows.home.draft, true, 'bölgelerinden birinde taslak var');
    assert.equal(rows.home.changedAt, '2026-12-01T09:00:00Z');
    assert.equal(rows.post.draft, false);
    assert.equal(rows.post.changedAt, null);
    assert.equal(rows['page@7'].changedAt, '2026-12-02T08:00:00Z');
});

test('etkin / pasif ve silme: hangi sayfada hangisi (K28)', () => {
    const pages = [...data.pages, { name: 'contact', label: 'İletişim', dynamic: null, paths: { tr: '/iletisim/' }, zones: [] }, { name: 'notFound', label: 'Bulunamadı', dynamic: null, paths: { tr: '/404.html' }, zones: [] }];
    const rows = Object.fromEntries(sitePageRows({ ...data, pages, off: ['contact'] }).map((r) => [r.name, r]));
    assert.equal(rows.contact.status, 'off', 'panelden kapatılan derlenmiş sayfa pasif');
    assert.equal(rows.contact.switchable, true);
    assert.equal(rows.contact.deletable, false, 'derlenmiş sayfa silinmez, kapatılır');
    assert.equal(rows.home.status, 'publish');
    assert.equal(rows.home.switchable, false, 'ana sayfa kapatılamaz');
    assert.equal(rows.notFound.switchable, false, 'bulunamadı sayfası kapatılamaz');
    assert.equal(rows.post.switchable, false, 'kayıt şablonu ne kapanır ne silinir');
    assert.equal(rows.post.deletable, false);
    assert.equal(rows['page@7'].switchable, true, 'blok sayfası yayından kaldırılır');
    assert.equal(rows['page@7'].deletable, true);
});
