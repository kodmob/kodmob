/**
 * Güvenlik (/panel/guvenlik, `km_manage_security`) — WordPress'teki kodmob-security ve jwt-kodmob
 * yönetim sayfalarının karşılığı (kodmob-core Modules/Security). Sekmeler adreste (`/panel/guvenlik/oturumlar`):
 *
 * - Genel bakış: göstergeler (açık oturum, son 24 saatte hatalı giriş / engellenen istek, IP
 *   engeli, kilitli giriş), denetim maddeleri (ne yapılacağıyla) ve imza anahtarı (parmak izi,
 *   "Anahtarı yenile": herkesin oturumu kapanır).
 * - Oturumlar: herkesin açık oturumları (cihaz, IP, son etkinlik); tek tek ya da hepsi kapatılır.
 * - Güvenlik kayıtları: hatalı giriş, kilit, saldırı kalıbı, engelli IP… (ortak tablo).
 * - IP engelleri: elle (süreli / süresiz, aralık da olur) ve otomatik engeller.
 * - Kilitli girişler: hatalı denemeyle kilitlenen kullanıcı adı + IP çiftleri; kilit açılır.
 * - Ayarlar: oturum süreleri, deneme hakkı, kilit süresi, IP sınırı, WAF, otomatik engel, HSTS…
 */
import { href, replaceUrl } from './routes.js';
import { api } from './api.js';
import { fmt } from '../domain/format.js';
import { localSource } from '../ui/grid/local-source.js';
import { toast } from '../ui/toast.js';
import { confirmAction } from '../ui/confirm/confirm.js';
import { t } from '../shell/i18n.js';

const TABS = [
    { key: 'overview', label: t('security.tab.overview'), icon: 'shield-check' },
    { key: 'sessions', label: t('security.tab.sessions'), icon: 'monitor' },
    { key: 'events', label: t('security.tab.events'), icon: 'activity' },
    { key: 'blocks', label: t('security.tab.blocks'), icon: 'ban' },
    { key: 'lockouts', label: t('security.lockouts'), icon: 'lock' },
    { key: 'settings', label: t('security.tab.settings'), icon: 'cog' },
];

const AUDIT = {
    ok: { label: t('security.audit.ok'), cls: 'badge-success', icon: 'check-circle' },
    warning: { label: t('security.audit.warning'), cls: 'badge-warning', icon: 'alert-circle' },
    danger: { label: t('security.audit.danger'), cls: 'badge-danger', icon: 'alert' },
};

export function kmSecurity(route = {}) {
    return {
        // init / destroy'da atananlar burada tanımlı olmalı: Alpine bileşende olmayan özelliği en dıştaki bileşene
        // (panel) yazar; ör. kapanan görünümün `destroyed`'ı sonraki görünüme geçerdi.
        _onRoute: null,
        tabs: TABS,
        tab: TABS.some((t) => t.key === route.tab) ? route.tab : 'overview',
        audit: AUDIT,
        overview: null,
        loading: true,
        sessions: [],
        blocks: [],
        lockouts: [],
        blockForm: { ip: '', reason: '', hours: '' },
        blockErrors: {},
        settings: { items: [], values: {}, original: {}, errors: {}, saving: false },
        fmt,

        sessionsReady: null,
        blocksReady: null,
        sessionGrid: null,
        eventGrid: null,
        blockGrid: null,

        async init() {
            const self = this;
            this.sessionGrid = {
                id: 'security-sessions',
                source: async (q) => {
                    await self.sessionsReady;
                    return localSource(self.sessions, { search: ['user_name', 'device', 'ip'], facets: ['user_name'] })(q);
                },
                pageSize: 20,
                sort: { key: 'last_seen_at', order: 'desc' },
                exportName: 'oturumlar',
                empty: { title: t('security.noSessions'), icon: 'monitor' },
                columns: [
                    { key: 'user_name', label: t('users.user'), strong: true, sortable: true, filterBy: 'user_name', card: 'title' },
                    { key: 'device', label: t('security.device'), cell: (r) => r.device + (r.current ? ` (${t('security.thisDeviceLower')})` : ''), card: 'subtitle' },
                    { key: 'ip', label: 'IP', mono: true, card: 'spec' },
                    { key: 'last_seen_at', label: t('security.lastSeen'), format: 'relative', sortable: true, card: 'spec' },
                    { key: 'started_at', label: t('security.started'), format: 'dateTime', sortable: true, hideBelow: 'lg', card: 'meta' },
                    { key: 'expires_at', label: t('security.expires'), format: 'date', hideBelow: 'xl', hidden: true },
                ],
                filters: [{ key: 'q', type: 'search', placeholder: t('security.sessionSearch') }],
                rowActions: [{ key: 'end', label: t('ui.close'), tone: 'danger', when: (r) => !r.current }],
                bulkActions: [{ key: 'end', label: t('security.endSelected'), icon: 'logout', tone: 'danger' }],
            };
            this.eventGrid = {
                id: 'security-events',
                source: (q) => api.securityEvents(q),
                pageSize: 50,
                pageSizes: [20, 50, 100],
                sort: { key: 'created_at', order: 'desc' },
                exportName: 'guvenlik-kayitlari',
                empty: { title: t('security.noEvents'), text: t('security.noEventsText'), icon: 'shield-check' },
                columns: [
                    { key: 'at', label: t('history.time'), format: 'dateTime', sortable: true, sortKey: 'created_at', card: 'meta' },
                    { key: 'type', label: t('security.event'), badge: 'security', sortable: true, card: 'badge' },
                    { key: 'ip', label: 'IP', mono: true, sortable: true, filterBy: 'ip', card: 'title' },
                    { key: 'username', label: t('users.username'), cell: (r) => r.user_name || r.username || '—', card: 'subtitle' },
                    { key: 'details', label: t('history.details'), muted: true, class: 'max-w-md truncate', card: 'meta' },
                    { key: 'device', label: t('security.device'), hideBelow: 'xl', muted: true },
                ],
                filters: [
                    { key: 'q', type: 'search', placeholder: t('security.eventSearch') },
                    { key: 'type', type: 'tabs', label: t('security.event'), statusKind: 'security' },
                    { key: 'created_at', type: 'date-range', label: t('history.date') },
                ],
                rowActions: [{ key: 'block', label: t('security.blockIp'), icon: 'ban', tone: 'danger', when: (r) => !!r.ip }],
            };
            this.blockGrid = {
                id: 'security-blocks',
                source: async (q) => {
                    await self.blocksReady;
                    return localSource(self.blocks, { search: ['ip', 'reason'], facets: ['source'] })(q);
                },
                pageSize: 20,
                sort: { key: 'created_at', order: 'desc' },
                exportName: 'ip-engelleri',
                empty: { title: t('security.noBlocks'), text: t('security.noBlocksText'), icon: 'ban' },
                columns: [
                    { key: 'ip', label: t('security.ipRange'), mono: true, strong: true, sortable: true, card: 'title' },
                    { key: 'source', label: t('security.source'), badge: 'block', card: 'badge' },
                    { key: 'reason', label: t('security.reason'), muted: true, card: 'subtitle' },
                    { key: 'expires_at', label: t('security.expires'), cell: (r) => (r.expires_at ? fmt.dateTime(r.expires_at) : t('security.forever')), sortable: true, card: 'spec' },
                    { key: 'hits', label: t('security.hits'), format: 'number', sortable: true, card: 'spec' },
                    { key: 'created_at', label: t('users.col.created'), format: 'dateTime', sortable: true, hideBelow: 'lg', card: 'meta' },
                    { key: 'created_by_name', label: t('security.addedBy'), hideBelow: 'xl', muted: true },
                ],
                filters: [
                    { key: 'q', type: 'search', placeholder: t('security.blockSearch') },
                    { key: 'source', type: 'tabs', label: t('security.source'), statusKind: 'block' },
                ],
                rowActions: [{ key: 'unblock', label: t('security.unblock'), tone: 'secondary' }],
                bulkActions: [{ key: 'unblock', label: t('security.unblockMany'), icon: 'check-circle' }],
            };
            this._onRoute = (e) => e.detail?.tab && this.show(e.detail.tab);
            window.addEventListener('km-route', this._onRoute);
            await this.show(this.tab, true);
        },

        destroy() {
            window.removeEventListener('km-route', this._onRoute);
        },

        async show(tab, force = false) {
            if (!force && tab === this.tab) return;
            // Bellek içi tablolar ilk yüklemede veriyi bekler (sekme açılınca tablo kurulur).
            if (tab === 'sessions') this.sessionsReady = this.loadSessions();
            if (tab === 'blocks') this.blocksReady = this.loadBlocks();
            this.tab = tab;
            replaceUrl(href('security', { tab }));
            if (tab === 'overview') await this.loadOverview();
            if (tab === 'sessions') await this.sessionsReady;
            if (tab === 'blocks') await this.blocksReady;
            if (tab === 'lockouts') await this.loadLockouts();
            if (tab === 'settings') await this.loadSettings();
        },

        reloadGrid(id) {
            window.dispatchEvent(new CustomEvent('grid-reload', { detail: { id } }));
        },

        // ------------------------------------------------------------ genel bakış
        async loadOverview() {
            this.loading = !this.overview;
            try {
                this.overview = await api.security();
            } catch (error) {
                toast.error(error);
            } finally {
                this.loading = false;
            }
        },

        get auditCounts() {
            const list = this.overview?.audit || [];
            return { ok: list.filter((a) => a.status === 'ok').length, issues: list.filter((a) => a.status !== 'ok').length };
        },

        async rotateKey() {
            const ok = await confirmAction({
                title: t('security.rotateTitle'),
                message: t('security.rotateText'),
                confirmText: t('security.rotate'),
                tone: 'danger',
            });
            if (!ok) return;
            try {
                await api.rotateKey();
                toast.success(t('security.rotated'));
                setTimeout(() => window.location.reload(), 1200);
            } catch (error) {
                toast.error(error);
            }
        },

        // ------------------------------------------------------------ oturumlar
        async loadSessions() {
            try {
                this.sessions = (await api.securitySessions()).items;
                this.reloadGrid('security-sessions');
            } catch (error) {
                toast.error(error);
            }
        },

        async endSession(row) {
            const ok = await confirmAction({ title: t('profile.sessions.endTitle'), message: t('security.endMessage', { user: row.user_name, device: row.device, ip: row.ip }), confirmText: t('security.endOne'), tone: 'danger' });
            if (!ok) return;
            try {
                await api.endSession(row.id);
                toast.success(t('profile.sessions.ended'));
                await this.loadSessions();
            } catch (error) {
                toast.error(error);
            }
        },

        async endSessions(rows) {
            const list = rows.filter((r) => !r.current);
            if (!list.length) return toast.info(t('security.thisDeviceOnly'));
            const ok = await confirmAction({ title: t('security.endManyTitle', { count: list.length }), message: t('security.endManyText'), confirmText: t('users.endSessionsConfirm'), tone: 'danger' });
            if (!ok) return;
            for (const row of list) await api.endSession(row.id).catch(() => null);
            toast.success(t('profile.sessions.endedMany', { count: list.length }));
            await this.loadSessions();
        },

        async endAll() {
            const ok = await confirmAction({ title: t('security.endAllTitle'), message: t('security.endAllText'), confirmText: t('profile.sessions.endAll'), tone: 'danger' });
            if (!ok) return;
            try {
                const res = await api.endAllSessions();
                toast.success(t('profile.sessions.endedMany', { count: res.ended }));
                await this.loadSessions();
            } catch (error) {
                toast.error(error);
            }
        },

        onSessionGrid({ action, row, rows }) {
            if (action === 'end') return rows ? this.endSessions(rows) : this.endSession(row);
        },

        // ------------------------------------------------------------ IP engelleri
        async loadBlocks() {
            try {
                this.blocks = (await api.ipBlocks()).items;
                this.reloadGrid('security-blocks');
            } catch (error) {
                toast.error(error);
            }
        },

        async block() {
            this.blockErrors = {};
            try {
                const body = { ip: this.blockForm.ip.trim(), reason: this.blockForm.reason, hours: Number(this.blockForm.hours) || 0 };
                await api.blockIp(body);
                toast.success(`${body.ip} engellendi.`);
                this.blockForm = { ip: '', reason: '', hours: '' };
                await this.loadBlocks();
            } catch (error) {
                this.blockErrors = error.details?.fields || {};
                toast.error(error);
            }
        },

        async blockFromEvent(row) {
            this.blockForm = { ip: row.ip, reason: row.type_label || t('security.fromEvent'), hours: '24' };
            await this.show('blocks');
            this.$nextTick(() => this.$root.querySelector('[data-block-ip]')?.focus());
        },

        async unblock(rows) {
            const ok = await confirmAction({
                title: rows.length > 1 ? t('security.unblockManyTitle', { count: rows.length }) : t('security.unblockTitle', { ip: rows[0].ip }),
                message: t('security.unblockText'),
                confirmText: t('security.unblock'),
            });
            if (!ok) return;
            for (const row of rows) await api.unblockIp(row.id).catch((e) => toast.error(e));
            toast.success(t('security.unblocked'));
            await this.loadBlocks();
        },

        onBlockGrid({ action, row, rows }) {
            if (action === 'unblock') return this.unblock(rows || [row]);
        },

        onEventGrid({ action, row }) {
            if (action === 'block') return this.blockFromEvent(row);
        },

        // ------------------------------------------------------------ kilitli girişler
        async loadLockouts() {
            try {
                this.lockouts = (await api.lockouts()).items;
            } catch (error) {
                toast.error(error);
            }
        },

        async unlock(l) {
            try {
                await api.unlock({ username: l.username, ip: l.ip });
                toast.success(t('security.unlocked'));
                await this.loadLockouts();
            } catch (error) {
                toast.error(error);
            }
        },

        minutes(seconds) {
            return t('security.minutes', { count: Math.max(1, Math.ceil(seconds / 60)) });
        },

        // ------------------------------------------------------------ ayarlar
        async loadSettings() {
            try {
                const items = (await api.settingsGroup('Güvenlik')).items;
                const values = Object.fromEntries(items.map((i) => [i.key, i.value]));
                this.settings = { items, values, original: { ...values }, errors: {}, saving: false };
            } catch (error) {
                toast.error(error);
            }
        },

        hasOptions(item) {
            return item.options && Object.keys(item.options).length > 0;
        },

        get changedSettings() {
            return Object.keys(this.settings.values).filter((k) => this.settings.values[k] !== this.settings.original[k]);
        },

        async saveSettings() {
            const st = this.settings;
            if (!this.changedSettings.length || st.saving) return;
            st.saving = true;
            st.errors = {};
            try {
                const result = await api.saveSettings(Object.fromEntries(this.changedSettings.map((k) => [k, st.values[k]])));
                st.errors = result.errors || {};
                const failed = Object.keys(st.errors);
                const keep = Object.fromEntries(failed.map((k) => [k, st.values[k]]));
                const items = result.items.filter((i) => i.group === 'Güvenlik');
                st.items = items;
                st.values = { ...Object.fromEntries(items.map((i) => [i.key, i.value])), ...keep };
                st.original = Object.fromEntries(items.map((i) => [i.key, i.value]));
                failed.length ? toast.error(t('security.settingsFailed')) : toast.success(t('security.settingsSaved'));
            } catch (error) {
                toast.error(error);
            } finally {
                st.saving = false;
            }
        },

        async resetSettings() {
            const ok = await confirmAction({ title: t('security.resetTitle'), message: t('security.resetText'), confirmText: t('ui.resetDefault'), tone: 'danger' });
            if (!ok) return;
            try {
                await api.settingsDefaults({ group: 'Güvenlik' });
                await this.loadSettings();
                toast.success(t('security.resetDone'));
            } catch (error) {
                toast.error(error);
            }
        },
    };
}
