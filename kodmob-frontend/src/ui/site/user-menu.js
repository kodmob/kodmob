/**
 * km-user-menu — sağ üstteki kullanıcı menüsü (ui/site/user-menu.njk; ayarı profilin site.config.js `userMenu`'su,
 * vite/site-nav.js). Ortak üye durumu $store.member (ui/site/member.js).
 *
 * - Ziyaretçi: hap düğmede "Giriş yap" / "Kayıt ol" dönüşümlü; menüde giriş, kayıt ve ek bağlantılar.
 * - Üye: avatar (yoksa baş harfleri) ve ad; menüde profil kartı, hızlı kutular (`quick`: üye paneli sayfaları, en
 *   çok 3), açılır gruplar (Hesabım'ın sayfaları ve seçili kurumun sayfaları), ek bağlantılar, çıkış. Menünün sayfa
 *   listesi Hesabım'ınkiyle aynı kaynaktan (`/members/account`; koşulu tutmayan sayfa gelmez), ilk açılışta yüklenir.
 */
export function kmUserMenu() {
    return {
        open: false,
        group: '',
        labelIndex: 0,
        timer: null,
        cfg: { quick: [], account: '/', member: '', register: false },

        init() {
            // Ayar kök öğenin data-*'sında (derlemede yazılır): getter'larda $el ifadenin öğesidir, kök değil.
            const d = this.$el.dataset;
            let quick = [];
            try {
                quick = JSON.parse(d.quick || '[]');
            } catch {
                quick = [];
            }
            this.cfg = { quick, account: d.account || '/', member: d.member || '', register: !!d.register };
            this.$store.member.load();
            if (this.cfg.register) {
                this.timer = setInterval(() => { this.labelIndex = (this.labelIndex + 1) % 2; }, 3000);
            }
        },

        destroy() {
            clearInterval(this.timer);
        },

        get pages() {
            return this.$store.member.pages || [];
        },

        /** Hızlı kutular: ayardaki anahtarlar (üyenin açabildikleri), yoksa Genel bakış dışındaki ilk üç sayfa. */
        get quick() {
            const keys = this.cfg.quick;
            const own = this.pages.filter((p) => !p.org);
            const chosen = keys.length ? keys.map((k) => this.pages.find((p) => p.key === k)).filter(Boolean) : own.filter((p) => p.key !== 'overview');
            return chosen.slice(0, 3);
        },

        get ownPages() {
            const quick = new Set(this.quick.map((p) => p.key));
            return this.pages.filter((p) => !p.org && !quick.has(p.key));
        },

        get orgPages() {
            const quick = new Set(this.quick.map((p) => p.key));
            return this.pages.filter((p) => p.org && !quick.has(p.key));
        },

        pageHref(key) {
            const base = this.cfg.account;
            return key === 'overview' ? base : `${base}?sayfa=${encodeURIComponent(key)}`;
        },

        profileHref() {
            const pattern = this.cfg.member;
            const username = this.$store.member.username;
            return pattern && username ? pattern.replace('{slug}', encodeURIComponent(username)) : '';
        },

        toggle() {
            this.open = !this.open;
            if (this.open) this.$store.member.loadPages(document.documentElement.lang || '');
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
