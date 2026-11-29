/**
 * km-list-filter — sayfalı listenin süzme arayüzü (rotanın `list`'i: `terms`, `facets`; kodmob-core PageData).
 * Veri `$store.km.list`'ten: kategoriler ve sayıları (`terms`), filtre alanlarının değerleri ya da aralığı (`facets`),
 * adresteki süzme (`query`), liste adresleri (`root`: kategorisiz, `base`: o anki kategori).
 *
 * Süzme adreste kalır ve sunucuda yapılır (önbelleğe girmez, arama motoruna kapalı): kategori hapı düz bağlantıdır
 * (`/ilanlar/meyve/`, süzmeyi korur), seçim hapı hemen uygular, arama / aralık / sıra formla. Sayfa numarası her
 * değişiklikte 1'e döner.
 *
 *     {% include "ui/list-filter/list-filter.njk" %}
 */
export function kmListFilter() {
    return {
        q: '',
        sort: '',
        choice: {},
        range: {},

        init() {
            const query = this.list()?.query || {};
            this.q = query.q || '';
            this.sort = query.sort || '';
            for (const [name, facet] of Object.entries(this.list()?.facets || {})) {
                if (facet.kind === 'range') {
                    const [min = '', max = ''] = String(query[name] || '').split('-');
                    this.range[name] = { min, max };
                } else {
                    this.choice[name] = String(query[name] || '').split(',').filter(Boolean);
                }
            }
        },

        /** Dilin sözcüğü (bileşenin `data-*`'ından: min, max, asc, desc, total). */
        word(key) {
            return this.$root.dataset[key] || '';
        },

        list() {
            return this.$store.km?.list || null;
        },

        terms() {
            return this.list()?.terms || [];
        },

        activeTerm() {
            return this.list()?.term?.id || 0;
        },

        /** Seçim alanları: değer, etiket (alanın seçeneklerinden), kayıt sayısı; seçili olanlar sayısı sıfır da olsa. */
        choices() {
            return Object.entries(this.list()?.facets || {}).filter(([, f]) => f.kind === 'choice').map(([name, f]) => {
                const values = { ...Object.fromEntries((this.choice[name] || []).map((v) => [v, 0])), ...(f.values || {}) };
                return { name, label: f.label, values: Object.entries(values).map(([value, count]) => ({ value, count, label: f.options?.[value] || value })) };
            });
        },

        /** Aralık alanları (fiyat): en küçük / en büyük ipucu; para biriminde (kuruştan). */
        ranges() {
            return Object.entries(this.list()?.facets || {}).filter(([, f]) => f.kind === 'range').map(([name, f]) => {
                const scale = f.money ? 100 : 1;
                return { name, label: f.label, min: f.min != null ? Math.floor(f.min / scale) : '', max: f.max != null ? Math.ceil(f.max / scale) : '' };
            });
        },

        sorts() {
            return this.ranges().map((r) => r.name);
        },

        picked(name, value) {
            return (this.choice[name] || []).includes(value);
        },

        toggle(name, value) {
            const list = this.choice[name] || [];
            this.choice[name] = list.includes(value) ? list.filter((v) => v !== value) : [...list, value];
            this.apply();
        },

        /** Adresin sorgusu: boş alanlar yazılmaz; sayfa numarası yok (1. sayfa). */
        queryString() {
            const params = new URLSearchParams();
            if (this.q.trim()) params.set('q', this.q.trim());
            for (const [name, values] of Object.entries(this.choice)) if (values.length) params.set(name, values.join(','));
            for (const [name, r] of Object.entries(this.range)) {
                const min = String(r.min ?? '').replace(/\D/g, '');
                const max = String(r.max ?? '').replace(/\D/g, '');
                if (min || max) params.set(name, `${min}-${max}`);
            }
            if (this.sort) params.set('sort', this.sort);
            const text = params.toString();
            return text ? `?${text}` : '';
        },

        termUrl(term) {
            return `${this.list().root}${term ? `${encodeURIComponent(term.slug)}/` : ''}${this.queryString()}`;
        },

        filtered() {
            return Object.keys(this.list()?.query || {}).length > 0;
        },

        apply() {
            window.location.assign(`${this.list().base}${this.queryString()}`);
        },

        clear() {
            window.location.assign(this.list().base);
        },
    };
}
