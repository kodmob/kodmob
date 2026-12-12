/**
 * SEO (/panel/seo, `km_manage_seo`) — kodmob-seo-core WordPress eklentisinin panel karşılığı
 * (kodmob-core Modules/Seo). Sekmeler adreste (`/panel/seo/yonlendirmeler`; routes.js TAB_SLUGS):
 *
 * - Genel bakış: SEO modülünü tamamen aç/kapat, alt modüller, göstergeler, kontrol listesi.
 * - İçerik: yayındaki proje ve yazıların SEO puanı (dil başına); düzenleyicide SEO kutusu.
 * - Yapay zekâ: yapay zekâ botlarının ziyaretleri (ChatGPT, Claude, Perplexity…), site denetimi ve içeriğin
 *   yapay zekâ cevaplarına hazırlığı (kodmob-core Seo\Services\AiVisibility).
 * - Sayfalar: sabit sayfaların başlık, açıklama, noindex ve paylaşım görseli (arama önizlemesiyle).
 * - Yönlendirmeler: 301/302/307/410, düzenli ifade, "Dene", CSV içe/dışa aktarma.
 * - 404: bulunamayan adresler (iç bağlantıdan gelenler işaretli, önerilen hedef); tek tıkla
 *   yönlendirme, yoksay, sil. Üstte içerikteki kırık / yönlenen iç bağlantılar (kodmob-core
 *   Seo\Services\LinkChecker; her gece ve "Yeniden denetle" ile).
 * - Robots ve llms: robots.txt ek kuralları, yapay zekâ botları, llms.txt, site haritası.
 * - Ayarlar: paylaşım, kurum şeması, doğrulama kodları, içerik (içindekiler, dış bağlantılar), IndexNow.
 *
 * SEO kapalıyken yalnızca genel bakıştaki anahtar görünür; veriler silinmez.
 */
import { href, navigate, replaceUrl } from './routes.js';
import { api } from './api.js';
import { languages, TYPES } from './meta.js';
import { recordPatterns } from '../i18n/client.js';

/** SEO > İçerik tür süzgeci: kendi sayfası olan türler (kodmob.com: proje) ve blog. */
const seoTypeOptions = () => [
    ...Object.values(TYPES).filter((t) => t.record !== 'post' && recordPatterns(t.record)).map((t) => ({ value: t.record, label: t.singular })),
    { value: 'post', label: 'Blog' },
];
import { fmt } from '../domain/format.js';
import { localSource } from '../ui/grid/local-source.js';
import { serverSource } from '../ui/grid/server-source.js';
import { toast } from '../ui/toast.js';
import { confirmAction } from '../ui/confirm/confirm.js';
import { t } from '../shell/i18n.js';

const TABS = [
    { key: 'overview', label: t('pages.overview'), icon: 'grid' },
    { key: 'content', label: t('seo.tab.content'), icon: 'pencil', module: 'analysis' },
    { key: 'ai', label: t('settings.tab.ai'), icon: 'sparkles', module: 'ai' },
    { key: 'pages', label: t('pages.sitePages'), icon: 'book', module: 'meta' },
    { key: 'redirects', label: t('seo.tab.redirects'), icon: 'arrow-up-right', module: 'redirects' },
    { key: '404', label: '404', icon: 'alert-circle', module: 'monitor404' },
    { key: 'robots', label: t('seo.tab.robots'), icon: 'shield-check' },
    { key: 'settings', label: t('seo.tab.settings'), icon: 'cog' },
];

const EMPTY_REDIRECT = { id: 0, source: '', target: '', code: 301, is_regex: false, active: true, note: '' };

export function kmSeo(route = {}) {
    // Tablolarda dil rozeti: dil kaydındaki kısa ad (TR, EN…).
    const LOCALE_LABELS = Object.fromEntries(languages().map((l) => [l.code, l.short || l.code.toUpperCase()]));
    return {
        // init / destroy'da atananlar burada tanımlı olmalı: Alpine bileşende olmayan özelliği en dıştaki bileşene
        // (panel) yazar; ör. kapanan görünümün `destroyed`'ı sonraki görünüme geçerdi.
        _onRoute: null,
        tabs: TABS,
        tab: TABS.some((t) => t.key === route.tab) ? route.tab : 'overview',
        overview: null,
        loading: true,
        settings: { items: [], values: {}, original: {}, errors: {}, saving: false },
        pages: [],
        pagesReady: null,
        pageEdit: null,
        content: [],
        contentReady: null,
        ai: null,
        aiLoading: false,
        aiShowAll: false,
        redirect: null,
        redirectErrors: {},
        tester: { url: '', result: null },
        importing: false,
        robots: { extra: '', preview: '', indexable: false, ai_bots: [], saving: false, error: '' },
        indexnow: null,
        fmt,
        localeLabels: LOCALE_LABELS,
        contentGrid: null,
        pagesGrid: null,
        redirectGrid: null,
        notFoundGrid: null,
        links: { checked_at: null, items: [], loading: false },
        LINK_PROBLEMS: {
            broken: { label: t('seo.links.broken'), badge: 'badge-danger' },
            gone: { label: t('seo.links.gone'), badge: 'badge-warning' },
            redirect: { label: t('seo.links.redirected'), badge: 'badge-neutral' },
        },

        async init() {
            const self = this;
            this.contentGrid = {
                id: 'seo-content',
                rowKey: 'key',
                source: serverSource('/seo/content'),
                pageSize: 20,
                sort: { key: 'score', order: 'asc' },
                exportName: 'seo-icerik',
                empty: { title: t('seo.noPublished'), icon: 'pencil' },
                columns: [
                    { key: 'title', label: t('seo.record'), strong: true, sortable: true, card: 'title' },
                    { key: 'type_label', label: t('seo.type'), filterBy: 'type', filterValue: 'type', card: 'spec' },
                    { key: 'locale', label: t('seo.language'), cell: (r) => LOCALE_LABELS[r.locale], filterBy: 'locale', card: 'spec' },
                    { key: 'grade', label: t('seo.score'), badge: 'seoGrade', badgeLabel: (r) => `${r.score} · ${{ good: t('seo.grade.good'), ok: t('seo.grade.ok'), bad: t('seo.grade.bad') }[r.grade]}`, sortable: true, sortKey: 'score', card: 'badge' },
                    { key: 'title_length', label: t('ui.title'), format: 'number', sortable: true, hideBelow: 'lg', card: 'spec' },
                    { key: 'description_length', label: t('seo.description'), format: 'number', sortable: true, hideBelow: 'lg', card: 'spec' },
                    { key: 'focus', label: t('seo.focus'), muted: true, hideBelow: 'xl' },
                    { key: 'issue_text', label: t('seo.issues'), muted: true, class: 'max-w-sm truncate', card: 'meta' },
                ],
                filters: [
                    { key: 'q', type: 'search', placeholder: t('seo.searchContent') },
                    { key: 'grade', type: 'tabs', label: t('seo.score'), statusKind: 'seoGrade' },
                    { key: 'type', type: 'select', label: t('seo.type'), options: seoTypeOptions() },
                    { key: 'locale', type: 'select', label: t('seo.language'), options: Object.entries(LOCALE_LABELS).map(([value, label]) => ({ value, label })) },
                ],
                rowActions: [
                    { key: 'edit', label: t('ui.edit'), primary: true },
                    { key: 'view', label: t('legal.openOnSite'), icon: 'external', when: (r) => !!r.url },
                ],
            };
            this.pagesGrid = {
                id: 'seo-pages',
                rowKey: 'key',
                source: async (q) => {
                    await self.pagesReady;
                    return localSource(self.pages.map((p) => ({ ...p, state: p.customized ? 'custom' : 'default' })), { search: ['path', 'title', 'default_title'], facets: ['locale'] })(q);
                },
                pageSize: 50,
                sort: { key: 'path', order: 'asc' },
                exportName: 'seo-sayfalar',
                columns: [
                    { key: 'path', label: t('seo.page'), strong: true, mono: true, sortable: true, card: 'title' },
                    { key: 'locale', label: t('seo.language'), cell: (r) => LOCALE_LABELS[r.locale], filterBy: 'locale', card: 'spec' },
                    { key: 'title', label: t('ui.title'), cell: (r) => r.title || r.default_title, card: 'subtitle' },
                    { key: 'description', label: t('seo.description'), cell: (r) => r.description || r.default_description, muted: true, class: 'max-w-md truncate', hideBelow: 'lg' },
                    { key: 'state', label: t('grid.status'), cell: (r) => (r.noindex ? t('seo.hidden') : r.customized ? t('seo.edited') : t('seo.default')), card: 'meta' },
                ],
                filters: [
                    { key: 'q', type: 'search', placeholder: t('seo.searchPages') },
                    { key: 'locale', type: 'tabs', label: t('seo.language'), options: Object.entries(LOCALE_LABELS).map(([value, label]) => ({ value, label })) },
                ],
                rowActions: [{ key: 'edit', label: t('ui.edit'), primary: true, open: true }],
                export: false,
            };
            this.redirectGrid = {
                id: 'seo-redirects',
                source: (q) => api.redirects(q),
                // Panel aramasından gelen yönlendirme (?q=kaynak) süzülmüş açılır.
                values: { q: new URLSearchParams(window.location.search).get('q') || '' },
                pageSize: 50,
                sort: { key: 'created_at', order: 'desc' },
                exportCsv: () => self.exportRedirects(),
                exportName: 'yonlendirmeler',
                empty: { title: t('seo.noRedirects'), text: t('seo.noRedirectsText'), icon: 'arrow-up-right' },
                columns: [
                    { key: 'source', label: t('seo.source'), mono: true, strong: true, sortable: true, card: 'title' },
                    { key: 'target', label: t('seo.target'), mono: true, cell: (r) => r.target || '—', card: 'subtitle' },
                    { key: 'code', label: t('seo.type'), badge: 'redirect', card: 'badge' },
                    { key: 'is_regex', label: t('seo.match'), cell: (r) => (r.is_regex ? t('seo.regex') : t('seo.exact')), hideBelow: 'lg', card: 'spec' },
                    { key: 'hits', label: t('seo.hits'), format: 'number', sortable: true, card: 'spec' },
                    { key: 'last_hit_at', label: t('seo.last'), format: 'relative', sortable: true, hideBelow: 'lg', card: 'meta' },
                    { key: 'active', label: t('seo.active'), cell: (r) => (r.active ? t('ui.yes') : t('ui.off')), hideBelow: 'xl' },
                    { key: 'note', label: t('seo.note'), muted: true, hideBelow: 'xl', hidden: true },
                ],
                filters: [
                    { key: 'q', type: 'search', placeholder: t('seo.searchRedirects') },
                    { key: 'code', type: 'tabs', label: t('seo.type'), statusKind: 'redirect' },
                    { key: 'is_regex', type: 'select', label: t('seo.match'), options: [{ value: '0', label: t('seo.exact') }, { value: '1', label: t('seo.regex') }] },
                    { key: 'active', type: 'select', label: t('grid.status'), options: [{ value: '1', label: t('seo.active') }, { value: '0', label: t('ui.off') }] },
                ],
                rowActions: [
                    { key: 'edit', label: t('ui.edit'), primary: true, open: true },
                    { key: 'test', label: t('seo.test'), icon: 'external', when: (r) => !r.is_regex },
                    { key: 'delete', label: t('ui.delete'), icon: 'trash', tone: 'danger' },
                ],
                bulkActions: [{ key: 'delete', label: t('seo.deleteSelected'), icon: 'trash', tone: 'danger' }],
            };
            this.notFoundGrid = {
                id: 'seo-404',
                source: (q) => api.notFound(q),
                pageSize: 50,
                sort: { key: 'last_seen_at', order: 'desc' },
                values: { status: 'new', bot: '0' },
                exportName: '404',
                empty: { title: t('seo.no404'), text: t('seo.no404Text'), icon: 'check-circle' },
                columns: [
                    { key: 'path', label: t('seo.address'), mono: true, strong: true, sortable: true, card: 'title' },
                    { key: 'status', label: t('grid.status'), badge: 'notFound', card: 'badge' },
                    { key: 'internal', label: t('seo.origin'), cell: (r) => (r.internal ? t('seo.internal') : t('seo.external')), hideBelow: 'md', card: 'spec' },
                    { key: 'suggestion', label: t('seo.suggestion'), mono: true, muted: true, class: 'max-w-xs truncate', hideBelow: 'lg' },
                    { key: 'hits', label: t('seo.count'), format: 'number', sortable: true, card: 'spec' },
                    { key: 'last_seen_at', label: t('seo.last'), format: 'relative', sortable: true, card: 'spec' },
                    { key: 'referrer', label: t('seo.referrer'), muted: true, class: 'max-w-xs truncate', hideBelow: 'lg', card: 'meta' },
                    { key: 'bot', label: t('seo.source'), cell: (r) => (r.bot ? 'Bot' : t('health.visitor')), hideBelow: 'xl' },
                    { key: 'first_seen_at', label: t('seo.first'), format: 'date', sortable: true, hidden: true, hideBelow: 'xl' },
                ],
                filters: [
                    { key: 'q', type: 'search', placeholder: t('seo.search404') },
                    { key: 'status', type: 'tabs', label: t('grid.status'), statusKind: 'notFound' },
                    { key: 'bot', type: 'select', label: t('seo.source'), options: [{ value: '0', label: t('health.visitor') }, { value: '1', label: 'Bot' }] },
                    { key: 'internal', type: 'select', label: t('seo.origin'), options: [{ value: '1', label: t('seo.internalBroken') }, { value: '0', label: t('seo.external') }] },
                    { key: 'last_seen_at', type: 'date-range', label: t('seo.lastSeen') },
                ],
                rowActions: [
                    { key: 'suggested', label: t('seo.toSuggestion'), icon: 'arrow-up-right', primary: true, when: (r) => r.status !== 'redirected' && !!r.suggestion },
                    { key: 'redirect', label: t('seo.redirectAction'), primary: true, when: (r) => r.status !== 'redirected' && !r.suggestion },
                    { key: 'redirectOther', label: t('seo.redirectElsewhere'), icon: 'arrow-up-right', when: (r) => r.status !== 'redirected' && !!r.suggestion },
                    { key: 'ignore', label: t('seo.ignore'), icon: 'eye-off', when: (r) => r.status === 'new' },
                    { key: 'delete', label: t('ui.delete'), icon: 'trash', tone: 'danger' },
                ],
                bulkActions: [
                    { key: 'ignore', label: t('seo.ignore'), icon: 'eye-off' },
                    { key: 'delete', label: t('ui.delete'), icon: 'trash', tone: 'danger' },
                ],
            };
            this._onRoute = (e) => this.show(e.detail?.tab || 'overview');
            window.addEventListener('km-route', this._onRoute);
            await Promise.all([this.loadOverview(), this.loadSettings()]);
            await this.show(this.tab, true);
        },

        destroy() {
            window.removeEventListener('km-route', this._onRoute);
        },

        get enabled() {
            return !!this.overview?.state?.enabled;
        },

        /** Sekme görünür mü: SEO kapalıyken yalnız genel bakış; modüle bağlı sekme modül kapalıysa gizli. */
        visible(t) {
            if (t.key === 'overview') return true;
            if (!this.enabled) return false;
            return !t.module || !!this.overview?.state?.modules?.[t.module];
        },

        async show(tab, force = false) {
            if (!force && tab === this.tab) return;
            if (!this.visible(TABS.find((t) => t.key === tab) || TABS[0])) tab = 'overview';
            if (tab === 'content') this.loadContent();
            if (tab === 'pages') this.pagesReady = this.loadPages();
            this.tab = tab;
            replaceUrl(href('seo', { tab }));
            if (tab === 'robots') await this.loadRobots();
            if (tab === '404') await this.loadLinks();
            if (tab === 'settings') await this.loadIndexNow();
            if (tab === 'ai') await this.loadAi();
        },

        // ------------------------------------------------------------ yapay zekâ görünürlüğü
        async loadAi() {
            this.aiLoading = !this.ai;
            try {
                this.ai = await api.seoAi();
            } catch (error) {
                toast.error(error);
            } finally {
                this.aiLoading = false;
            }
        },

        /** Günlük çubuk yüksekliği (en yoğun güne göre yüzde). */
        aiBar(day) {
            const total = (d) => Object.keys(this.ai.purposes).reduce((sum, k) => sum + (d[k] || 0), 0);
            const max = Math.max(1, ...this.ai.daily.map(total));
            return Math.round((total(day) / max) * 100);
        },

        /** Bilinen bütün botlar, ziyaret sayısıyla (gelmeyenler 0); önce en çok gelen. */
        get aiRows() {
            if (!this.ai) return [];
            const seen = Object.fromEntries(this.ai.bots.map((b) => [b.name, b]));
            return this.ai.catalog
                .map((c) => ({ ...c, hits: 0, pages: 0, last_at: null, ...(seen[c.name] || {}) }))
                .sort((a, b) => b.hits - a.hits);
        },

        /** Varsayılan: yalnızca gelen botlar; hiç ziyaret yoksa ya da istenirse bütün katalog (robots durumu için). */
        get aiVisibleRows() {
            const rows = this.aiRows;
            return this.aiShowAll || !rows.some((b) => b.hits) ? rows : rows.filter((b) => b.hits);
        },

        get aiVisits() {
            return this.ai ? this.ai.totals.training + this.ai.totals.search + this.ai.totals.user : 0;
        },

        aiDayTitle(day) {
            const parts = Object.entries(this.ai.purposes).filter(([k]) => day[k]).map(([k, label]) => `${label}: ${day[k]}`);
            return `${fmt.date(day.day)} · ${parts.join(', ') || t('seo.ai.noVisits')}`;
        },

        reloadGrid(id) {
            window.dispatchEvent(new CustomEvent('grid-reload', { detail: { id } }));
        },

        // ------------------------------------------------------------ genel bakış ve ayarlar
        async loadOverview() {
            this.loading = !this.overview;
            try {
                this.overview = await api.seo();
            } catch (error) {
                toast.error(error);
            } finally {
                this.loading = false;
            }
        },

        async loadSettings() {
            try {
                const items = (await api.settingsGroup('SEO')).items;
                const values = Object.fromEntries(items.map((i) => [i.key, i.value]));
                this.settings = { items, values, original: { ...values }, errors: {}, saving: false };
            } catch (error) {
                toast.error(error);
            }
        },

        setting(key) {
            return this.settings.items.find((i) => i.key === key) || null;
        },

        /** Ayar grubunun alanları (Ayarlar sekmesindeki bölümler). */
        fields(keys) {
            return keys.map((k) => this.setting(k)).filter(Boolean);
        },

        hasOptions(item) {
            return item.options && Object.keys(item.options).length > 0;
        },

        get changedSettings() {
            return Object.keys(this.settings.values).filter((k) => !k.startsWith('seo.module.') && k !== 'seo.enabled' && this.settings.values[k] !== this.settings.original[k]);
        },

        async saveSettings(keys = this.changedSettings) {
            const st = this.settings;
            if (!keys.length || st.saving) return;
            st.saving = true;
            st.errors = {};
            try {
                const result = await api.saveSettings(Object.fromEntries(keys.map((k) => [k, st.values[k]])));
                st.errors = result.errors || {};
                const failed = Object.keys(st.errors);
                const items = result.items.filter((i) => i.group === 'SEO');
                const keep = Object.fromEntries(failed.map((k) => [k, st.values[k]]));
                st.items = items;
                st.values = { ...Object.fromEntries(items.map((i) => [i.key, i.value])), ...keep };
                st.original = Object.fromEntries(items.map((i) => [i.key, i.value]));
                if (failed.length) toast.error(t('settings.saveFailed'));
                else toast.success(t('seo.saved'));
                await this.loadOverview();
                this.$store.session.load().catch(() => {});
            } catch (error) {
                toast.error(error);
            } finally {
                st.saving = false;
            }
        },

        /** SEO'yu tamamen aç/kapat. */
        async toggleSeo() {
            const next = !this.enabled;
            if (!next && !(await confirmAction({
                title: t('seo.offTitle'),
                message: t('seo.offConfirmText'),
                confirmText: t('seo.offConfirm'),
                tone: 'danger',
            }))) return;
            this.settings.values['seo.enabled'] = next;
            await this.saveSettings(['seo.enabled']);
        },

        async toggleModule(key) {
            const k = `seo.module.${key}`;
            this.settings.values[k] = !this.settings.values[k];
            await this.saveSettings([k]);
        },

        async pickImage(key) {
            const current = this.settings.values[key];
            const picked = await this.$store.media.pick({ current: current ? [{ id: current }] : null });
            if (picked?.[0]) this.settings.values[key] = picked[0].id;
        },

        // ------------------------------------------------------------ içerik
        /** Tablo sunucudan sayfalı okur (rapor sunucuda hesaplanır). */
        async loadContent() {
            this.reloadGrid('seo-content');
        },

        onContent({ action, row }) {
            if (action === 'edit') navigate(row.edit);
            if (action === 'view' && row.url) window.open(row.url, '_blank', 'noopener');
        },

        // ------------------------------------------------------------ sayfalar
        async loadPages() {
            try {
                this.pages = (await api.seoPages()).items;
                this.reloadGrid('seo-pages');
            } catch (error) {
                toast.error(error);
            }
        },

        editPage(row) {
            this.pageEdit = { ...row, errors: {}, saving: false };
        },

        async pickPageImage() {
            const picked = await this.$store.media.pick({ current: this.pageEdit.image ? [this.pageEdit.image] : null });
            if (picked?.[0]) {
                this.pageEdit.image = picked[0];
                this.pageEdit.image_id = picked[0].id;
            }
        },

        async savePage() {
            const p = this.pageEdit;
            p.saving = true;
            try {
                this.pages = (await api.saveSeoPage({ route: p.route, locale: p.locale, title: p.title, description: p.description, noindex: p.noindex, image_id: p.image_id || 0 })).items;
                this.reloadGrid('seo-pages');
                this.pageEdit = null;
                toast.success(t('seo.pageSaved'));
            } catch (error) {
                p.errors = error.details?.fields || {};
                toast.error(error);
            } finally {
                if (this.pageEdit) p.saving = false;
            }
        },

        /** Google arama sonucu önizlemesi (yaklaşık). */
        serp(title, description, path) {
            const site = this.overview?.urls?.sitemap?.replace(/\/sitemap\.xml$/, '') || '';
            return {
                title: title.length > 60 ? `${title.slice(0, 58)}…` : title,
                url: `${site.replace(/^https?:\/\//, '')}${path}`.replace(/\/$/, ''),
                description: description.length > 160 ? `${description.slice(0, 157)}…` : description,
            };
        },

        lengthTone(n, min, max) {
            return n === 0 ? 'text-muted' : n < min || n > max ? 'text-warning-ink' : 'text-success-ink';
        },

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
