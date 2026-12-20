/**
 * App bileşen vitrini (/_ui/app/; tema motoru, docs/tema-motoru-raporu.md). Yalnızca geliştirme derlemesinde vardır
 * (vite/framework-routes.js → dev: true). App kabuğunun gerçek sınıflarıyla çizilir (sol menü, üst bar, bölüm
 * sekmeleri); tema (düzen, menü zemini, vurgu, açık / koyu) canlı değişir. Veriler örnektir (uydurma oda ve eczaneler),
 * sunucuya istek gitmez.
 */
import '@/shell/i18n-tr.js';
import { i18nPlugin } from '@/shell/i18n.js';
import { applyStoredTheme } from '@/ui/theme/theme.js';
import { ACCENTS, applyShellTheme, setShellTheme } from '@/ui/theme/shell-theme.js';
import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import '@/styles/panel/index.css';

import { createToastStore } from '@/stores/toast.js';
import { createSessionStore } from '@/stores/session.js';
import { registerUi } from '@/ui/index.js';
import { registerWorkUi } from '@/ui/work-ui.js';
import { kmGrid } from '@/ui/grid/grid.js';
import { localSource } from '@/ui/grid/local-source.js';
import { kmCalendar, isoDay } from '@/ui/calendar/calendar.js';
import { fmt } from '@/domain/format.js';

applyStoredTheme();
applyShellTheme();

// ------------------------------------------------------------------ örnek veri (uydurma)
const REGIONS = [{ key: 'kuzey', label: 'Kuzey' }, { key: 'guney', label: 'Güney' }];
const PHARMACIES = [
    { id: 1, name: 'Merkez Eczanesi', region: 'kuzey', color: '#2563EB' },
    { id: 2, name: 'Şifa Eczanesi', region: 'kuzey', color: '#16A34A' },
    { id: 3, name: 'Hayat Eczanesi', region: 'kuzey', color: '#EA580C' },
    { id: 4, name: 'Deniz Eczanesi', region: 'kuzey', color: '#9333EA' },
    { id: 5, name: 'Gül Eczanesi', region: 'guney', color: '#DB2777' },
    { id: 6, name: 'Yıldız Eczanesi', region: 'guney', color: '#0891B2' },
    { id: 7, name: 'Çınar Eczanesi', region: 'guney', color: '#CA8A04' },
    { id: 8, name: 'Lale Eczanesi', region: 'guney', color: '#475569' },
].map((p) => ({ ...p, phone: `0 (555) 000 00 ${String(p.id).padStart(2, '0')}` }));
const byId = new Map(PHARMACIES.map((p) => [p.id, p]));
const regionLabel = (key) => REGIONS.find((r) => r.key === key)?.label || key;

/** Tohumlu sözde rastgele (her açılışta aynı örnek). */
function seeded(seed) {
    let s = seed;
    return () => (s = (s * 1664525 + 1013904223) % 4294967296) / 4294967296;
}

/** 2026 başından 2027 ortasına her gün, her bölgeye bir nöbetçi (bir önceki günle aynı olmayan). */
function makeDuties() {
    const rand = seeded(42);
    const out = [];
    const last = {};
    for (let d = new Date(2026, 0, 1, 12); d <= new Date(2027, 5, 30, 12); d.setDate(d.getDate() + 1)) {
        const date = isoDay(d);
        for (const region of REGIONS) {
            const pool = PHARMACIES.filter((p) => p.region === region.key && p.id !== last[region.key]);
            const pick = pool[Math.floor(rand() * pool.length)];
            last[region.key] = pick.id;
            out.push({ id: `${date}:${region.key}`, date, region: region.key, pharmacyId: pick.id });
        }
    }
    return out;
}
const DUTIES = makeDuties();
const dutyOn = (date, region) => byId.get(DUTIES.find((d) => d.date === date && d.region === region)?.pharmacyId);

const RULES = [
    ['O', 'Özel günler boş bırakılsın (kurayla belirlenir)'], ['L', 'Hafta sonu bölge başına bir nöbetçi daha'],
    ['K', 'Cumartesi gündüz ve gece ayrı'], ['G', 'İki eczane aynı gün nöbetçi olmasın'],
    ['H', 'Eczane belirli tarihlerde nöbet tutmasın'], ['I', 'İki grup aynı gün nöbetçi olmasın'],
    ['J', 'Günün ilk eczanesinin eş ve yedek grupları'], ['A', 'Aynı hafta ikinci nöbet verilmesin'],
    ['M', 'Aynı ay ikinci nöbet verilmesin'], ['N', 'Dönem içinde nöbetleri dengele'],
    ['B', 'O gün en az nöbet tutanlar'], ['C', 'O mevsimde en az nöbet tutanlar'], ['D', 'O ayda en az nöbet tutanlar'],
    ['E', 'Hafta içi / hafta sonu en az nöbet tutanlar'], ['P', 'Aynı gün nöbetçiler birbirinden uzak olsun'],
    ['R', 'Aynı eczaneye birkaç gün içinde ikinci nöbet verilmesin'], ['S', 'En uzun süredir nöbet tutmayan seçilsin'],
];
const DEFAULT_ON = ['A', 'M', 'N', 'B', 'C', 'D', 'E'];

const MENU = [
    { key: 'tema', label: 'Tema motoru', icon: 'sliders', group: 'Kabuk' },
    { key: 'baslik', label: 'Sayfa başlığı', icon: 'layout', group: 'Kabuk' },
    { key: 'sekmeler', label: 'Sekmeler', icon: 'list', group: 'Kabuk' },
    { key: 'kartlar', label: 'Pano kartları', icon: 'grid', group: 'Kabuk' },
    { key: 'kusbakisi', label: 'Kuş bakışı', icon: 'activity', group: 'Veri' },
    { key: 'takvim', label: 'Yıl-ay takvimi', icon: 'calendar', group: 'Veri' },
    { key: 'tablo', label: 'Tablo', icon: 'database', group: 'Veri' },
    { key: 'kurallar', label: 'Kural listesi', icon: 'menu', group: 'Form ve akış' },
    { key: 'tekrar', label: 'Satır tekrarlayıcı', icon: 'plus', group: 'Form ve akış' },
    { key: 'gunluk', label: 'Günlük paneli', icon: 'code', group: 'Form ve akış' },
    { key: 'renk', label: 'Renk seçici', icon: 'pen-tool', group: 'Form ve akış' },
];

function uiApp() {
    const today = isoDay(new Date());
    const add = (n) => {
        const d = new Date();
        d.setDate(d.getDate() + n);
        return isoDay(d);
    };

    return {
        navOpen: false,
        active: 'tema',
        menu: MENU,
        fmt,
        regions: REGIONS,
        pharmacies: PHARMACIES,
        accents: Object.entries(ACCENTS).map(([key, hex]) => ({ key, hex })),
        theme: { layout: document.documentElement.dataset.layout, nav: document.documentElement.dataset.nav, accent: document.documentElement.dataset.accent, style: document.documentElement.dataset.style || 'default' },
        density: document.documentElement.dataset.density || 'comfortable',

        // Pano kartları: dün, bugün, yarın kim nöbetçi.
        spots: [['Dün kim nöbetçiydi?', add(-1)], ['Bugün kim nöbetçi?', today], ['Yarın kim nöbetçi?', add(1)]].map(([title, date]) => ({ title, date, list: REGIONS.map((r) => ({ region: r.label, pharmacy: dutyOn(date, r.key) })) })),

        // Kuş bakışı
        hmPharmacy: 1,
        hmYear: '2026',
        hmOwnColor: true,
        get heatmap() {
            const p = byId.get(Number(this.hmPharmacy));
            return {
                from: `${this.hmYear}-01-01`,
                to: `${this.hmYear}-12-31`,
                items: DUTIES.filter((d) => d.pharmacyId === p.id).map((d) => ({ date: d.date, value: 1, title: `${p.name} · ${regionLabel(d.region)}`, ...(this.hmOwnColor ? { color: p.color } : {}) })),
                levels: 1,
                legend: false,
                scroll: 'start',
            };
        },
        activity: (() => {
            const rand = seeded(7);
            const items = [];
            for (let d = new Date(); items.length < 371; d.setDate(d.getDate() - 1)) {
                const n = Math.floor(rand() * 10) - 2;
                if (n > 0) items.push({ date: isoDay(d), value: n });
            }
            return { items, tone: 'success', weekdays: 'odd', label: (c) => `${fmt.date(c.date)} · ${c.value} işlem` };
        })(),
        picked: null,

        // Yıl-ay takvimi
        calendar: {
            variant: 'dots',
            aside: 'months',
            panel: true,
            heading: (year, month) => `${new Date(year, month, 1).toLocaleDateString('tr-TR', { month: 'long' })} Nöbet Listesi`,
            source: async ({ from, to }) => DUTIES.filter((d) => d.date >= from && d.date <= to).map((d) => {
                const p = byId.get(d.pharmacyId);
                return { id: d.id, date: d.date, title: p.name, meta: `${regionLabel(d.region)} · ${p.phone}`, color: p.color };
            }),
        },

        // Tablo ("Excel listesi": tarih × bölge)
        grid: {
            id: 'ui-app-duties',
            source: (q) => localSource(Array.from({ length: 120 }, (_, i) => {
                const date = add(i);
                const row = { id: date, date, day: new Date(`${date}T12:00:00`).toLocaleDateString('tr-TR', { weekday: 'long' }), type: 'Tam gün' };
                REGIONS.forEach((r) => (row[r.key] = dutyOn(date, r.key)?.name || '—'));
                return row;
            }), { search: ['kuzey', 'guney', 'day'] })(q),
            pageSize: 10,
            sort: { key: 'date', order: 'asc' },
            exportName: 'nobet-listesi',
            printTitle: 'Nöbet listesi (örnek)',
            columns: [
                { key: 'date', label: 'Tarih', format: 'date', sortable: true, card: 'title' },
                ...REGIONS.map((r) => ({ key: r.key, label: r.label, strong: true, card: 'spec' })),
                { key: 'day', label: 'Gün', card: 'subtitle' },
                { key: 'type', label: 'Nöbet tipi', card: 'meta', hideBelow: 'md' },
            ],
            filters: [{ key: 'q', type: 'search', placeholder: 'Eczane ya da gün' }],
        },

        // Kural listesi, ayarları ve günlük
        rules: RULES.map(([key, label]) => ({ key, code: key, label, on: DEFAULT_ON.includes(key) })),
        pairs: [{ a: '1', b: '2' }],
        ranges: [{ pharmacy: '5', from: add(10), to: add(20) }],
        saturday: Object.fromEntries(REGIONS.map((r) => [r.key, 1])),
        running: false,

        // Renk
        color: '#EA580C',

        init() {
            // Menü, kaydırınca görünen bölümü işaretler.
            const observer = new IntersectionObserver((entries) => {
                const seen = entries.filter((e) => e.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)[0];
                if (seen) this.active = seen.target.id;
            }, { rootMargin: '-20% 0px -70% 0px' });
            MENU.forEach((m) => {
                const el = document.getElementById(m.key);
                if (el) observer.observe(el);
            });
        },

        isOn(key) {
            return this.rules.some((r) => r.key === key && r.on);
        },

        get ruleKeys() {
            return this.rules.filter((r) => r.on).map((r) => r.key).join(',');
        },

        setTheme(patch) {
            this.theme = setShellTheme(patch);
        },

        setDensity(value) {
            this.density = value;
            document.documentElement.dataset.density = value;
        },

        get themeSnippet() {
            const density = this.density === 'compact' ? ", density: 'compact'" : '';
            return `panel: { theme: { layout: '${this.theme.layout}', nav: '${this.theme.nav}', accent: '${this.theme.accent}', style: '${this.theme.style}' }${density} }`;
        },

        /** Günlük paneline örnek döngü kaydı yazar (motor gibi, adım adım). */
        runDemo() {
            if (this.running) return;
            this.running = true;
            const log = (lines) => document.dispatchEvent(new CustomEvent('log-push', { detail: { target: 'dongu', lines } }));
            document.dispatchEvent(new CustomEvent('log-clear', { detail: { target: 'dongu' } }));
            const time = () => new Date().toLocaleTimeString('tr-TR');
            log([{ text: `Döngü önizlemesi: ${fmt.date(add(1))}, 14 gün, kurallar ${this.ruleKeys || '—'}`, time: time() }, { text: 'Günler sıraya kondu: cumartesiler, pazarlar, hafta içi.', level: 'muted' }]);
            let i = 0;
            const timer = setInterval(() => {
                const date = add(1 + i);
                REGIONS.forEach((r) => {
                    const p = dutyOn(date, r.key);
                    log({ text: `${fmt.date(date)} ${r.label}: ${p.name} (B: gün sayısı en az)`, time: time() });
                });
                if (i === 6) log({ text: `${fmt.date(date)} Güney: aday kalmadı, A kuralı bırakıldı`, level: 'warn' });
                if (++i >= 14) {
                    clearInterval(timer);
                    log({ text: '28 nöbet yazıldı, 1 uyarı.', level: 'success', time: time() });
                    this.running = false;
                }
            }, 120);
        },

        toastDemo() {
            Alpine.store('toast').success('Kaydedildi (vitrin).');
        },
    };
}

Alpine.plugin(i18nPlugin);
Alpine.plugin(collapse);
Alpine.store('toast', createToastStore());
const session = createSessionStore();
// Sahte oturum: depoya yazılmaz (gerçek oturumu bozmasın).
session.me = { display_name: 'Vitrin', email: 'vitrin@kodmob.test', role: { slug: 'admin', label: 'Yönetici' }, capabilities: [], is_admin: true, menu: null };
Alpine.store('session', session);
Alpine.store('pulse', { topics: {}, version(topic) { return this.topics[topic] || 0; } });
registerUi(Alpine);
registerWorkUi(Alpine);
Alpine.data('kmGrid', kmGrid);
Alpine.data('kmCalendar', kmCalendar);
Alpine.data('uiApp', uiApp);
window.Alpine = Alpine;
Alpine.start();
