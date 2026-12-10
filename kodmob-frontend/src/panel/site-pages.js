/**
 * Sayfalar (/panel/sayfalar): sitenin bütün sayfaları tek listede; içeriği Sayfa düzenleyicide düzenlenir.
 *
 * Kaynak Sayfa düzenleyicinin verisi (GET /admin/layouts `pages`, `zones`): üç tür sayfa
 * - Site sayfası: profilin rotası (Ana sayfa, İletişim, yasal metinler…)
 * - Kayıt şablonu: her kaydın ortak bölümleri (blog yazısı, ürün, tur); sitede örnek kaydın adresi (`samples`)
 * - Blok sayfası: panelden açılan sayfa (tür `pages`, `page@<kimlik>`); taslak ya da yayında
 * Blok sayfalarının ortak şablonu (`records`) listede değil (her blok sayfası ayrı satır).
 *
 * Satırdan: Düzenleyicide aç (o sayfa seçili, `?sayfa=<ad>`), Sitede gör, blok sayfasında Bilgiler (başlık, adres,
 * paylaşım görseli: içerik düzenleyicisi). Yeni sayfa: blok sayfası kaydı (içerik düzenleyicisi), sonra düzenleyici.
 * Etkin / pasif (K28): derlenmiş sayfa kapatılır (sitede 404, site haritasında yok, bağlantıları gizli), silinmez;
 * blok sayfası yayından kaldırılır ya da silinir; ana sayfa, bulunamadı sayfası ve kayıt şablonu ikisini de almaz.
 * Tablo dfGrid (bellek içi kaynak): arama, tür ve durum süzgeci, sütun seçimi, CSV.
 */
import { api } from './api.js';
import { toast } from '../ui/toast.js';
import { confirmAction } from '../ui/confirm/confirm.js';
import { href, navigate } from './routes.js';
import { localSource } from '../ui/grid/local-source.js';
import { KIND, sitePageRows } from '../domain/site-pages.js';
import { t } from '../shell/i18n.js';

/** Satırın durumu: yayında; blok sayfası taslakta; derlenmiş sayfa panelden kapatılmış. */
const STATUS = {
    publish: { label: t('sitePages.status.publish'), tone: 'success' },
    draft: { label: t('sitePages.status.draft'), tone: 'warning' },
    off: { label: t('sitePages.status.off'), tone: 'muted', title: t('sitePages.status.offTitle') },
};

export function kmSitePages() {
    return {
        loading: true,
        rows: [],
        grid: null,

        async init() {
            try {
                await this.load();
            } catch (error) {
                toast.error(error);
            } finally {
                this.loading = false;
            }
        },

        async load() {
            this.rows = sitePageRows(await api.layouts());
            // İlk açılışta tablo kurulur; sonra yalnızca yenilenir (kaynak satırları her seferinde `rows`'tan okur).
            if (this.grid) window.dispatchEvent(new CustomEvent('grid-reload', { detail: { id: 'site-pages' } }));
            else this.grid = this.gridConfig();
        },

        get stats() {
            const by = (kind) => this.rows.filter((r) => r.kind === kind).length;
            return { total: this.rows.length, site: by('site'), block: by('block'), draft: this.rows.filter((r) => r.draft).length, off: this.rows.filter((r) => r.status !== 'publish').length };
        },

        gridConfig() {
            const self = this;
            return {
                id: 'site-pages',
                rowKey: 'name',
                // Satıra tıklamak düzenleyiciyi açar (ana iş); öteki işlemler satırın "⋮" menüsünde.
                rowClick: true,
                actionsMenu: true,
                pageSize: 50,
                sort: { key: 'label', order: 'asc' },
                source: (q) => localSource(self.rows, { search: ['label', 'path', 'kindLabel'], facets: ['kind', 'status'] })(q),
                empty: { title: t('sitePages.empty'), text: t('sitePages.emptyText'), icon: 'layout' },
                columns: [
                    { key: 'label', label: t('sitePages.page'), strong: true, sortable: true, card: 'title', sub: (r) => r.path },
                    { key: 'kind', label: t('sitePages.kind'), sortable: true, card: 'badge', chips: (r) => [{ label: r.kindLabel, tone: KIND[r.kind].tone }] },
                    {
                        key: 'status', label: t('grid.status'), sortable: true, card: 'spec',
                        chips: (r) => [
                            STATUS[r.status],
                            ...(r.draft ? [{ label: t('sitePages.unpublished'), tone: 'warning', title: t('sitePages.unpublishedTitle') }] : []),
                        ],
                    },
                    {
                        key: 'languages', label: t('sitePages.languages'), hideBelow: 'lg', card: 'meta',
                        chips: (r) => r.languages.map((l) => ({ label: l.code.toUpperCase(), tone: l.ok ? 'neutral' : 'muted', title: l.ok ? '' : t('sitePages.missingLanguage') })),
                        exportValue: (r) => r.languages.filter((l) => l.ok).map((l) => l.code).join(' '),
                    },
                    { key: 'changedAt', label: t('sitePages.changed'), format: 'relative', sortable: true, hideBelow: 'md', card: 'meta' },
                ],
                filters: [
                    { key: 'q', type: 'search', placeholder: t('sitePages.search') },
                    { key: 'kind', type: 'tabs', label: t('sitePages.kind'), options: Object.entries(KIND).map(([value, k]) => ({ value, label: k.label })) },
                    { key: 'status', type: 'select', label: t('grid.status'), options: Object.entries(STATUS).map(([value, s]) => ({ value, label: s.label })) },
                ],
                rowActions: [
                    { key: 'edit', label: t('sitePages.openEditor'), icon: 'pen-tool', primary: true, open: true, can: 'km_edit_layout' },
                    { key: 'view', label: t('sitePages.view'), icon: 'eye', when: (r) => !!r.url && r.status === 'publish' },
                    { key: 'info', label: t('sitePages.info'), icon: 'info', can: 'km_manage_pages', when: (r) => r.kind === 'block' },
                    { key: 'deactivate', label: t('sitePages.deactivate'), icon: 'eye-off', can: 'km_manage_pages', when: (r) => r.switchable && r.status === 'publish' },
                    { key: 'activate', label: t('sitePages.activate'), icon: 'eye', can: 'km_manage_pages', when: (r) => r.switchable && r.status !== 'publish' },
                    { key: 'delete', label: t('ui.delete'), icon: 'trash', tone: 'danger', can: 'km_manage_pages', when: (r) => r.deletable },
                ],
                exportName: 'sayfalar',
            };
        },

        /** Düzenleyicide bu sayfa seçili açılır. */
        builderHref(row) {
            return href('builder', {}, { sayfa: row.name });
        },

        openBuilder(row) {
            navigate(this.builderHref(row));
        },

        onAction({ action, row }) {
            if (action === 'edit') this.openBuilder(row);
            else if (action === 'view' && row.url) window.open(row.url, '_blank', 'noopener');
            else if (action === 'info' && row.recordId) navigate(href('editor', { type: 'pages', id: row.recordId }));
            else if (action === 'activate' || action === 'deactivate') return this.switchPage(row, action === 'activate');
            else if (action === 'delete') return this.deletePage(row);
        },

        /** Etkinleştir / pasife al: derlenmiş sayfa kapanır (404), blok sayfası yayından kalkar. */
        async switchPage(row, active) {
            if (!active) {
                const ok = await confirmAction({
                    title: t('sitePages.deactivateTitle', { name: row.label }),
                    message: row.kind === 'block'
                        ? t('sitePages.deactivateBlock')
                        : t('sitePages.deactivateSite'),
                    confirmText: t('sitePages.deactivate'),
                    tone: 'primary',
                });
                if (!ok) return;
            }
            try {
                await api.switchSitePage(row.name, active);
                toast.success(active ? t('sitePages.activated') : t('sitePages.deactivated'));
                await this.load();
            } catch (error) {
                toast.error(error);
            }
        },

        /** Yalnızca blok sayfası silinir (içerik kaydı); derlenmiş sayfa pasife alınır. */
        async deletePage(row) {
            const ok = await confirmAction({
                title: t('sitePages.deleteTitle', { name: row.label }),
                message: t('sitePages.deleteText'),
                confirmText: t('ui.delete'),
                tone: 'danger',
            });
            if (!ok) return;
            try {
                await api.remove('pages', row.recordId);
                toast.success(t('ui.deleted'));
                await this.load();
            } catch (error) {
                toast.error(error);
            }
        },

        /** Yeni blok sayfası: başlık ve adres içerik düzenleyicisinde; içeriği sonra düzenleyicide. */
        newPage() {
            navigate(href('editor', { type: 'pages', id: 0 }));
        },
    };
}
