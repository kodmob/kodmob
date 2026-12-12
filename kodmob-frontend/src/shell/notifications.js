/**
 * Bildirimler (6.0, K56: iki zil): üst bardaki zil, Bildirimler sayfası ve anlık bildirim kartı. Yönetim ve app aynı
 * mantığı kendi adresleri ve yenileme kaynağıyla kurar (panel/notifications.js, app/notifications.js).
 *
 * - Sunucu bildirimi gönderilişine göre ayırır: yetkiye gönderilen yönetimin zilinde (`surface=manage`), kişiye
 *   gönderilen app'inkinde (`surface=app`). Liste, sayı, "hepsini okundu say" ve "okunmuşları sil" yüzeyin.
 * - Anlık bildirim cihazın (iki yüzeyde aynı abonelik); deneme bildirimi dokununca bu yüzeyin Bildirimler sayfası.
 * - Yenileme `refresh(bileşen, fn)` ile (durdurucu döndürebilir): yönetimde nabzın `notification` konusu, app'te açık
 *   sekmede dakikada bir ve sekmeye dönünce (`whileVisible`). Sayfa okundu / sildikçe
 *   `$store.panel.unreadNotifications`'ı yazar; zil onu izler.
 * - Bildirime tıklamak okundu sayar ve bağlantısına gider (öbür yüzeyin adresi sayfa yenilenerek açılır).
 *   Bildirimler 90 gün saklanır (NotificationService::KEEP_DAYS).
 */
import { http } from '../services/http.js';
import { fmt } from '../domain/format.js';
import { toast } from '../ui/toast.js';
import { confirmAction } from '../ui/confirm/confirm.js';
import { currentSubscription, pushPermission, subscribePush, unsubscribePush } from '../services/sw.js';
import { t } from './i18n.js';

/** Yüzeyin bildirim adresleri. */
export function notificationsApi(surface) {
    return {
        bell: () => http.get('/notifications', { surface }),
        page: (params) => http.get('/notifications', { ...params, surface }),
        read: (body) => http.post('/notifications/read', { ...body, surface }),
        unread: (body) => http.post('/notifications/unread', { ...body, surface }),
        remove: (body) => http.post('/notifications/delete', { ...body, surface }),
        push: (endpoint) => http.get('/push', endpoint ? { endpoint } : {}),
        pushSubscribe: (body) => http.post('/push/subscribe', body),
        pushUnsubscribe: (body) => http.post('/push/unsubscribe', body),
        pushTest: () => http.post('/push/test', { surface }),
    };
}

const MINUTE = 60000;

/** Nabzı olmayan yüzeyin yenilemesi: açık sekmede dakikada bir ve sekmeye dönünce. Durdurucu döner. */
export function whileVisible(component, fn) {
    const visible = () => document.visibilityState === 'visible';
    const timer = setInterval(() => visible() && fn(), MINUTE);
    const onShow = () => visible() && fn();
    document.addEventListener('visibilitychange', onShow);
    return () => {
        clearInterval(timer);
        document.removeEventListener('visibilitychange', onShow);
    };
}

const toastOf = (n) => toast[n.tone === 'danger' ? 'error' : n.tone === 'warning' ? 'warning' : 'info'](n.message ? `${n.title} — ${n.message}` : n.title);

/** Üst bardaki zil: son bildirimler, okunmamış sayısı; yeni bildirim gelince kısa bir toast. */
export function notificationBell({ api, navigate, refresh }) {
    return {
        open: false,
        items: [],
        count: 0,
        loading: false,
        loadedOnce: false,
        lastTopId: 0,
        stop: null,
        fmt,

        init() {
            this.load(true);
            this.stop = refresh(this, () => this.load(false));
            // Bildirimler sayfası okundu saydı ya da sildi: zil de (nabız beklemeden).
            this.$watch('$store.panel.unreadNotifications', (n) => n !== this.count && this.load(true));
        },

        destroy() {
            this.stop?.();
        },

        async load(silent) {
            if (this.loading) return;
            this.loading = true;
            try {
                const res = await api.bell();
                const items = res.items || [];
                const top = items[0]?.id || 0;
                if (!silent && this.loadedOnce && top > this.lastTopId) {
                    items.filter((n) => n.id > this.lastTopId && !n.is_read).slice(0, 2).forEach(toastOf);
                }
                this.items = items;
                this.count = res.unread || 0;
                this.lastTopId = Math.max(this.lastTopId, top);
                this.loadedOnce = true;
                this.$store.panel.unreadNotifications = this.count;
            } catch {
                /* zil önemsiz; sonraki yenilemede yeniden */
            } finally {
                this.loading = false;
            }
        },

        toggle() {
            this.open = !this.open;
            if (this.open) this.load(true);
        },

        openItem(n) {
            this.open = false;
            if (!n.is_read) {
                n.is_read = true;
                this.count = Math.max(0, this.count - 1);
                this.$store.panel.unreadNotifications = this.count;
                api.read({ ids: [n.id] }).catch(() => {});
            }
            if (n.url) navigate(n.url);
        },

        async markAll() {
            this.items = this.items.map((n) => ({ ...n, is_read: true }));
            this.count = 0;
            this.$store.panel.unreadNotifications = 0;
            try {
                await api.read({ all: true });
            } catch (error) {
                toast.error(error);
            }
        },
    };
}

/** Adresteki durum adı ↔ sunucunun süzgeci. */
const STATUS = { okunmamis: 'unread', okunmus: 'read' };
const STATUS_SLUG = Object.fromEntries(Object.entries(STATUS).map(([slug, key]) => [key, slug]));

/** Durum sekmeleri (sözlük indikten sonra). */
export const statusTabs = () => [
    { key: '', label: t('ui.all') },
    { key: 'unread', label: t('notifications.unread') },
    { key: 'read', label: t('notifications.read') },
];

/** Bildirimler sayfasının dilimi; yenilemede yüklenen kadarı yeniden istenir (en çok sunucunun sınırı). */
const SLICE = 20;
const MAX_SLICE = 100;

/**
 * Bildirimler sayfası: kişinin bu yüzeydeki bütün bildirimleri, yeniden eskiye; "Daha fazla göster" sunucunun imleciyle
 * (`next`). Üstte Tümü / Okunmamış / Okunmuş ve türe göre süzgeç (adreste `?durum=okunmamis&tur=brief`); tek tek ya da
 * seçerek okundu / okunmadı say, sil; okunmuşların hepsini temizle. `pageUrl(query)`: bu sayfanın adresi.
 */
export function notificationsPage(route, { api, pageUrl, navigate, replaceUrl, refresh }) {
    return {
        fmt,
        statusTabs: statusTabs(),
        status: STATUS[route.query?.durum] || '',
        kind: /^[a-z0-9_]+$/.test(route.query?.tur || '') ? route.query.tur : '',
        items: [],
        next: null,
        kinds: [],
        total: 0,
        unread: 0,
        selected: [],
        loading: false,
        loaded: false,
        busy: false,
        stop: null,

        init() {
            this.load();
            this.stop = refresh(this, () => this.load(true));
        },

        destroy() {
            this.stop?.();
        },

        get allSelected() {
            return this.items.length > 0 && this.items.every((n) => this.selected.includes(n.id));
        },

        get emptyText() {
            if (this.status === 'unread') return t('notifications.emptyUnread');
            if (this.status || this.kind) return t('notifications.emptyFiltered');
            return t('notifications.empty');
        },

        /** Okunmamış sayısı: sayfada ve zilde. */
        setUnread(count) {
            this.unread = count || 0;
            this.$store.panel.unreadNotifications = this.unread;
        },

        params(extra = {}) {
            const params = { ...extra };
            if (this.status) params.status = this.status;
            if (this.kind) params.kind = this.kind;
            return params;
        },

        /** Baştan yükler; yenilemede (`quiet`) gösterilen kadarını, sayılarla. */
        async load(quiet = false) {
            if (this.loading) return;
            this.loading = !quiet;
            try {
                const limit = quiet ? Math.min(MAX_SLICE, Math.max(SLICE, this.items.length)) : SLICE;
                const res = await api.page(this.params({ counts: 1, limit }));
                this.items = res.items || [];
                this.next = res.next || null;
                this.kinds = res.kinds || [];
                this.total = res.total || 0;
                this.selected = this.selected.filter((id) => this.items.some((n) => n.id === id));
                this.setUnread(res.unread);
                this.loaded = true;
            } catch (error) {
                if (!quiet) toast.error(error);
            } finally {
                this.loading = false;
            }
        },

        /** "Daha fazla göster": sonraki dilim, listenin sonuna. */
        async more() {
            if (this.loading || !this.next) return;
            this.loading = true;
            try {
                const res = await api.page(this.params({ limit: SLICE, cursor: this.next }));
                const seen = new Set(this.items.map((n) => n.id));
                this.items = [...this.items, ...(res.items || []).filter((n) => !seen.has(n.id))];
                this.next = res.next || null;
                this.setUnread(res.unread);
            } catch (error) {
                toast.error(error);
            } finally {
                this.loading = false;
            }
        },

        /** Süzgeç değişti: adres güncellenir, liste baştan gelir. */
        go(changes) {
            Object.assign(this, changes);
            this.selected = [];
            const query = {};
            if (this.status) query.durum = STATUS_SLUG[this.status];
            if (this.kind) query.tur = this.kind;
            replaceUrl(pageUrl(query));
            this.load();
        },

        toggleAll() {
            this.selected = this.allSelected ? [] : this.items.map((n) => n.id);
        },

        async open(n) {
            if (!n.is_read) await this.mark([n.id], true, true);
            if (n.url) navigate(n.url);
        },

        /** Okundu (`read` true) ya da okunmadı say. */
        async mark(ids, read, quiet = false) {
            if (!ids.length) return;
            for (const n of this.items) if (ids.includes(n.id)) n.is_read = read;
            try {
                const res = read ? await api.read({ ids }) : await api.unread({ ids });
                this.setUnread(res.unread);
                if (!quiet) this.selected = [];
                if (this.status) this.load(true);
            } catch (error) {
                toast.error(error);
                this.load(true);
            }
        },

        async markAll() {
            this.busy = true;
            try {
                const res = await api.read({ all: true });
                this.setUnread(res.unread);
                toast.success(t('notifications.allRead'));
                await this.load(true);
            } catch (error) {
                toast.error(error);
            } finally {
                this.busy = false;
            }
        },

        /** Seçilenleri ya da (`ids` null) okunmuşların hepsini siler. */
        async remove(ids) {
            if (ids === null && !(await confirmAction({ title: t('notifications.clearTitle'), message: t('notifications.clearMessage'), confirmText: t('ui.delete'), tone: 'danger' }))) return;
            this.busy = true;
            try {
                const res = await api.remove(ids === null ? { read: true } : { ids });
                this.setUnread(res.unread);
                toast.success(res.deleted ? t('notifications.deleted', { count: res.deleted }) : t('notifications.nothingToDelete'));
                this.selected = [];
                await this.load(true);
            } catch (error) {
                toast.error(error);
            } finally {
                this.busy = false;
            }
        },
    };
}

/**
 * Anlık bildirimler (Bildirimler sayfasının üstü): bu cihazda aç / kapat, deneme gönder. Zildeki her bildirim izin
 * verilen cihazlara da gider (Core\Push; sayfa kapalıyken de). Durum: unsupported | denied | off | on.
 */
export function pushCard(api) {
    return {
        state: 'loading',
        available: true,
        devices: 0,
        busy: false,

        async init() {
            const permission = pushPermission();
            if (permission === 'unsupported') return (this.state = 'unsupported');
            try {
                const subscription = await currentSubscription();
                const info = await api.push(subscription?.endpoint || '');
                this.available = info.available;
                this.devices = info.devices;
                this.state = permission === 'denied' ? 'denied' : subscription && info.subscribed ? 'on' : 'off';
            } catch {
                this.state = 'off';
            }
        },

        async enable() {
            this.busy = true;
            try {
                const info = await api.push('');
                const body = await subscribePush(info.public_key);
                const res = await api.pushSubscribe(body);
                this.devices = res.devices;
                this.state = 'on';
                toast.success(t('notifications.push.enabled'));
            } catch (error) {
                if (error.code === 'denied') this.state = pushPermission() === 'denied' ? 'denied' : 'off';
                toast.error(error);
            } finally {
                this.busy = false;
            }
        },

        async disable() {
            this.busy = true;
            try {
                const endpoint = await unsubscribePush();
                const res = await api.pushUnsubscribe({ endpoint: endpoint || '' });
                this.devices = res.devices;
                this.state = 'off';
                toast.success(t('notifications.push.disabled'));
            } catch (error) {
                toast.error(error);
            } finally {
                this.busy = false;
            }
        },

        async test() {
            this.busy = true;
            try {
                const res = await api.pushTest();
                if (res.sent) toast.success(t('notifications.push.testSent', { count: res.sent }));
                else toast.error(t('notifications.push.failed'));
            } catch (error) {
                toast.error(error);
            } finally {
                this.busy = false;
            }
        },
    };
}
