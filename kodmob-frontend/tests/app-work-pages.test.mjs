/**
 * İş sayfaları app'te (6.0 aşama 4d, K81): paketin yönetim sayfası `surface: app` ise app'in sayfası olur (aynı betik ve
 * şablon), adres `path` / `en`'den ve parametresiyle (`talepler/:id?` → `/app/talepler/12`), menüde bölümünün adıyla
 * (Gelenler, İş); koşulu sayfanın yetkisi.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { addPages, href, match, useApp } from '../src/app/routes.js';
import { allowedFor, appPages, useAppPages, workPage } from '../src/app/runtime-pages.js';
import { SECTIONS } from '../src/app/meta.js';

const BRIEFS = { key: 'briefs', path: 'talepler/:id?', label: 'Talepler', icon: 'mail', section: 'inbox', can: 'km_view_briefs', surface: 'app', script: '/x.js', template: '/x.html' };
const ORDERS = { key: 'commerce-orders', path: 'siparisler/:id?', en: 'orders/:id?', label: 'Siparişler', section: 'inbox', can: 'km_view_orders', surface: 'app' };
const COUPONS = { key: 'commerce-coupons', path: 'kuponlar', label: 'Kuponlar', section: 'inbox', can: 'km_manage_coupons' };

useAppPages([], [BRIEFS, ORDERS, COUPONS]);
addPages(appPages());

test('yalnızca `surface: app` sayfası app\'te; adres parçası ve parametre yönetimin yolundan', () => {
    assert.deepEqual(appPages().map((p) => p.key), ['briefs', 'commerce-orders']);
    assert.deepEqual(workPage(BRIEFS).path, { tr: 'talepler', en: 'talepler' });
    assert.equal(workPage(BRIEFS).param, 'id');
    assert.deepEqual(workPage(ORDERS).path, { tr: 'siparisler', en: 'orders' });
    assert.equal(workPage(BRIEFS).panel, BRIEFS);
});

test('adres: parametre yolda, öbürleri sorguda; eşleşmede anahtar aynı (kabuk km-route yayar)', () => {
    useApp({ base: '/app/', locale: 'tr' });
    assert.equal(href('briefs'), '/app/talepler');
    assert.equal(href('briefs', { id: 12 }), '/app/talepler/12');
    assert.equal(href('briefs', { id: 12 }, { durum: 'new' }), '/app/talepler/12?durum=new');
    const list = match('/app/talepler');
    const one = match('/app/talepler/12');
    assert.equal(list.view, 'briefs');
    assert.equal(one.view, 'briefs');
    assert.equal(one.key, list.key);
    assert.equal(one.id, '12');
    assert.equal(match('/app/talepler/12/x').view, 'notFound');
    useApp({ base: '/en/app/', locale: 'en' });
    assert.equal(href('commerce-orders', { id: 5 }), '/en/app/orders/5');
    assert.equal(match('/en/app/siparisler/5').canonical, '/en/app/orders/5');
    useApp({ base: '/app/', locale: 'tr' });
});

test('menü: Gelenler bölümü adıyla, yetkisi olana; koşul sayfanın yetkisi', () => {
    const me = { capabilities: ['km_view_briefs'] };
    assert.equal(allowedFor(appPages()[0], me), true);
    assert.equal(allowedFor(appPages()[1], me), false);
    const inbox = SECTIONS(me).find((s) => s.key === 'inbox');
    assert.ok(inbox, 'Gelenler bölümü');
    assert.deepEqual(inbox.pages.map((p) => [p.key, p.href]), [['briefs', '/app/talepler']]);
    assert.notEqual(inbox.label, 'Talepler');
    assert.equal(SECTIONS({ capabilities: [] }).find((s) => s.key === 'inbox'), undefined);
});
