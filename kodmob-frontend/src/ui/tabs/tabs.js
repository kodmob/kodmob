/**
 * Sekme şeridi (kmTabs): `pn-tabs` (hap) ya da `pn-tabs-boxed` (kutulu, simgeli) sekmelerin davranışı. Şerit taşınca iki
 * yanda kaydırma okları, klavyeyle gezinme (← → Home End), seçilen sekme görünür alana kaydırılır; istenirse adresin
 * sorgusuna bağlanır (`?sekme=…`, sayfa yenilenince aynı sekme açılır). Bileşen sekmeleri ve panelleri birlikte sarar:
 *
 *   <div x-data="kmTabs({ value: 'genel', param: 'sekme' })">
 *     <div class="pn-tabs-scroll">
 *       <button type="button" class="pn-tabs-arrow" x-show="overflow" :disabled="!canStart" @click="scroll(-1)" aria-hidden="true" tabindex="-1">‹</button>
 *       <div class="pn-tabs pn-tabs-boxed" role="tablist" x-ref="tablist" @keydown="key($event)" @scroll.passive="measure()">
 *         <button type="button" role="tab" class="pn-tab" :aria-selected="is('genel')" :tabindex="is('genel') ? 0 : -1" @click="select('genel')" data-tab="genel">Genel</button>
 *         …
 *       </div>
 *       <button type="button" class="pn-tabs-arrow" x-show="overflow" :disabled="!canEnd" @click="scroll(1)" aria-hidden="true" tabindex="-1">›</button>
 *     </div>
 *     <section role="tabpanel" x-show="is('genel')">…</section>
 *   </div>
 *
 * Seçim değişince `tab-change` olayı ({ value }); `onChange(value)` da çağrılır. Sayfanın bileşeni sekmeyi kendisi
 * tutacaksa `value` yerine `bind: () => this.tab` ve `onChange: (v) => (this.tab = v)` verir.
 */
export function kmTabs(cfg = {}) {
    const param = cfg.param || '';
    const fromUrl = () => {
        if (!param || typeof location === 'undefined') return '';
        return new URL(location.href).searchParams.get(param) || '';
    };

    return {
        active: fromUrl() || cfg.value || '',
        overflow: false,
        observer: null,
        canStart: false,
        canEnd: false,

        init() {
            if (typeof cfg.bind === 'function') this.$watch(() => cfg.bind(), (v) => (this.active = v));
            if (!this.active) this.active = this.$refs.tablist?.querySelector('[data-tab]')?.dataset.tab || '';
            this.$nextTick(() => {
                this.measure();
                this.reveal(false);
            });
            if (typeof ResizeObserver === 'function' && this.$refs.tablist) {
                this.observer = new ResizeObserver(() => this.measure());
                this.observer.observe(this.$refs.tablist);
            }
        },

        destroy() {
            this.observer?.disconnect();
        },

        is(value) {
            return this.active === value;
        },

        select(value) {
            if (value === this.active) return;
            this.active = value;
            if (param && typeof history !== 'undefined') {
                const url = new URL(location.href);
                url.searchParams.set(param, value);
                history.replaceState(history.state, '', url);
            }
            cfg.onChange?.(value);
            this.$dispatch('tab-change', { value });
            this.$nextTick(() => this.reveal(true));
        },

        /** Okların durumu: şerit taşıyor mu, başta / sonda mı. */
        measure() {
            const list = this.$refs.tablist;
            if (!list) return;
            const max = list.scrollWidth - list.clientWidth;
            const pos = Math.abs(list.scrollLeft);
            this.overflow = max > 2;
            this.canStart = pos > 2;
            this.canEnd = pos < max - 2;
        },

        scroll(dir) {
            const list = this.$refs.tablist;
            if (!list) return;
            const rtl = getComputedStyle(list).direction === 'rtl';
            list.scrollBy({ left: dir * (rtl ? -1 : 1) * Math.max(120, list.clientWidth * 0.6) });
        },

        /** Seçili sekmeyi görünür alana getirir. */
        reveal(smooth) {
            const tab = this.$refs.tablist?.querySelector(`[data-tab="${CSS.escape(String(this.active))}"]`);
            tab?.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: smooth ? 'smooth' : 'auto' });
        },

        /** Klavye: ← → önceki / sonraki sekme, Home / End ilk / son; odak ve seçim birlikte. */
        key(event) {
            const tabs = [...(this.$refs.tablist?.querySelectorAll('[role="tab"]:not([disabled])') || [])];
            const i = tabs.indexOf(document.activeElement);
            if (i < 0) return;
            const rtl = getComputedStyle(this.$refs.tablist).direction === 'rtl';
            const step = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1 }[event.key];
            let next = null;
            if (step) next = tabs[(i + step + tabs.length) % tabs.length];
            else if (event.key === 'Home') next = tabs[0];
            else if (event.key === 'End') next = tabs.at(-1);
            if (!next) return;
            event.preventDefault();
            next.focus();
            if (next.dataset.tab) this.select(next.dataset.tab);
        },
    };
}
