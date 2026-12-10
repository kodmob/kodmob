/**
 * Yönetim paneli kökü (`<body x-data="kmPanel">`): oturum, adres yönlendirmesi ve rol bazlı menü. Gezinme,
 * kaydedilmemiş değişiklik koruması, menü yardımcıları ve çıkış ortak kabukta (src/shell/surface.js, K51; app de
 * kullanır); burada yönetimin adres tablosu, menüsü ve oturum açılışı.
 *
 * Adresler `/panel/…` yollarıdır (History API; rota tablosu routes.js): /panel/ genel
 * bakış · /panel/projeler liste · /panel/projeler/yeni · /panel/projeler/12 düzenle ·
 * /panel/talepler/12 · /panel/jarvis/5 ·
 * /panel/seo/yonlendirmeler · /panel/ayarlar/yedekleme · /panel/islem-gecmisi/tumu …
 * Bilinmeyen adres "Sayfa bulunamadı" görünümüdür. Eski `/panel/#/…` adresleri (e-postalar,
 * yer imleri) açılışta yenisine çevrilir.
 *
 * Gezinme (surface.js): paneldeki `<a href="/panel/…">` tıklamaları sayfa yenilenmeden açılır; sunucu her panel
 * adresine panel/index.html verir. Görünümler `navigate()` / `replaceUrl()` (routes.js) kullanır. Her görünüm kendi
 * bileşenidir (panel/*.js).
 *
 * Menü rolün menüsünden (Roller ve İzinler > Yan Menü) ya da varsayılandan kurulur ve
 * yetkiye göre süzülür ($store.session). Yetkisi olmayan sayfa adresle açılırsa
 * "Yetkiniz yok" ekranı çıkar. Asıl yetki sunucudadır: oturum düşerse istek 401 alır,
 * http.js yenilemeyi dener, olmazsa sitenin giriş sayfası açılır (bu adrese dönmek üzere).
 */
import { auth } from '../services/auth.js';
import { pageUrl } from '../auth/flow.js';
import { pageInfo } from '../i18n/client.js';
import { registerServiceWorker } from '../services/sw.js';
import { listenNativeTaps } from '../services/native-push.js';
import { switchLanguage, t, uiLanguage, useImportedLanguage } from '../shell/i18n.js';
import { compose, surface } from '../shell/surface.js';
import { storage } from '../services/storage.js';
import { STORAGE_KEYS } from '../services/config.js';
import { loadShellParts } from './runtime-pages.js';
import { TYPES, BOTTOM_CANDIDATES, PAGES, buildSections, pageByView } from './meta.js';
import { MENU, PROJECT_PAGES } from './project.js';
import { match, isPanelPath, toPanelUrl } from './routes.js';
import { accountUrl, appTarget } from './account-link.js';
import { api } from './api.js';
import { isLazyView, loadView, preloadViews } from './views.js';
import { toast } from '../ui/toast.js';
import { spotlight, spotlightFromHash } from '../ui/spotlight.js';
import { whenChanged } from './pulse.js';

/** Görünümlerin paylaştığı durum: `$store.panel`. */
export function createPanelStore() {
    return {
        dirty: false,
        // Menü rozetleri (GET /panel/badges; modüllerin badges()'i): sayfa anahtarı → sayı.
        badges: {},
        badgePulse: [],
        unreadNotifications: 0,
        user: storage.getJSON(STORAGE_KEYS.SESSION, null),

        async refreshBadges() {
            try {
                const res = await api.badges();
                // Aynıysa yeniden atanmaz: atama bağımlıları (menü, rozet izleyicisi) boşuna tetiklerdi.
                const counts = res.counts || {};
                const pulse = res.pulse || [];
                if (JSON.stringify(counts) !== JSON.stringify(this.badges)) this.badges = counts;
                if (pulse.join(',') !== this.badgePulse.join(',')) this.badgePulse = pulse;
            } catch {
                /* rozet önemsiz */
            }
        },
    };
}

const here = () => window.location.pathname + window.location.search;
const parse = (url) => {
    const [pathname, search = ''] = String(url).split('?');
    const route = match(pathname, search);
    // Profilim app'e taşındı (6.0, K55): eski adres (/yonetim/profilim) app'in Hesabım'ına (shell/surface.js go).
    if (route.view === 'profile') return { ...route, external: accountUrl('accountProfile') };
    // Yönetimden kalkan sayfalar (4e, K85): içerik listesi ve kaydı, Medya, app'te açılan paket sayfaları.
    const away = appTarget(route, PROJECT_PAGES);
    return away ? { ...route, external: away } : route;
};

/**
 * Açılıştaki adresi kanonik hale getirir: eski `#/…` adresi yenisine, sondaki `/` ve
 * `index.html` düzeltilir (replaceState; geçmişe kayıt eklenmez).
 */
function canonicalStart() {
    const legacy = window.location.hash.startsWith('#/') ? toPanelUrl(window.location.hash) : null;
    const url = legacy || here();
    const away = parse(url).external;
    if (away) window.location.replace(away + (legacy ? '' : window.location.hash));
    const target = parse(url).canonical || url;
    if (target !== here() + window.location.hash) history.replaceState(null, '', target);
    return target;
}

/** Projeler arası geçiş anahtarı (`?gecis=`; kodmob-core Auth\Services\Handoff): okunur ve adresten hemen silinir (geçmişte kalmasın). */
function takePass() {
    const url = new URL(window.location.href);
    const pass = url.searchParams.get('gecis');
    if (!pass) return null;
    url.searchParams.delete('gecis');
    history.replaceState(history.state, '', url.pathname + url.search + url.hash);
    return pass;
}

export function kmPanel() {
    const pass = takePass();
    // Yeni sekmede açılan ayar bağlantısı (/panel/ayarlar/e-posta#ayar=mail.host); adres kanonikleşmeden önce.
    const startSpot = spotlightFromHash(window.location.hash);
    const start = canonicalStart();
    const shell = surface({
        parse,
        toUrl: toPanelUrl,
        isOwnPath: isPanelPath,
        views: { isLazy: isLazyView, load: loadView, preload: preloadViews },
        navKey: 'km_nav_closed',
        menuTabs: () => MENU.tabs,
    });
    return compose(shell, {
        authed: auth.hasSession(),
        /** App'in Hesabım'ı (kullanıcı menüsü; K55). */
        accountUrl: accountUrl(),
        /** App'in Genel bakışı (üst bar ve kullanıcı menüsü; 4e, K85). */
        appHome: accountUrl('overview'),
        route: parse(start),
        types: TYPES,
        lastUrl: start,
        /** Modüllerin üst bar parçaları (`panel_shell.topbar`): [{ tool, html }]. */
        shellTopbar: [],

        init() {
            // 6.0: giriş sitenin sayfasında. E-postadaki eski şifre yenileme bağlantısı (`?sifirla=`) yenileme sayfasına;
            // oturum yoksa (ve projeler arası geçiş anahtarı da yoksa) giriş sayfasına, bu adrese dönmek üzere.
            const reset = new URLSearchParams(window.location.search).get('sifirla');
            if (reset && pageInfo().routes?.authReset) {
                window.location.replace(pageUrl('authReset', { token: reset }));
                return;
            }
            if (!pass && !this.authed) {
                this.toLogin();
                return;
            }
            this.initSurface();
            // Kılavuz turu (panel/tour.js): menü adımlarında başlatıcı açılır.
            window.addEventListener('km-tour-nav', (event) => {
                this.navOpen = !!event.detail?.drawer;
            });
            // Görünüm oturum açılırken de iner; oturumdan sonra beklenmez.
            this.ensureView(this.route.view);
            if (pass) this.handoff(pass);
            else if (this.authed) this.start();
            if (startSpot) spotlight(startSpot);
        },

        /** Oturum açıkken: kullanıcı ve yetkiler, rozetler, nabız. */
        async start() {
            const panel = this.$store.panel;
            try {
                await this.$store.session.load();
                panel.user = { name: this.$store.session.me.display_name, email: this.$store.session.me.email, avatar: this.$store.session.me.avatar || '' };
                // Kişinin arayüz dili (kullanıcı menüsü; K24, K55): açılıştaki dilden farklıysa sayfa bir kez yenilenir (menü adları yeni dille).
                // İçe aktarılan dilin çevirileri oturumla iner, çatının sözlüğünün üstüne yazılır (shell/i18n.js).
                const language = this.$store.session.me.panel_language || uiLanguage();
                if (switchLanguage(language)) return;
                useImportedLanguage(language, api.panelLanguageStrings);
                // Adresler kişinin dilinden değil sitenin varsayılan dilinden (routes.js, K35). Açılıştaki adres oturumdan
                // önce çözülmüştü; eşleşmediyse (oturumla gelen sayfa) yeniden çözülür.
                if (this.route.view === 'notFound') {
                    const re = parse(window.location.pathname + window.location.search);
                    if (re.view !== 'notFound') {
                        this.route = re;
                        this.ensureView(re.view);
                    }
                }
                // Proje ikonu (Proje Ayarları › Kimlik) sekme simgesi olur.
                const icon = this.$store.session.me.project?.icon;
                if (icon) document.querySelector('link[rel="icon"]')?.setAttribute('href', icon);
                // Zorunlu iki adımlı doğrulama (Güvenlik › Ayarlar): açılana kadar yalnızca hesabı, app'in Giriş
                // yöntemleri sayfası (K55; uyarıyı orada app gösterir).
                if (this.$store.session.me.two_factor?.required) {
                    window.location.replace(accountUrl('accountSignIn'));
                    return;
                } else if (this.route.view === 'overview' && !this.allowed) {
                    // Genel bakış yetkisi yoksa açılış sayfası menüdeki ilk sayfa.
                    this.go(this.homeUrl, { replace: true });
                }
            } catch (error) {
                // 401: http.js giriş sayfasına gönderir. 403: oturum açık ama yönetime giremeyen kişi (Üye; 6.0):
                // giriş sayfası açıklamayla açılır, oturum kapanmaz (sitede sürer), başka hesapla girilebilir.
                if (error?.status === 403 && error.code === 'km_forbidden') {
                    this.toLogin({ denied: 1 });
                    return;
                }
            }
            await panel.refreshBadges();
            this.$store.pulse.start();
            // Modüllerin her sayfadaki parçaları (kodmob-tool.json `panel_shell`; ör. Birlikte çalışma).
            this.loadShell();
            // Web uygulaması ve anlık bildirimler (public/sw.js).
            registerServiceWorker();
            listenNativeTaps();
            // Rozetin canlı şerit türlerinden biri değişince (yeni talep, iş ilerledi) rozetler tazelenir.
            // Yalnızca değişen konular anahtara girer: rozet türleri ilk kez dolunca (hepsi 0) yeniden çekilmez.
            this.$watch(() => panel.badgePulse.map((kind) => this.$store.pulse.version(kind)).filter(Boolean).join(','), whenChanged(() => panel.refreshBadges()));
            // Rol değişince (Roller ve İzinler) menü ve yetkiler tazelenir.
            this.$watch(() => this.$store.pulse.version('role'), whenChanged(() => this.$store.session.load().catch(() => {})));
        },

        /** Modüllerin her sayfadaki parçaları: bileşenler kaydedilir, üst bar parçası yuvaya girer (index.njk). */
        async loadShell() {
            for (const part of await loadShellParts()) {
                for (const [name, factory] of Object.entries(part.components)) window.Alpine.data(name, factory);
                if (part.topbar) this.shellTopbar = [...this.shellTopbar, { tool: part.tool, html: part.topbar }];
            }
            // Şimdiki adresten (görünümün rotası değil: kayıt arada /yeni → /12 olmuş olabilir).
            window.dispatchEvent(new CustomEvent('km-page', { detail: parse(here()) }));
        },

        // ------------------------------------------------------------ yetki
        /** Adresteki sayfa açılabilir mi (yetki). Profil ve İşlem Geçmişi herkese açık. */
        get allowed() {
            const r = this.route;
            const page = r.view === 'editor' ? pageByView('list', r.type) : pageByView(r.view, r.type);
            return !page || this.$store.session.can(page.can);
        },

        /** Genel bakış yetkisi olmayanın açılış sayfası: menüsündeki ilk bölüm; menüsü yoksa (işi app'te; 4e) app. */
        get homeUrl() {
            return this.sections[0]?.href || accountUrl('overview');
        },

        // ------------------------------------------------------------ menü
        /** Proje seçici (menünün üstü): bu proje ve (ana projede, projeleri yöneten kişiye) diğerleri. */
        get project() {
            return this.$store.session.me?.project || { key: 'main', name: 'kodmob', main: true };
        },

        get projects() {
            return this.$store.session.me?.projects || [];
        },

        get canManageProjects() {
            return this.project.main && this.$store.session.can('km_manage_sites');
        },

        /** Yan menü: bölümler (Genel bakış, İçerik, Gelenler, Görünürlük, Ayarlar), her biri sayfalarıyla. */
        get sections() {
            return buildSections((cap) => this.$store.session.can(cap));
        },

        /** Açık sayfanın katalogdaki karşılığı (alt görünüm, ör. Metinler → Sayfalar ve Diller). */
        get currentPage() {
            const page = PAGES.find((p) => !p.alias && !p.hidden && this.isActive(p)) || pageByView(this.route.view);
            return page?.hidden && page.parent ? PAGES.find((p) => p.key === page.parent) : page;
        },

        get currentSection() {
            return this.sections.find((s) => s.key === this.currentPage?.section) || null;
        },

        /** Menüdeki grup adı (bölüm adının uzun hali). */
        navLabel(section) {
            return { content: t('sections.contentLong'), settings: t('sections.settingsLong') }[section.key] || section.label;
        },

        get bottomNav() {
            const list = BOTTOM_CANDIDATES.filter((i) => this.$store.session.can(i.can)).slice(0, 4);
            return [...list, { action: 'menu', label: t('shell.menu'), icon: 'apps' }];
        },

        isActive(item) {
            // Kısayol öğesi ("Araç ekle" → Araç Pazarı › Keşfet) sayfanın kendisi gibi işaretlenmez.
            if (item.alias) return false;
            if (item.view === 'list') return this.route.type === item.type && ['list', 'editor'].includes(this.route.view);
            // Alt görünümler (ör. Metinler → Çoklu Dil) üst sayfayı işaretler.
            return !!item.view && (this.route.view === item.view || pageByView(this.route.view)?.parent === item.key);
        },

        get title() {
            const r = this.route;
            if (r.view === 'list') return TYPES[r.type].label;
            if (r.view === 'editor') return r.id ? t('shell.editRecord', { name: TYPES[r.type].singular }) : TYPES[r.type].newLabel;
            if (r.view === 'notFound') return t('pages.notFound');
            return pageByView(r.view)?.label || 'Panel';
        },

        /** Bilinmeyen adres için öneriler: menüdeki sayfalardan adresi ya da adı benzeyenler (en fazla 4). */
        get suggestions() {
            if (this.route.view !== 'notFound') return [];
            const fold = (s) => String(s || '').toLocaleLowerCase('tr-TR');
            const words = fold(this.route.path).replace(/^\/panel\/?/, '').split(/[/\-_.]+/).filter((w) => w.length >= 3);
            const score = (p) => words.reduce((n, w) => n + (fold(`${p.href} ${p.label}`).includes(w.slice(0, 4)) ? 1 : 0), 0);
            return this.sections.flatMap((s) => s.pages).map((p) => [p, score(p)]).filter(([, n]) => n > 0).sort((a, b) => b[1] - a[1]).slice(0, 4).map(([p]) => p);
        },

        // ------------------------------------------------------------ oturum
        /** Ana projeden tek oturumla geçiş: anahtar oturuma çevrilir; geçersizse var olan oturum ya da giriş sayfası. */
        async handoff(token) {
            try {
                this.signedIn(await auth.handoff(token));
            } catch (error) {
                toast.error(error.message);
                if (this.authed) this.start();
                else setTimeout(() => this.toLogin(), 1800);
            }
        },

        /** Proje seçiciden başka projeye: tek oturumla geçiş bağlantısı; olmazsa o projenin girişi. */
        async switchProject(project) {
            try {
                window.location.assign((await api.handoffSite(project.key)).url);
            } catch (error) {
                toast.error(error.message || t('shell.switchFailed'));
                setTimeout(() => window.location.assign(project.panel), 1800);
            }
        },

        /** Oturum açıldı (projeler arası geçiş): kullanıcı bilgisi saklanır, panel açılır. */
        signedIn(data) {
            const user = { name: data.user_display_name, email: data.user_email };
            storage.setJSON(STORAGE_KEYS.SESSION, user);
            this.$store.panel.user = user;
            this.authed = true;
            this.start();
        },
    });
}
