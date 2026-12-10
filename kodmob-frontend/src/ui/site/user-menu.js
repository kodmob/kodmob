/**
 * km-user-menu — sağ üstteki kullanıcı menüsü (ui/site/user-menu.njk; ayarı profilin site.config.js `userMenu`'su,
 * vite/site-nav.js). Kişinin durumu $store.member (ui/site/member.js; 6.0'dan çekirdeğin oturumu).
 *
 * - Ziyaretçi: hap düğmede "Giriş yap" / "Kayıt ol" dönüşümlü; menüde giriş (bu sayfaya dönmek üzere), kayıt ve ek
 *   bağlantılar.
 * - Giriş yapmış kişi: fotoğrafı (yoksa baş harfleri) ve adı; menüde profil kartı, hızlı kutular (`quick`: app
 *   sayfalarının anahtarları, en çok 3), açılır "Hesabım" grubu (app'in sayfaları: çekirdeğinkiler derlemeden,
 *   paketlerinkiler menü ilk açılınca `/extensions`'tan, kişinin açabildikleri), ek bağlantılar, çıkış.
 */

/** Paketin app sayfası menü öğesine: adres dilin app kökünden, ad sayfanın dilinde (Türkçe dışı İngilizce; K52). */
export function packageItem(page, appHref, lang) {
    const slug = lang === 'tr' ? 'tr' : 'en';
    const label = page.label && typeof page.label === 'object' ? page.label[slug] || page.label.en || page.label.tr : page.label;
    return { key: page.key, href: `${appHref}${page.path?.[slug] || page.path?.tr || page.key}`, label: String(label || page.key), icon: page.icon || 'file' };
}

/** Hızlı kutular: ayardaki anahtarlar (listede olanlar), yoksa Genel bakış dışında Bildirimler ve paketlerin ilkleri. */
export function quickItems(keys, items) {
    if (keys.length) return keys.map((k) => items.find((p) => p.key === k)).filter(Boolean).slice(0, 3);
    const core = new Set(['overview', 'accountProfile', 'accountSignIn', 'accountPrivacy', 'accountContact']);
    return [...items.filter((p) => p.key === 'notifications'), ...items.filter((p) => !core.has(p.key) && p.key !== 'notifications'), ...items.filter((p) => p.key === 'accountProfile')].slice(0, 3);
}

/** Giriş sayfası, girişten sonra bu sayfaya dönmek üzere. */
export function loginWithNext(loginHref, here) {
    return `${loginHref}${loginHref.includes('?') ? '&' : '?'}next=${encodeURIComponent(here)}`;
}

export function kmUserMenu() {
    return {
        open: false,
        group: '',
        labelIndex: 0,
        timer: null,
        cfg: { quick: [], app: '/app/', login: '/', profile: '', register: false, pages: [] },

        init() {
            // Ayar kök öğenin data-*'sında (derlemede yazılır): getter'larda $el ifadenin öğesidir, kök değil.
            const d = this.$el.dataset;
            const json = (value) => {
                try {
                    return JSON.parse(value || '[]');
                } catch {
                    return [];
                }
            };
            this.cfg = { quick: json(d.quick), app: d.app || '/app/', login: d.login || '/', profile: d.profile || '', register: !!d.register, pages: json(d.pages) };
            this.$store.member.load();
            if (this.cfg.register) {
                this.timer = setInterval(() => { this.labelIndex = (this.labelIndex + 1) % 2; }, 3000);
            }
        },

        destroy() {
            clearInterval(this.timer);
        },

        /** Çekirdeğin sayfaları ve (yüklendiyse) paketlerinkiler. */
        get items() {
            const lang = document.documentElement.lang || 'tr';
            return [...this.cfg.pages, ...(this.$store.member.pages || []).map((p) => packageItem(p, this.cfg.app, lang))];
        },

        get quick() {
            return quickItems(this.cfg.quick, this.items);
        },

        get ownPages() {
            const quick = new Set(this.quick.map((p) => p.key));
            return this.items.filter((p) => !quick.has(p.key));
        },

        loginHref() {
            return loginWithNext(this.cfg.login, window.location.pathname + window.location.search);
        },

        profileHref() {
            const pattern = this.cfg.profile;
            const username = this.$store.member.username;
            return pattern && username ? pattern.replace('{slug}', encodeURIComponent(username)) : '';
        },

        toggle() {
            this.open = !this.open;
            if (this.open) this.$store.member.loadPages();
        },

        close() {
            this.open = false;
            this.group = '';
        },

        toggleGroup(name) {
            this.group = this.group === name ? '' : name;
        },
    };
}
