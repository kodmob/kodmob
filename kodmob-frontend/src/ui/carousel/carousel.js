/**
 * km-carousel — kaydırmalı liste (blog karuseli, referanslar).
 *
 *     <div x-data="kmCarousel">
 *       <button class="btn-round" @click="prev()" :disabled="atStart" aria-label="Önceki">…</button>
 *       <button class="btn-round" @click="next()" :disabled="atEnd" aria-label="Sonraki">…</button>
 *       <div class="carousel-track" x-ref="track">…kartlar…</div>
 *     </div>
 *
 * Kaydırma CSS scroll-snap ile yapılır (dokunmatikte doğal); düğmeler bir
 * kart genişliği kadar ilerletir. Sağdan sola dilde (`dir="rtl"`) "sonraki" sola gider; tarayıcıların
 * `scrollLeft`'i orada 0'dan eksiye iner (CSSOM), konum mutlak değerle okunur.
 */
const behavior = () => (window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth');
const sign = (el) => (getComputedStyle(el).direction === 'rtl' ? -1 : 1);

export function kmCarousel() {
    return {
        atStart: true,
        atEnd: false,

        init() {
            this.$nextTick(() => {
                const track = this.$refs.track;
                if (!track) return;
                this.update();
                track.addEventListener('scroll', () => this.update(), { passive: true });
                new ResizeObserver(() => this.update()).observe(track);
            });
        },

        step() {
            const track = this.$refs.track;
            const first = track.firstElementChild;
            if (!first) return track.clientWidth;
            const gap = parseFloat(getComputedStyle(track).columnGap) || 0;
            return first.getBoundingClientRect().width + gap;
        },

        prev() {
            this.$refs.track.scrollBy({ left: -this.step() * sign(this.$refs.track), behavior: behavior() });
        },

        next() {
            this.$refs.track.scrollBy({ left: this.step() * sign(this.$refs.track), behavior: behavior() });
        },

        update() {
            const track = this.$refs.track;
            const pos = Math.abs(track.scrollLeft);
            this.atStart = pos <= 2;
            this.atEnd = pos + track.clientWidth >= track.scrollWidth - 2;
        },
    };
}
