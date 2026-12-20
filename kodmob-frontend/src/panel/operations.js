/**
 * İşlem kataloğu: Tüm İşlemler sayfasının (other.js) kartları ve Hızlı İşlemler'e eklenebilen
 * her şey. "Diğer İşlemler" düzeni: her grup tek kart, işler kartta satır satır.
 *
 * Kaynak sayfa kataloğudur (meta.js PAGES, types.js TYPES): kartta sayfa anahtarı yazılır, ad,
 * ikon, adres ve yetki oradan gelir. İçerik kartı bütün içerik türlerini kendisi alır;
 * `kodmob:module` ile eklenen tür burada da kendiliğinden görünür (listesi ve "Yeni …").
 * Sayfanın içindeki bölümler (sekme) `shortcut()` ile; adresleri rota tablosundan (`href`).
 *
 * Anahtarlar kalıcıdır: kişilerin Hızlı İşlemler seçimi bu anahtarları saklar (kodmob-core
 * /me/quick-actions). Değiştirilen anahtar seçimlerden sessizce düşer.
 *
 * Yeni sayfa: meta.js PAGES'e eklenir, sonra buradaki uygun karta anahtarı yazılır. Kartta
 * olmayan sayfa testte yakalanır (tests/panel-operations.test.mjs).
 */
import { href } from './routes.js';
import { PAGES, TYPES } from './meta.js';
import { PROJECT_PAGES } from './project.js';
import { t, uiLanguage } from '../shell/i18n.js';

export const QUICK_MAX = 12;

/** Hiç düzenlemeyen kişinin Hızlı İşlemler'i (yetkisi olmayanlar görünmez). */
export const DEFAULT_QUICK = ['posts-new', 'media', 'builder', 'seo-redirects', 'users', 'history'];

const BY_KEY = new Map(PAGES.map((p) => [p.key, p]));

/** Sayfa satırı: ad, ikon, adres, yetki sayfa kataloğundan. */
const page = (key, hint, extra = {}) => {
    const p = BY_KEY.get(key);
    if (!p) throw new Error(`[panel] işlem kataloğu: bilinmeyen sayfa ${key}`);
    return { key, label: p.label, icon: p.icon, href: p.href, can: p.can, hint, page: key, ...extra };
};

/** Sayfanın içindeki bölüm (sekme, yeni kayıt): `page` hangi sayfanın parçası olduğu. */
const shortcut = (key, parent, label, route, hint, can = BY_KEY.get(parent)?.can, icon = BY_KEY.get(parent)?.icon) => ({
    key, label, icon, href: href(route[0], route[1] || {}, route[2] || {}), can, hint, page: parent, sub: true,
});

/** İçerik türleri: listesi ve yeni kayıt. */
const contentLinks = () => Object.entries(TYPES).flatMap(([type, info]) => [
    page(type, t('operations.listHint', { name: info.label })),
    shortcut(`${type}-new`, type, info.newLabel || t('operations.newRecord', { name: info.singular.toLocaleLowerCase(uiLanguage()) }), ['editor', { type, id: 0 }], t('operations.newHint', { name: info.singular.toLocaleLowerCase(uiLanguage()) }), info.can, 'plus'),
]);

/**
 * Kartlar. `tone`: ikon zemini (tone-primary, tone-success…). Bağlantı yetkiye göre görünür
 * (`can` 'a|b' biçiminde ise herhangi biri yeter); bağlantısı kalmayan kart gizlenir.
 */
export const CARDS = [
    {
        key: 'content', title: t('seo.tab.content'), icon: 'layers', tone: 'primary',
        text: t('operations.content.text'),
        links: contentLinks,
    },
    {
        // Projenin özel sayfaları (profilin panel.js PAGES); yoksa kart görünmez.
        key: 'project', title: t('operations.project.title'), icon: 'briefcase', tone: 'info',
        text: t('operations.project.text'),
        // Gizli sayfa (ör. kaydın detayı `x/:id`) listeden açılır: burada adresi kurulamaz, kartta yer almaz.
        links: () => PROJECT_PAGES.filter((p) => !p.tool && !p.hidden).map((p) => page(p.key, p.hint || p.guide || p.label)),
    },
    {
        key: 'site', title: t('operations.site.title'), icon: 'globe', tone: 'info',
        text: t('operations.site.text'),
        links: () => [
            page('site-pages', t('operations.hint.sitePages')),
            page('builder', t('operations.hint.builder')),
            page('media', t('operations.hint.media')),
            page('languages', t('operations.hint.languages')),
            page('legal', t('operations.hint.legal')),
            page('announcements', t('operations.hint.announcements')),
            page('addresses', t('operations.hint.addresses')),
            shortcut('languages-urls', 'languages', t('operations.languageUrls'), ['languages', { tab: 'urls' }], t('operations.hint.languageUrls'), 'km_manage_languages'),
            shortcut('languages-health', 'languages', t('operations.translationHealth'), ['languages', { tab: 'health' }], t('operations.hint.translationHealth'), 'km_manage_languages'),
        ],
    },
    {
        key: 'seo', title: 'SEO', icon: 'search', tone: 'warning',
        text: t('operations.seo.text'),
        links: () => [
            page('seo', t('operations.hint.seo')),
            shortcut('seo-content', 'seo', t('operations.seoContent'), ['seo', { tab: 'content' }], t('operations.hint.seoContent')),
            shortcut('seo-ai', 'seo', t('operations.seoAi'), ['seo', { tab: 'ai' }], t('operations.hint.seoAi')),
            shortcut('seo-pages', 'seo', t('operations.seoPages'), ['seo', { tab: 'pages' }], t('operations.hint.seoPages')),
            shortcut('seo-redirects', 'seo', t('seo.tab.redirects'), ['seo', { tab: 'redirects' }], t('operations.hint.redirects')),
            shortcut('seo-404', 'seo', t('operations.seo404'), ['seo', { tab: '404' }], t('operations.hint.seo404')),
            shortcut('seo-robots', 'seo', 'robots.txt', ['seo', { tab: 'robots' }], t('operations.hint.robots')),
        ],
    },
    {
        key: 'settings', title: t('seo.tab.settings'), icon: 'cog', tone: 'neutral',
        text: t('operations.settings.text'),
        links: () => [
            page('project-settings', t('operations.hint.projectSettings')),
            page('system-settings', t('operations.hint.systemSettings')),
            shortcut('settings-mail', 'system-settings', t('operations.mailSettings'), ['settings', { tab: 'mail' }], t('operations.hint.mail'), 'km_manage_system', 'mail'),
            shortcut('settings-sms', 'system-settings', t('operations.smsSettings'), ['settings', { tab: 'sms' }], t('operations.hint.sms'), 'km_manage_sms', 'message'),
            shortcut('settings-ai', 'system-settings', t('settings.tab.ai'), ['settings', { tab: 'ai' }], t('operations.hint.ai'), 'km_manage_ai', 'sparkles'),
            shortcut('settings-jobs', 'system-settings', t('operations.jobs'), ['settings', { tab: 'jobs' }], t('operations.hint.jobs'), 'km_manage_system', 'activity'),
            shortcut('settings-backup', 'system-settings', t('settings.tab.backup'), ['settings', { tab: 'backup' }], t('operations.hint.backup'), 'km_manage_backups', 'download'),
            shortcut('settings-panel', 'system-settings', t('settings.tab.panel'), ['settings', { tab: 'panel' }], t('operations.hint.panel'), 'km_manage_system', 'globe'),
        ],
    },
    {
        key: 'jarvis', title: t('tabs.tools'), icon: 'sparkles', tone: 'primary',
        text: t('operations.tools.text'),
        links: () => [
            page('jarvis', t('operations.hint.jarvis')),
            // Modüllerin sayfaları (kodmob-core/modules ve extensions; runtime-pages.js).
            ...PROJECT_PAGES.filter((p) => p.tool && !p.hidden).map((p) => page(p.key, p.hint || p.guide || p.label)),
            page('tools-add', t('operations.hint.toolsAdd')),
        ],
    },
    {
        key: 'admin', title: t('groups.system'), icon: 'shield-check', tone: 'danger',
        text: t('operations.admin.text'),
        links: () => [
            page('users', t('operations.hint.users')),
            page('roles', t('operations.hint.roles')),
            page('history', t('operations.hint.history')),
            shortcut('history-all', 'history', t('operations.allHistory'), ['history', { tab: 'all' }], t('operations.hint.allHistory'), 'km_view_all_history'),
            page('security', t('operations.hint.security')),
            page('sites', t('operations.hint.sites')),
            page('health', t('operations.hint.health')),
            page('tools', t('operations.hint.tools')),
            page('developers', t('operations.hint.developers')),
            shortcut('security-sessions', 'security', t('operations.openSessions'), ['security', { tab: 'sessions' }], t('operations.hint.openSessions')),
            shortcut('security-events', 'security', t('security.tab.events'), ['security', { tab: 'events' }], t('operations.hint.events')),
            shortcut('security-blocks', 'security', t('security.tab.blocks'), ['security', { tab: 'blocks' }], t('operations.hint.blocks')),
            shortcut('security-lockouts', 'security', t('security.lockouts'), ['security', { tab: 'lockouts' }], t('operations.hint.lockouts')),
        ],
    },
    {
        key: 'account', title: t('operations.account.title'), icon: 'user', tone: 'neutral',
        text: t('operations.account.text'),
        links: () => [
            page('overview', t('operations.hint.overview')),
            page('profile', t('operations.hint.profile')),
            page('notifications', t('operations.hint.notifications')),
            page('guide', t('operations.hint.guide')),
        ],
    },
];

/** Kartlar ve bağlantıları (tanımlar bir kez çözülür). */
export const RESOLVED = CARDS.map((c) => ({ key: c.key, title: c.title, icon: c.icon, tone: c.tone, text: c.text, links: c.links() }));

/** Hızlı İşlemler'e eklenebilen her şey: anahtar → bağlantı (kart adıyla). */
export const ITEMS = new Map(RESOLVED.flatMap((c) => c.links.map((l) => [l.key, { ...l, card: c.title, tone: c.tone }])));

/** Kaydedilmiş eski anahtar → bugünkü (Ayarlar ikiye ayrıldı: Proje Ayarları). */
const LEGACY = { settings: 'project-settings' };

/** Hızlı İşlem anahtarının bağlantısı (eski anahtar da çözülür). */
export const itemFor = (key) => ITEMS.get(LEGACY[key] ?? key);

/** `can` 'a|b' biçiminde ise herhangi biri yeter; boş yetki herkese açıktır. */
export const allowed = (cap, can) => !cap || String(cap).split('|').some((c) => can(c));

/** Yetkiye göre süzülmüş kartlar; bağlantısı kalmayan kart çıkar. */
export function cardsFor(can) {
    return RESOLVED.map((c) => ({ ...c, links: c.links.filter((l) => allowed(l.can, can)) })).filter((c) => c.links.length);
}
