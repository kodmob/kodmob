/**
 * Ay takvimi (kmCalendar): görevler, teslimler, rezervasyonlar… her kaynaktan. Modül sayfasında
 * `<div x-data="kmCalendar(cfg)"><!--km:calendar--></div>` (çatının şablonunda `{% include "ui/calendar/calendar.html" %}`).
 *
 *   cfg = {
 *     source: async ({ from, to }) => [{ id, date: '2026-11-19 17:00', title, meta?, tone?, done? }],
 *     onSelect: (event) => …,      // olaya tıklayınca
 *     onDay: (date) => …,          // boş güne tıklayınca (ör. o güne yeni kayıt)
 *     weekStart: 1,                // Pazartesi
 *     // Görünüm (tema motoru; hepsi isteğe bağlı, birlikte "yıl-ay takvimi" olur):
 *     variant: 'dots',             // olaylar günün altında renkli nokta (ev.color ya da ev.tone); güne tıklamak günü seçer
 *     aside: 'months',             // solda yıl ve ay listesi (vurgu renginde)
 *     panel: true,                 // seçilen günün olayları yanda (dar ekranda altta)
 *     heading: (year, month) => 'Aralık Nöbet Listesi',   // ay başlığı (varsayılan: "Aralık 2026")
 *   }
 * Ay değişince kaynak yeniden okunur; `calendar-reload` olayı da tazeler. Klavyeyle günler arasında oklarla gezilir.
 * Güne tıklamak `onDay(date)`'i çağırır; olaylı görünümde boş alana, noktalı görünümde günün her yerine.
 */
import { toast } from '../toast.js';
import { uiLanguage } from '../../shell/i18n.js';

const pad = (n) => String(n).padStart(2, '0');
export const isoDay = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;

/** Ayın görünen günleri: hafta başından hafta sonuna (6 satıra kadar). */
export function monthGrid(year, month, weekStart = 1) {
    const first = new Date(year, month, 1);
    const offset = (first.getDay() - weekStart + 7) % 7;
    const start = new Date(year, month, 1 - offset);
    const last = new Date(year, month + 1, 0);
    const tail = (weekStart + 6 - last.getDay() + 7) % 7;
    const count = offset + last.getDate() + tail;
    return Array.from({ length: count }, (_, i) => {
        const d = new Date(start.getFullYear(), start.getMonth(), start.getDate() + i);
        return { date: isoDay(d), day: d.getDate(), inMonth: d.getMonth() === month, weekend: d.getDay() === 0 || d.getDay() === 6 };
    });
}

export function kmCalendar(cfg = {}) {
    const today = new Date();
    return {
        year: today.getFullYear(),
        month: today.getMonth(),
        today: isoDay(today),
        focused: isoDay(today),
        events: [],
        loading: false,
        weekStart: cfg.weekStart ?? 1,
        dots: cfg.variant === 'dots',
        aside: cfg.aside === 'months',
        panel: !!cfg.panel,
        selected: isoDay(today),

        init() {
            this.load();
            this.$el.addEventListener('calendar-reload', () => this.load());
        },

        get title() {
            if (typeof cfg.heading === 'function') return cfg.heading(this.year, this.month);
            return new Date(this.year, this.month, 1).toLocaleDateString(uiLanguage(), { month: 'long', year: 'numeric' });
        },

        /** Yıl-ay panelinin ay adları (yılın 12 ayı). */
        get monthNames() {
            return Array.from({ length: 12 }, (_, i) => new Date(2024, i, 1).toLocaleDateString(uiLanguage(), { month: 'long' }));
        },

        /** Seçilen günün olayları (gün paneli). */
        get selectedEvents() {
            return this.events.filter((ev) => String(ev.date || '').slice(0, 10) === this.selected);
        },

        get selectedLabel() {
            return new Date(`${this.selected}T12:00:00`).toLocaleDateString(uiLanguage(), { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
        },

        get weekdays() {
            // 1 Ocak 2024 Pazartesi: hafta başından yedi gün.
            return Array.from({ length: 7 }, (_, i) => new Date(2024, 0, 1 + ((i + this.weekStart - 1 + 7) % 7)).toLocaleDateString(uiLanguage(), { weekday: 'short' }).replace('.', ''));
        },

        get days() {
            const byDay = new Map();
            for (const ev of this.events) {
                const key = String(ev.date || '').slice(0, 10);
                if (!byDay.has(key)) byDay.set(key, []);
                byDay.get(key).push(ev);
            }
            return monthGrid(this.year, this.month, this.weekStart).map((d) => ({ ...d, events: byDay.get(d.date) || [], today: d.date === this.today }));
        },

        async load() {
            if (!cfg.source) return;
            const grid = monthGrid(this.year, this.month, this.weekStart);
            this.loading = true;
            try {
                this.events = (await cfg.source({ from: grid[0].date, to: grid.at(-1).date })) || [];
            } catch (error) {
                this.events = [];
                // Panelde ve sitede aynı bildirim deposu (window.kodmob yalnızca panelde).
                toast.error(error);
            } finally {
                this.loading = false;
            }
        },

        shift(step) {
            const d = new Date(this.year, this.month + step, 1);
            this.year = d.getFullYear();
            this.month = d.getMonth();
            this.focused = isoDay(d);
            this.load();
        },

        goToday() {
            this.year = today.getFullYear();
            this.month = today.getMonth();
            this.focused = this.today;
            this.selected = this.today;
            this.load();
        },

        /** Yıl-ay paneli: ay seçimi ve yıl değişimi. */
        setMonth(month) {
            if (month === this.month) return;
            this.shift(month - this.month);
        },

        shiftYear(step) {
            this.shift(step * 12);
        },

        /** Dar ekranda ay şeridi yatay kayar: açık ay ortada görünür (sayfanın kendisi kaymaz). */
        revealMonth(list) {
            const current = list?.querySelector('[aria-current="true"]');
            if (!current || list.scrollWidth <= list.clientWidth) return;
            const offset = current.getBoundingClientRect().left - list.getBoundingClientRect().left;
            list.scrollLeft += offset - (list.clientWidth - current.offsetWidth) / 2;
        },

        /** Klavye: oklar gün / hafta, Enter yeni kayıt (onDay). */
        key(event, date) {
            const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[event.key];
            if (step) {
                event.preventDefault();
                const d = new Date(`${date}T12:00:00`);
                d.setDate(d.getDate() + step);
                this.focused = isoDay(d);
                if (d.getMonth() !== this.month || d.getFullYear() !== this.year) {
                    this.year = d.getFullYear();
                    this.month = d.getMonth();
                    this.load();
                }
                this.$nextTick(() => this.$el.querySelector(`[data-date="${this.focused}"]`)?.focus());
            } else if (event.key === 'Enter' && event.target === event.currentTarget) {
                this.day(date);
            }
        },

        day(date) {
            this.selected = date;
            cfg.onDay?.(date);
        },

        /** Günün kutusuna tıklama: noktalı görünümde her yer, olaylıda yalnızca boş alan (olay düğmeleri kendi işinde). */
        cellClick(event, date) {
            if (this.dots || event.target === event.currentTarget) this.day(date);
        },

        dayClass(d) {
            return { 'is-out': !d.inMonth, 'is-today': d.today, 'is-weekend': d.weekend, 'is-selected': (this.dots || this.panel) && d.date === this.selected, 'has-events': d.events.length > 0 };
        },

        /** Noktanın rengi: olayın kendi rengi (ör. eczanenin rengi) ya da tonu. */
        dotStyle(ev) {
            return ev.color ? { '--c': ev.color } : {};
        },

        select(ev) {
            cfg.onSelect?.(ev);
        },

        time(ev) {
            const t = String(ev.date || '').slice(11, 16);
            return t && t !== '00:00' ? t : '';
        },
    };
}
