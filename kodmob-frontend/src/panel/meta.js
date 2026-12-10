/**
 * Panel sayfaları, menü ve içerik türleri. `type` API'deki addır. Sayfanın adresi rota
 * tablosundan gelir (routes.js; `href`), elle yazılmaz. `key` sayfanın kalıcı anahtarıdır:
 * rolün yan menüsü adres değil bu anahtarı saklar. `orderable`: listede sürükle-bırak sıralama.
 *
 * Her sayfanın görünmesi için gereken yetki `can`'dedir (kodmob-core Core\Security\Capability);
 * yetkisi olmayan sayfa menüde görünmez, adresle açılırsa "Yetkiniz yok" ekranı çıkar.
 * Rolün yan menüsü (Roller ve İzinler > Yan Menü) bu katalogdan kurulur; menüde olmak
 * sayfayı açmaz, yetki yine geçerlidir.
 *
 * Adlar arayüz sözlüğünden (src/shell/lang; K24). Modül yüklenirken kurulur: sözlük ondan önce iner (pages/panel/main.js),
 * dil oturumla değişirse sayfa bir kez yenilenir (shell/i18n.js switchLanguage). Projenin ve paketlerin adları kendi
 * yazdıklarıdır.
 */
import { href, match } from './routes.js';
import { accountUrl, typeMoved } from './account-link.js';
import { TYPES } from './types.js';
import { MENU, PROJECT_PAGES } from './project.js';
import { FRAMEWORK_TYPES } from './extension.js';
import { t } from '../shell/i18n.js';

/** İçerik türleri types.js'te (tek kaynak); buradan da alınabilsin. */
export { TYPES };

/** Kayıt adından (project, post) içerik türü: [API adı, tanım]; yoksa null. */
export function typeByRecord(record) {
    return Object.entries(TYPES).find(([, t]) => t.record === record) || null;
}

const page = (key, view, label, icon, group, can, extra = {}) => ({ key, view, href: 'href' in extra ? extra.href : href(view), label, icon, group, can, ...extra });
/** Adresinde zorunlu parametre olan sayfa (ör. kaydın detayı `musteriler/:id`): menü adresi yok, listeden açılır. */
const needsParam = (path) => /(^|\/):[A-Za-z]\w*(\/|$)/.test(String(path || ''));

/**
 * Bütün sayfalar (menü kataloğu). `group`: menüdeki grubu (docs/done-panel-yapisi-raporu.md): Genel bakış,
 * Temel (her projede olan çatı yapıları), Proje modülleri (projenin türleri, sayfaları ve araçları),
 * Proje Ayarları, en altta Sistem. Seyrek olanlar (`menu: false`) Tüm İşlemler'de, panel aramasında ve
 * Hızlı İşlemler'de. Rolün yan menüsüne (Roller ve İzinler › Yan Menü) her ikisi de eklenebilir; `hidden`
 * sayfa menüye hiç girmez (Hesabım, Kılavuz, alt görünümler).
 */
export const PAGES = [
    page('overview', 'overview', t('pages.overview'), 'home', 'main', 'km_view_overview'),
    // Tüm İşlemler: bütün işler gruplu kartlarda + kişiye özel Hızlı İşlemler (operations.js); üst bardan açılır.
    page('other', 'other', t('pages.other'), 'list', 'main', null, { menu: false }),
    // İçerik türleri: çatınınki (blog) Temel'de, projeninkiler Proje modüllerinde.
    // 4e (K85): listesi ve kaydı app'te; yönetimin menüsünde yok (`hidden`), adresi app'e gider (account-link.js).
    ...Object.entries(TYPES).map(([type, t]) => ({ key: type, view: 'list', type, href: href('list', { type }), label: t.label, icon: t.icon, group: t.group || (FRAMEWORK_TYPES[type] ? 'base' : 'project'), can: t.can, ...(t.menu === false ? { menu: false } : {}), ...(typeMoved(t) ? { hidden: true, app: true } : {}) })),
    // Çoklu dil: Metinler sekmesi kendi görünümüdür (sayfa metinleri yetkisi); menüde tek öğe.
    page('languages', 'languages', t('pages.languages'), 'globe', 'base', 'km_manage_languages'),
    // Sayfalar: sitenin bütün sayfaları tek listede; satırdan Sayfa düzenleyiciye (o sayfa seçili).
    page('site-pages', 'sitePages', t('pages.sitePages'), 'layout', 'base', 'km_edit_layout|km_manage_pages'),
    // Sayfa düzenleyici: sayfaların bölümleri (bloklar), sürükle-bırak, önizleme, Jarvis. Menüde değil: Sayfalar'dan açılır.
    page('builder', 'builder', t('pages.builder'), 'pen-tool', 'base', 'km_edit_layout', { fullscreen: true, menu: false }),
    // Medya: bütün görseller, kullanıldığı yerler, kullanılmayanları temizleme.
    page('media', 'media', t('pages.media'), 'image', 'base', 'km_manage_media', { hidden: true, app: true }),
    page('seo', 'seo', t('pages.seo'), 'search', 'base', 'km_manage_seo'),
    page('legal', 'legal', t('pages.legal'), 'file-check', 'base', 'km_manage_legal'),
    // Duyurular (6.0, K39): sistemin yayını; app'te herkese açılır pencereyle.
    page('announcements', 'announcements', t('pages.announcements'), 'megaphone', 'base', 'km_manage_announcements'),
    // Araçlar (isteğe bağlı modüller; kapalıysa yetkisi yok, menüde görünmez). Jarvis üst bardaki düğmeden açılır.
    page('jarvis', 'jarvis', t('pages.jarvis'), 'sparkles', 'project', 'km_use_jarvis', { menu: false }),
    // Proje modüllerinin sonunda: Araç Pazarı'nın Keşfet sekmesi.
    page('tools-add', 'tools', t('pages.toolsAdd'), 'plus', 'project', 'km_manage_system', { href: href('tools', { tab: 'discover' }), alias: true }),
    // Projenin özel sayfaları (profilin panel.js PAGES): kendi gruplarında (varsayılan Proje modülleri).
    ...PROJECT_PAGES.map((p) => page(p.key, p.key, p.label, p.icon, p.group, p.can, { project: true, ...(p.section ? { section: p.section } : {}), ...(p.menu === false ? { menu: false } : {}), ...(p.hidden ? { hidden: true } : {}), ...(p.surface === 'app' ? { app: true } : {}), ...(needsParam(p.path) ? { href: null } : {}) })),
    page('project-settings', 'projectSettings', t('pages.projectSettings'), 'sliders', 'project-settings', 'km_manage_settings|km_manage_ai'),
    // Sistem: kurulumun tamamı (menünün altında).
    // Çekirdek (sistem) sayfaları yalnızca Sistem Yöneticisi'nde (km_manage_system ve Capability::CORE; docs/gelistirici-rolu-raporu.md).
    page('system-settings', 'settings', t('pages.systemSettings'), 'cog', 'system', 'km_manage_system|km_manage_ai|km_manage_backups|km_manage_sms'),
    page('users', 'users', t('pages.users'), 'user', 'system', 'km_view_users'),
    page('health', 'health', t('pages.health'), 'activity', 'system', 'km_view_health'),
    page('tools', 'tools', t('pages.tools'), 'package', 'system', 'km_manage_system'),
    page('developers', 'developers', t('pages.developers'), 'code', 'system', 'km_manage_system'),
    // İşlemlerim hesap menüsünde; herkesin işlemleri Tüm İşlemler'den.
    page('history', 'history', t('pages.history'), 'history', 'system', null, { menu: false }),
    page('roles', 'roles', t('pages.roles'), 'shield-check', 'system', 'km_manage_roles', { menu: false }),
    page('security', 'security', t('pages.security'), 'lock', 'system', 'km_manage_security', { menu: false }),
    // Projeler (çok site): üstteki proje seçiciden; yetki yalnızca ana projede vardır.
    page('sites', 'sites', t('pages.sites'), 'layers', 'system', 'km_manage_sites', { menu: false }),
    // Hesabım app'te (6.0, K55): bağlantı oraya; eski /yonetim/profilim de oraya döner (app.js).
    page('profile', 'profile', t('pages.profile'), 'user', 'account', null, { hidden: true, href: accountUrl() }),
    // Bildirimler: zilden ("Tümünü gör") ve kullanıcı menüsünden; herkes kendi bildirimlerini görür.
    page('notifications', 'notifications', t('pages.notifications'), 'bell', 'account', null, { hidden: true }),
    // Kullanım Kılavuzu: menüde değil; Tüm İşlemler ve kullanıcı menüsünden açılır, herkes görür.
    page('guide', 'guide', t('pages.guide'), 'book', 'account', null, { hidden: true }),
];

/**
 * Varsayılan menü grupları. Başlıksız grup (`label: ''`) açılıp kapanmaz; `bottom` grup menünün altında
 * durur (Sistem). Rolün kaydedilmiş menüsü kendi gruplarını saklar (değişmez).
 */
export const GROUPS = [
    { key: 'main', label: '' },
    { key: 'base', label: t('groups.base') },
    { key: 'project', label: t('groups.project') },
    { key: 'project-settings', label: '' },
    { key: 'system', label: t('groups.system'), bottom: true },
];

/**
 * Yan menünün bölümleri: menüde yalnızca bunlar durur (sade menü; kişi ne yapacağına göre bulur). Bir bölüme
 * tıklayınca ilk yetkili sayfası açılır; bölümün sayfaları içerik alanının üstünde sekme olur (`buildSections`).
 * Sayfanın adresi değişmez.
 */
/**
 * Çatının metinlerinde (rehberler, varsayılan Hızlı İşlemler) adı geçen paket sayfaları. Paket kurulu değilse
 * sayfa yoktur: kısayol görünmez, rehberdeki bağlantı düz metin olur. Testler bu listeyi bilinen sayar.
 */
export const PACKAGE_PAGES = ['briefs'];

export const SECTIONS = [
    { key: 'overview', label: t('sections.overview'), icon: 'home' },
    { key: 'content', label: t('sections.content'), icon: 'layers' },
    { key: 'work', label: t('sections.work'), icon: 'check-square' },
    { key: 'inbox', label: t('sections.inbox'), icon: 'inbox' },
    { key: 'growth', label: t('sections.growth'), icon: 'bar-chart' },
    { key: 'settings', label: t('sections.settings'), icon: 'cog' },
];

/** Sayfanın bölümü; içerik türleri ve projenin özel sayfaları (yazmazsa) İçerik'te. */
const SECTION_OF = {
    overview: 'overview',
    'site-pages': 'content', builder: 'content', media: 'content', announcements: 'content',
    seo: 'growth', languages: 'growth', texts: 'growth',
    legal: 'settings', 'project-settings': 'settings', 'system-settings': 'settings', users: 'settings', health: 'settings',
    tools: 'settings', developers: 'settings', history: 'settings', roles: 'settings', security: 'settings', sites: 'settings',
};

/** Sekmede kısa ad (bölümün adı zaten üstte). */
const TAB_LABEL = {
    'site-pages': t('tabs.sitePages'), languages: t('tabs.languages'), legal: t('tabs.legal'), 'project-settings': t('tabs.projectSettings'),
    'system-settings': t('tabs.systemSettings'), users: t('tabs.users'), health: t('tabs.health'), tools: t('tabs.tools'), developers: t('tabs.developers'),
};

/** Bölüm içindeki sıra: sayfalar ve blog önce, sonra projenin türleri, sonra araçlar (katalog sırasıyla). */
const TAB_FIRST = ['site-pages', 'posts', 'briefs', 'seo', 'project-settings'];

for (const p of PAGES) {
    p.section ??= SECTION_OF[p.key] || (p.view === 'list' || p.project ? 'content' : null);
    p.tab = TAB_LABEL[p.key] || p.label;
    // Projenin menüden çıkardığı sayfa (profilin panel.js MENU.hide): seyrek sayfa gibi Tüm İşlemler'de kalır.
    if (MENU.hide.has(p.key) && !p.hidden) p.menu = false;
}

const tabRank = (p) => (TAB_FIRST.includes(p.key) ? TAB_FIRST.indexOf(p.key) : TAB_FIRST.length);

/** Sekmede görünen sayfa: menüye giren (gizli, seyrek, kısayol olmayan) ve yetkili. */
const tabbable = (p, can) => !p.hidden && p.menu !== false && !p.alias && can(p.can);

/**
 * Kişinin yan menüsü: yetkili sayfası olan bölümler, her biri sayfalarıyla (sekmeler) ve açılış adresiyle (ilk sayfa;
 * tam ekran olan atlanır).
 * `can`: (yetki) => bool.
 */
export function buildSections(can) {
    return SECTIONS.map((s) => {
        const pages = PAGES.filter((p) => p.section === s.key && tabbable(p, can)).sort((a, b) => tabRank(a) - tabRank(b));
        // Bölüm tam ekran açılan sayfayla (Sayfa düzenleyici) başlamaz: sekmeler görünsün.
        return { ...s, pages, href: (pages.find((p) => !p.fullscreen) || pages[0])?.href || null };
    }).filter((s) => s.pages.length);
}

const BY_KEY = new Map(PAGES.map((p) => [p.key, p]));

/** Menü öğesi → sayfa. Eski rol menüleri adres saklıyordu (`#/projects`); onlar da çözülür. */
export function pageByKey(item) {
    const value = String(item || '');
    // Sayfa metinleri kalktı (6.0; metinler Sayfa düzenleyicide); eski rol menülerindeki öğe oraya çıkar.
    if (value === 'texts' || value === '#/texts') return BY_KEY.get('builder');
    // Ayarlar ikiye ayrıldı; eski rol menülerindeki "Ayarlar" Proje Ayarları'na çıkar.
    if (value === 'settings' || value === '#/settings') return BY_KEY.get('project-settings');
    if (!value.startsWith('#')) return BY_KEY.get(value) || null;
    const path = value.replace(/^#\/?/, '').replace(/\/$/, '');
    return BY_KEY.get(path === '' ? 'overview' : path) || null;
}

/** Görünümün sayfası (kısayol menü öğeleri, ör. "Araç ekle", sayfanın kendisi sayılmaz). */
export const pageByView = (view, type = null) => PAGES.find((p) => p.view === view && !p.alias && (!type || p.type === type)) || null;

/** Bir panel adresinin sayfası: /panel/projeler/12 → Projeler, /panel/seo/yonlendirmeler → SEO. */
export function pageForUrl(url) {
    const [pathname, search = ''] = String(url || '').split('?');
    const route = match(pathname, search);
    if (route.view === 'notFound') return null;
    return route.view === 'editor' || route.view === 'list' ? pageByView('list', route.type) : pageByView(route.view);
}

/** Varsayılan menü (rolün kendi menüsü yoksa): { key, label, items: [sayfa anahtarı] }. */
export function defaultMenu() {
    return GROUPS.map((g) => ({ ...g, items: PAGES.filter((p) => p.group === g.key && !p.hidden && p.menu !== false).map((p) => p.key) })).filter((g) => g.items.length);
}

/**
 * Kullanıcının menüsü: rolün menüsü (yoksa varsayılan), yetkisi olmayan sayfalar ve boş
 * gruplar çıkarılmış. `can`: (yetki) => bool.
 */
export function buildMenu(roleMenu, can) {
    return (roleMenu?.length ? roleMenu : defaultMenu())
        .map((g) => ({ key: g.key, label: g.label, bottom: !!GROUPS.find((d) => d.key === g.key)?.bottom, items: (g.items || []).map(pageByKey).filter((p) => p && !p.app && can(p.can)) }))
        .filter((g) => g.items.length);
}

/** Mobil alt menü adayları (ilk dört yetkili sayfa; sonuncusu çekmeceyi açar). Modülün sayfası kapalıysa yoktur. */
export const BOTTOM_CANDIDATES = [
    { ...BY_KEY.get('overview'), label: t('bottom.overview') },
    { ...BY_KEY.get('jarvis'), label: 'Jarvis' },
    { ...BY_KEY.get('history'), label: t('bottom.history') },
    BY_KEY.get('profile'),
].filter((i) => i?.key);
// İçerik görünümlerinin yardımcıları (dil kaydı, durumlar, göreli zaman) iki yüzeyde: content-meta.js (K72).
export { STATUS, activeLocaleCodes, defaultLocale, languages, localeCodes, localeLabels, relative } from './content-meta.js';
