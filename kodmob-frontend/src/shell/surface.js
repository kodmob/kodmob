/**
 * Ortak kabuğun davranışı (6.0, K5 / K51): yönetim (panel/app.js `kmPanel`) ve app (app/app.js `kmApp`) aynı gezinmeyi,
 * kaydedilmemiş değişiklik korumasını, menü yardımcılarını ve oturum döngüsünü kullanır. İskelet src/shell/layout.njk.
 * Her yüzey kendi adres tablosunu, menü kaydını ve ekranlarını yapılandırmayla verir:
 *
 *   parse(url)        adres → rota ({ key, view, canonical, … })
 *   toUrl(url)        eski biçimli adresi bu yüzeyin adresine çevirir (yönetimde `#/…`); yoksa olduğu gibi
 *   isOwnPath(path)   adres bu yüzeyin mi: iç bağlantı sayfa yenilenmeden açılır
 *   views             ekran dosyaları: { isLazy(view), load(Alpine, view), preload(Alpine) }
 *   navKey            kapalı menü gruplarının bu tarayıcıda saklandığı anahtar
 *   menuTabs()        bölüm sekme şeridi açık mı
 *
 * Yüzey bileşeni bunu kendi parçalarıyla `compose()` eder; yüzeyin beklediği alanlar: `authed`, `route`, `lastUrl`,
 * `title`, `currentPage`, `currentSection`, `sections` ve `$store.panel` (dirty, badges, user), `$store.session`.
 *
 * Gezinme: yüzeyin `<a href>` tıklamaları sayfa yenilenmeden açılır (Ctrl/Cmd ya da orta tık yeni sekme; sunucu her
 * adresine yüzeyin sayfasını verir). Görünümler `navigate()` / `replaceUrl()` kullanır (`km-navigate`,
 * `km-url-replaced`). `route.key` değişince ekran yeniden kurulur; aynı anahtarda kalan değişiklik `km-route` olayıdır.
 */
import { auth } from '../services/auth.js';
import { loginUrl } from '../auth/flow.js';
import { confirmAction } from '../ui/confirm/confirm.js';
import { toast } from '../ui/toast.js';
import { spotlight, spotlightFromHash } from '../ui/spotlight.js';
import { fmt } from '../domain/format.js';
import { t } from './i18n.js';

/** Parçaları özellik tanımlarıyla birleştirir (getter'lar korunur; sonraki parça öncekini ezer). */
export function compose(...parts) {
    return Object.defineProperties({}, Object.assign({}, ...parts.map((part) => Object.getOwnPropertyDescriptors(part))));
}

const here = () => window.location.pathname + window.location.search;

/**
 * Ekran dosyası inmediğinde bir kez yenileme bayrağı (sekme oturumunda). Argümansız: okur (false = yok, null = depolama
 * kullanılamıyor); true/false: yazar/siler, başarıyı döner.
 */
function reloadFlag(value) {
    const key = 'km_view_reload';
    try {
        if (value === undefined) return sessionStorage.getItem(key) === '1';
        if (value) sessionStorage.setItem(key, '1');
        else sessionStorage.removeItem(key);
        return true;
    } catch {
        return null;
    }
}

const LEAVE = {
    title: t('shell.leave.title'),
    message: t('shell.leave.message'),
    confirmText: t('shell.leave.confirm'),
    cancelText: t('shell.leave.cancel'),
    tone: 'danger',
};

const storedList = (key) => {
    try {
        return JSON.parse(localStorage.getItem(key) || '[]');
    } catch {
        return [];
    }
};

export function surface({ parse, toUrl = (url) => url, isOwnPath, views, navKey, menuTabs = () => false }) {
    return {
        navOpen: false,
        now: new Date(),
        fmt,
        /** İndirilmiş ekranlar: ekran bileşenleri kaydedilmeden açılmaz. */
        loadedViews: {},
        /** Kapalı menü grupları (bu tarayıcıda; varsayılan hepsi açık). */
        navClosed: storedList(navKey),

        /** Ortak dinleyiciler: geri / ileri, görünümlerin gezinmesi, çıkış, iç bağlantılar, ayrılma uyarısı, saat. */
        initSurface() {
            window.addEventListener('popstate', () => this.onPop());
            window.addEventListener('km-navigate', (event) => this.go(event.detail.url, { replace: event.detail.replace }));
            // Görünüm adresi kendisi değiştirdi (sekme, sohbet, süzgeç): yalnızca hatırlanır.
            window.addEventListener('km-url-replaced', (event) => {
                this.lastUrl = event.detail;
                // Görünüm yeniden kurulmadan adres değişti (ör. yeni kayıt kaydedildi: /yeni → /12): her sayfadaki
                // parçalar (km-page) yeni adresi öğrensin; görünümün kendi rotası değişmez.
                window.dispatchEvent(new CustomEvent('km-page', { detail: parse(event.detail) }));
            });
            window.addEventListener('km-signed-out', () => this.signedOut());
            document.addEventListener('click', (event) => this.onLinkClick(event));
            window.addEventListener('beforeunload', (event) => {
                if (this.$store.panel.dirty) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            });
            setInterval(() => (this.now = new Date()), 30000);
        },

        /** Adresteki ekran açılabilir mi (dosyası indi ve bileşenleri kaydedildi). */
        get viewReady() {
            return !views.isLazy(this.route.view) || !!this.loadedViews[this.route.view];
        },

        async ensureView(view) {
            if (this.loadedViews[view] || !views.isLazy(view)) return;
            try {
                await views.load(window.Alpine, view);
                this.loadedViews = { ...this.loadedViews, [view]: true };
                reloadFlag(false);
                views.preload(window.Alpine);
            } catch {
                // Yeni sürüm yüklendi, eski dosya adları artık yok: sayfa bir kez yenilenir
                // (bayrak yazılamıyorsa yenilenmez; sonsuz döngü olmasın).
                if (reloadFlag() === false && reloadFlag(true)) {
                    window.location.reload();
                    return;
                }
                toast.error(t('shell.loadFailed'));
            }
        },

        // ------------------------------------------------------------ gezinme
        /** İç bağlantı: aynı sekmede, değiştirici tuşsuz sol tık → sayfa yenilenmeden. */
        onLinkClick(event) {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            const link = event.target.closest?.('a[href]');
            if (!link || (link.target && link.target !== '_self') || link.hasAttribute('download')) return;
            const url = new URL(link.href, window.location.href);
            if (url.origin !== window.location.origin || !isOwnPath(url.pathname)) return;
            // Ayar bağlantısı (#ayar=anahtar): sayfa açılır, alan bulunup gösterilir (ui/spotlight.js).
            const spot = spotlightFromHash(url.hash);
            // Aynı sayfadaki çapa (#bölüm) tarayıcıya kalır; eski `#/…` bağlantısı çevrilir.
            if (url.hash && !spot && !url.hash.startsWith('#/') && url.pathname + url.search === here()) return;
            event.preventDefault();
            if (spot && url.pathname + url.search === here()) return spotlight(spot);
            this.go(url.hash.startsWith('#/') ? url.hash : url.pathname + url.search).then(() => spot && spotlight(spot));
        },

        async confirmLeave() {
            if (!this.$store.panel.dirty) return true;
            if (!(await confirmAction(LEAVE))) return false;
            this.$store.panel.dirty = false;
            return true;
        },

        /** Adrese git (görünümlerden `navigate()`, bağlantılardan). `replace`: geçmişe kayıt ekleme. */
        async go(url, { replace = false } = {}) {
            const target = toUrl(url);
            const route = parse(target);
            // Başka yüzeyin adresi (yönetim ↔ app; ör. Hesabım app'te, K55) ya da oraya taşınmış eski sayfa
            // (`route.external`): sayfa yenilenerek açılır.
            const away = route.external || (isOwnPath(String(target).split(/[?#]/)[0]) ? '' : target);
            if (away) {
                if (await this.confirmLeave()) window.location[replace ? 'replace' : 'assign'](away);
                return;
            }
            const next = route.canonical || target;
            if (next === this.lastUrl && next === here()) return;
            if (!(await this.confirmLeave())) return;
            history[replace ? 'replaceState' : 'pushState'](null, '', next);
            this.apply(next, route);
        },

        /** Geri / ileri: adres zaten değişti; vazgeçilirse önceki adrese dönülür. */
        async onPop() {
            const next = here();
            if (next === this.lastUrl) return;
            if (!(await this.confirmLeave())) {
                history.pushState(null, '', this.lastUrl);
                return;
            }
            this.apply(next, parse(next));
        },

        apply(next, route) {
            this.lastUrl = next;
            this.ensureView(route.view);
            // Aynı ekran içinde adres değişti (ör. sohbet seçimi, sekme): görünüm yeniden kurulmaz, haber verilir.
            if (route.key === this.route.key) {
                this.route = { ...this.route, ...route };
                window.dispatchEvent(new CustomEvent('km-route', { detail: route }));
            } else {
                this.route = route;
                window.scrollTo({ top: 0 });
            }
            this.navOpen = false;
            // Her sayfa değişiminde (modüllerin her sayfadaki parçaları dinler: hangi kayıt / sayfa).
            window.dispatchEvent(new CustomEvent('km-page', { detail: this.route }));
        },

        // ------------------------------------------------------------ menü
        /** Bölümün sekmeleri; seyrek sayfadaysanız (ör. Roller) o da sekme olarak eklenir. Tek sayfalık bölümde yok. */
        get sectionTabs() {
            const section = this.currentSection;
            // Sekme şeridi varsayılan kapalı; proje açar (profilin panel.js MENU.tabs: true).
            if (!section || !menuTabs()) return [];
            const tabs = section.pages.some((p) => p.key === this.currentPage.key) ? section.pages : [...section.pages, this.currentPage];
            return tabs.length > 1 ? tabs : [];
        },

        /**
         * Üst barda logonun sağındaki sayfa adı (bağlantısız; telefonda logonun yerine). Genel bakışta ve tam ekran
         * sayfada yok (logo ve proje adı yeter).
         */
        get pageTitle() {
            const r = this.route;
            if (!r || r.view === 'overview' || this.currentPage?.fullscreen) return '';
            return this.title || '';
        },

        isSectionActive(section) {
            return section.key === this.currentPage?.section;
        },

        /** Grup açık mı: etkin sayfanın grubu her zaman açık. */
        navOpenFor(section) {
            return this.isSectionActive(section) || !this.navClosed.includes(section.key);
        },

        /** Grubun tercihini çevirir (etkin grup yine açık görünür; başka sayfaya geçince tercih geçerli olur). */
        toggleNav(key) {
            this.navClosed = this.navClosed.includes(key) ? this.navClosed.filter((k) => k !== key) : [...this.navClosed, key];
            try {
                localStorage.setItem(navKey, JSON.stringify(this.navClosed));
            } catch {
                // depolama kapalı: bu oturumda geçerli
            }
        },

        sectionBadge(section) {
            return section.pages.reduce((sum, p) => sum + (Number(this.badgeFor(p)) || 0), 0);
        },

        badgeFor(item) {
            return this.$store.panel.badges[item.badge || item.key] || 0;
        },

        runBottom(item) {
            if (item.action === 'menu') this.navOpen = !this.navOpen;
        },

        get initials() {
            return fmt.initials(this.$store.panel.user?.name || 'K');
        },

        // ------------------------------------------------------------ oturum
        /** Sitenin giriş sayfasına, bu adrese dönmek üzere (geri tuşu yüzeye dönüp yeniden yönlendirmesin: replace). */
        toLogin(extra = {}) {
            window.location.replace(loginUrl(here(), extra) || '/');
        },

        async logout() {
            if (this.$store.panel.dirty && !(await confirmAction({ title: t('shell.leave.title'), message: t('shell.leave.logoutMessage'), confirmText: t('shell.user.logout'), tone: 'danger' }))) {
                return;
            }
            this.$store.panel.dirty = false;
            await auth.logout();
            this.signedOut();
        },

        /** Oturum kapandı (bu sekmede çıkış ya da başka sekmede çıkış: `km-signed-out`): giriş sayfası. */
        signedOut() {
            this.$store.pulse?.stop();
            this.$store.session.clear();
            this.authed = false;
            this.$store.panel.user = null;
            this.toLogin();
        },
    };
}
