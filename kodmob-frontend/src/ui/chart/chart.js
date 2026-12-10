import { t } from '../../shell/i18n.js';
/**
 * Grafik (kmChart): bağımlılıksız SVG; panelin her yerinde ve modül sayfalarında (`x-data="kmChart(config)"`).
 *
 *   kmChart({ type: 'donut', items: [{ label: 'Yayında', value: 102, tone: 'success' }, …], center: { value: 128, label: 'İçerik' } })
 *   kmChart({ type: 'meter', items: […] })                         yığılmış oran çubuğu (tek satır)
 *   kmChart({ type: 'bar', items: [{ label: 'Pzt', value: 4 }, …], unit: 'görev' })
 *   kmChart({ type: 'line', points: [{ label: '1 Kas', value: 3 }, …], area: true, sparkline: true })
 *
 * Renk işine göre (dataviz ilkesi): `tone` durum rengidir (success | primary | warning | danger | muted; yalnızca
 * durum anlatan veride: yayında / taslak…), yoksa kategorik sıra (`--chart-1…8`, sabit sırayla, döngü yok; 8'den fazla
 * kalem "Diğer"de toplanır). Metin her zaman metin renginde; kimlik gösterge ve etiketle de verilir (renk tek başına
 * değil). Üzerine gelince ipucu; `aria-label` özet, gösterge sayıları tablo yerine geçer.
 * Veri değişirse: `$dispatch('chart-update', { items | points })` ya da config'i reaktif verin (`kmChart(() => cfg)`).
 */
const NS = 'http://www.w3.org/2000/svg';
const SLOTS = 8;
const TONES = ['success', 'primary', 'warning', 'danger', 'info', 'muted'];

const nf = new Intl.NumberFormat('tr-TR');
export const formatValue = (v, unit = '') => `${nf.format(Math.round(Number(v) * 100) / 100)}${unit ? ` ${unit}` : ''}`;

function el(name, attrs = {}, parent = null) {
    const node = document.createElementNS(NS, name);
    for (const [k, v] of Object.entries(attrs)) if (v !== null && v !== undefined) node.setAttribute(k, String(v));
    if (parent) parent.append(node);
    return node;
}

/** Kalemler: sayıya çevrilir, 8'den fazlası "Diğer"e toplanır, renk (tone ya da sıra) atanır. */
export function prepareItems(items = [], other = t('chart.other')) {
    let list = items.map((it) => ({ ...it, value: Math.max(0, Number(it.value) || 0) }));
    if (list.length > SLOTS) {
        const rest = list.slice(SLOTS - 1).reduce((sum, it) => sum + it.value, 0);
        list = [...list.slice(0, SLOTS - 1), { label: other, value: rest, tone: 'muted' }];
    }
    return list.map((it, i) => ({ ...it, color: TONES.includes(it.tone) ? `km-tone-${it.tone}` : `km-slot-${(i % SLOTS) + 1}` }));
}

/** Eksen için "güzel" üst sınır ve adımlar (0'dan başlar). */
export function niceScale(max, ticks = 4) {
    if (!(max > 0)) return { max: 1, step: 1, ticks: [0, 1] };
    const raw = max / ticks;
    const mag = 10 ** Math.floor(Math.log10(raw));
    const step = [1, 2, 2.5, 5, 10].map((m) => m * mag).find((s) => s >= raw) || 10 * mag;
    const top = Math.ceil(max / step) * step;
    const out = [];
    for (let v = 0; v <= top + step / 2; v += step) out.push(Math.round(v * 1000) / 1000);
    return { max: top, step, ticks: out };
}

/** Halka dilimi yolu (açılar radyan, saat 12'den saat yönüne). */
export function arcPath(cx, cy, r, inner, start, end) {
    const pt = (rad, a) => [cx + rad * Math.sin(a), cy - rad * Math.cos(a)];
    const large = end - start > Math.PI ? 1 : 0;
    const [x1, y1] = pt(r, start);
    const [x2, y2] = pt(r, end);
    const [x3, y3] = pt(inner, end);
    const [x4, y4] = pt(inner, start);
    return `M${x1} ${y1}A${r} ${r} 0 ${large} 1 ${x2} ${y2}L${x3} ${y3}A${inner} ${inner} 0 ${large} 0 ${x4} ${y4}Z`;
}

export function kmChart(config = {}) {
    return {
        cfg: {},
        items: [],
        points: [],
        tip: null,

        init() {
            const read = () => (typeof config === 'function' ? config() : config) || {};
            if (typeof config === 'function') this.$watch(() => JSON.stringify(read()), () => this.apply(read()));
            this.apply(read());
            this.$el.addEventListener('chart-update', (e) => this.apply({ ...this.cfg, ...(e.detail || {}) }));
            this.observer = new ResizeObserver(() => this.draw());
            this.observer.observe(this.$el);
        },

        destroy() {
            this.observer?.disconnect();
        },

        apply(cfg) {
            this.cfg = { type: 'donut', unit: '', ...cfg };
            this.items = prepareItems(this.cfg.items || []);
            this.points = (this.cfg.points || []).map((p) => ({ ...p, value: Number(p.value) || 0 }));
            this.draw();
        },

        get total() {
            return this.items.reduce((sum, it) => sum + it.value, 0);
        },

        /** Gösterge (şablon kullanır): ad, değer, yüzde, renk sınıfı. */
        get legend() {
            const total = this.total || 1;
            return this.items.map((it) => ({ ...it, text: formatValue(it.value, ''), percent: Math.round((it.value / total) * 100) }));
        },

        summary() {
            const { type, unit, label } = this.cfg;
            if (type === 'line' || type === 'area') {
                const vals = this.points.map((p) => p.value);
                return t('chart.lineSummary', { label: label || t('chart.title'), count: this.points.length, min: formatValue(Math.min(...vals, 0), unit), max: formatValue(Math.max(...vals, 0), unit) });
            }
            return `${label || t('chart.title')}: ${this.items.map((it) => `${it.label} ${formatValue(it.value, unit)}`).join(', ')}.`;
        },

        draw() {
            const host = this.$refs.plot || this.$el.querySelector('[data-chart-plot]') || this.$el;
            host.querySelector(':scope > svg.km-chart-svg')?.remove();
            const width = Math.max(120, Math.round(host.clientWidth || 300));
            const type = this.cfg.type;
            const svg = el('svg', { class: `km-chart-svg is-${type}`, role: 'img', 'aria-label': this.summary() });
            if (type === 'donut') this.donut(svg);
            else if (type === 'meter') this.meter(svg, width);
            else if (type === 'bar') this.bar(svg, width);
            else this.line(svg, width);
            host.prepend(svg);
        },

        /** İpucu: bileşenin kendi öğesi (şablon gerekmez); konum CSSOM ile (CSP satır içi stile kapalı). */
        show(event, text) {
            if (!this.tipEl) {
                this.tipEl = Object.assign(document.createElement('div'), { className: 'km-chart-tip' });
                this.tipEl.setAttribute('role', 'status');
                this.$el.classList.add('km-chart');
                this.$el.append(this.tipEl);
            }
            const box = this.$el.getBoundingClientRect();
            this.tipEl.textContent = text;
            this.tipEl.style.left = `${Math.min(Math.max(event.clientX - box.left, 40), box.width - 40)}px`;
            this.tipEl.style.top = `${event.clientY - box.top}px`;
            this.tipEl.hidden = false;
            this.tip = text;
        },

        hide() {
            if (this.tipEl) this.tipEl.hidden = true;
            this.tip = null;
        },

        bind(node, text) {
            node.addEventListener('pointermove', (e) => this.show(e, text));
            node.addEventListener('pointerleave', () => this.hide());
            node.setAttribute('tabindex', '0');
            node.setAttribute('aria-label', text);
            node.addEventListener('focus', () => {
                const b = node.getBoundingClientRect();
                this.show({ clientX: b.left + b.width / 2, clientY: b.top }, text);
            });
            node.addEventListener('blur', () => this.hide());
        },

        donut(svg) {
            const size = this.cfg.size || 160;
            const r = size / 2;
            const inner = r * 0.68;
            svg.setAttribute('viewBox', `0 0 ${size} ${size}`);
            svg.setAttribute('width', size);
            svg.setAttribute('height', size);
            const total = this.total;
            el('circle', { cx: r, cy: r, r: (r + inner) / 2, class: 'km-chart-track', 'stroke-width': r - inner, fill: 'none' }, svg);
            if (total > 0) {
                let start = 0;
                const visible = this.items.filter((it) => it.value > 0);
                for (const it of visible) {
                    const sweep = (it.value / total) * Math.PI * 2;
                    const end = visible.length === 1 ? start + Math.PI * 2 - 0.0001 : start + sweep;
                    const path = el('path', { d: arcPath(r, r, r, inner, start, end), class: `km-chart-mark ${it.color}` }, svg);
                    this.bind(path, `${it.label}: ${formatValue(it.value, this.cfg.unit)} (%${Math.round((it.value / total) * 100)})`);
                    start = end;
                }
            }
            const center = this.cfg.center;
            if (center) {
                el('text', { x: r, y: r - (center.label ? 4 : -6), class: 'km-chart-center', 'text-anchor': 'middle' }, svg).textContent = String(center.value ?? formatValue(total));
                if (center.label) el('text', { x: r, y: r + 16, class: 'km-chart-center-sub', 'text-anchor': 'middle' }, svg).textContent = center.label;
            }
        },

        meter(svg, width) {
            const h = this.cfg.height || 14;
            svg.setAttribute('viewBox', `0 0 ${width} ${h}`);
            svg.setAttribute('width', '100%');
            svg.setAttribute('height', h);
            const total = this.total;
            el('rect', { x: 0, y: 0, width, height: h, rx: h / 2, class: 'km-chart-track-fill' }, svg);
            if (!total) return;
            const clip = el('clipPath', { id: `km-meter-${Math.random().toString(36).slice(2)}` }, el('defs', {}, svg));
            el('rect', { x: 0, y: 0, width, height: h, rx: h / 2 }, clip);
            const g = el('g', { 'clip-path': `url(#${clip.id})` }, svg);
            let x = 0;
            for (const it of this.items.filter((i) => i.value > 0)) {
                const w = (it.value / total) * width;
                // 2px yüzey boşluğu: bitişik dolgular ayrışsın.
                const rect = el('rect', { x, y: 0, width: Math.max(0, w - 2), height: h, class: `km-chart-mark ${it.color}` }, g);
                this.bind(rect, `${it.label}: ${formatValue(it.value, this.cfg.unit)} (%${Math.round((it.value / total) * 100)})`);
                x += w;
            }
        },

        bar(svg, width) {
            const h = this.cfg.height || 180;
            const pad = { top: 8, right: 4, bottom: 22, left: 28 };
            svg.setAttribute('viewBox', `0 0 ${width} ${h}`);
            svg.setAttribute('width', '100%');
            svg.setAttribute('height', h);
            const scale = niceScale(Math.max(...this.items.map((it) => it.value), 0));
            const plotH = h - pad.top - pad.bottom;
            const plotW = width - pad.left - pad.right;
            const y = (v) => pad.top + plotH - (v / scale.max) * plotH;
            for (const t of scale.ticks) {
                el('line', { x1: pad.left, x2: width - pad.right, y1: y(t), y2: y(t), class: 'km-chart-grid' }, svg);
                el('text', { x: pad.left - 6, y: y(t) + 4, class: 'km-chart-axis', 'text-anchor': 'end' }, svg).textContent = nf.format(t);
            }
            const n = Math.max(1, this.items.length);
            const band = plotW / n;
            const bw = Math.max(4, Math.min(40, band * 0.6));
            this.items.forEach((it, i) => {
                const x = pad.left + band * i + (band - bw) / 2;
                const top = y(it.value);
                const hgt = Math.max(0, pad.top + plotH - top);
                // Üstte 4px yuvarlak, tabana oturan çubuk.
                const r = Math.min(4, bw / 2, hgt);
                const d = `M${x} ${pad.top + plotH}V${top + r}Q${x} ${top} ${x + r} ${top}H${x + bw - r}Q${x + bw} ${top} ${x + bw} ${top + r}V${pad.top + plotH}Z`;
                const color = this.cfg.color || (TONES.includes(it.tone) ? `km-tone-${it.tone}` : 'km-slot-1');
                const path = el('path', { d, class: `km-chart-mark ${color}` }, svg);
                this.bind(path, `${it.label}: ${formatValue(it.value, this.cfg.unit)}`);
                if (n <= 12 || i % Math.ceil(n / 12) === 0) {
                    el('text', { x: x + bw / 2, y: h - 6, class: 'km-chart-axis', 'text-anchor': 'middle' }, svg).textContent = it.label;
                }
            });
        },

        line(svg, width) {
            const spark = !!this.cfg.sparkline;
            const h = this.cfg.height || (spark ? 56 : 180);
            const pad = spark ? { top: 6, right: 4, bottom: 6, left: 4 } : { top: 8, right: 8, bottom: 22, left: 28 };
            svg.setAttribute('viewBox', `0 0 ${width} ${h}`);
            svg.setAttribute('width', '100%');
            svg.setAttribute('height', h);
            const pts = this.points;
            if (!pts.length) return;
            const scale = niceScale(Math.max(...pts.map((p) => p.value), 0));
            const plotH = h - pad.top - pad.bottom;
            const plotW = width - pad.left - pad.right;
            const x = (i) => pad.left + (pts.length === 1 ? plotW / 2 : (i / (pts.length - 1)) * plotW);
            const y = (v) => pad.top + plotH - (v / scale.max) * plotH;
            if (!spark) {
                for (const t of scale.ticks) {
                    el('line', { x1: pad.left, x2: width - pad.right, y1: y(t), y2: y(t), class: 'km-chart-grid' }, svg);
                    el('text', { x: pad.left - 6, y: y(t) + 4, class: 'km-chart-axis', 'text-anchor': 'end' }, svg).textContent = nf.format(t);
                }
                const every = Math.ceil(pts.length / 6);
                pts.forEach((p, i) => {
                    if (i % every === 0 || i === pts.length - 1) el('text', { x: x(i), y: h - 6, class: 'km-chart-axis', 'text-anchor': 'middle' }, svg).textContent = p.label;
                });
            }
            // Yumuşak eğri (monoton kübik yerine kısa kontrol noktalı Bezier: taşma az).
            const coords = pts.map((p, i) => [x(i), y(p.value)]);
            let d = `M${coords[0][0]} ${coords[0][1]}`;
            for (let i = 1; i < coords.length; i++) {
                const [x0, y0] = coords[i - 1];
                const [x1, y1] = coords[i];
                const cx = (x1 - x0) / 2;
                d += `C${x0 + cx} ${y0} ${x1 - cx} ${y1} ${x1} ${y1}`;
            }
            const color = this.cfg.color || 'km-slot-1';
            if (this.cfg.area !== false) {
                el('path', { d: `${d}L${coords.at(-1)[0]} ${pad.top + plotH}L${coords[0][0]} ${pad.top + plotH}Z`, class: `km-chart-area ${color}` }, svg);
            }
            el('path', { d, class: `km-chart-line ${color}`, fill: 'none' }, svg);
            // Üzerine gelince: dikey kılavuz + nokta + ipucu (en yakın nokta).
            const guide = el('line', { y1: pad.top, y2: pad.top + plotH, class: 'km-chart-guide', visibility: 'hidden' }, svg);
            const dot = el('circle', { r: 4, class: `km-chart-dot ${color}`, visibility: 'hidden' }, svg);
            const hit = el('rect', { x: 0, y: 0, width, height: h, fill: 'transparent', class: 'km-chart-hit' }, svg);
            const move = (event) => {
                const box = svg.getBoundingClientRect();
                const px = ((event.clientX - box.left) / box.width) * width;
                let i = 0;
                for (let k = 1; k < coords.length; k++) if (Math.abs(coords[k][0] - px) < Math.abs(coords[i][0] - px)) i = k;
                guide.setAttribute('x1', coords[i][0]);
                guide.setAttribute('x2', coords[i][0]);
                dot.setAttribute('cx', coords[i][0]);
                dot.setAttribute('cy', coords[i][1]);
                guide.setAttribute('visibility', 'visible');
                dot.setAttribute('visibility', 'visible');
                this.show({ clientX: box.left + (coords[i][0] / width) * box.width, clientY: box.top + (coords[i][1] / h) * box.height }, `${pts[i].label}: ${formatValue(pts[i].value, this.cfg.unit)}`);
            };
            hit.addEventListener('pointermove', move);
            hit.addEventListener('pointerleave', () => {
                guide.setAttribute('visibility', 'hidden');
                dot.setAttribute('visibility', 'hidden');
                this.hide();
            });
        },
    };
}
