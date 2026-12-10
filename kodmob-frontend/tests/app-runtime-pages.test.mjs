/**
 * Paketlerin app sayfaları (src/app/runtime-pages.js, routes.js `addPages`, meta.js; 6.0, K63): sayfa adres tablosuna
 * dilin adıyla girer, app'in sayfasıyla aynı ad ya da adres alınmaz; menüde bölümüne katılır (app'in bölümüyse onun
 * sekmesi, değilse Genel bakıştan sonra kendi bölümü); koşulu (`can`) tutmayan kişiye görünmez.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { addPages, href, match, useApp } from '../src/app/routes.js';
import { allowedFor, useAppPages } from '../src/app/runtime-pages.js';
import { SECTIONS } from '../src/app/meta.js';

const ORGS = { key: 'orgs', path: { tr: 'kurumlarim', en: 'organizations' }, label: { tr: 'Kurumlarım', en: 'Organizations' }, icon: 'briefcase', section: 'orgs', can: '' };
const LEDGER = { key: 'ledger', path: { tr: 'defter', en: 'ledger' }, label: { tr: 'Defter' }, section: 'account', can: 'verified' };
const AUDIT = { key: 'audit', path: { tr: 'denetim', en: 'audit' }, label: { tr: 'Denetim' }, section: 'audit', can: 'km_view_audit' };
const CLASH = { key: 'clash', path: { tr: 'bildirimler', en: 'clash' }, label: { tr: 'Çakışan' } };

useAppPages([ORGS, LEDGER, AUDIT, CLASH]);
const added = addPages([ORGS, LEDGER, AUDIT, CLASH, { ...ORGS }]);

test('paketin sayfası dilin adıyla; app\'in adresiyle çakışan ve iki kez gelen alınmaz', () => {
    assert.deepEqual(added.map((p) => p.name), ['orgs', 'ledger', 'audit']);
    useApp({ base: '/app/', locale: 'tr' });
    assert.equal(href('orgs', { kurum: 3 }), '/app/kurumlarim?kurum=3');
    assert.equal(match('/app/kurumlarim').view, 'orgs');
    assert.equal(match('/app/bildirimler').view, 'notifications');
    useApp({ base: '/en/app/', locale: 'en' });
    assert.equal(href('orgs'), '/en/app/organizations');
    // Öbür dilin adı bu dilin adresine döner.
    assert.equal(match('/en/app/kurumlarim').canonical, '/en/app/organizations');
    useApp({ base: '/app/', locale: 'tr' });
});

test('koşul: boş herkese, verified doğrulanmış kişiye, yetki adı yetkisi olana', () => {
    assert.equal(allowedFor(ORGS, null), true);
    assert.equal(allowedFor(LEDGER, null), false);
    assert.equal(allowedFor(LEDGER, { email_verified: false, phone_verified: true }), true);
    assert.equal(allowedFor(AUDIT, { capabilities: ['km_view_audit'] }), true);
    assert.equal(allowedFor(AUDIT, { capabilities: [] }), false);
    // Paketin kişiye göre koşulu (app_pages, 5c): false gizler, kaydı olmayan sayfa can'la.
    assert.equal(allowedFor(ORGS, { app_pages: { orgs: false } }), false);
    assert.equal(allowedFor(ORGS, { app_pages: { other: false } }), true);
});

test('menü: kendi bölümü Genel bakıştan sonra, app\'in bölümündeki sekme sona; koşulu tutmayan yok', () => {
    const keys = (me) => SECTIONS(me).map((s) => `${s.key}:${s.pages.map((p) => p.key).join(',')}`);
    assert.deepEqual(keys({ email_verified: false, capabilities: [] }), [
        'overview:overview', 'orgs:orgs', 'notifications:notifications,announcements', 'account:accountProfile,accountSignIn,accountPrivacy,accountContact',
    ]);
    assert.deepEqual(keys({ email_verified: true, capabilities: ['km_view_audit'] }), [
        'overview:overview', 'orgs:orgs', 'audit:audit', 'notifications:notifications,announcements',
        'account:accountProfile,accountSignIn,accountPrivacy,accountContact,ledger',
    ]);
    const orgs = SECTIONS(null).find((s) => s.key === 'orgs');
    assert.equal(orgs.label, 'Kurumlarım');
    assert.equal(orgs.href, '/app/kurumlarim');
});
