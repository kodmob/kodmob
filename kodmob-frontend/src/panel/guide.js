/**
 * Kullanım Kılavuzu (/yonetim/kilavuz, İngilizce sitede /manage/guide): sayfa açılınca menüyü
 * tanıtan tur başlar (arka plan bulanık, hedef açıkta; panel/tour.js); tur bitince rehberler okunur.
 *
 * - Tur adımları kişinin gördüğü yan menüden kurulur (bölümler, yetkiye göre; meta.js `buildSections`): her
 *   bölüm bir adım (SECTION_TEXT), adımda bölümün sayfaları sayılır. Sayfaların metni NAV_TEXT'te (Tüm İşlemler,
 *   arama); `kodmob:module` ile eklenen içerik türü genel metinle anlatılır (test her menü sayfasını arar).
 * - Rehberler ve okuyucu ortak modülde (shell/guides.js; app'in Kılavuz'u da, K90): yönetim kendi yüzeyininkileri
 *   gösterir.
 * - `kilavuz/<anahtar>` rehberi doğrudan açar, tur başlamaz (paylaşılabilir bağlantı; 5.x'in `?rehber=`'i
 *   routes.js'te çevrilir). Rehberi
 *   açıp kapamak adresi değiştirir; tarayıcının geri tuşu listeye döner (kmPanel `km-route`).
 */
import { tour } from './tour.js';
import { buildSections } from './meta.js';
import { PROJECT_PAGES } from './project.js';
import { match } from './routes.js';
import { t } from '../shell/i18n.js';
import { GUIDES, kmGuides } from '../shell/guides.js';

// Rehberler ortak modülde (iki yüzeyin Kılavuz'u; K90).
export { GUIDES };

/** Yan menünün bölümleri: turda ne anlatılır. Anahtar meta.js SECTIONS `key`. */
export const SECTION_TEXT = {
    overview: t('guide.section.overview'),
    content: t('guide.section.content'),
    work: t('guide.section.work'),
    inbox: t('guide.section.inbox'),
    growth: t('guide.section.growth'),
    settings: t('guide.section.settings'),
};

/** Menü sayfaları: ne işe yarar. Anahtar meta.js PAGES `key`. */
export const NAV_TEXT = {
    overview: t('guide.nav.overview'),
    other: t('guide.nav.other'),
    posts: t('guide.nav.posts'),
    media: t('guide.nav.media'),
    jarvis: t('guide.nav.jarvis'),
    'site-pages': t('guide.nav.sitePages'),
    builder: t('guide.nav.builder'),
    legal: t('guide.nav.legal'),
    announcements: t('guide.nav.announcements'),
    addresses: t('guide.nav.addresses'),
    languages: t('guide.nav.languages'),
    seo: t('guide.nav.seo'),
    'project-settings': t('guide.nav.projectSettings'),
    'system-settings': t('guide.nav.systemSettings'),
    history: t('guide.nav.history'),
    users: t('guide.nav.users'),
    roles: t('guide.nav.roles'),
    security: t('guide.nav.security'),
    sites: t('guide.nav.sites'),
    tools: t('guide.nav.tools'),
    'tools-add': t('guide.nav.toolsAdd'),
    developers: t('guide.nav.developers'),
    health: t('guide.nav.health'),
};

// Projenin özel sayfaları kendi metnini getirir (profilin panel.js PAGES `guide`); içerik türleri `TYPES[…].guide`.
for (const p of PROJECT_PAGES) NAV_TEXT[p.key] = p.guide || t('guide.projectPage', { name: p.label });

const FLOW = [t('guide.flow.add'), t('guide.flow.translate'), 'SEO', t('guide.flow.publish'), t('guide.flow.reply')];

/** Üst bar adımları (kimlik `top-`: menüdeki aynı adlı sayfayla karışmasın). `can`: yalnızca yetkisi olana. */
const TOP = [
    { id: 'top-search', target: 'search', eyebrow: t('guide.topBar'), title: t('guide.top.searchTitle'), text: t('guide.top.search') },
    { id: 'top-jarvis', target: 'jarvis', eyebrow: t('guide.topBar'), title: 'Jarvis', text: t('guide.top.jarvis'), can: 'km_use_jarvis' },
    { id: 'top-all', target: 'all-ops', eyebrow: t('guide.topBar'), title: t('shell.allOps'), text: t('guide.top.all') },
    { id: 'top-notifications', target: 'notifications', eyebrow: t('guide.topBar'), title: t('shell.notifications.title'), text: t('guide.top.notifications') },
    { id: 'top-user', target: 'user', eyebrow: t('guide.topBar'), title: t('guide.top.userTitle'), text: t('guide.top.user') },
];

/**
 * Tur adımları: karşılama, üst bar, menünün her bölümü (sayfalarıyla), kapanış.
 * `sections`: buildSections sonucu; `can`: (yetki) => bool.
 */
export function tourSteps(sections, can = () => true) {
    const steps = [
        {
            id: 'welcome',
            eyebrow: t('shell.user.guide'),
            title: t('guide.welcomeTitle'),
            text: t('guide.welcome'),
            flow: FLOW,
        },
        ...TOP.filter((s) => !s.can || can(s.can)),
        // Menünün üstü: hangi projede olduğunuz (ana projede diğer projelere geçiş, yeni proje).
        { id: 'project', target: 'project', area: 'nav', eyebrow: t('shell.menu'), title: t('guide.projectTitle'), text: t('guide.project') },
    ];
    sections.forEach((section) => {
        const tabs = section.pages.length > 1 ? ` ${t('guide.sectionPages', { pages: section.pages.map((p) => p.tab).join(', ') })}` : '';
        steps.push({ id: section.key, target: `nav-${section.key}`, area: 'nav', eyebrow: t('shell.menu'), title: section.label, text: `${SECTION_TEXT[section.key] || ''}${tabs}` });
    });
    steps.push({
        id: 'done',
        eyebrow: t('guide.doneEyebrow'),
        title: t('guide.doneTitle'),
        text: t('guide.done'),
    });
    return steps;
}

/** Adresteki rehberle Kılavuz (ortak bileşen; tur bu dosyada). */
export function kmGuide() {
    return kmGuides({ guide: openGuide() });
}

/** Adresteki rehber (`kilavuz/<anahtar>`); yoksa null. */
const openGuide = () => (window.location ? match(window.location.pathname, window.location.search).guide || null : null);

/** Sayfa açılınca tur başlar; rehber bağlantısıyla gelindiyse başlamaz. */
export function kmGuideTour() {
    const session = () => window.Alpine.store('session');
    const can = (cap) => session().can(cap);
    return tour({
        steps: () => tourSteps(buildSections(can), can),
        autoStart: !openGuide(),
    });
}
