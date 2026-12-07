/**
 * 3. Arayüz (Üye & Uygulama Portalı — `/app/`):
 *
 * Public siteden (1. Arayüz) ve Sistem Yöneticisi panelinden (2. Arayüz `/panel/`) tamamen bağımsız,
 * dışarıdan üye girişi ile açılan iş/uygulama çalışma alanıdır.
 *
 * - Giriş ekranı (`/app/giris`): oturum yoksa sade tam ekran kimlik doğrulama kapısı (e-posta, SMS, kayıt, şifre, Google/Apple).
 * - Çalışma alanı (`/app/<yol>`): sunucudan gelen gruplu menü, rol bazlı açılış sayfası (`landing`), kurum seçici,
 *   canlı bildirim/rozet sayaçları ve 4 sayfa yerleşimi (`default`, `wide`, `full`, `custom`).
 * - İki sayfa kaynağı birleşir:
 *     1) Modül sayfaları (`kodmob-tool.json` `portal`/`account` veya PHP `ProvidesPortalPages`): Site SDK `mount()` ile.
 *     2) Projeye özel iş sayfaları (`profiles/<ad>/portal.js` `PAGES`): derlenmiş Nunjucks şablonu + dinamik `load()`.
 */
import Alpine from 'alpinejs';
import { http } from '@/services/http.js';
import { fieldErrors } from '@/domain/errors.js';
import { clearHint, initials } from '@/ui/site/member-hint.js';
import { lang } from '@/i18n/client.js';
import { PAGES as RAW_PROJECT_PAGES, PORTAL as PROFILE_PORTAL } from '@profile-portal';
import { portalProjectPages } from './extension.js';
import { authTabFor, canAccess, matchPortalRoute, portalHref } from './routes.js';

const ORG_KEY = 'km_portal_org';
/** Kod gönderilemedi (SMS sağlayıcıları hata verdi ya da SMS kapalı): giriş e-posta ve şifreyle sürer. */
const SMS_FAILED = ['km_sms_failed', 'km_sms_off', 'km_member_sms_off', 'km_member_phone_off'];
const PROJECT_PAGES = portalProjectPages(RAW_PROJECT_PAGES);
const PROJECT_PAGE_MAP = new Map(PROJECT_PAGES.map((p) => [p.key, p]));
const LOADED_CUSTOM = new Set();

function readPortalConfig() {
    try {
        const el = document.getElementById('km-portal-config');
        return el ? JSON.parse(el.textContent || '{}') : {};
    } catch {
        return {};
    }
}

export function kmPortal() {
    const cfg = {
        basePath: '/app/',
        loginSegment: 'giris',
        title: 'Portal',
        brand: '',
        register: true,
        homeLabel: 'Siteye dön',
        ...PROFILE_PORTAL,
        ...readPortalConfig(),
    };

    return {
        cfg,
        mode: 'loading', // loading | auth | app
        authTab: 'login', // login | register | forgot | reset | phone
        navOpen: false,

        // Oturum & kimlik
        member: null,
        roles: [],
        permissions: [],
        org: null,
        orgs: [],
        orgsMode: 'off',
        invites: 0,
        unread: 0,
        landing: '',

        // Giriş seçenekleri
        google: false,
        apple: false,
        sms: false,
        phoneSignup: false,
        bySms: false,
        smsSent: false,
        phoneSent: false,
        phoneNew: false,

        // Giriş formu
        form: { name: '', email: '', password: '', consent: false, website: '', phone: '', code: '' },
        errors: {},
        message: '',
        // Son isteğin hatası (run): kodu ve ayrıntısı.
        failure: null,
        busy: false,
        token: '',
        startedAt: Date.now(),

        // Portal sayfaları & yönlendirme
        serverPages: [],
        serverGroups: [],
        pages: [],
        groups: [],
        activePage: null,
        routeParams: {},
        customReady: false,
        loadingPage: false,
        pageError: '',
        notFound: false,

        get initials() {
            return initials(this.member?.name || '');
        },

        get layout() {
            return this.activePage?.layout || 'default';
        },

        get isCustomChrome() {
            return this.layout === 'custom';
        },

        get brandName() {
            return this.cfg.brand || this.cfg.title || 'Portal';
        },

        get activePageTitle() {
            return this.activePage?.label || this.cfg.title;
        },

        get primaryRoleLabel() {
            const nonDefault = this.roles.find((r) => r !== 'member' && !r.startsWith('org.'));
            return nonDefault || (this.org?.role ? this.org.title || this.org.role : '');
        },

        get brandInitial() {
            return (this.brandName || 'P').charAt(0).toLocaleUpperCase(lang() || 'tr');
        },

        /** Telefonda logo yalnızca açılış sayfasında; öbür sayfalarda yerinde sayfanın adı (panelin üst barı gibi). */
        get showTitle() {
            return !!this.activePage && this.activePage.path !== this.landing;
        },

        /** Etkin sayfanın grubu (üst bardaki ana sayfa ve sekmeler buna göre). */
        get activeGroup() {
            return this.groups.find((g) => g.key === this.activePage?.group) || null;
        },

        /**
         * Ana sayfalar (genişte üst barda, telefonda alt menüde): hesap grubu dışındaki her grup bir giriş, grubun ilk
         * sayfasını açar. Grupta tek sayfa varsa adı ve simgesi sayfanınki, birden çoksa grubunki; öbür sayfaları sekme.
         */
        get primaryPages() {
            return this.groups.filter((g) => g.key !== 'account' && g.pages.length).map((g) => {
                const first = g.pages[0];
                const single = g.pages.length === 1;
                const badges = g.pages.map((p) => Number(p.badge) || 0).reduce((a, b) => a + b, 0);
                return {
                    key: `g:${g.key}`,
                    pageKey: first.key,
                    group: g.key,
                    path: first.path,
                    label: single ? first.label : g.label,
                    icon: single ? first.icon : g.icon || first.icon,
                    badge: badges || null,
                };
            });
        },

        /** Etkin grubun sayfaları (üst barın altında sekme; tek sayfalı grupta gizli). */
        get groupTabs() {
            return this.activeGroup?.pages || [];
        },

        /** Hesap sayfaları (profil, güvenlik…): kullanıcı menüsünde. */
        get accountPages() {
            return this.pages.filter((p) => p.group === 'account');
        },

        /** Bildirimler: üye panelinin Genel bakış'ı (bildirim listesi); yoksa zil görünmez. */
        get bellPage() {
            return this.pages.find((p) => p.key === 'overview') || null;
        },

        isCurrent(item) {
            return !!this.activePage && (this.activePage.key === item.key || this.activePage.key === item.pageKey);
        },

        isCurrentGroup(item) {
            return !!this.activePage && this.activePage.group === item.group;
        },

        hasBadge(item) {
            return item.badge !== null && item.badge !== undefined && item.badge !== '' && item.badge !== 0;
        },

        async init() {
            this.initStores();
            const query = new URLSearchParams(window.location.search);
            const verify = query.get('dogrula');
            const reset = query.get('sifirla');
            if (verify || reset) window.history.replaceState(null, '', window.location.pathname);

            try {
                const res = await http.get('/members/me');
                this.google = !!res.google;
                this.apple = !!res.apple;
                this.sms = !!res.sms;
                this.phoneSignup = !!res.phone_signup;
                this.member = res.member || null;
                this.roles = Array.isArray(res.roles) ? res.roles : [];
                this.permissions = Array.isArray(res.permissions) ? res.permissions : [];
                this.org = res.org || null;
                this.unread = res.unread || 0;
                this.syncAccountStore({
                    google: this.google,
                    apple: this.apple,
                    sms: this.sms,
                    pushKey: res.push_key || '',
                    profile: res.profile || null,
                });
            } catch {
                this.member = null;
            }

            window.addEventListener('popstate', () => {
                if (this.mode === 'app') this.resolveCurrentUrl(false);
            });

            // Portal içi <a> tıklamalarını yakala (tam sayfa yenilemesiz SPA geçişi).
            document.addEventListener('click', (event) => {
                if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
                const link = event.target?.closest?.('a[href]');
                if (!link || link.target || link.hasAttribute('download')) return;
                const href = link.getAttribute('href') || '';
                if (!href.startsWith(this.cfg.basePath)) return;
                event.preventDefault();
                this.navigateUrl(href);
            });

            if (verify) return this.verify(verify);
            if (reset) {
                this.token = reset;
                this.authTab = 'reset';
                this.mode = 'auth';
                return;
            }

            if (this.member) {
                // `?sayfa=<anahtar>`: sitenin kullanıcı menüsü ve eski Hesabım bağlantıları belirli sayfayı açar.
                const wanted = query.get('sayfa') || '';
                if (wanted) window.history.replaceState(null, '', window.location.pathname);
                await this.enterApp(wanted);
            } else {
                const kip = query.get('kip');
                this.authTab = authTabFor(kip, { phoneSignup: this.phoneSignup, register: this.cfg.register });
                this.mode = 'auth';
                this.replacePath(portalHref(this.cfg.loginSegment, this.cfg.basePath));
            }
        },

        initStores() {
            const self = this;
            if (!Alpine.store('portal')) {
                Alpine.store('portal', {
                    get member() { return self.member; },
                    get roles() { return self.roles; },
                    get permissions() { return self.permissions; },
                    get org() { return self.org; },
                    get orgs() { return self.orgs; },
                    get page() { return self.activePage; },
                    get params() { return self.routeParams; },
                    get basePath() { return self.cfg.basePath; },
                    hasRole: (role) => self.roles.includes(String(role || '').toLowerCase()),
                    can: (expr) => self.can(expr),
                    href: (path) => self.href(path),
                    open: (key) => self.openKey(key),
                    navigate: (path) => self.navigateUrl(self.href(path)),
                    refresh: () => self.enterApp(self.activePage?.key || ''),
                    logout: () => self.logout(),
                });
            }
            // Mevcut modül parçaları (`account-profile`, `account-orgs`…) `$store.account` bekler: tam uyumluluk köprüsü.
            if (!Alpine.store('account')) {
                Alpine.store('account', {
                    member: null, org: null, orgs: [], invites: 0, orgsMode: 'off', google: false, apple: false, sms: false, pushKey: '', profile: null,
                    refresh: () => self.enterApp(self.activePage?.key || ''),
                    reloadMenu: () => self.loadPortal(),
                    open: (key) => self.openKey(key),
                    logout: () => self.logout(),
                });
            }
        },

        syncAccountStore(patch) {
            const store = Alpine.store('account');
            if (store) Object.assign(store, patch);
        },

        can(expr) {
            return canAccess(expr, {
                signedIn: !!this.member,
                verified: !!(this.member?.verified || this.member?.phone_verified),
                roles: this.roles,
                permissions: this.permissions,
                org: this.org,
            });
        },

        href(path = '') {
            return portalHref(path, this.cfg.basePath);
        },

        icon(name) {
            return `${document.documentElement.dataset.icons || ''}#i-${name || 'layers'}`;
        },

        replacePath(url) {
            if (window.location.pathname !== url) {
                window.history.replaceState(null, '', url);
            }
        },

        async enterApp(preferredKey = '') {
            const ok = await this.loadPortal();
            if (!ok) return;
            this.mode = 'app';
            if (preferredKey) {
                const target = this.pages.find((p) => p.key === preferredKey);
                if (target) {
                    this.replacePath(this.href(target.path));
                    return this.openPage(target, {}, false);
                }
            }
            await this.resolveCurrentUrl(false);
        },

        async loadPortal() {
            const remembered = (() => {
                try { return Number(window.localStorage.getItem(ORG_KEY)) || 0; } catch { return 0; }
            })();
            try {
                const q = `locale=${encodeURIComponent(lang())}${remembered ? `&org=${remembered}` : ''}`;
                const res = await http.get(`/members/portal?${q}`);
                this.member = { ...this.member, ...res.member };
                this.roles = Array.isArray(res.roles) ? res.roles : ['member'];
                this.permissions = Array.isArray(res.permissions) ? res.permissions : [];
                this.orgs = res.orgs || [];
                this.org = res.org || null;
                this.orgsMode = res.orgs_mode || 'off';
                this.invites = res.invites || 0;
                this.unread = res.unread || 0;
                this.landing = res.landing || '';
                this.serverPages = res.pages || [];
                this.serverGroups = res.groups || [];
                this.mergePages();
                this.syncAccountStore({
                    member: this.member,
                    org: this.org,
                    orgs: this.orgs,
                    invites: this.invites,
                    orgsMode: this.orgsMode,
                });
                return true;
            } catch (error) {
                if (error?.status === 401) {
                    this.member = null;
                    this.mode = 'auth';
                    this.replacePath(this.href(this.cfg.loginSegment));
                    return false;
                }
                this.pageError = error?.message || 'Portal yüklenemedi.';
                return false;
            }
        },

        /** Sunucudan yetki onaylı sayfalarla profilin `portal.js` özel sayfalarını birleştirir ve gruplar. */
        mergePages() {
            const byKey = new Map();
            for (const sp of this.serverPages) {
                const local = PROJECT_PAGE_MAP.get(sp.key);
                byKey.set(sp.key, {
                    ...sp,
                    ...(local ? { template: local.template, load: local.load, custom: true, path: sp.path || local.path, layout: sp.layout || local.layout } : {}),
                });
            }
            for (const lp of PROJECT_PAGES) {
                if (byKey.has(lp.key)) continue;
                if (!this.can(lp.can)) continue;
                byKey.set(lp.key, { ...lp, badge: null, module: null });
            }
            const merged = [...byKey.values()].sort((a, b) => (a.order ?? 50) - (b.order ?? 50) || a.key.localeCompare(b.key));
            this.pages = merged;

            // Grupları oluştur (sunucu grupları + profilin ek grupları).
            const groupLabels = new Map(this.serverGroups.map((g) => [g.key, g]));
            for (const g of this.cfg.groups || []) {
                if (g?.key && !groupLabels.has(g.key)) {
                    groupLabels.set(g.key, { key: g.key, label: g.label || g.key, icon: g.icon || null, order: g.order ?? 50 });
                }
            }
            const buckets = new Map();
            for (const p of merged) {
                const gKey = p.group || 'workspace';
                if (!buckets.has(gKey)) buckets.set(gKey, []);
                buckets.get(gKey).push(p);
            }
            const groups = [];
            for (const [gKey, items] of buckets.entries()) {
                const def = groupLabels.get(gKey) || { key: gKey, label: gKey === 'workspace' ? 'Çalışma alanı' : gKey === 'org' ? 'Kurum' : gKey === 'account' ? 'Hesap' : gKey, order: 70 };
                groups.push({ key: gKey, label: def.label, icon: def.icon || null, order: def.order ?? 50, pages: items });
            }
            groups.sort((a, b) => a.order - b.order);
            this.groups = groups;
        },

        async resolveCurrentUrl(push = false) {
            const match = matchPortalRoute(window.location.pathname, this.pages, {
                basePath: this.cfg.basePath,
                loginSegment: this.cfg.loginSegment,
            });
            if (match.kind === 'root' || match.kind === 'login') {
                const target = this.pages.find((p) => p.path === this.landing || p.key === this.landing) || this.pages[0] || null;
                if (target) {
                    this.replacePath(this.href(target.path));
                    return this.openPage(target, {}, false);
                }
                this.notFound = true;
                return;
            }
            if (match.kind === 'page') {
                return this.openPage(match.page, match.params || {}, push);
            }
            this.activePage = null;
            this.notFound = true;
            document.title = `Sayfa bulunamadı · ${this.brandName}`;
        },

        navigateUrl(url) {
            if (window.location.pathname !== url) {
                window.history.pushState(null, '', url);
            }
            this.navOpen = false;
            this.resolveCurrentUrl(false);
        },

        openKey(key) {
            const page = this.pages.find((p) => p.key === key);
            if (page) this.navigateUrl(this.href(page.path));
        },

        async openPage(page, params = {}, push = true) {
            this.navOpen = false;
            this.notFound = false;
            this.pageError = '';
            this.activePage = page;
            this.routeParams = params;
            this.customReady = false;
            document.title = `${page.label} · ${this.brandName}`;
            if (push) {
                const url = this.href(page.path);
                if (window.location.pathname !== url) window.history.pushState({ key: page.key }, '', url);
            }

            // 1) Projenin özel sayfası (`profiles/<ad>/portal.js` `PAGES`)
            if (page.custom && page.template) {
                this.loadingPage = true;
                try {
                    if (typeof page.load === 'function' && !LOADED_CUSTOM.has(page.key)) {
                        const mod = await page.load();
                        for (const [name, fn] of Object.entries(mod || {})) {
                            if (typeof fn === 'function') Alpine.data(name, fn);
                        }
                        LOADED_CUSTOM.add(page.key);
                    }
                    this.customReady = true;
                } catch (error) {
                    this.pageError = error?.message || 'Sayfa bileşeni yüklenemedi.';
                } finally {
                    this.loadingPage = false;
                }
                return;
            }

            // 2) Modül çalışma zamanı sayfası (`GET /v1/members/portal/pages/{key}` + Site SDK `mount`)
            this.loadingPage = true;
            try {
                const org = this.org ? `&org=${this.org.id}` : '';
                const part = await http.get(`/members/portal/pages/${encodeURIComponent(page.key)}?locale=${encodeURIComponent(lang())}${org}`);
                await this.$nextTick();
                const target = document.querySelector('[data-portal-module-page]');
                if (target && part?.html && globalThis.kodmobSite?.mount) {
                    await globalThis.kodmobSite.mount(target, part);
                }
            } catch (error) {
                if (error?.status === 401) {
                    this.member = null;
                    this.mode = 'auth';
                    this.replacePath(this.href(this.cfg.loginSegment));
                } else {
                    this.pageError = error?.message || 'Sayfa yüklenemedi.';
                }
            } finally {
                this.loadingPage = false;
            }
        },

        async switchOrg(id) {
            try { window.localStorage.setItem(ORG_KEY, String(id)); } catch {}
            await this.enterApp(this.activePage?.key || '');
        },

        // ------------------------------------------------------------ Kimlik doğrulama
        async run(fn, success = '') {
            this.busy = true;
            this.errors = {};
            this.message = '';
            this.failure = null;
            try {
                const res = await fn();
                if (success) this.message = success;
                return res;
            } catch (error) {
                this.failure = error;
                this.errors = fieldErrors(error);
                if (!Object.keys(this.errors).length) this.message = error?.message || 'İşlem tamamlanamadı.';
                return null;
            } finally {
                this.busy = false;
            }
        },

        async login() {
            const res = await this.run(() => http.post('/members/login', { email: this.form.email, password: this.form.password }));
            if (res?.member) {
                this.member = res.member;
                this.form.password = '';
                await this.enterApp();
            }
        },

        async register() {
            const res = await this.run(() => http.post('/members/register', {
                name: this.form.name, email: this.form.email, password: this.form.password,
                consent: this.form.consent, website: this.form.website, started_at: this.startedAt,
                locale: document.documentElement.lang || 'tr',
            }));
            if (res?.member) {
                this.member = res.member;
                this.form.password = '';
                await this.enterApp();
            }
        },

        async phoneStep() {
            if (!this.phoneSent) {
                if (await this.phoneCode()) this.phoneSent = true;
                return;
            }
            const body = { phone: this.form.phone, code: this.form.code, locale: document.documentElement.lang || 'tr' };
            if (this.phoneNew) Object.assign(body, { name: this.form.name, email: this.form.email, password: this.form.password, consent: this.form.consent });
            const res = await this.run(() => http.post('/members/phone/enter', body));
            if (res?.member) {
                this.member = res.member;
                this.form.password = this.form.code = '';
                this.phoneSent = false;
                this.phoneNew = false;
                await this.enterApp();
                return;
            }
            if (!this.phoneNew && (this.errors.name || this.errors.consent) && !this.errors.code) {
                this.phoneNew = true;
                this.errors = {};
                this.message = 'Yeni kayıt için adınızı yazıp onay kutusunu işaretleyin.';
            }
        },

        /**
         * Kod ister (ilk kez ya da yeniden: sunucu yeniden isteneni yedek SMS sağlayıcısından gönderir). SMS hiç
         * gönderilemezse (sağlayıcılar hata verdi ya da SMS kapandı) e-posta ve şifre formuna geçer.
         */
        async phoneCode(again = false) {
            const success = again ? 'Yeni kod gönderildi; 10 dakika geçerli.' : 'Doğrulama kodu SMS olarak gönderildi.';
            const sent = await this.run(() => http.post('/members/phone/start', { phone: this.form.phone, locale: document.documentElement.lang || 'tr' }), success);
            if (!sent && SMS_FAILED.includes(this.failure?.code)) {
                this.phoneSent = this.phoneNew = false;
                this.authTab = 'login';
                this.errors = {};
                this.message = 'SMS gönderilemedi. E-posta ve şifrenizle girin ya da biraz sonra telefonla yeniden deneyin.';
            }
            return sent;
        },

        async forgot() {
            if (!this.bySms) {
                await this.run(() => http.post('/members/forgot', { email: this.form.email, locale: document.documentElement.lang || 'tr' }), 'E-posta adresiniz kayıtlıysa yenileme bağlantısı gönderildi.');
                return;
            }
            if (!this.smsSent) {
                if (await this.run(() => http.post('/members/forgot/sms', { phone: this.form.phone }), 'Numaranız kayıtlıysa SMS kodu gönderildi.')) this.smsSent = true;
                return;
            }
            const res = await this.run(() => http.post('/members/reset/sms', { phone: this.form.phone, code: this.form.code, password: this.form.password }));
            if (res?.member) {
                this.member = res.member;
                this.form.password = this.form.code = '';
                this.smsSent = false;
                await this.enterApp();
            }
        },

        async reset() {
            const res = await this.run(() => http.post('/members/reset', { token: this.token, password: this.form.password }));
            if (res?.member) {
                this.member = res.member;
                this.form.password = '';
                await this.enterApp();
            }
        },

        async verify(token) {
            const res = await this.run(() => http.post('/members/verify', { token }), 'E-posta adresiniz doğrulandı.');
            if (res?.member) this.member = res.member;
            if (this.member) await this.enterApp();
            else this.mode = 'auth';
        },

        async logout() {
            try { await http.post('/members/logout'); } catch {}
            clearHint();
            this.member = null;
            this.pages = [];
            this.groups = [];
            this.activePage = null;
            this.mode = 'auth';
            this.authTab = this.phoneSignup ? 'phone' : 'login';
            this.replacePath(this.href(this.cfg.loginSegment));
        },

        providerUrl(provider) {
            return `/api/v1/members/${provider}?locale=${encodeURIComponent(document.documentElement.lang || 'tr')}`;
        },
    };
}
