/**
 * Isı haritası (kmHeatmap; "kuş bakışı"): günler × haftalar ızgarası, üstte ay (ocakta yıl) başlıkları, solda gün adları,
 * değere göre renk düzeyi, altta açıklama. Bir kişinin nöbet günleri, bir eczanenin satışları, katkı takvimi…
 * Modül sayfasında `<div x-data="kmHeatmap(cfg)"><!--km:heatmap--></div>` (çatının şablonunda
 * `{% include "ui/heatmap/heatmap.html" %}`).
 *
 *   cfg = {
 *     from: '2026-01-01', to: '2026-12-31',      // varsayılan: bugünle biten 53 hafta
 *     items: [{ date: '2026-03-02', value: 1, title?, color? }]   // ya da values: { '2026-03-02': 1 }
 *     source: async ({ from, to }) => items,     // sunucudan (items yerine); `heatmap-reload` olayı tazeler
 *     levels: 4,                                 // renk düzeyi sayısı (değer / en büyük değer); 1 = var / yok
 *     thresholds: [1, 3, 6],                     // düzey sınırları elle (levels yerine)
 *     tone: 'primary',                           // primary | success | warning | danger | info (renk ailesi)
 *     weekStart: 1, weekdays: 'all' | 'odd',     // gün adlarının hepsi ya da tek sıralar
 *     legend: { less: 'Az', more: 'Çok' } | false,
 *     label: (cell) => 'metin',                  // ipucu ve ekran okuyucu metni (varsayılan: tarih ve değer)
 *     onSelect: (cell) => …,                     // güne tıklayınca (ayrıca `heatmap-select` olayı)
 *     scroll: 'end' | 'today' | 'start',         // ilk açılışta kaydırma (dar ekranda)
 *   }
 * `cfg` işlev de olabilir (`kmHeatmap(() => ({ items: this.days }))`): değişince yeniden çizilir. Hücrenin kendi rengi
 * (`color`, ör. eczanenin rengi) düzey renginin yerine geçer. Klavye: oklar günler ve haftalar arasında gezer.
 */
import { t, uiLanguage } from '../../shell/i18n.js';
import { toast } from '../toast.js';

const pad = (n) => String(n).padStart(2, '0');
export const isoDay = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const parse = (s) => new Date(`${String(s).slice(0, 10)}T12:00:00`);
const addDays = (d, n) => new Date(d.getFullYear(), d.getMonth(), d.getDate() + n, 12);

/** Tarih → değer eşlemesi: `items` dizisi ya da `values` nesnesi (aynı gün iki kez gelirse toplanır). */
export function valueMap(items = [], values = null) {
    const map = new Map();
    if (values && typeof values === 'object') {
        for (const [date, value] of Object.entries(values)) map.set(date.slice(0, 10), { date: date.slice(0, 10), value: Number(value) || 0 });
    }
    for (const item of Array.isArray(items) ? items : []) {
        const date = String(item?.date || '').slice(0, 10);
        if (!date) continue;
        const prev = map.get(date);
        map.set(date, { ...prev, ...item, date, value: (prev?.value || 0) + (Number(item.value ?? 1) || 0) });
    }
    return map;
}

/** Değerin düzeyi (0 boş, 1…levels): `thresholds` verildiyse sınırlarla, yoksa en büyük değere oranla. */
export function levelOf(value, { max = 1, levels = 4, thresholds = null } = {}) {
    if (!(value > 0)) return 0;
    if (Array.isArray(thresholds) && thresholds.length) return Math.max(1, thresholds.filter((limit) => value >= limit).length);
    if (levels <= 1 || !(max > 0)) return 1;
    return Math.min(levels, Math.max(1, Math.ceil((value / max) * levels)));
}

/**
 * Haftalar: `[{ key, label, yearStart, days: [{ date, inRange, value, level, today, item }] }]`; ilk hafta `weekStart`
 * gününden başlar, son hafta `to`'yu içerir. Ay başlığı ayın ilk gününü içeren haftada (aralığın ilk haftasında da).
 */
export function buildWeeks({ from, to, map = new Map(), weekStart = 1, levels = 4, thresholds = null, today = isoDay(new Date()), locale = 'tr-TR' }) {
    const start = parse(from);
    const end = parse(to);
    const first = addDays(start, -((start.getDay() - weekStart + 7) % 7));
    let max = 0;
    for (const entry of map.values()) if (entry.date >= from && entry.date <= to) max = Math.max(max, entry.value);
    const monthName = (d) => d.toLocaleDateString(locale, { month: 'short' }).replace('.', '');
    const weeks = [];
    for (let cursor = first; cursor <= end; cursor = addDays(cursor, 7)) {
        const days = Array.from({ length: 7 }, (_, i) => {
            const d = addDays(cursor, i);
            const date = isoDay(d);
            const entry = map.get(date);
            const inRange = date >= from && date <= to;
            const value = inRange ? entry?.value || 0 : 0;
            return { date, inRange, value, level: levelOf(value, { max, levels, thresholds }), today: date === today, item: entry || null, color: inRange && value > 0 ? entry?.color || '' : '' };
        });
        const opener = days.find((d) => d.inRange && (d.date.endsWith('-01') || d.date === from));
        let label = '';
        let yearStart = false;
        if (opener) {
            const d = parse(opener.date);
            yearStart = d.getMonth() === 0 && weeks.length > 0;
            label = yearStart || weeks.length === 0 ? `${monthName(d)} ${d.getFullYear()}` : monthName(d);
        }
        weeks.push({ key: days[0].date, label, yearStart, days });
    }
    return { weeks, max };
}

/** Varsayılan aralık: bugünle biten 53 hafta. */
export function defaultRange(now = new Date()) {
    return { from: isoDay(addDays(now, -7 * 53 + 1)), to: isoDay(now) };
}

export function kmHeatmap(input = {}) {
    const read = () => (typeof input === 'function' ? input() : input) || {};

    return {
        weeks: [],
        max: 0,
        loading: false,
        focused: '',
        fetched: null,

        init() {
            this.$watch(() => {
                const c = read();
                return [c.from, c.to, c.items, c.values, c.levels, c.thresholds];
            }, () => this.render());
            this.$el.addEventListener('heatmap-reload', () => this.load());
            this.$el.addEventListener('heatmap-update', (event) => {
                this.fetched = event.detail?.items || [];
                this.render();
            });
            this.load();
        },

        get cfg() {
            const c = read();
            const range = c.from && c.to ? { from: String(c.from).slice(0, 10), to: String(c.to).slice(0, 10) } : defaultRange();
            return { ...c, ...range, weekStart: c.weekStart ?? 1, levels: c.levels ?? 4 };
        },

        get toneClass() {
            return `km-tone-${this.cfg.tone || 'primary'}`;
        },

        get weekdayNames() {
            const c = this.cfg;
            return Array.from({ length: 7 }, (_, i) => {
                const label = new Date(2024, 0, 1 + ((i + c.weekStart - 1 + 7) % 7)).toLocaleDateString(uiLanguage(), { weekday: 'short' }).replace('.', '');
                return c.weekdays === 'odd' && i % 2 === 0 ? '' : label;
            });
        },

        get legendLevels() {
            const c = this.cfg;
            const n = Array.isArray(c.thresholds) && c.thresholds.length ? c.thresholds.length : c.levels;
            return Array.from({ length: n + 1 }, (_, i) => i);
        },

        get legend() {
            const c = this.cfg;
            if (c.legend === false) return null;
            return { less: c.legend?.less ?? t('heatmap.less'), more: c.legend?.more ?? t('heatmap.more') };
        },

        async load() {
            const c = this.cfg;
            if (typeof c.source !== 'function') {
                this.render();
                return;
            }
            this.loading = true;
            try {
                this.fetched = (await c.source({ from: c.from, to: c.to })) || [];
            } catch (error) {
                this.fetched = [];
                toast.error(error);
            } finally {
                this.loading = false;
                this.render();
            }
        },

        render() {
            const c = this.cfg;
            const map = valueMap(this.fetched ?? c.items ?? [], c.values);
            const { weeks, max } = buildWeeks({ ...c, map, locale: uiLanguage() });
            this.weeks = weeks;
            this.max = max;
            if (!this.focused || this.focused < c.from || this.focused > c.to) {
                const today = isoDay(new Date());
                this.focused = today >= c.from && today <= c.to ? today : c.to;
            }
            this.$nextTick(() => this.scrollInto(c.scroll || 'end'));
        },

        scrollInto(where) {
            const box = this.$refs.scroll;
            if (!box) return;
            if (where === 'start') box.scrollLeft = 0;
            else if (where === 'today') box.querySelector('.is-today')?.scrollIntoView({ block: 'nearest', inline: 'center' });
            else box.scrollLeft = box.scrollWidth;
        },

        /** Hücrenin metni: sayfanın `label`'ı, yoksa tarih · değer (ya da kaydın başlığı). */
        label(cell) {
            const c = this.cfg;
            if (typeof c.label === 'function') return c.label(cell);
            const date = parse(cell.date).toLocaleDateString(uiLanguage(), { day: 'numeric', month: 'long', year: 'numeric', weekday: 'long' });
            if (!cell.inRange) return date;
            if (cell.item?.title) return `${date} · ${cell.item.title}`;
            return cell.value > 0 ? `${date} · ${cell.value}` : `${date} · ${t('heatmap.none')}`;
        },

        cellClass(cell) {
            return [`l${cell.level}`, !cell.inRange && 'is-out', cell.today && 'is-today', cell.color && 'has-color', cell.date === this.focused && 'is-focus'];
        },

        cellStyle(cell) {
            return cell.color ? { '--cell': cell.color } : {};
        },

        select(cell) {
            if (!cell.inRange) return;
            this.focused = cell.date;
            this.cfg.onSelect?.(cell);
            this.$dispatch('heatmap-select', { cell });
        },

        /** Klavye: ↑ ↓ gün, ← → hafta; Enter seçer. */
        key(event, cell) {
            const step = { ArrowUp: -1, ArrowDown: 1, ArrowLeft: -7, ArrowRight: 7 }[event.key];
            if (step) {
                event.preventDefault();
                const next = isoDay(addDays(parse(cell.date), step));
                const c = this.cfg;
                if (next < c.from || next > c.to) return;
                this.focused = next;
                this.$nextTick(() => this.$el.querySelector(`[data-date="${next}"]`)?.focus());
            } else if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                this.select(cell);
            }
        },
    };
}
