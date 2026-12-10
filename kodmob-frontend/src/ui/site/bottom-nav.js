/**
 * km-bottom-nav — mobilde ekranın altında yüzen menü (ui/site/bottom-nav.njk; öğeleri profilin site.config.js
 * `bottomNav`'ı, vite/site-nav.js). 1024px ve üstünde görünmez. Kişinin durumu $store.member (ui/site/member.js):
 * hesap öğesinde fotoğraf ya da baş harfler, rozetlerde okunmamış mesaj / bildirim sayısı.
 */

/**
 * Öğe bu sayfada mı: adresin öneki (ana sayfa yalnızca kendisi). Hesap öğeleri app'e gider (sitenin sayfası değil):
 * sitede etkin görünmez.
 *
 * @param {{ match: string, account: true|string|null }} item
 * @param {{ pathname: string }} loc
 */
export function isActive(item, loc) {
    const path = item.match.split('?')[0];
    if (path === '/' || /^\/[a-z]{2}\/$/.test(path)) return loc.pathname === path;
    return loc.pathname === path || loc.pathname.startsWith(path.endsWith('/') ? path : `${path}/`);
}

export function kmBottomNav() {
    return {
        init() {
            this.$store.member.load().then(() => {
                // Mesajlar paketinin okunmamış ucu (paket kapalıysa rozet çıkmaz).
                if (this.$el.querySelector('[data-badge="messages"]')) this.$store.member.loadMessages('/messages/unread');
            });
        },

        active(match, account) {
            return isActive({ match, account }, window.location);
        },

        badge(kind) {
            const m = this.$store.member;
            const n = kind === 'messages' ? m.messages : kind === 'notifications' ? m.unread : 0;
            return n > 9 ? '9+' : n > 0 ? String(n) : '';
        },
    };
}
