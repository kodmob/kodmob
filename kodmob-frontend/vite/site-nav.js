/**
 * Sitenin kullanıcı menüsü ve mobil alt menüsü (ui/site/user-menu.njk, ui/site/bottom-nav.njk): profilin
 * site.config.js `userMenu` ve `bottomNav` ayarları derlemede sayfanın diline göre çözülür (adres, etiket).
 *
 *   userMenu: {
 *     register: true,                       // giriş yapmamış ziyaretçiye "Kayıt ol" (kayıt kapalı sitede false)
 *     quick: ['messages', 'profile'],       // üyenin hızlı kutuları: üye paneli sayfalarının anahtarları (en çok 3)
 *     links: [{ label, href | route, icon }],  // menünün altındaki ek bağlantılar (her iki durumda)
 *   }
 *   bottomNav: [                            // en çok 5 öğe; 1024px altında ekranın altında
 *     { route: 'home', label: '@nav.home', icon: 'home' },
 *     { href: '/blog/', label: 'Blog', icon: 'book', match: '/blog/' },
 *     { href: '/ilan-ver/', label: 'İlan ver', icon: 'plus', fab: true },
 *     { account: 'messages', label: 'Mesajlar', icon: 'chat', badge: 'messages' },
 *     { account: true, label: 'Hesabım' },  // üyenin avatarı (yoksa baş harfleri), Hesabım'a
 *   ]
 *
 * Etiket: düz metin, dil → metin ({ tr, en }) ya da `@sözlük.anahtarı`. Öğenin adresi: `route` (profilin rotası ya da
 * modülün site sayfası, ör. bir paketin `stokDurumu`),
 * `href` (kök-göreli ya da tam adres) ya da `account` (true: Hesabım; metin: Hesabım'ın o sayfası, `?sayfa=`).
 * `account` öğeleri Site üyeliği kapalıysa (hesap sayfası yoksa) çıkarılır. `badge`: messages | notifications.
 */

import fs from 'node:fs';
import path from 'node:path';
import { withPrefix } from './site-urls.js';

const ICON = /^[a-z][a-z0-9-]{0,40}$/;
const KEY = /^[a-z][a-z0-9-]{1,40}$/;

/**
 * Paketlerin site rotaları (kodmob-tool.json `site.routes`): ad → dil → yol.
 * Modül rotaları derlemenin rotaları arasında değildir (sunucu çalışma anında ekler); menü, şablonun `url()`'si ve
 * blokların `route:` bağlantısı onların adresini buradan alır.
 *
 * @param {string[]} dirs  modül klasörlerinin üst klasörleri (kodmob-core/app/Modules, kodmob-core/extensions)
 * @returns {Map<string, Record<string, string>>}
 */
export function moduleRoutePaths(dirs) {
    const out = new Map();
    for (const dir of dirs) {
        if (!fs.existsSync(dir)) continue;
        for (const name of fs.readdirSync(dir)) {
            const file = path.join(dir, name, 'kodmob-tool.json');
            if (!fs.existsSync(file)) continue;
            try {
                for (const route of JSON.parse(fs.readFileSync(file, 'utf8')).site?.routes || []) {
                    if (route?.name && route.paths && !out.has(route.name)) out.set(route.name, route.paths);
                }
            } catch {
                // Bozuk tanım: menü o modülün adresini bilmez (paket denetimi ayrıca uyarır).
            }
        }
    }
    return out;
}

/**
 * Modülün site sayfasının o dildeki adresi (`moduleRoutePaths`'in haritasından); modülde o rota ya da dil yoksa null.
 * Yer tutucular (`:slug`) `params`'tan; değeri verilmeyen yer tutucu olduğu gibi kalır. Paket kapalıysa sayfa 404'tür.
 *
 * @param {Map<string, Record<string, string>>} routes
 */
export function modulePathOf(routes, name, locale, prefix = '', params = {}) {
    const p = routes.get(name)?.[locale];
    if (!p) return null;
    return withPrefix(prefix, p.replace(/:(\w+)/g, (all, key) => (params[key] === undefined ? all : String(params[key]))));
}

function label(value, locale, t) {
    if (value && typeof value === 'object') return String(value[locale] ?? Object.values(value)[0] ?? '');
    const text = String(value ?? '');
    return text.startsWith('@') ? String(t(text.slice(1))) : text;
}

function safeHref(href) {
    const value = String(href || '');
    return /^(\/(?!\/)|https?:\/\/|#|mailto:|tel:)/.test(value) ? value : null;
}

/**
 * Bir öğenin adresi ve etiketi; çözülemeyen öğe null (menüden çıkar).
 *
 * @param {object} item
 * @param {{ locale: string, t: (key: string) => string, routeHref: (name: string) => string|null, accountHref: string|null }} ctx
 */
function resolveItem(item, ctx) {
    if (!item || typeof item !== 'object') return null;
    let href = null;
    let account = null;
    if (item.account) {
        if (!ctx.accountHref) return null;
        account = item.account === true ? true : String(item.account);
        if (account !== true && !KEY.test(account)) throw new Error(`[menü] account sayfa anahtarı geçersiz: ${account}`);
        href = account === true ? ctx.accountHref : `${ctx.accountHref}?sayfa=${encodeURIComponent(account)}`;
    } else if (item.route) {
        href = ctx.routeHref(String(item.route));
        if (!href) return null;
    } else {
        href = safeHref(item.href);
        if (!href) throw new Error(`[menü] öğenin adresi yok ya da geçersiz: ${JSON.stringify(item)}`);
    }
    const icon = item.icon ? String(item.icon) : '';
    if (icon && !ICON.test(icon)) throw new Error(`[menü] ikon adı geçersiz: ${icon}`);
    const badge = item.badge ? String(item.badge) : '';
    if (badge && !['messages', 'notifications'].includes(badge)) throw new Error(`[menü] badge messages ya da notifications olmalı: ${badge}`);
    // Etkin sayılma: verilen önek, yoksa adresin yolu (Hesabım'ın sayfaları sorguyla ayrılır).
    const match = item.match ? String(item.match) : href.split('#')[0];
    return { href, label: label(item.label, ctx.locale, ctx.t), icon, fab: !!item.fab, badge, account, match };
}

/**
 * @param {{ userMenu?: object, bottomNav?: object[] }} site  profilin site.config.js `SITE`'ı
 * @param {{ locale: string, t: (key: string) => string, routeHref: (name: string) => string|null, accountHref: string|null, memberHref?: string|null }} ctx
 * @returns {{ userMenu: object|null, bottomNav: object[] }}
 */
export function siteNav(site, ctx) {
    let userMenu = null;
    if (site.userMenu && ctx.accountHref) {
        const cfg = site.userMenu;
        const quick = (cfg.quick || []).map(String);
        for (const key of quick) if (!KEY.test(key)) throw new Error(`[menü] userMenu.quick anahtarı geçersiz: ${key}`);
        userMenu = {
            accountHref: ctx.accountHref,
            registerHref: cfg.register === false ? null : `${ctx.accountHref}?kip=kayit`,
            // Üyenin herkese açık profili (`/uye/:slug/`); kullanıcı adı yoksa gösterilmez.
            memberHref: ctx.memberHref || null,
            quick: quick.slice(0, 3),
            links: (cfg.links || []).map((item) => resolveItem(item, ctx)).filter(Boolean),
        };
    }
    const items = (site.bottomNav || []).map((item) => resolveItem(item, ctx)).filter(Boolean);
    if (items.length > 5) throw new Error('[menü] bottomNav en çok 5 öğe olmalı');
    return { userMenu, bottomNav: items };
}
