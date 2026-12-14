/**
 * dfGrid süzgeçleri: arama, sekmeler, seçim kutuları, aralıklar, çipler, süzgeç özeti. grid.js'e karışır (compose).
 */
import { fmt } from '../../domain/format.js';
import { formatValue } from './grid-format.js';
import { isRange } from './grid-filters.js';
import { t } from '../../shell/i18n.js';

const SEARCH_DEBOUNCE = 300;

export function filterFeature() {
    return {
        // ------------------------------------------------------------ filtreler
        onSearchInput() {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.refresh(), SEARCH_DEBOUNCE);
        },

        setFilter(key, value) {
            this.values = { ...this.values, [key]: value };
            this.refresh();
        },

        /** Hızlı süzme: hücredeki değere tıklayınca (ör. kullanıcı) liste o değere daralır. */
        canFilterBy(col, row) {
            if (!col.filterBy) return false;
            const v = row[col.filterValue || col.filterBy];
            return v !== null && v !== undefined && v !== '';
        },

        filterBy(col, row) {
            const value = String(row[col.filterValue || col.filterBy]);
            if (String(this.values[col.filterBy] ?? '') === value) return;
            this.setFilter(col.filterBy, value);
        },

        filterTitle(col, row) {
            return t('grid.onlyValue', { value: this.text(col, row) });
        },

        clearFilter(key) {
            const values = { ...this.values };
            delete values[key];
            this.values = values;
            this.refresh();
        },

        clearAll() {
            this.values = {};
            this.q = '';
            this.refresh();
        },

        get tabFilter() {
            return this.filters.find((f) => f.type === 'tabs') || null;
        },

        get searchFilter() {
            return this.filters.find((f) => f.type === 'search') || null;
        },

        get panelFilters() {
            // Sütundan gelen seçim kutusu seçeneği yoksa (kaynak o alanı saymıyor) görünmez.
            return this.filters.filter((f) => (f.type === 'select' && !(f.auto && !this.optionsFor(f).length)) || isRange(f));
        },

        tabs() {
            const f = this.tabFilter;
            if (!f) return [];
            const counts = this.facets[f.key] || {};
            // `alias: true` sekmeler başka durumları kapsar; "Tümü" toplamına girmez.
            const aliases = new Set(f.options.filter((o) => o.alias).map((o) => o.value));
            const all = Object.entries(counts).reduce((a, [k, n]) => (aliases.has(k) ? a : a + n), 0);
            const list = f.options.map((o) => ({ ...o, count: counts[o.value] ?? 0 }));
            return f.noAll ? list : [{ value: '', label: t('ui.all'), count: all }].concat(list);
        },

        isTab(value) {
            return String(this.values[this.tabFilter?.key] ?? '') === String(value);
        },

        /** Seçim kutusu seçenekleri: verilmediyse sunucunun sayılarından (facets) üretilir. */
        optionsFor(f) {
            if (f.options?.length) return f.options;
            const counts = this.facets[f.key] || {};
            return Object.keys(counts).sort((a, b) => (Number(a) - Number(b)) || a.localeCompare(b)).map((v) => ({ value: v, label: `${f.format ? f.format(v) : v} (${fmt.number(counts[v])})` }));
        },

        get chips() {
            const chips = [];
            if (this.q.trim()) chips.push({ key: 'q', label: `Arama: ${this.q.trim()}` });
            this.filters.forEach((f) => {
                if (f.type === 'tabs' || f.type === 'search') return;
                if (isRange(f)) {
                    const show = (v) => (f.type === 'date-range' ? fmt.date(v) : formatValue(f.format, Number(v)));
                    const from = this.values[`${f.key}_from`];
                    const to = this.values[`${f.key}_to`];
                    if (from !== undefined && from !== '') chips.push({ key: `${f.key}_from`, label: `${f.label} ≥ ${show(from)}` });
                    if (to !== undefined && to !== '') chips.push({ key: `${f.key}_to`, label: `${f.label} ≤ ${show(to)}` });
                    return;
                }
                const v = this.values[f.key];
                if (v === undefined || v === '' || (Array.isArray(v) && !v.length)) return;
                const label = [].concat(v).map((x) => f.options.find((o) => String(o.value) === String(x))?.label ?? (f.format ? f.format(x) : x)).join(', ');
                chips.push({ key: f.key, label: `${f.label}: ${label}` });
            });
            return chips;
        },

        removeChip(chip) {
            if (chip.key === 'q') {
                this.q = '';
                this.refresh();
            } else {
                this.clearFilter(chip.key);
            }
        },

        /** Filtre ya da arama uygulanınca: bulunan kayıt sayısı ve tanımlı toplamlar (filtreye uyan bütün kayıtlar). */
        get filterSummary() {
            if (!this.chips.length || !this.loadedOnce) return null;
            const sums = this.totalsDef.filter((d) => this.totals[d.key] !== undefined && this.totals[d.key] !== null);
            return {
                count: t('grid.found', { count: this.total, n: fmt.number(this.total) }),
                totals: sums.map((d) => ({ key: d.key, label: d.label, value: this.totalText(d) })),
            };
        },

        loadFilterOptions() {
            this.filters.forEach((f) => {
                if (typeof f.loadOptions === 'function') f.loadOptions().then((options) => (f.options = options)).catch(() => {});
            });
        },

        get hasActiveFilters() {
            return this.chips.length > 0 || !!(this.tabFilter && this.values[this.tabFilter.key] && !this.tabFilter.noAll);
        },

        /** Boş liste süzgeçten mi: sekme seçili ama hiçbir sekmede kayıt yoksa tablo gerçekten boştur. */
        get emptyByFilter() {
            if (this.chips.length) return true;
            if (!this.hasActiveFilters) return false;
            return Object.values(this.facets[this.tabFilter.key] || {}).some((n) => n > 0);
        },
    };
}
