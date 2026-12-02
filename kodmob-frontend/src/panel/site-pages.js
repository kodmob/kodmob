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
 * Tablo dfGrid (bellek içi kaynak): arama, tür ve durum süzgeci, sütun seçimi, CSV.
 */
import { api } from './api.js';
import { toast } from '../ui/toast.js';
import { href, navigate } from './routes.js';
import { localSource } from '../ui/grid/local-source.js';
import { KIND, sitePageRows } from '../domain/site-pages.js';

export function kmSitePages() {
    return {
        loading: true,
        rows: [],
        grid: null,

        async init() {
            try {
                this.rows = sitePageRows(await api.layouts());
                this.grid = this.gridConfig();
            } catch (error) {
                toast.error(error);
            } finally {
                this.loading = false;
            }
        },

        get stats() {
            const by = (kind) => this.rows.filter((r) => r.kind === kind).length;
            return { total: this.rows.length, site: by('site'), block: by('block'), draft: this.rows.filter((r) => r.draft).length };
        },

        gridConfig() {
            const rows = this.rows;
            return {
                id: 'site-pages',
                rowKey: 'name',
                // Satıra tıklamak düzenleyiciyi açar (ana iş); öteki işlemler satırın "⋮" menüsünde.
                rowClick: true,
                actionsMenu: true,
                pageSize: 50,
                sort: { key: 'label', order: 'asc' },
                source: (q) => localSource(rows, { search: ['label', 'path', 'kindLabel'], facets: ['kind', 'status'] })(q),
                empty: { title: 'Sayfa yok', text: 'Aramayı ya da süzgeci değiştirin.', icon: 'layout' },
                columns: [
                    { key: 'label', label: 'Sayfa', strong: true, sortable: true, card: 'title', sub: (r) => r.path },
                    { key: 'kind', label: 'Tür', sortable: true, card: 'badge', chips: (r) => [{ label: r.kindLabel, tone: KIND[r.kind].tone }] },
                    {
                        key: 'status', label: 'Durum', sortable: true, card: 'spec',
                        chips: (r) => [
                            r.status === 'publish' ? { label: 'Yayında', tone: 'success' } : { label: 'Taslak', tone: 'warning' },
                            ...(r.draft ? [{ label: 'Yayımlanmamış değişiklik', tone: 'warning', title: 'Düzenleyicide kaydedilmiş ama yayına alınmamış bölümler var.' }] : []),
                        ],
                    },
                    {
                        key: 'languages', label: 'Diller', hideBelow: 'lg', card: 'meta',
                        chips: (r) => r.languages.map((l) => ({ label: l.code.toUpperCase(), tone: l.ok ? 'neutral' : 'muted', title: l.ok ? '' : 'Bu dilde yok ya da yayında değil' })),
                        exportValue: (r) => r.languages.filter((l) => l.ok).map((l) => l.code).join(' '),
                    },
                    { key: 'changedAt', label: 'Son değişiklik', format: 'relative', sortable: true, hideBelow: 'md', card: 'meta' },
                ],
                filters: [
                    { key: 'q', type: 'search', placeholder: 'Sayfa adı ya da adres' },
                    { key: 'kind', type: 'tabs', label: 'Tür', options: Object.entries(KIND).map(([value, k]) => ({ value, label: k.label })) },
                    { key: 'status', type: 'select', label: 'Durum', options: [{ value: 'publish', label: 'Yayında' }, { value: 'draft', label: 'Taslak' }] },
                ],
                rowActions: [
                    { key: 'edit', label: 'Düzenleyicide aç', icon: 'pen-tool', primary: true, open: true, can: 'km_edit_layout' },
                    { key: 'view', label: 'Sitede gör', icon: 'eye', when: (r) => !!r.url },
                    { key: 'info', label: 'Bilgiler (başlık, adres)', icon: 'info', can: 'km_manage_pages', when: (r) => r.kind === 'block' },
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
        },

        /** Yeni blok sayfası: başlık ve adres içerik düzenleyicisinde; içeriği sonra düzenleyicide. */
        newPage() {
            navigate(href('editor', { type: 'pages', id: 0 }));
        },
    };
}
