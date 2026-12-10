/**
 * $store.member — sitenin kullanıcı menüsü ve alt menüsünün ortak durumu (6.0, aşama 3g5b: çekirdeğin oturumu; adı
 * temaların şablonları için aynı kaldı).
 *
 * Sayfalar herkese aynıdır ve önbellekte durur (PageCache); kişiye özel alanlar ayrı istekle gelir. Oturum işareti
 * yoksa (services/auth.js `hasSession`) hiç istek atılmaz. İstekler yönlendirmesiz: süresi dolmuş oturumda menü
 * ziyaretçi gibi kalır, sayfa giriş ekranına gitmez.
 *
 * - `load()`: `/auth/me` (ad, kullanıcı adı, fotoğraf, doğrulama, rol, yetkiler) ve app'in zilindeki okunmamış sayısı.
 * - `hasRole(role)` / `can(expr)`: site şablonlarında role ya da yetkiye göre gösterim (asıl denetim sunucuda).
 * - `loadPages()`: menü ilk açılınca paketlerin app sayfaları (`/extensions`'ın `app`'i; kişinin açabildikleri).
 * - `loadMessages(path)`: alt menüde Mesajlar rozeti varsa paketin okunmamış ucu (ui/site/bottom-nav.js verir; paket
 *   kapalıysa rozet yok).
 * - `logout()`: oturum kapanır, sayfa yenilenir.
 */
import { auth } from '../../services/auth.js';
import { initials } from './initials.js';
import { canAccess } from './member-access.js';

export { initials };

/** Yönlendirmesiz JSON isteği (sitenin menüsü: 401'de giriş ekranına gidilmez). */
async function getJson(path, token) {
    const res = await fetch(`/api/v1${path}`, { headers: { Accept: 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) } });
    if (!res.ok) {
        const error = new Error(`HTTP ${res.status}`);
        error.status = res.status;
        throw error;
    }
    return res.json();
}

/** Paketin app sayfasının koşulu kişiye uyuyor mu (app/runtime-pages.js `allowedFor` ile aynı). */
function allowed(page, me) {
    const can = page?.can || '';
    if (!can) return true;
    if (can === 'verified') return !!(me.verified || me.phoneVerified);
    return me.permissions.includes(can);
}

export function createMemberStore() {
    let loading = null;
    let pagesLoading = null;
    let messagesLoading = null;
    let token = null;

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
        contextReady: true,

        get initials() {
            return initials(this.name);
        },

        init() {
            this.signedIn = auth.hasSession();
            if (!this.signedIn) this.ready = true;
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

        signOutLocally() {
            this.signedIn = false;
            this.roles = [];
            this.permissions = [];
        },

        load() {
            if (!this.signedIn) return Promise.resolve();
            loading ??= (async () => {
                token = await auth.validToken().catch(() => null);
                if (!token) {
                    this.signOutLocally();
                    return;
                }
                const [me, bell] = await Promise.all([
                    getJson('/auth/me', token),
                    getJson('/notifications?surface=app&limit=1', token).catch(() => null),
                ]);
                this.name = me.name || me.username || '';
                this.username = me.username || '';
                this.avatar = me.avatar || '';
                this.verified = !!me.email_verified;
                this.phoneVerified = !!me.phone_verified;
                this.roles = me.role?.slug ? [String(me.role.slug).toLowerCase()] : [];
                this.permissions = Array.isArray(me.capabilities) ? me.capabilities : [];
                this.unread = bell?.unread || 0;
            })().catch(() => {
                // Ağ hatası ya da oturum geçersiz: menü ziyaretçi gibi kalır.
                this.signOutLocally();
            }).finally(() => {
                this.ready = true;
            });
            return loading;
        },

        /** Eski portalın bağlam verisi (6.0'da yok): boş döner. */
        loadContext() {
            return Promise.resolve(this.context);
        },

        /** Paketlerin app sayfaları: `{ key, label, icon, path: { tr, en } }`, kişinin açabildikleri, menüde olanlar. */
        loadPages() {
            if (!this.signedIn) return Promise.resolve();
            pagesLoading ??= this.load().then(() => getJson('/extensions')).then((res) => {
                this.pages = (Array.isArray(res.app) ? res.app : []).filter((p) => p.menu !== false && allowed(p, this));
            }).catch(() => {
                this.pages = [];
            });
            return pagesLoading;
        },

        loadMessages(path) {
            if (!this.signedIn || !path) return Promise.resolve();
            messagesLoading ??= this.load().then(() => (token ? getJson(path, token) : null)).then((res) => {
                this.messages = res?.unread || 0;
            }).catch(() => {
                // Paket kapalı: rozet yok.
            });
            return messagesLoading;
        },

        async logout() {
            await auth.logout().catch(() => {});
            window.location.reload();
        },
    };
}
