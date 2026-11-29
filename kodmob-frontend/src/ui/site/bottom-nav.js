/**
 * km-bottom-nav — mobilde ekranın altında yüzen menü (ui/site/bottom-nav.njk; öğeleri profilin site.config.js
 * `bottomNav`'ı, vite/site-nav.js). 1024px ve üstünde görünmez. Ortak üye durumu $store.member (ui/site/member.js):
 * Hesabım öğesinde avatar ya da baş harfler, rozetlerde okunmamış mesaj / bildirim sayısı.
 */

/**
 * Öğe bu sayfada mı: Hesabım'ın sayfaları `?sayfa=` ile ayrılır (Hesabım öğesi yalnızca kendi sayfasında, diğer
 * Hesabım sayfalarında değil); diğerleri adresin öneki (ana sayfa yalnızca kendisi).
 *
 * @param {{ match: string, account: true|string|null }} item
 * @param {{ pathname: string, search: string }} loc
 */
export function isActive(item, loc) {
    const sayfa = new URLSearchParams(loc.search).get('sayfa') || '';
    if (item.account) {
        const base = item.match.split('?')[0];
        if (loc.pathname !== base) return false;
        return item.account === true ? sayfa === '' || sayfa === 'overview' : sayfa === item.account;
    }
    const path = item.match.split('?')[0];
    if (path === '/' || /^\/[a-z]{2}\/$/.test(path)) return loc.pathname === path;
    return loc.pathname === path || loc.pathname.startsWith(path.endsWith('/') ? path : `${path}/`);
}

export function kmBottomNav() {
    return {
        init() {
            this.$store.member.load().then(() => {
                if (this.$el.querySelector('[data-badge="messages"]')) this.$store.member.loadMessages();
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
