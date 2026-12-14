/**
 * SEO görünümünün araçları: yönlendirmeler (içe ve dışa aktarma), 404 kayıtları, taşınan bağlantılar,
 * robots.txt ve IndexNow. seo.js'e karışır (compose).
 */
import { href } from './routes.js';
import { api } from './api.js';
import { fmt } from '../domain/format.js';
import { toast } from '../ui/toast.js';
import { confirmAction } from '../ui/confirm/confirm.js';
import { t } from '../shell/i18n.js';

const EMPTY_REDIRECT = { id: 0, source: '', target: '', code: 301, is_regex: false, active: true, note: '' };

export function seoTools() {
    return {
        // ------------------------------------------------------------ yönlendirmeler
        newRedirect(source = '', target = '') {
            this.redirect = { ...EMPTY_REDIRECT, source, target };
            this.redirectErrors = {};
        },

        editRedirect(row) {
            this.redirect = { ...row };
            this.redirectErrors = {};
        },

        async saveRedirect() {
            const r = this.redirect;
            this.redirectErrors = {};
            try {
                const body = { source: r.source, target: r.target, code: Number(r.code), is_regex: r.is_regex, active: r.active, note: r.note };
                if (r.id) await api.updateRedirect(r.id, body);
                else await api.createRedirect(body);
                toast.success(r.id ? t('seo.redirectSaved') : t('seo.redirectAdded'));
                this.redirect = null;
                this.reloadGrid('seo-redirects');
                this.reloadGrid('seo-404');
                this.loadOverview();
            } catch (error) {
                this.redirectErrors = error.details?.fields || {};
                toast.error(error);
            }
        },

        async deleteRedirects(rows) {
            const ok = await confirmAction({
                title: rows.length > 1 ? t('seo.deleteRedirects', { count: rows.length }) : t('seo.deleteRedirect', { source: rows[0].source }),
                message: t('seo.deleteRedirectText'),
                confirmText: t('ui.delete'),
                tone: 'danger',
            });
            if (!ok) return;
            for (const row of rows) await api.deleteRedirect(row.id).catch((e) => toast.error(e));
            toast.success(t('ui.deleted'));
            this.reloadGrid('seo-redirects');
        },

        onRedirect({ action, row, rows }) {
            if (action === 'delete') return this.deleteRedirects(rows || [row]);
            if (action === 'test') {
                this.tester.url = row.source;
                return this.test();
            }
        },

        async test() {
            if (!this.tester.url.trim()) return;
            try {
                this.tester.result = await api.testRedirect(this.tester.url.trim());
            } catch (error) {
                toast.error(error);
            }
        },

        async exportRedirects() {
            const response = await api.exportRedirects();
            const blob = await response.blob();
            const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(blob), download: `yonlendirmeler-${new Date().toISOString().slice(0, 10)}.csv` });
            a.click();
            URL.revokeObjectURL(a.href);
        },

        async importRedirects(files) {
            const file = files?.[0];
            if (!file) return;
            this.importing = true;
            try {
                const result = await api.importRedirects(await file.text());
                toast.success(t('seo.imported', { added: result.added, updated: result.updated }));
                if (result.errors.length) toast.warning(t('seo.importErrors', { count: result.errors.length, list: result.errors.slice(0, 3).join(' · ') }));
                this.reloadGrid('seo-redirects');
            } catch (error) {
                toast.error(error);
            } finally {
                this.importing = false;
            }
        },

        // ------------------------------------------------------------ 404
        async onNotFound({ action, row, rows }) {
            const list = rows || [row];
            if (['redirect', 'redirectOther', 'suggested'].includes(action)) {
                this.newRedirect(row.path, action === 'suggested' ? row.suggestion : '');
                return;
            }
            if (action === 'ignore') {
                await api.notFoundStatus(list.map((r) => r.id), 'ignored').catch((e) => toast.error(e));
                toast.success(t('seo.ignored'));
            }
            if (action === 'delete') {
                if (!(await confirmAction({ title: t('records.bulkTitle', { count: list.length, n: fmt.number(list.length) }), message: t('seo.notFoundDeleteText'), confirmText: t('ui.delete'), tone: 'danger' }))) return;
                await api.notFoundDelete(list.map((r) => r.id)).catch((e) => toast.error(e));
                toast.success(t('ui.deleted'));
            }
            this.reloadGrid('seo-404');
            this.loadOverview();
        },

        // ------------------------------------------------------------ içerikteki iç bağlantılar
        /** Son denetim sayfalı okunur (ilk sayfa; "Daha fazla" sonrakini ekler); `check`: önce yeniden denetler. */
        async loadLinks(check = false) {
            this.links.loading = true;
            try {
                if (check) await api.checkSeoLinks();
                Object.assign(this.links, await api.seoLinks());
                if (check) toast.success(this.links.total ? t('seo.links.found', { count: this.links.total }) : t('seo.links.allOk'));
            } catch (error) {
                toast.error(error);
            } finally {
                this.links.loading = false;
            }
        },

        get movedLinks() {
            return Number(this.links.facets?.problem?.redirect || 0);
        },

        async moreLinks() {
            this.links.loading = true;
            try {
                const next = await api.seoLinks({ page: (this.links.page || 1) + 1 });
                Object.assign(this.links, { ...next, items: [...this.links.items, ...next.items] });
            } catch (error) {
                toast.error(error);
            } finally {
                this.links.loading = false;
            }
        },

        /** Yönlenen bağlantılar içerikte son hedefle değişir (çeviriler eskimez). */
        async fixLinks() {
            const ok = await confirmAction({
                title: t('seo.links.fixTitle', { count: this.movedLinks }),
                message: t('seo.links.fixText'),
                confirmText: t('tools.update'),
            });
            if (!ok) return;
            this.links.loading = true;
            try {
                const result = await api.fixSeoLinks();
                Object.assign(this.links, await api.seoLinks());
                toast.success(t('seo.links.fixed', { count: result.fixed }));
            } catch (error) {
                toast.error(error);
            } finally {
                this.links.loading = false;
            }
        },

        /** Bağlantının bulunduğu kaydın düzenleyicisi (dil sekmesiyle). */
        linkSource(item) {
            return href('editor', { type: item.type, id: item.id }, item.type === 'posts' ? {} : { dil: item.locale });
        },

        // ------------------------------------------------------------ robots, llms
        async loadRobots() {
            try {
                Object.assign(this.robots, await api.robots(), { error: '' });
            } catch (error) {
                toast.error(error);
            }
        },

        async saveRobots() {
            this.robots.saving = true;
            this.robots.error = '';
            try {
                Object.assign(this.robots, await api.saveRobots(this.robots.extra));
                toast.success(t('seo.robots.saved'));
            } catch (error) {
                this.robots.error = error.details?.fields?.extra || error.message;
            } finally {
                this.robots.saving = false;
            }
        },

        // ------------------------------------------------------------ IndexNow
        async loadIndexNow() {
            try {
                this.indexnow = await api.indexNow();
            } catch {
                this.indexnow = null;
            }
        },

        async submitIndexNow() {
            try {
                const result = await api.submitIndexNow();
                this.indexnow.history = result.history;
                const msg = { sent: t('seo.indexnow.sent', { count: result.count }), skipped: t('seo.indexnow.skipped'), failed: t('seo.indexnow.failed') }[result.status] || result.status;
                result.status === 'sent' ? toast.success(msg) : toast.warning(msg);
            } catch (error) {
                toast.error(error);
            }
        },
    };
}
