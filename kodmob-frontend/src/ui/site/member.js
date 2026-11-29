/**
 * $store.member — sitenin üst ve alt menüsünün ortak üye durumu (ui/site/user-menu.njk, ui/site/bottom-nav.njk).
 *
 * Sayfa herkese aynıdır ve önbellekte durur; üyeye özel kısım ayrı istekle gelir. Girişte sunucu kişisel bilgi
 * taşımayan `km_member_hint` çerezini koyar (Site üyeliği, Members::hint): çerez yoksa hiç istek atılmaz.
 *
 * - `load()`: `/members/me` (ad, avatar, okunmamış bildirim). Oturum bitmişse çerez silinir.
 * - `loadPages(locale)`: menü ilk açılınca `/members/account` (üye panelinin sayfaları ve kurumları).
 * - `loadMessages()`: alt menüde Mesajlar rozeti varsa `/members/messages/unread` (Mesajlar modülü).
 * - `logout()`: `/members/logout`, sayfa yenilenir.
 */
import { http } from '../../services/http.js';
import { clearHint, hasHint, initials } from './member-hint.js';

export { hasHint, initials };

export function createMemberStore() {
    let loading = null;
    let pagesLoading = null;
    let messagesLoading = null;

    return {
        signedIn: false,
        ready: false,
        name: '',
        username: '',
        avatar: '',
        unread: 0,
        messages: 0,
        pages: null,
        org: null,

        get initials() {
            return initials(this.name);
        },

        init() {
            this.signedIn = hasHint();
            if (!this.signedIn) this.ready = true;
        },

        load() {
            if (!this.signedIn) return Promise.resolve();
            loading ??= http.get('/members/me').then((res) => {
                if (!res.member) {
                    clearHint();
                    this.signedIn = false;
                    return;
                }
                this.name = res.member.name || '';
                this.username = res.member.username || '';
                this.avatar = res.profile?.avatar?.src || '';
                this.unread = res.unread || 0;
            }).catch(() => {
                // Ağ hatası ya da üyelik kapalı: menü ziyaretçi gibi kalır.
                this.signedIn = false;
            }).finally(() => {
                this.ready = true;
            });
            return loading;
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
