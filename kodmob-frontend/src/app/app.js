/**
 * App kökü (`<body x-data="kmApp">`; 6.0, K5 / K51): oturumu olan herkesin çalışma alanı (`/app/`, dil önekiyle
 * `/en/app/`). Kabuk yönetimle ortak (src/shell/layout.njk, src/shell/surface.js); burada app'in adres tablosu
 * (app/routes.js), menüsü ve oturum açılışı. İlk sayfalar Genel bakış, Bildirimler ve Hesabım; paketlerin sayfaları
 * çalışma anında (runtime-pages.js; K63): ilk açılışta modülü ve şablonu iner. İçerik listesi ve kayıt düzenleyicisi
 * yönetimle aynı dosyalar (panel/content-views.js; 4b, K72): ilk açılışta iner.
 *
 * Oturum `GET /auth/me`'den (herkes; yönetimin `/me`'si yönetime girebilene). Oturum yoksa sitenin giriş sayfasına,
 * bu adrese dönmek üzere; çıkışta da oraya. Yönetime girebilen kişiye "Yönetime git" görünür (K6: app'te o da
 * çalışır).
 */
import { auth } from '../services/auth.js';
import { pageUrl } from '../auth/flow.js';
import { compose, surface } from '../shell/surface.js';
import { t } from '../shell/i18n.js';
import { toast } from '../ui/toast.js';
import { spotlight, spotlightFromHash } from '../ui/spotlight.js';
import { appLang, href, isAppPath, match } from './routes.js';
import { SECTIONS, mediaAllowed, openableTypes } from './meta.js';
import { allowedFor, appPages, appShellParts, isAppRuntime, loadAppPage } from './runtime-pages.js';
import { loadShellParts } from '../panel/runtime-pages.js';
import { CONTENT_VIEWS } from '../panel/content-views.js';

const isContentView = (view) => Object.hasOwn(CONTENT_VIEWS, view);
/** Türün görünümü (liste, kayıt): adresinde tür var. */
const isTypeView = (view) => view === 'list' || view === 'editor';

const parse = (url) => {
    const [pathname, search = ''] = String(url).split('?');
    return match(pathname, search);
};
const here = () => window.location.pathname + window.location.search;

/** Açılıştaki adresi kanonik yazımına çevirir (sondaki `/`, öbür dilin sayfa adı; geçmişe kayıt eklenmez). */
function canonicalStart() {
    const target = parse(here()).canonical || here();
    if (target !== here()) history.replaceState(null, '', target);
    return target;
}

export function kmApp() {
    // Yönetimin aramasından gelen ayar bağlantısı (/app/hesabim/giris-yontemleri#ayar=profile.password); adres
    // kanonikleşmeden önce.
    const startSpot = spotlightFromHash(window.location.hash);
    const start = canonicalStart();
    const shell = surface({
        parse,
        isOwnPath: isAppPath,
        // App'in ekranları sayfayla gelir (küçük); içerik görünümleri ve paketlerin sayfaları ilk açılışta iner,
        // bileşenleri kaydedilir.
        views: {
            isLazy: (view) => isContentView(view) || isAppRuntime(view),
            load: async (Alpine, view) => {
                const components = isContentView(view) ? await CONTENT_VIEWS[view]() : await loadAppPage(view, appLang());
                Object.entries(components).forEach(([name, factory]) => typeof factory === 'function' && Alpine.data(name, factory));
            },
            preload: () => {},
        },
        navKey: 'km_app_nav_closed',
        // Bölümün sayfaları üst çubuğun altında sekme (Hesabım: Profil, Giriş yöntemleri).
        menuTabs: () => true,
    });
    return compose(shell, {
        authed: auth.hasSession(),
        route: parse(start),
        lastUrl: start,
        /** Paketlerin üst bar parçaları (`panel_shell.topbar`; ör. Birlikte çalışma'nın avatarları): [{ tool, html }]. */
        shellTopbar: [],

        init() {
            if (!this.authed) {
                this.toLogin();
                return;
            }
            this.initSurface();
            // Adresle açılan paket sayfası (/app/kurumlarim): dosyası ilk açılışta da iner (gezinmede apply indirir).
            this.ensureView(this.route.view);
            this.start();
            if (startSpot) spotlight(startSpot);
            // Hesap değişince (ad, fotoğraf) üst çubuktaki kişi de.
            this.$watch('$store.session.me', (me) => me && this.showUser(me));
        },

        /** Oturum açıkken: kişi ve rolü. Oturum düştüyse (401) http.js giriş sayfasına gönderir. */
        async start() {
            try {
                const me = await this.$store.session.load();
                this.showUser(me);
                if (me.can_manage) {
                    this.$store.pulse.start();
                    this.loadShell();
                }
                // Zorunlu iki adımlı doğrulama (Güvenlik › Ayarlar): açılana kadar yalnızca Giriş yöntemleri (K55).
                if (me.two_factor?.required) {
                    toast.warning(t('shell.twoFactorRequired'), { duration: 10000 });
                    if (this.route.view !== 'accountSignIn') this.go(href('accountSignIn'), { replace: true });
                }
            } catch {
                // 401: http.js yönlendirir; ağ hatası: iskelet kalır, yenileyince düzelir
            }
        },

        /**
         * Paketlerin her sayfadaki parçaları (yönetimdeki gibi; 4e, K86): yönetimden taşınan düzenleyicide Birlikte
         * çalışma sürsün. Yalnızca yönetime girebilene (parçaların uçları yönetim yetkisi ister).
         */
        async loadShell() {
            for (const part of await loadShellParts(appShellParts())) {
                for (const [name, factory] of Object.entries(part.components)) window.Alpine.data(name, factory);
                if (part.topbar) this.shellTopbar = [...this.shellTopbar, { tool: part.tool, html: part.topbar }];
            }
            window.dispatchEvent(new CustomEvent('km-page', { detail: parse(here()) }));
        },

        showUser(me) {
            this.$store.panel.user = { name: me.display_name, email: me.email, avatar: me.avatar || '' };
        },

        // ------------------------------------------------------------ yetki ve menü
        /**
         * App'in sayfaları oturumu olan herkese açık; paketin sayfası koşuluyla (`can`; runtime-pages.js), içerik
         * sayfası türün yetkisiyle (meta.js `openableTypes`).
         */
        get allowed() {
            if (isTypeView(this.route.view)) return openableTypes(this.$store.session.me).some((type) => type.name === this.route.type);
            if (this.route.view === 'media') return mediaAllowed(this.$store.session.me);
            const page = appPages().find((p) => p.key === this.route.view);
            return !page || allowedFor(page, this.$store.session.me);
        },

        get homeUrl() {
            return href('overview');
        },

        /** Sitenin adı (üst bar; derlemeden). */
        get project() {
            return { name: document.body.dataset.siteName || '' };
        },

        get canManage() {
            return !!this.$store.session.me?.can_manage;
        },

        /** Yönetimin kökü (girişten sonra da kullanılan; derleme yazar). */
        get manageUrl() {
            return document.body.dataset.manage || '/';
        },

        /** Sitenin ana sayfası (bu dilde). */
        get siteUrl() {
            return document.body.dataset.home || '/';
        },

        /** E-posta doğrulama sayfası (doğrulanmamış hesaba Genel bakışta). */
        get verifyUrl() {
            return pageUrl('authVerify', { next: here() });
        },

        get sections() {
            return SECTIONS(this.$store.session.me);
        },

        get currentPage() {
            return this.sections.flatMap((s) => s.pages).find((p) => this.isActive(p)) || null;
        },

        get currentSection() {
            return this.sections.find((s) => s.key === this.currentPage?.section) || null;
        },

        navLabel(section) {
            return section.label;
        },

        get bottomNav() {
            return [...this.sections.flatMap((s) => s.pages).slice(0, 4), { action: 'menu', label: t('shell.menu'), icon: 'apps' }];
        },

        /**
         * Tür kısa formla mı açılır (Kayıtlarım, 4b2; K69): kişinin türün yetkisi yok, tür üye girişine açık. Liste ve
         * kayıt adresleri o zaman app'in kısa formunu çizer (pages/app/_entries.njk).
         */
        entryMode(type) {
            return !!openableTypes(this.$store.session.me).find((t) => t.name === type)?.entry;
        },

        /** Menü kalemi etkin mi: içerik türünün kalemi listesinde, kaydında ve yeni kaydında. */
        isActive(item) {
            if (item.type) return isTypeView(this.route.view) && this.route.type === item.type;
            return !!item.view && this.route.view === item.view;
        },

        get title() {
            if (this.route.view === 'notFound') return t('pages.notFound');
            return this.currentPage?.label || '';
        },

        /** Bilinmeyen adres ekranının önerileri (yönetimle ortak ekran; app'te öneri yok). */
        get suggestions() {
            return [];
        },
    });
}
