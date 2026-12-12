/**
 * İçerik listesi (projeler, hizmetler, referanslar, blog) — hepsi ortak tablo (kmGrid, sunucu kaynağı: sayfa,
 * arama, durum sekmeleri, çeviri süzgeci ve sıralama sunucuda; `GET /content/{tür}`, `paged`), dil rozetleri, genel
 * Sil ve Silinenler, CSV.
 *
 * - Proje, hizmet, referans: "Sırala" kipi türün bütün kayıtlarını (en çok 500) yalnızca başlıkla getirir; solda
 *   tutamakla sürükle-bırak (sıra sitedeki sıradır). Normal görünüm sayfalıdır.
 * - Blog: dil grubu başına tek satır (aynı yazının dilleri dil sütununda; satır kaynak yazı, dil süzgecinde o dildeki).
 * - Canlı: başka kullanıcı (ya da sekme) kayıt ekleyip değiştirince tablonun üstünde "1 yeni
 *   kayıt · 1 güncelleme" şeridi; tıklayınca satırlar sarıdan sönerek gösterilir.
 * - "Çeviri" süzgeci adreste (`?translation=missing`); Çoklu Dil > Sağlık bağlantıları buraya gelir.
 *
 * Silme `km_delete_content`, Silinenler `km_restore_records` ister (sunucu da denetler).
 */
import { href, navigate } from '../shell/nav.js';
import { api } from './api.js';
import { TYPES } from './content-types.js';
import { localeLabels, activeLocaleCodes } from './content-meta.js';
import { toast } from '../ui/toast.js';
import { localSource } from '../ui/grid/local-source.js';
import { serverSource } from '../ui/grid/server-source.js';
import { statusOptions } from '../domain/status.js';
import { t } from '../shell/i18n.js';

/** Çeviri durumu (süzgeç): güncellenmeli > eksik > tam. */
const TRANSLATION = { stale: t('editor.stale'), missing: t('list.translation.missing'), complete: t('list.translation.complete') };

/** Yalnızca üyenin girdiği türlerin durumları (types.js `members`). */
const MEMBER_STATUSES = ['pending', 'rejected', 'expired'];

export function kmList(type) {
    const meta = TYPES[type];
    const codes = activeLocaleCodes();
    const isPosts = type === 'posts';

    /** Dil başına durum: yayında / taslak / güncellenmeli / yok. */
    const languageState = (row, code) => {
        const state = (row?.languages || []).find((l) => l.code === code);
        if (!state) return { tone: 'muted', title: t('list.notAdded'), key: 'missing' };
        if (state.stale) return { tone: 'warning', title: t('editor.staleSource'), key: 'stale' };
        return state.status === 'draft' ? { tone: 'neutral', title: t('editor.draft'), key: 'draft' } : { tone: 'success', title: t('editor.live'), key: 'publish' };
    };

    /** Satırın çeviri durumu: sitede açık dillerden biri eksik/taslak mı, kaynak değişti mi. */
    const translationOf = (row) => {
        if (isPosts) {
            if (row.stale) return 'stale';
            const have = (row.languages || []).map((l) => l.code);
            return codes.every((code) => have.includes(code)) ? 'complete' : 'missing';
        }
        const states = codes.map((code) => languageState(row, code).key);
        if (states.includes('stale')) return 'stale';
        return states.every((s) => s === 'publish') ? 'complete' : 'missing';
    };

    const languageChips = (row) => codes.map((code) => {
        const state = isPosts ? postLanguage(row, code) : languageState(row, code);
        return { label: code.toUpperCase(), tone: state.tone, title: `${localeLabels()[code] || code}: ${state.title}` };
    });

    /** Blog: grubun o dildeki yazısı (dil başına `stale`: kaynağa göre eskimiş). */
    const postLanguage = (row, code) => {
        const state = (row?.languages || []).find((l) => l.code === code);
        if (!state) return { tone: 'muted', title: t('editor.noTranslation') };
        if (state.stale) return { tone: 'warning', title: state.id === row.id ? t('list.thisPostStale') : t('editor.staleSource') };
        const title = state.id === row.id ? t('list.thisPost') : t('list.hasTranslation');
        return state.status === 'publish' ? { tone: 'success', title: `${title} · ${t('list.live')}` } : { tone: 'neutral', title: `${title} · ${t('fields.draft')}` };
    };

    return {
        type,
        meta,
        grid: null,
        /** Sırala kipi: türün bütün kayıtları başlıkla, sürükle-bırak (elle sıralanan türler). */
        ordering: false,

        init() {
            this.grid = this.gridConfig();
        },

        /** Sırala kipi yalnızca elle sıralanan türde ve herkesin içeriğini görene (sıra herkesin kaydına dokunur). */
        get canOrder() {
            return !isPosts && this.$store.session?.can('km_all_content') && (!meta.can || this.$store.session?.can(meta.can));
        },

        /** Sırala kipine girer / çıkar: tablo yeni yapılandırmayla yeniden kurulur. */
        async toggleOrdering() {
            this.ordering = !this.ordering;
            this.grid = null;
            await this.$nextTick();
            this.grid = this.ordering ? this.orderConfig() : this.gridConfig();
        },

        orderConfig() {
            return {
                id: `content-${type}-order`,
                source: async (q) => localSource((await api.orderList(type)).items, { search: ['title'] })(q),
                recordType: meta.record,
                pageSize: 500,
                pageSizes: [500],
                sort: { key: 'order', order: 'asc' },
                columns: [
                    { key: 'title', label: t('ui.title'), strong: true, card: 'title' },
                    { key: 'status', label: t('grid.status'), badge: 'content', card: 'badge' },
                    { key: 'order', label: t('grid.order'), format: 'number', card: false, cell: (r) => String((Number(r.order) || 0) + 1) },
                ],
                filters: [],
                rowActions: [{ key: 'edit', label: t('ui.edit'), primary: true, open: true }],
                reorder: {
                    sortKey: 'order',
                    save: async (keys) => {
                        try {
                            await api.order(type, keys);
                            toast.success(t('list.orderSaved'));
                        } catch (error) {
                            toast.error(error);
                            throw error;
                        }
                    },
                },
            };
        },

        gridConfig() {
            const self = this;
            const columns = [
                { key: 'image', label: isPosts ? t('list.cover') : t('list.image'), format: 'image', icon: meta.icon, export: false },
                { key: 'title', label: t('ui.title'), strong: true, sortable: true, card: 'title' },
            ];
            if (isPosts) {
                columns.push(
                    { key: 'category', label: t('tools.category'), filterBy: 'category', sortable: true, card: 'subtitle', hideBelow: 'lg' },
                    { key: 'locale', label: t('languages.language'), cell: (r) => localeLabels()[r.locale] || r.locale, filterBy: 'locale', card: 'spec' },
                );
            } else {
                columns.push({ key: 'subtitle', label: t('roles.description'), muted: true, card: 'subtitle', hideBelow: 'lg' });
            }
            columns.push(
                { key: 'languages', label: isPosts ? t('list.translations') : t('editor.languages'), chips: languageChips, card: 'spec', hideBelow: 'md' },
                { key: 'status', label: t('grid.status'), badge: 'content', card: 'badge' },
            );
            if (isPosts) {
                columns.push(
                    { key: 'author', label: t('list.author'), muted: true, hideBelow: 'xl', card: 'meta' },
                    { key: 'published_at', label: t('list.publishedAt'), format: 'date', sortable: true, card: 'spec' },
                );
            } else {
                if (TYPES[type]?.featured) columns.push({ key: 'featured', label: t('list.featured'), chips: (r) => (r?.featured ? [{ label: t('list.featuredBadge'), tone: 'warning' }] : []), hideBelow: 'xl' });
                if (meta.members) {
                    columns.push(
                        { key: 'owner', label: t('editor.member'), muted: true, cell: (r) => r.owner || '—', card: 'meta', hideBelow: 'lg' },
                        { key: 'expires_at', label: t('list.expires'), format: 'date', sortable: true, hideBelow: 'xl', card: false },
                    );
                }
                columns.push({ key: 'order', label: t('grid.order'), format: 'number', sortable: true, hideBelow: 'md', card: false, cell: (r) => String((Number(r.order) || 0) + 1) });
            }
            columns.push({ key: 'modified', label: t('list.modified'), format: 'relative', sortable: true, hideBelow: 'lg', card: 'meta', hidden: isPosts });

            const filters = [
                { key: 'q', type: 'search', placeholder: isPosts ? t('list.searchPosts') : t('list.searchIn', { name: meta.label }) },
                // Zamanlanmış yayın yalnızca blogda var.
                {
                    key: 'status', type: 'tabs', label: t('grid.status'), statusKind: 'content',
                    options: statusOptions('content').filter((o) => (isPosts ? !MEMBER_STATUSES.includes(o.value) : o.value !== 'future' && (meta.members || !MEMBER_STATUSES.includes(o.value)))),
                },
            ];
            if (isPosts) {
                filters.push({ key: 'locale', type: 'select', label: t('languages.language'), options: Object.entries(localeLabels()).map(([value, label]) => ({ value, label })) });
            }
            if (codes.length > 1) {
                filters.push({ key: 'translation', type: 'select', label: t('list.translationFilter'), options: Object.entries(TRANSLATION).map(([value, label]) => ({ value, label })) });
            }
            if (isPosts) filters.push({ key: 'category', type: 'select', label: t('tools.category') });

            return {
                id: `content-${type}`,
                syncUrl: true,
                source: serverSource(`/content/${type}`, { map: (row) => ({ ...row, translation: row.translation || translationOf(row) }) }),
                recordType: meta.record,
                deleteCan: 'km_delete_content',
                pageSize: isPosts ? 20 : 50,
                sort: isPosts ? { key: 'published_at', order: 'desc' } : { key: 'order', order: 'asc' },
                exportName: type,
                empty: { title: t('grid.empty'), text: isPosts ? t('list.emptyPosts') : t('list.emptyText', { name: meta.newLabel }), icon: meta.icon },
                columns,
                filters,
                rowActions: [{ key: 'edit', label: t('ui.edit'), primary: true, open: true }],
                live: { types: [meta.record] },
            };
        },

        onGridOpen(row) {
            navigate(href('editor', { type, id: row.id }));
        },
    };
}
