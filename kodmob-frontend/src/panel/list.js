/**
 * İçerik listesi (projeler, hizmetler, referanslar, blog) — hepsi ortak tablo (kmGrid, bellek içi
 * kaynak): arama, durum sekmeleri, çeviri süzgeci, dil rozetleri, genel Sil ve Silinenler, CSV.
 *
 * - Proje, hizmet, referans: solda tutamakla sürükle-bırak sıralama (sıra sitedeki sıradır;
 *   arama/süzgeç yokken ve sıraya göre sıralıyken).
 * - Blog: aynı yazının dillerdeki karşılıkları gruplanır ("Grupla" ile açılıp kapanır).
 * - Canlı: başka kullanıcı (ya da sekme) kayıt ekleyip değiştirince tablonun üstünde "1 yeni
 *   kayıt · 1 güncelleme" şeridi; tıklayınca satırlar sarıdan sönerek gösterilir.
 * - "Çeviri" süzgeci adreste (`?translation=missing`); Çoklu Dil > Sağlık bağlantıları buraya gelir.
 *
 * Liste her yüklemede sunucudan yeniden alınır (küçük listeler); silme `km_delete_content`,
 * Silinenler `km_restore_records` ister (sunucu da denetler).
 */
import { href, navigate } from '../shell/nav.js';
import { api } from './api.js';
import { TYPES } from './content-types.js';
import { localeLabels, activeLocaleCodes } from './content-meta.js';
import { toast } from '../ui/toast.js';
import { localSource } from '../ui/grid/local-source.js';
import { statusOptions } from '../domain/status.js';
import { t } from '../shell/i18n.js';

/** Çeviri durumu (süzgeç): güncellenmeli > eksik > tam. */
const TRANSLATION = { stale: t('editor.stale'), missing: t('list.translation.missing'), complete: t('list.translation.complete') };

/** Yalnızca üyenin girdiği türlerin durumları (types.js `members`). */
const MEMBER_STATUSES = ['pending', 'rejected', 'expired'];

export function kmList(type) {
    const meta = TYPES[type];
    const codes = activeLocaleCodes();
    /** Grup başlığındaki diller: dil kaydının sırasıyla (satır sırası tarihe göre değişir). */
    const rank = (code) => (codes.indexOf(code) === -1 ? 99 : codes.indexOf(code));
    const groupLanguages = (members) => [...new Set(members.map((m) => m.locale || ''))].sort((a, b) => rank(a) - rank(b)).map((c) => c.toUpperCase()).join(' · ');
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

    /** Blog: grubun o dildeki yazısı. */
    const postLanguage = (row, code) => {
        const state = (row?.languages || []).find((l) => l.code === code);
        if (!state) return { tone: 'muted', title: t('editor.noTranslation') };
        if (state.id === row.id && row.stale) return { tone: 'warning', title: t('list.thisPostStale') };
        const title = state.id === row.id ? t('list.thisPost') : t('list.hasTranslation');
        return state.status === 'publish' ? { tone: 'success', title: `${title} · ${t('list.live')}` } : { tone: 'neutral', title: `${title} · ${t('fields.draft')}` };
    };

    return {
        type,
        meta,
        items: [],
        grid: null,

        init() {
            this.grid = this.gridConfig();
        },

        /** Listeyi sunucudan alır (tablo her yüklemede ister: canlı şerit ve yenileme güncel veriyi görür). */
        async fetchItems() {
            const items = (await api.list(type)).items;
            this.items = items.map((row) => ({ ...row, translation: translationOf(row) }));
            return this.items;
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
                        { key: 'owner', label: t('editor.member'), muted: true, cell: (r) => r.owner || '—', sortable: true, card: 'meta', hideBelow: 'lg' },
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
                source: async (q) => localSource(await self.fetchItems(), {
                    search: isPosts ? ['title', 'category', 'author'] : ['title', 'subtitle', ...(meta.members ? ['owner'] : [])],
                    facets: ['status', 'translation', ...(isPosts ? ['locale', 'category'] : [])],
                    group: isPosts ? 'group' : null,
                })(q),
                recordType: meta.record,
                deleteCan: 'km_delete_content',
                pageSize: isPosts ? 20 : 100,
                sort: isPosts ? { key: 'published_at', order: 'desc' } : { key: 'order', order: 'asc' },
                exportName: type,
                empty: { title: t('grid.empty'), text: isPosts ? t('list.emptyPosts') : t('list.emptyText', { name: meta.newLabel }), icon: meta.icon },
                columns,
                filters,
                rowActions: [{ key: 'edit', label: t('ui.edit'), primary: true, open: true }],
                live: { types: [meta.record] },
                groupBy: isPosts
                    ? { key: 'group', label: (row) => row.group_title || row.title, summary: (members) => groupLanguages(members), minSize: 2 }
                    : null,
                reorder: isPosts ? null : {
                    sortKey: 'order',
                    can: meta.can,
                    // Sıralama herkesin kayıtlarına dokunur: kendi kapsamındaki kişide (kapsam politikası) yok.
                    when: (grid) => grid.allowed('km_all_content'),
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

        onGridOpen(row) {
            navigate(href('editor', { type, id: row.id }));
        },
    };
}
