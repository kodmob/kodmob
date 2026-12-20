/**
 * App'in menüsü (6.0, K5): yönetimin menüsünden ayrı kayıt, aynı biçim (bölümler ve sayfaları; başlatıcıda,
 * alt menüde, bölümün sayfaları üst çubuğun altında sekme). İlk sayfalar Genel bakış, Bildirimler (kişisel; K56) ve
 * Hesabım (Profil, Giriş yöntemleri, Gizlilik, İletişim). Paketlerin sayfaları (K11, K63; runtime-pages.js) bölümüne
 * katılır: `section` app'in bölümüyse onun sekmesi, değilse kendi bölümü (Genel bakıştan sonra); koşulu tutmayan
 * kişiye görünmez. Adlar kabuğun sözlüğünden (src/shell/lang; K52 adresin dili), paketinki tanımından: sözlük indikten
 * sonra çağrılır.
 *
 * Menüdeki başlık (tema motoru): paketin kendi bölümü sayfasının `group`'unu taşır (ör. "Tanımlar"); menü aynı başlıklı
 * bölümleri başlığın altında toplar (pages/app/_nav.njk), başlıksız olanlar en üstte.
 *
 * İçerik bölümü (4b, K72): kişinin açabildiği içerik türleri, Genel bakıştan sonra (türün listesi; kaydı da o sekmede).
 * Menüde olmayan tür (`menu: false`, ör. blok sayfaları) adresinden açılır. Medya (4c, K78) aynı bölümde, türlerden
 * sonra: görsel yönetimi yetkisi ya da kısa formla kayıt girmek (görsel yükler).
 */
import { t } from '../shell/i18n.js';
import { appLang, contentTypes, hasRoute, href } from './routes.js';
import { allowedFor, appPages } from './runtime-pages.js';

/** `label` sayfanın adı (üst çubuk), `tab` bölümün sekmesindeki adı. */
const page = (key, label, icon, section, tab = label) => ({ key, view: key, href: href(key), label, tab, icon, section });

/** Paketin sayfası, menü biçiminde (ad app'in dilinde, yoksa Türkçesi; menüdeki başlığı `group` da öyle). */
const packagePage = (p) => {
    const label = p.label?.[appLang()] || p.label?.tr || p.key;
    const group = p.group ? p.group[appLang()] || p.group.tr || '' : '';
    return { ...page(p.key, label, p.icon || 'package', p.section || p.key), runtime: true, ...(group ? { group } : {}) };
};

/** Paketlerin bölümlerinden adı olanlar (yönetimin iş bölümleri; 4d, K81): yoksa bölümün adı ilk sayfasınınki. */
const SECTION_LABELS = { inbox: 'app.nav.inbox', work: 'app.nav.work' };

/** Yetki koşulu (`a|b` ya da dizi: herhangi biri) kişinin yetkilerinde mi. */
function holds(me, cap) {
    const caps = Array.isArray(me?.capabilities) ? me.capabilities : [];
    return (Array.isArray(cap) ? cap : String(cap || '').split('|')).some((c) => c && caps.includes(String(c).trim()));
}

/**
 * Kişinin açabildiği içerik türleri (`{ name, …tanım }`, tanımın sırasıyla): türün düzenleme yetkisi ya da kısa formla
 * girdiği tür (`/auth/me` `entry_types`, sunucunun MemberEntry::types'ı; `entry: true`, Kayıtlarım; 4b2). Asıl denetim
 * sunucuda (içerik uçları türün yetkisini ya da kısa formun koşulunu ister).
 */
export function openableTypes(me = null) {
    const entry = Array.isArray(me?.entry_types) ? me.entry_types : [];
    return Object.entries(contentTypes()).flatMap(([name, type]) => {
        if (type?.can && holds(me, type.can)) return [{ ...type, name }];
        return type && entry.includes(name) ? [{ ...type, name, entry: true }] : [];
    });
}

/** Medya'yı açabilir mi: görsel yönetimi yetkisi ya da kısa formla girdiği tür (kendi görselleri; sunucu kapsar). */
export function mediaAllowed(me = null) {
    return holds(me, 'km_manage_media') || (holds(me, 'km_submit_content') && Array.isArray(me?.entry_types) && me.entry_types.length > 0);
}

/** Türün menü kalemi: listesi; kaydı ve yeni kaydı da bu kalemde (app.js `isActive`). */
const typePage = (type) => ({ key: `type:${type.name}`, view: 'list', type: type.name, href: href('list', { type: type.name }), label: type.label, tab: type.label, icon: type.icon || 'layers', section: 'content' });

/** `me`: `/auth/me` (paket sayfasının koşulu ve içerik türleri için; yüklenmeden koşullu sayfa görünmez). */
export function SECTIONS(me = null) {
    const overview = page('overview', t('app.nav.overview'), 'home', 'overview');
    const profile = page('accountProfile', t('app.nav.account'), 'user', 'account', t('app.nav.profile'));
    const signIn = page('accountSignIn', t('app.nav.signIn'), 'key', 'account');
    const privacy = page('accountPrivacy', t('app.nav.privacy'), 'eye', 'account');
    const contact = page('accountContact', t('app.nav.contact'), 'mail', 'account');
    // İşlemlerim (K89): işlemi yazılan kişiye (`/auth/me` `activity`; Üye'ninki yazılmaz).
    const history = me?.activity ? [page('history', t('app.nav.history'), 'history', 'account')] : [];
    const notifications = page('notifications', t('app.nav.notifications'), 'bell', 'notifications');
    const announcements = page('announcements', t('pages.announcements'), 'megaphone', 'notifications');
    // Jarvis (4f3, K21): yetkisi olana kendi bölümü (modülü kapalıysa yetki de yok).
    const jarvis = holds(me, 'km_use_jarvis') ? [page('jarvis', 'Jarvis', 'sparkles', 'jarvis')] : [];
    const types = openableTypes(me).filter((type) => type.menu !== false).map(typePage);
    if (mediaAllowed(me)) types.push(page('media', t('app.nav.media'), 'image', 'content'));
    const sections = [
        { key: 'overview', label: overview.label, href: overview.href, pages: [overview] },
        ...(types.length ? [{ key: 'content', label: t('app.nav.content'), href: types[0].href, pages: types }] : []),
        ...jarvis.map((p) => ({ key: 'jarvis', label: p.label, href: p.href, pages: [p] })),
        { key: 'notifications', label: notifications.label, href: notifications.href, pages: [notifications, announcements] },
        { key: 'account', label: t('app.nav.account'), href: profile.href, pages: [profile, signIn, privacy, contact, ...history] },
    ];
    const own = [];
    for (const p of appPages()) {
        if (p.menu === false || !hasRoute(p.key) || !allowedFor(p, me)) continue;
        const item = packagePage(p);
        const section = sections.find((s) => s.key === item.section) || own.find((s) => s.key === item.section);
        if (section) section.pages.push(item);
        else own.push({ key: item.section, label: SECTION_LABELS[item.section] ? t(SECTION_LABELS[item.section]) : item.label, href: item.href, pages: [item], ...(item.group ? { group: item.group } : {}) });
    }
    // Genel bakış ve İçerik önde, paketlerin kendi bölümleri ardından, Bildirimler ve Hesabım sonda. Başlıklı bölümler
    // başlıklarının ilk geçtiği sırayla toplanır (başlıksızlar önce); başlık varsa sondakiler "Diğer" altında.
    const lead = sections.filter((s) => s.key === 'overview' || s.key === 'content');
    const groups = [...new Set(own.filter((s) => s.group).map((s) => s.group))];
    const ordered = [...own.filter((s) => !s.group), ...groups.flatMap((g) => own.filter((s) => s.group === g))];
    const tail = sections.filter((s) => !lead.includes(s)).map((s) => (groups.length ? { ...s, group: t('app.nav.otherGroup') } : s));
    return [...lead, ...ordered, ...tail];
}
