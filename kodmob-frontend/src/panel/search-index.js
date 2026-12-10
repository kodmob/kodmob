/**
 * Panel aramasının yerel dizini (sunucuya gitmeden aranır): sayfalar ve sekmeler, ayarlar.
 *
 * - Sayfalar ve sekmeler: işlem kataloğundan (operations.js); yeni sayfa orada tanımlanınca burada da.
 * - Ayar kaydındaki ayarlar (kodmob-core SettingsRegistry; GET /settings): modülün eklediği ayar
 *   kendiliğinden aranır. Hangi sayfada durduğu `settingPlace()`: grup ya da anahtar öneki;
 *   eşleşmeyen grup kapsamına göre Proje Ayarları ya da Sistem Ayarları › Genel'dedir (panel/settings.js).
 * - Ayar kaydında olmayan panel formları (SMTP, SMS, yedek, profil, Claude…): FIELDS.
 *
 * Her ayarın `anchor`'ı şablondaki `data-setting` değeridir; sonuç açılınca alan bulunup
 * ortalanır ve vurgulanır (ui/spotlight.js). Alan kapalıysa (ör. SMTP seçili değil) bir üst
 * bölüm (`mail.host` → `mail`) vurgulanır. tests/panel-search.test.mjs her FIELDS anchor'ının
 * şablonlarda bulunduğunu denetler.
 */
import { href } from './routes.js';
import { accountUrl } from './account-link.js';
import { ITEMS } from './operations.js';
import { t } from '../shell/i18n.js';

/** Sayfa > sekme adları (yol gösterimi). Sekme anahtarları routes.js TAB_SLUGS ile aynı. */
const PAGES = {
    settings: [t('pages.systemSettings'), { general: t('settings.general'), mail: t('settings.tab.mail'), sms: 'SMS', ai: t('settings.tab.ai'), jobs: t('settings.tab.jobs'), backup: t('settings.tab.backup') }],
    projectSettings: [t('pages.projectSettings'), {}],
    seo: ['SEO', { overview: t('pages.overview'), content: t('seo.tab.content'), ai: t('settings.tab.ai'), pages: t('pages.sitePages'), redirects: t('seo.tab.redirects'), 404: '404', robots: t('seo.tab.robots'), settings: t('seo.tab.settings') }],
    security: [t('pages.security'), { overview: t('security.tab.overview'), sessions: t('security.tab.sessions'), events: t('security.tab.events'), blocks: t('security.tab.blocks'), lockouts: t('security.lockouts'), settings: t('security.tab.settings') }],
    languages: [t('pages.languages'), { overview: t('languages.tab.overview'), list: t('languages.tab.list'), urls: t('languages.tab.urls'), visitor: t('languages.tab.visitor'), health: t('languages.tab.health') }],
    jarvis: ['Jarvis', {}],
    users: [t('pages.users'), {}],
};

/** Varsayılan sekme adrese yazılmaz (TAB_SLUGS'ta yok); yolda adı görünür. */
const DEFAULT_TAB = { settings: 'general', seo: 'overview', security: 'overview', languages: 'overview' };

/** App'in Hesabım sayfaları (6.0, K55): yönetimin araması oraya götürür. */
const APP_PLACES = {
    accountProfile: () => [t('app.nav.account'), t('app.nav.profile')],
    accountSignIn: () => [t('app.nav.account'), t('app.nav.signIn')],
};

export function place(view, tab = null) {
    if (APP_PLACES[view]) return { href: accountUrl(view), path: APP_PLACES[view]().join(' › ') };
    const [label, tabs] = PAGES[view] || [view, {}];
    const shown = tab || DEFAULT_TAB[view];
    return {
        href: href(view, tab && tab !== DEFAULT_TAB[view] ? { tab } : {}),
        path: [label, tabs[shown]].filter(Boolean).join(' › '),
    };
}

/** Ayar kaydındaki gruplardan kendi sayfasında çizilenler; diğerleri kapsamına göre Proje Ayarları ya da Sistem Ayarları › Genel. */
const GROUP_PLACES = { Güvenlik: ['security', 'settings'], SEO: ['seo', 'settings'], 'Çoklu dil': ['languages', null] };
const KEY_PLACES = [
    [/^seo\.module\./, ['seo', null]],
    [/^seo\.(ai_bots|llms_intro|sitemap_images)$/, ['seo', 'robots']],
];

export function settingPlace(definition) {
    const byKey = KEY_PLACES.find(([re]) => re.test(definition.key));
    const own = (definition.scope || 'project') === 'system' ? ['settings', null] : ['projectSettings', null];
    const [view, tab] = byKey ? byKey[1] : GROUP_PLACES[definition.group] || own;
    const p = place(view, tab);
    return view === 'settings' || view === 'projectSettings' ? { ...p, path: `${p.path} › ${definition.group_label || definition.group}` } : p;
}

const field = (anchor, title, [view, tab], can, words = '', hint = '') => ({ anchor, title, view, tab, can, words, hint });

/** Ayar kaydında olmayan panel formları. `words`: eş anlamlılar ve teknik adlar (aramada sayılır). */
export const FIELDS = [
    // Ayarlar > E-posta
    field('mail', t('searchIndex.mail'), ['settings', 'mail'], 'km_manage_system', 'mail smtp eposta email gönderim', t('searchIndex.mailHint')),
    field('mail.mailer', t('searchIndex.mailer'), ['settings', 'mail'], 'km_manage_system', 'smtp sendmail env log mailer'),
    field('mail.host', t('mail.host'), ['settings', 'mail'], 'km_manage_system', 'smtp host sunucu hostinger e-posta'),
    field('mail.encryption', t('searchIndex.encryption'), ['settings', 'mail'], 'km_manage_system', 'ssl tls starttls'),
    field('mail.port', t('searchIndex.port'), ['settings', 'mail'], 'km_manage_system', 'port 465 587'),
    field('mail.username', t('searchIndex.smtpUser'), ['settings', 'mail'], 'km_manage_system', 'smtp kullanıcı'),
    field('mail.password', t('searchIndex.smtpPassword'), ['settings', 'mail'], 'km_manage_system', 'smtp parola password'),
    field('mail.from_address', t('searchIndex.fromAddress'), ['settings', 'mail'], 'km_manage_system', 'from gönderen adres'),
    field('mail.from_name', t('searchIndex.fromName'), ['settings', 'mail'], 'km_manage_system', 'from gönderen isim'),
    field('mail.test', t('searchIndex.mailTest'), ['settings', 'mail'], 'km_manage_system', 'test deneme e-posta'),
    field('mail.log', t('searchIndex.mailLog'), ['settings', 'mail'], 'km_manage_system', 'gönderim kaydı log e-posta geçmişi'),
    // Ayarlar > SMS
    field('sms', t('searchIndex.sms'), ['settings', 'sms'], 'km_manage_sms', 'sms netgsm mesaj'),
    field('sms.provider', t('searchIndex.smsProvider'), ['settings', 'sms'], 'km_manage_sms', 'netgsm sağlayıcı provider'),
    field('sms.username', t('searchIndex.netgsmUser'), ['settings', 'sms'], 'km_manage_sms', 'netgsm abone numara usercode'),
    field('sms.password', t('searchIndex.netgsmPassword'), ['settings', 'sms'], 'km_manage_sms', 'netgsm şifre parola'),
    field('sms.sender', t('searchIndex.smsSender'), ['settings', 'sms'], 'km_manage_sms', 'msgheader başlık netgsm onaylı'),
    field('sms.iys_filter', t('searchIndex.smsIys'), ['settings', 'sms'], 'km_manage_sms', 'iys ticari bilgilendirme'),
    field('sms.app_name', t('searchIndex.netgsmApp'), ['settings', 'sms'], 'km_manage_sms', 'appname'),
    field('sms.test', t('searchIndex.smsTest'), ['settings', 'sms'], 'km_manage_sms', 'test deneme sms'),
    field('sms.log', t('searchIndex.smsLog'), ['settings', 'sms'], 'km_manage_sms', 'sms kaydı log'),
    // Ayarlar > Arka plan
    field('jobs.cron', t('searchIndex.cron'), ['settings', 'jobs'], 'km_manage_system', 'cron zamanlanmış görev kuyruk queue schedule'),
    field('jobs.failed', t('searchIndex.failedJobs'), ['settings', 'jobs'], 'km_manage_system', 'failed job hata yeniden dene'),
    // Ayarlar > Yedekleme
    field('backup.export', t('searchIndex.backupExport'), ['settings', 'backup'], 'km_manage_backups', 'yedek backup indir dışa aktar json'),
    field('backup.restore', t('searchIndex.backupRestore'), ['settings', 'backup'], 'km_manage_backups', 'geri yükle restore içe aktar'),
    field('backup.auto', t('backup.auto'), ['settings', 'backup'], 'km_manage_backups', 'zamanlanmış yedek günlük haftalık'),
    field('backup.auto.frequency', t('searchIndex.backupFrequency'), ['settings', 'backup'], 'km_manage_backups', 'günlük haftalık sıklık'),
    field('backup.auto.keep', t('searchIndex.backupKeep'), ['settings', 'backup'], 'km_manage_backups', 'son n yedek saklama'),
    field('backup.remote', t('searchIndex.backupRemote'), ['settings', 'backup'], 'km_manage_backups', 's3 bucket kova r2 wasabi uzak depo endpoint erişim anahtarı'),
    // Hesabım (app; K55)
    field('profile.info', t('searchIndex.profileInfo'), ['accountProfile', null], null, 'profil bilgilerim hesabım ad soyad e-posta'),
    field('profile.photo', t('searchIndex.profilePhoto'), ['accountProfile', null], null, 'fotoğraf resim avatar profil'),
    field('profile.password', t('searchIndex.changePassword'), ['accountSignIn', null], null, 'şifre parola password değiştir'),
    field('profile.two_factor', t('profile.twoFactor.title'), ['accountSignIn', null], null, '2fa totp doğrulama kodu authenticator google yedek kod'),
    field('profile.passkeys', t('profile.passkeys.title'), ['accountSignIn', null], null, 'passkey geçiş anahtarı parmak izi yüz windows hello touch id şifresiz'),
    field('profile.sessions', t('profile.sessions.title'), ['accountSignIn', null], null, 'oturum cihaz çıkış'),
    field('profile.identities', t('app.account.identitiesTitle'), ['accountSignIn', null], null, 'bağlı hesap google apple dış hesap sosyal giriş'),
    // Ayarlar > Yapay zekâ
    field('ai', t('searchIndex.ai'), ['settings', 'ai'], 'km_manage_ai', 'ai yapay zeka llm claude openai gpt gemini google sağlayıcı', t('searchIndex.aiHint')),
    field('ai.anthropic', t('searchIndex.anthropic'), ['settings', 'ai'], 'km_manage_ai', 'claude anthropic opus sonnet haiku fable api key anahtar model'),
    field('ai.openai', t('searchIndex.openai'), ['settings', 'ai'], 'km_manage_ai', 'openai gpt chatgpt api key anahtar model'),
    field('ai.google', t('searchIndex.google'), ['settings', 'ai'], 'km_manage_ai', 'google gemini api key anahtar model'),
    field('ai.behavior', t('searchIndex.aiBehavior'), ['settings', 'ai'], 'km_manage_ai', 'effort düşünme web arama jarvis adım sınırı'),
    // Güvenlik
    field('security.key', t('searchIndex.securityKey'), ['security', null], 'km_manage_security', 'jwt imza anahtarı herkesin oturumunu kapat'),
    // Çoklu Dil
    field('i18n.enabled', t('searchIndex.i18n'), ['languages', null], 'km_manage_languages', 'tek dil çok dil'),
];

/**
 * Yerel dizin. `can`: yetki denetimi; `definitions`: GET /settings öğeleri (yalnızca kullanıcının
 * değiştirebildikleri gelir).
 *
 * @returns {{ pages: object[], settings: object[] }} her öğe { key, title, path, text, href, icon, anchor, can }
 */
export function buildIndex(can, definitions = []) {
    const allowed = (cap) => !cap || String(cap).split('|').some((c) => can(c));
    const pages = [...ITEMS.values()].filter((i) => allowed(i.can)).map((i) => ({
        key: `op:${i.key}`, title: i.label, path: i.sub ? ITEMS.get(i.page)?.label || i.card : i.card, text: `${i.hint || ''} ${i.card}`, hint: i.hint || '', href: i.href, icon: i.icon,
    }));
    const registered = new Set(definitions.map((d) => d.key));
    const settings = [
        ...definitions.map((d) => {
            const p = settingPlace(d);
            return { key: `set:${d.key}`, title: d.label, path: p.path, text: `${p.path} ${d.help || ''} ${d.key}`, hint: d.help || '', href: p.href, icon: 'sliders', anchor: d.key };
        }),
        ...FIELDS.filter((f) => allowed(f.can) && !registered.has(f.anchor)).map((f) => {
            const p = place(f.view, f.tab);
            return { key: `field:${f.anchor}`, title: f.title, path: p.path, text: `${p.path} ${f.words} ${f.hint}`, hint: f.hint, href: p.href, icon: 'sliders', anchor: f.anchor };
        }),
    ];
    return { pages, settings };
}
