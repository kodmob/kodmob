/**
 * 3. Arayüz (Üye & Uygulama Portalı — /app/) ön yüz birim testleri:
 * proje sayfası tanımı, opt-in konfigürasyon, temiz SPA rota eşleme ve yetki ifadesi değerlendirme.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { normalizePortalConfig, portalProjectPages } from '../src/portal/extension.js';
import { authTabFor, canAccess, portalHref, matchPortalRoute } from '../src/portal/routes.js';
import { frameworkRoutes, portalRoute } from '../vite/framework-routes.js';

test('portal: kapalı projede rota üretilmez (kodmob.com gibi tek kullanıcılı siteler)', () => {
    assert.deepEqual(portalRoute(null), []);
    assert.deepEqual(portalRoute({ enabled: false }), []);
    assert.equal(normalizePortalConfig(false), null);
    assert.equal(normalizePortalConfig(undefined), null);

    const routes = frameworkRoutes(['tr', 'en'], [], { legal: {}, portal: null });
    assert.equal(routes.some((r) => r.name === 'portal'), false);
});

test('portal: açık projede /app/ rotası ve normalizePortalConfig doğru çalışır', () => {
    const cfg = normalizePortalConfig({ path: 'portal', title: 'Üye Uygulaması', register: false });
    assert.equal(cfg.enabled, true);
    assert.equal(cfg.basePath, '/portal/');
    assert.equal(cfg.register, false);

    const routes = portalRoute(cfg);
    assert.equal(routes.length, 1);
    assert.equal(routes[0].name, 'portal');
    assert.equal(routes[0].prefix, false);
    assert.equal(routes[0].paths.tr, '/portal/');
});

test('portalProjectPages: proje özel sayfalarını doğrular ve varsayılanları tamamlar', () => {
    const pages = portalProjectPages([
        { key: 'planlama', path: 'planlama/:tab?', label: 'Planlama', layout: 'full', can: 'role:yetkili', template: 'portal/_planlama.njk' },
    ]);
    assert.equal(pages.length, 1);
    assert.equal(pages[0].custom, true);
    assert.equal(pages[0].layout, 'full');
    assert.equal(pages[0].group, 'workspace');

    assert.throws(() => portalProjectPages([{ key: 'BadKey', path: 'x', template: 't.njk' }]), /geçersiz anahtar/);
    assert.throws(() => portalProjectPages([{ key: 'dup', path: 'a', template: 't.njk' }, { key: 'dup', path: 'b', template: 't.njk' }]), /yinelenen/);
});

test('matchPortalRoute & portalHref: temiz SPA rotaları ve parametreleri eşler', () => {
    const pages = [
        { key: 'board', path: 'pano' },
        { key: 'shifts', path: 'nobetler/:tab?' },
        { key: 'unit-edit', path: 'birim/:id/duzenle' },
    ];

    assert.equal(matchPortalRoute('/app/', pages).kind, 'root');
    assert.equal(matchPortalRoute('/app/giris', pages).kind, 'login');

    const m1 = matchPortalRoute('/app/nobetler', pages);
    assert.equal(m1.kind, 'page');
    assert.equal(m1.page.key, 'shifts');
    assert.deepEqual(m1.params, {});

    const m2 = matchPortalRoute('/app/nobetler/ekim', pages);
    assert.equal(m2.kind, 'page');
    assert.equal(m2.page.key, 'shifts');
    assert.deepEqual(m2.params, { tab: 'ekim' });

    const m3 = matchPortalRoute('/app/birim/42/duzenle', pages);
    assert.equal(m3.kind, 'page');
    assert.equal(m3.page.key, 'unit-edit');
    assert.deepEqual(m3.params, { id: '42' });

    assert.equal(matchPortalRoute('/app/olmayan', pages).kind, 'notFound');
    assert.equal(portalHref('nobetler/:tab?'), '/app/nobetler');
    assert.equal(portalHref(''), '/app/');
});

test('canAccess: rol, yetki, kurum ve birleşik | ifadelerini değerlendirir', () => {
    assert.equal(canAccess('member', { signedIn: false }), false);
    assert.equal(canAccess('member', { signedIn: true }), true);
    assert.equal(canAccess('verified', { signedIn: true, verified: false }), false);
    assert.equal(canAccess('verified', { signedIn: true, verified: true }), true);

    const state = {
        signedIn: true,
        verified: true,
        roles: ['operator'],
        permissions: ['ops.view'],
        org: { id: 1, role: 'manager' },
    };

    assert.equal(canAccess('org', state), true);
    assert.equal(canAccess('org.manager', state), true);
    assert.equal(canAccess('org.owner', state), false);
    assert.equal(canAccess('role:operator', state), true);
    assert.equal(canAccess('role:supervisor', state), false);
    assert.equal(canAccess('perm:ops.view', state), true);
    assert.equal(canAccess('role:supervisor|org.manager', state), true);
});

test('giriş sekmesi: telefonla üyelik açıksa telefon birincil, kip adresi öbürlerini açar', () => {
    assert.equal(authTabFor(null, { phoneSignup: true }), 'phone');
    assert.equal(authTabFor(null, { phoneSignup: false }), 'login');
    assert.equal(authTabFor('giris', { phoneSignup: true }), 'login');
    assert.equal(authTabFor('telefon', { phoneSignup: false }), 'login');
    assert.equal(authTabFor('kayit', { phoneSignup: true, register: true }), 'register');
    assert.equal(authTabFor('kayit', { phoneSignup: true, register: false }), 'phone');
    assert.equal(authTabFor('sifre', { phoneSignup: true }), 'forgot');
});
