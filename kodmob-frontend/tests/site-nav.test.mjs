/**
 * Kullanıcı menüsü ve mobil alt menü: profilin site.config.js `userMenu` / `bottomNav` ayarının derlemede çözülmesi
 * (vite/site-nav.js), alt menüde etkin sekme (ui/site/bottom-nav.js), üyenin baş harfleri (ui/site/member.js).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { modulePathOf, moduleRoutePaths, siteNav } from '../vite/site-nav.js';
import { isActive } from '../src/ui/site/bottom-nav.js';
import { hasHint, initials } from '../src/ui/site/member-hint.js';

const ctx = {
    locale: 'tr',
    t: (key) => ({ 'nav.home': 'Ana Sayfa' })[key] ?? key,
    routeHref: (name) => ({ home: '/', blog: '/blog/' })[name] ?? null,
    accountHref: '/hesap/',
    memberHref: '/uye/{slug}/',
};

test('kullanıcı menüsü: hesap adresi, kayıt, hızlı kutular, ek bağlantılar', () => {
    const { userMenu } = siteNav({ userMenu: { quick: ['messages', 'profile', 'orgs', 'security'], links: [{ label: { tr: 'Yönetim', en: 'Admin' }, href: '/admin/', icon: 'clipboard' }] } }, ctx);
    assert.equal(userMenu.accountHref, '/hesap/');
    assert.equal(userMenu.registerHref, '/hesap/?kip=kayit');
    assert.equal(userMenu.memberHref, '/uye/{slug}/');
    assert.deepEqual(userMenu.quick, ['messages', 'profile', 'orgs'], 'en çok 3');
    assert.deepEqual(userMenu.links.map((l) => [l.href, l.label, l.icon]), [['/admin/', 'Yönetim', 'clipboard']]);
    assert.equal(siteNav({ userMenu: { register: false } }, ctx).userMenu.registerHref, null);
    assert.equal(siteNav({ userMenu: {} }, { ...ctx, accountHref: null }).userMenu, null, 'Site üyeliği kapalıysa menü yok');
    assert.equal(siteNav({}, ctx).userMenu, null, 'ayar yoksa menü yok');
});

test('alt menü: rota, adres, Hesabım sayfası, sözlük etiketi; üyelik kapalıysa hesap öğeleri çıkar', () => {
    const items = [
        { route: 'home', label: '@nav.home', icon: 'home' },
        { href: '/etkinlikler/', label: 'Etkinlikler', icon: 'calendar' },
        { href: '/ilan-ver/', label: 'İlan ver', icon: 'plus', fab: true },
        { account: 'messages', label: 'Mesajlar', icon: 'chat', badge: 'messages' },
        { account: true, label: 'Hesabım' },
    ];
    const { bottomNav } = siteNav({ bottomNav: items }, ctx);
    assert.deepEqual(bottomNav.map((i) => [i.href, i.label]), [['/', 'Ana Sayfa'], ['/etkinlikler/', 'Etkinlikler'], ['/ilan-ver/', 'İlan ver'], ['/hesap/?sayfa=messages', 'Mesajlar'], ['/hesap/', 'Hesabım']]);
    assert.equal(bottomNav[2].fab, true);
    assert.equal(bottomNav[3].badge, 'messages');
    assert.equal(siteNav({ bottomNav: items }, { ...ctx, accountHref: null }).bottomNav.length, 3);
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
    assert.equal(isActive({ match: '/hesap/', account: true }, loc('/hesap/')), true);
    assert.equal(isActive({ match: '/hesap/', account: true }, loc('/hesap/?sayfa=messages')), false, 'Mesajlar ayrı sekme');
    assert.equal(isActive({ match: '/hesap/?sayfa=messages', account: 'messages' }, loc('/hesap/?sayfa=messages')), true);
});

test('üyenin baş harfleri ve ipucu çerezi', () => {
    assert.equal(initials('Ayşe Yılmaz'), 'AY');
    assert.equal(initials('ilker'), 'İL');
    assert.equal(initials(''), '');
    assert.equal(hasHint('a=1; km_member_hint=1'), true);
    assert.equal(hasHint('km_member_hint='), false);
});

const EXTENSIONS = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../kodmob-core/extensions');

test('paket rotaları: Site üyeliğinin Hesabım ve üye profili adresleri (members kuruluysa)', { skip: !fs.existsSync(path.join(EXTENSIONS, 'members')) }, () => {
    const routes = moduleRoutePaths([EXTENSIONS]);
    assert.equal(routes.get('account').tr, '/hesap/');
    assert.match(routes.get('member').tr, /:slug/);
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
