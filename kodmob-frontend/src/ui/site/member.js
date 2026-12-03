/**
 * $store.member — 1. Arayüz (Public Site) genelinde ortak üye durumu ve rol/yetki bağlamı.
 *
 * Sayfalar herkese aynıdır ve önbellekte durur (PageCache); üyeye özel alanlar ayrı istekle hidrate edilir.
 * Girişte sunucu kişisel bilgi taşımayan `km_member_hint` çerezini koyar (Members::hint): çerez yoksa
 * ziyaretçi için hiç istek atılmaz.
 *
 * - `load()`: `/members/me` (ad, avatar, roller, yetkiler, aktif kurum, açılış sayfası, okunmamış bildirim).
 * - `loadContext(org)`: `/members/context` (public sayfalardaki üyeye özel gösterimlerin bağlam verileri).
 * - `hasRole(role)` / `can(expr)`: public sayfa şablonlarında role/yetkiye göre koşullu gösterim.
 * - `loadPages(locale)`: menü ilk açılınca `/members/account`.
 * - `loadMessages()`: alt menüde Mesajlar rozeti varsa `/members/messages/unread`.
 * - `logout()`: `/members/logout`, sayfa yenilenir.
 */
import { http } from '../../services/http.js';
import { clearHint, hasHint, initials } from './member-hint.js';
import { canAccess } from '../../portal/routes.js';

export { hasHint, initials };

export function createMemberStore() {
    let loading = null;
    let pagesLoading = null;
    let messagesLoading = null;
    let contextLoading = null;
    let contextOrg = null;

    return {
        signedIn: false,
        ready: false,
        name: '',
        username: '',
        avatar: '',
        verified: false,
        phoneVerified: false,
        unread: 0,
        messages: 0,
        pages: null,
        org: null,
        roles: [],
        permissions: [],
        landing: '',
        context: {},
        contextReady: false,
        portalPath: '/app/',

        get initials() {
            return initials(this.name);
        },

        init() {
            this.signedIn = hasHint();
            if (!this.signedIn) {
                this.ready = true;
                this.contextReady = true;
            }
        },

        hasRole(role) {
            if (!this.signedIn || !role) return false;
            return this.roles.includes(String(role).toLowerCase());
        },

        can(expr) {
            return canAccess(expr, {
                signedIn: this.signedIn,
                verified: this.verified || this.phoneVerified,
                roles: this.roles,
                permissions: this.permissions,
                org: this.org,
            });
        },

        portalUrl(sub = '') {
            const base = this.portalPath.endsWith('/') ? this.portalPath : `${this.portalPath}/`;
            const clean = String(sub || '').replace(/^\/+/, '');
            return clean ? `${base}${clean}` : base;
        },

        load() {
            if (!this.signedIn) return Promise.resolve();
            loading ??= http.get('/members/me').then((res) => {
                if (!res.member) {
                    clearHint();
                    this.signedIn = false;
                    this.roles = [];
                    this.permissions = [];
                    this.org = null;
                    return;
                }
                this.name = res.member.name || '';
                this.username = res.member.username || '';
                this.verified = !!res.member.verified;
                this.phoneVerified = !!res.member.phone_verified;
                this.avatar = res.profile?.avatar?.src || '';
                this.unread = res.unread || 0;
                this.roles = Array.isArray(res.roles) ? res.roles : (res.member.roles || []);
                this.permissions = Array.isArray(res.permissions) ? res.permissions : [];
                this.org = res.org || null;
                this.landing = res.landing || '';
            }).catch(() => {
                // Ağ hatası ya da üyelik kapalı: menü ziyaretçi gibi kalır.
                this.signedIn = false;
            }).finally(() => {
                this.ready = true;
            });
            return loading;
        },

        /** Public sayfalardaki üyeye özel veri sağlayıcılarını (`PortalRegistry::provideContext`) yükler. */
        loadContext(org = 0) {
            if (!this.signedIn) {
                this.contextReady = true;
                return Promise.resolve(this.context);
            }
            if (contextLoading && contextOrg === org) return contextLoading;
            contextOrg = org;
            const q = org ? `?org=${encodeURIComponent(org)}` : '';
            contextLoading = http.get(`/members/context${q}`).then((res) => {
                if (!res.signed_in || !res.member) {
                    clearHint();
                    this.signedIn = false;
                    this.roles = [];
                    this.permissions = [];
                    this.org = null;
                    this.context = {};
                    return this.context;
                }
                this.name = res.member.name || this.name;
                this.username = res.member.username || this.username;
                this.verified = !!res.member.verified;
                this.phoneVerified = !!res.member.phone_verified;
                this.roles = Array.isArray(res.roles) ? res.roles : [];
                this.permissions = Array.isArray(res.permissions) ? res.permissions : [];
                this.org = res.org || null;
                this.context = res.data || {};
                return this.context;
            }).catch(() => {
                this.context = {};
                return this.context;
            }).finally(() => {
                this.contextReady = true;
            });
            return contextLoading;
        },

        loadPages(locale = '') {
            if (!this.signedIn) return Promise.resolve();
            pagesLoading ??= http.get(`/members/account${locale ? `?locale=${encodeURIComponent(locale)}` : ''}`).then((res) => {
                this.pages = res.pages || [];
                this.org = res.org || null;
            }).catch(() => {
                this.pages = [];
            });
            return pagesLoading;
        },

        loadMessages() {
            if (!this.signedIn) return Promise.resolve();
            messagesLoading ??= http.get('/members/messages/unread').then((res) => {
                this.messages = res.unread || 0;
            }).catch(() => {
                // Mesajlar modülü kapalı: rozet yok.
            });
            return messagesLoading;
        },

        async logout() {
            try {
                await http.post('/members/logout');
            } catch {
                // Oturum zaten bitmiş olabilir.
            }
            clearHint();
            window.location.reload();
        },
    };
}
