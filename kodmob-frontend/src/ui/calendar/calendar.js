/**
 * Ay takvimi (kmCalendar): görevler, teslimler, rezervasyonlar… her kaynaktan. Modül sayfasında
 * `<div x-data="kmCalendar(cfg)"><!--km:calendar--></div>` (çatının şablonunda `{% include "ui/calendar/calendar.html" %}`).
 *
 *   cfg = {
 *     source: async ({ from, to }) => [{ id, date: '2026-11-19 17:00', title, meta?, tone?, done? }],
 *     onSelect: (event) => …,      // olaya tıklayınca
 *     onDay: (date) => …,          // boş güne tıklayınca (ör. o güne yeni kayıt)
 *     weekStart: 1,                // Pazartesi
 *   }
 * Ay değişince kaynak yeniden okunur; `calendar-reload` olayı da tazeler. Klavyeyle günler arasında oklarla gezilir.
 */
import { toast } from '../toast.js';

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

        init() {
            this.load();
            this.$el.addEventListener('calendar-reload', () => this.load());
        },

        get title() {
            return new Date(this.year, this.month, 1).toLocaleDateString('tr-TR', { month: 'long', year: 'numeric' });
        },

        get weekdays() {
            // 1 Ocak 2024 Pazartesi: hafta başından yedi gün.
            return Array.from({ length: 7 }, (_, i) => new Date(2024, 0, 1 + ((i + this.weekStart - 1 + 7) % 7)).toLocaleDateString('tr-TR', { weekday: 'short' }).replace('.', ''));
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
            this.load();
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
            cfg.onDay?.(date);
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
