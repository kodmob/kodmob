/**
 * Kullanıcı menüsü ve mobil alt menü: profilin site.config.js `userMenu` / `bottomNav` ayarının derlemede çözülmesi
 * (vite/site-nav.js; 6.0'dan bağlantılar app'e), menünün paket sayfaları ve hızlı kutuları (ui/site/user-menu.js), alt
 * menüde etkin sekme (ui/site/bottom-nav.js), kişinin baş harfleri (ui/site/initials.js).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import os from 'node:os';
import { appPageHref, modulePathOf, moduleRoutePaths, siteNav } from '../vite/site-nav.js';
import { isActive } from '../src/ui/site/bottom-nav.js';
import { initials } from '../src/ui/site/initials.js';
import { loginWithNext, packageItem, quickItems } from '../src/ui/site/user-menu.js';

const ctx = {
    locale: 'tr',
    t: (key) => ({ 'nav.home': 'Ana Sayfa' })[key] ?? key,
    routeHref: (name) => ({ home: '/', blog: '/blog/' })[name] ?? null,
    appHref: '/app/',
    loginHref: '/giris/',
    registerHref: '/kayit-ol/',
    profileHref: '/uye/{slug}/',
};

test('kullanıcı menüsü: app, giriş, kayıt, profil, hızlı kutular, çekirdeğin sayfaları, ek bağlantılar', () => {
    const { userMenu } = siteNav({ userMenu: { quick: ['messages', 'profile', 'orgs', 'security'], links: [{ label: { tr: 'Yönetim', en: 'Admin' }, href: '/admin/', icon: 'clipboard' }] } }, ctx);
    assert.equal(userMenu.appHref, '/app/');
    assert.equal(userMenu.loginHref, '/giris/');
    assert.equal(userMenu.registerHref, '/kayit-ol/');
    assert.equal(userMenu.profileHref, '/uye/{slug}/');
    assert.deepEqual(userMenu.quick, ['messages', 'accountProfile', 'orgs'], 'en çok 3; Site üyeliğinin eski anahtarı çevrilir');
    assert.deepEqual(userMenu.pages.map((p) => [p.key, p.href]), [
        ['overview', '/app/'], ['accountProfile', '/app/hesabim/profil'], ['accountSignIn', '/app/hesabim/giris-yontemleri'],
        ['accountPrivacy', '/app/hesabim/gizlilik'], ['accountContact', '/app/hesabim/iletisim'], ['notifications', '/app/bildirimler'],
    ]);
    assert.equal(userMenu.pages[1].label, 'ui.userMenu.pages.accountProfile', 'etiket sözlükten');
    assert.deepEqual(userMenu.links.map((l) => [l.href, l.label, l.icon]), [['/admin/', 'Yönetim', 'clipboard']]);
    assert.equal(siteNav({ userMenu: { register: false } }, ctx).userMenu.registerHref, null);
    assert.equal(siteNav({}, ctx).userMenu, null, 'ayar yoksa menü yok');
});

test('app sayfasının adresi: çekirdeğinki dilin adıyla, paketinki anahtarıyla (app çevirir)', () => {
    assert.equal(appPageHref('notifications', '/en/app/', 'en'), '/en/app/notifications');
    assert.equal(appPageHref('security', '/de/app/', 'de'), '/de/app/account/sign-in', 'öbür diller İngilizce');
    assert.equal(appPageHref('orgs', '/app/', 'tr'), '/app/orgs');
    assert.equal(appPageHref('overview', '/app/', 'tr'), '/app/');
});

test('menünün paket sayfaları, hızlı kutular, girişten dönüş', () => {
    const msg = packageItem({ key: 'messages', label: { tr: 'Mesajlar', en: 'Messages' }, icon: 'message', path: { tr: 'mesajlar', en: 'messages' } }, '/de/app/', 'de');
    assert.deepEqual(msg, { key: 'messages', href: '/de/app/messages', label: 'Messages', icon: 'message' });
    assert.equal(packageItem({ key: 'x', label: 'Düz', path: { tr: 'x' } }, '/app/', 'tr').label, 'Düz');
    const items = [{ key: 'overview' }, { key: 'accountProfile' }, { key: 'notifications' }, { key: 'messages' }, { key: 'orgs' }, { key: 'social' }];
    assert.deepEqual(quickItems([], items).map((p) => p.key), ['notifications', 'messages', 'orgs']);
    assert.deepEqual(quickItems([], items.slice(0, 3)).map((p) => p.key), ['notifications', 'accountProfile']);
    assert.deepEqual(quickItems(['orgs', 'yok', 'overview'], items).map((p) => p.key), ['orgs', 'overview'], 'listede olmayan anahtar düşer');
    assert.equal(loginWithNext('/giris/', '/blog/yazi/?a=1'), '/giris/?next=%2Fblog%2Fyazi%2F%3Fa%3D1');
});

test('alt menü: rota, adres, app sayfası, sözlük etiketi', () => {
    const items = [
        { route: 'home', label: '@nav.home', icon: 'home' },
        { href: '/etkinlikler/', label: 'Etkinlikler', icon: 'calendar' },
        { href: '/ilan-ver/', label: 'İlan ver', icon: 'plus', fab: true },
        { account: 'messages', label: 'Mesajlar', icon: 'chat', badge: 'messages' },
        { account: true, label: 'Hesabım' },
    ];
    const { bottomNav } = siteNav({ bottomNav: items }, ctx);
    assert.deepEqual(bottomNav.map((i) => [i.href, i.label]), [['/', 'Ana Sayfa'], ['/etkinlikler/', 'Etkinlikler'], ['/ilan-ver/', 'İlan ver'], ['/app/messages', 'Mesajlar'], ['/app/', 'Hesabım']]);
    assert.equal(bottomNav[2].fab, true);
    assert.equal(bottomNav[3].badge, 'messages');
    assert.equal(siteNav({ bottomNav: [{ route: 'yok', label: 'x' }] }, ctx).bottomNav.length, 0, 'profilde olmayan rota çıkar');
});

test('alt menü: geçersiz ayar derlemeyi durdurur', () => {
    assert.throws(() => siteNav({ bottomNav: [{ href: 'javascript:alert(1)', label: 'x' }] }, ctx), /adresi/);
    assert.throws(() => siteNav({ bottomNav: [{ href: '/a/', label: 'x', icon: 'Kötü İkon' }] }, ctx), /ikon/);
    assert.throws(() => siteNav({ bottomNav: [{ href: '/a/', label: 'x', badge: 'puan' }] }, ctx), /badge/);
    assert.throws(() => siteNav({ bottomNav: Array.from({ length: 6 }, () => ({ href: '/a/', label: 'x' })) }, ctx), /en çok 5/);
    assert.throws(() => siteNav({ userMenu: { quick: ['Kötü'] } }, ctx), /quick/);
});

test('alt menüde etkin sekme', () => {
    const loc = (url) => { const u = new URL(url, 'https://ornek.com'); return { pathname: u.pathname, search: u.search }; };
    assert.equal(isActive({ match: '/', account: null }, loc('/')), true);
    assert.equal(isActive({ match: '/', account: null }, loc('/blog/')), false, 'ana sayfa yalnızca kendisi');
    assert.equal(isActive({ match: '/blog/', account: null }, loc('/blog/yazi/')), true);
    assert.equal(isActive({ match: '/app/', account: true }, loc('/blog/')), false, 'hesap öğesi app\'e gider, sitede etkin değil');
});

test('kişinin baş harfleri', () => {
    assert.equal(initials('Ayşe Yılmaz'), 'AY');
    assert.equal(initials('ilker'), 'İL');
    assert.equal(initials(''), '');
});

test('paket rotaları: paketlerin tanımından ad → dil → yol (ilk tanım kalır, bozuk tanım atlanır)', () => {
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'km-routes-'));
    const write = (key, body) => {
        fs.mkdirSync(path.join(dir, key));
        fs.writeFileSync(path.join(dir, key, 'kodmob-tool.json'), body);
    };
    write('a-paket', JSON.stringify({ site: { routes: [{ name: 'estimate', paths: { tr: '/teklif-hesapla/' } }] } }));
    write('b-paket', JSON.stringify({ site: { routes: [{ name: 'estimate', paths: { tr: '/baska/' } }, { name: 'stok', paths: { tr: '/stok/' } }] } }));
    write('c-bozuk', '{');
    const routes = moduleRoutePaths([dir, path.join(dir, 'yok')]);
    assert.equal(routes.get('estimate').tr, '/teklif-hesapla/');
    assert.equal(routes.get('stok').tr, '/stok/');
    assert.equal(routes.size, 2);
    fs.rmSync(dir, { recursive: true, force: true });
});

test('modülün site sayfasının adresi: dil öneki, yer tutucu, olmayan rota ve dil', () => {
    const routes = new Map([['estimate', { tr: '/teklif-hesapla/', en: '/estimate/' }], ['member', { tr: '/uye/:slug/' }]]);
    assert.equal(modulePathOf(routes, 'estimate', 'tr'), '/teklif-hesapla/');
    assert.equal(modulePathOf(routes, 'estimate', 'en', 'en'), '/en/estimate/');
    assert.equal(modulePathOf(routes, 'member', 'tr', '', { slug: 'ayse' }), '/uye/ayse/');
    assert.equal(modulePathOf(routes, 'member', 'tr', '', { slug: '{slug}' }), '/uye/{slug}/');
    assert.equal(modulePathOf(routes, 'member', 'tr'), '/uye/:slug/');
    assert.equal(modulePathOf(routes, 'estimate', 'de'), null);
    assert.equal(modulePathOf(routes, 'shop', 'tr'), null);
});
