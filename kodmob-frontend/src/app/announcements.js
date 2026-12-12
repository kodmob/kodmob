/**
 * App'in duyuruları (6.0, K39; kodmob-core Modules\Announcements). Yönetimde yazılan duyuru giriş yapmış herkese açılır
 * pencereyle çıkar (kabuktaki kmAnnouncementPopup: açık sekmede dakikada bir ve sekmeye dönünce yoklar); kişi kapatınca
 * okundu sayılır, bir daha çıkmaz. Hepsi Bildirimler bölümündeki Duyurular sayfasında (/app/duyurular), sabitlenen üstte.
 * Yayına girince anlık bildirimi açık cihazlara da gider (dokununca bu sayfa).
 */
import { http } from '../services/http.js';
import { fmt } from '../domain/format.js';
import { toast } from '../ui/toast.js';
import { whileVisible } from '../shell/notifications.js';
import { navigate } from './routes.js';

const api = {
    list: (query = {}) => http.get('/announcements', query),
    read: (body) => http.post('/announcements/read', body),
};

/** Sayfa ile pencere aynı okundu bilgisini paylaşır: biri okundu sayınca öbürü yeniden okur. */
const CHANGED = 'km-announcements-read';
const changed = () => window.dispatchEvent(new CustomEvent(CHANGED));

/** Bağlantı: sitenin adresi aynı sekmede, tam adres yeni sekmede. */
function follow(link) {
    if (!link) return;
    if (/^https:\/\//.test(link)) window.open(link, '_blank', 'noopener');
    else navigate(link);
}

export function kmAnnouncementPopup() {
    return {
        fmt,
        current: null,
        queue: [],
        stop: null,
        _changed: null,

        init() {
            this.load();
            this.stop = whileVisible(this, () => this.load());
            this._changed = () => this.load();
            window.addEventListener(CHANGED, this._changed);
        },

        destroy() {
            this.stop?.();
            window.removeEventListener(CHANGED, this._changed);
        },

        async load() {
            try {
                const items = (await api.list({ popup: 1 })).items || [];
                // Eskiden yeniye: önce yayına gireni göster.
                this.queue = items.filter((a) => a.popup).sort((a, b) => String(a.starts_at).localeCompare(String(b.starts_at)));
                if (!this.current || !this.queue.some((a) => a.id === this.current.id)) this.current = this.queue[0] || null;
            } catch {
                /* duyuru önemsiz; sonraki yoklamada yeniden */
            }
        },

        async close(open = false) {
            const item = this.current;
            if (!item) return;
            this.queue = this.queue.filter((a) => a.id !== item.id);
            this.current = this.queue[0] || null;
            try {
                await api.read({ ids: [item.id] });
            } catch {
                /* okundu düşmezse sonraki yoklamada yeniden çıkar */
            }
            if (open) follow(item.link);
        },
    };
}

export function kmAnnouncementsPage() {
    return {
        fmt,
        loading: true,
        loadingMore: false,
        items: [],
        next: null,
        unread: 0,

        async init() {
            await this.load();
        },

        async load() {
            try {
                const data = await api.list();
                this.items = data.items || [];
                this.next = data.next || null;
                this.unread = data.unread || 0;
            } catch (error) {
                toast.error(error);
            } finally {
                this.loading = false;
            }
        },

        /** "Daha fazla göster": sunucunun imleciyle sonraki dilim. */
        async more() {
            if (this.loadingMore || !this.next) return;
            this.loadingMore = true;
            try {
                const data = await api.list({ cursor: this.next });
                const seen = new Set(this.items.map((a) => a.id));
                this.items = [...this.items, ...(data.items || []).filter((a) => !seen.has(a.id))];
                this.next = data.next || null;
                this.unread = data.unread || 0;
            } catch (error) {
                toast.error(error);
            } finally {
                this.loadingMore = false;
            }
        },

        async markAll() {
            try {
                this.unread = (await api.read({ all: true })).unread;
                this.items = this.items.map((a) => ({ ...a, read: true, popup: false }));
                changed();
            } catch (error) {
                toast.error(error);
            }
        },

        async open(item) {
            if (!item.read) {
                item.read = true;
                item.popup = false;
                this.unread = Math.max(0, this.unread - 1);
                api.read({ ids: [item.id] }).then(changed).catch(() => {});
            }
            follow(item.link);
        },
    };
}
