/**
 * Genel bakış: "Sıradaki adımlar" (siteyi yayına hazırlarken sırayla; kodmob-core Core\Setup\Onboarding, adımlar
 * gerçek veriden işaretlenir) ve kartlar (widget; kodmob-core Core\Dashboard\Widgets: modüllerin `widgets()`'ı).
 * Kişi kartları sürükler ya da oklarla sıralar, boyutunu (küçük / orta / geniş) seçer, gizler; düzen sunucuda kişiye
 * saklanır (`/me/dashboard`), "Varsayılana dön" siler. Kart türleri: `kpi` (tek sayı, değişim, ilerleme; üst şerit),
 * `stats` (sayılar), `list` (satırlar), `shortcuts` (içerik türleri), `chart` (kmChart), `checklist` (işaretlenir:
 * `toggle`), `agenda` (tarih kutulu), `approvals` (onayla / geri gönder), `draft` (hızlı taslak), `jarvis`, `modules`,
 * `custom` (anahtarına özel şablon). Adımlar bitince kart kısalır; "Gizle" bu tarayıcıda, projeye göre hatırlanır.
 *
 * İki yüzeyde (6.0, 4e, K87): yönetimde sistemin özeti (`kmOverview`), app'te içerik ve iş kartları
 * (`kmOverview({ surface: 'app' })`; adımlar ve sayfa özeti yalnızca yönetimde). Adresler ortak kabuktan (shell/nav.js).
 * Kartların şablonu pages/panel/_overview-widgets.njk.
 *
 * App'in Genel bakış'ı sayfa düzenleyicide yayınlanmışsa (1.6; kodmob-core Site\Blocks\PanelZones) yanıtta `zone`:
 * bloklar sunucudan HTML olarak gelir ve bölgeye (`data-km-zone`) olduğu gibi yazılır (düzenleyicinin çerçevesi
 * blokları doğrudan değiştirir; Alpine'ın listesi değil). İçerik bloğu `x-ignore`; veri bloğu boş kaptır
 * (`data-km-widget`), kartı buradaki şablondan (`x-ref="widgetTpl"`) doldurulur. Düzenleyicinin çerçevesinde
 * (`?km-preview=`) taslak gelir; değişen blok `km:blocks` olayıyla yeniden doldurulur. Kişi bu düzende kart düzenlemez.
 */
import { api } from './api.js';
import { TYPES } from './content-types.js';
import { relative } from './content-meta.js';
import { hasRoute, href, navigate } from '../shell/nav.js';
import { http } from '../services/http.js';
import { toast } from '../ui/toast.js';
import { storage } from '../services/storage.js';
import { t } from '../shell/i18n.js';

const HIDDEN = 'km_steps_hidden';

/** Sayfa düzenleyicinin çerçevesindeki önizleme anahtarı (`?km-preview=`; kodmob-core Site\Blocks\PreviewToken). */
const previewKey = () => new URLSearchParams(window.location.search).get('km-preview') || '';

export const SIZES = [
    { key: 'sm', label: t('overview.size.sm') },
    { key: 'md', label: t('overview.size.md') },
    { key: 'lg', label: t('overview.size.lg') },
];

/** Satır ve sayı rozetinin tonu → rozet sınıfı. */
const BADGE = { success: 'badge-success', warning: 'badge-warning', danger: 'badge-danger', neutral: 'badge-neutral', primary: 'badge-primary', info: 'badge-primary' };

export function kmOverview({ surface = 'manage' } = {}) {
    return {
        surface,
        loading: true,
        data: null,
        relative,
        api,
        stepsHidden: false,
        sizes: SIZES,
        widgets: [],
        layout: [],
        custom: false,
        widgetsLoading: true,
        editing: false,
        dragging: null,
        over: null,
        saveTimer: null,
        /** Yayınlanmış bölge (app'in Genel bakış'ı): { key, blocks: [{ id, type, widget, html }] }; yoksa null. */
        zone: null,
        _blocks: null,

        async init() {
            this.stepsHidden = (storage.getJSON(HIDDEN, []) || []).includes(this.projectKey);
            this.loadWidgets();
            // Düzenleyicinin çerçevesinde değişen bloklar (eklenen, değişen veri bloğu): kartı yeniden doldur.
            this._blocks = (event) => this.zone && this.hydrate(event.detail?.root);
            document.addEventListener('km:blocks', this._blocks);
            // Sayfa özeti ve sıradaki adımlar yönetimin (sistemin özeti).
            if (surface !== 'manage') {
                this.loading = false;
                return;
            }
            try {
                this.data = await api.overview();
            } catch (error) {
                toast.error(error);
            } finally {
                this.loading = false;
            }
        },

        destroy() {
            document.removeEventListener('km:blocks', this._blocks);
        },

        async loadWidgets() {
            try {
                this.apply(await api.dashboard(surface, previewKey()));
            } catch (error) {
                toast.error(error);
            } finally {
                this.widgetsLoading = false;
            }
        },

        apply(res) {
            this.widgets = res.widgets || [];
            this.layout = res.layout || [];
            this.custom = !!res.custom;
            this.zone = res.zone || null;
            if (this.zone) this.$nextTick(() => this.renderZone());
        },

        // ------------------------------------------------------------ bölge (app'in Genel bakış'ı)
        /** Bölgenin blokları sunucunun HTML'iyle; veri blokları kartla doldurulur. */
        renderZone() {
            const el = this.$refs.zone;
            if (!el || !this.zone) return;
            el.innerHTML = this.zone.blocks.map((b) => b.html).join('');
            this.hydrate(el);
        },

        /** Boş veri bloklarına kartın şablonu (Alpine kendiliğinden başlatır; kart `widgetFor` ile verisini bulur). */
        hydrate(root) {
            const tpl = this.$refs.widgetTpl;
            if (!root || !tpl) return;
            const holders = root.matches?.('[data-km-widget]') ? [root] : [...(root.querySelectorAll?.('[data-km-widget]') || [])];
            for (const holder of holders) {
                if (!holder.firstElementChild) holder.append(tpl.content.firstElementChild.cloneNode(true));
            }
        },

        /** Veri bloğunun kartı (x-for için tek elemanlı liste; kart yoksa boş). */
        widgetFor(key) {
            return this.widgets.filter((w) => w.key === key);
        },

        /** Bölgeyi sayfa düzenleyicide açan adres (yetkisi olana). */
        get zoneEditUrl() {
            return `${(document.body.dataset.manage || '/').replace(/\/?$/, '/')}sayfa-duzenleyici?sayfa=app-overview`;
        },

        /** Düzende görünen kartlar, sırasıyla (tanım + boyut). */
        get shown() {
            const byKey = Object.fromEntries(this.widgets.map((w) => [w.key, w]));
            return this.layout.filter((l) => !l.hidden && byKey[l.key]).map((l) => ({ ...byKey[l.key], size: l.size }));
        },

        /** Sayı kartları (kpi) üstte kendi şeridinde; diğerleri ızgarada. Sıra ve gizleme ikisinde de aynı düzenden. */
        get kpis() {
            return this.shown.filter((w) => w.type === 'kpi');
        },

        get cards() {
            return this.shown.filter((w) => w.type !== 'kpi');
        },

        get hiddenWidgets() {
            const hidden = new Set(this.layout.filter((l) => l.hidden).map((l) => l.key));
            return this.widgets.filter((w) => hidden.has(w.key));
        },

        // ------------------------------------------------------------ düzenleme
        setSize(key, size) {
            this.layout = this.layout.map((l) => (l.key === key ? { ...l, size } : l));
            this.save();
        },

        hide(key) {
            this.layout = this.layout.map((l) => (l.key === key ? { ...l, hidden: true } : l));
            this.save();
        },

        show(key) {
            const item = this.layout.find((l) => l.key === key);
            this.layout = [...this.layout.filter((l) => l.key !== key), { ...item, hidden: false }];
            // Gizliyken verisi hesaplanmadı: kaydedince sunucu getirir.
            this.save(true);
        },

        /** Görünen kartlar arasında bir adım öne / arkaya. */
        move(key, step) {
            const visible = this.layout.filter((l) => !l.hidden).map((l) => l.key);
            const from = visible.indexOf(key);
            const to = from + step;
            if (from < 0 || to < 0 || to >= visible.length) return;
            this.reorder(key, visible[to]);
        },

        /** `key` kartını `target`'ın yerine taşır (sürükle-bırak ve oklar). */
        reorder(key, target) {
            if (!key || key === target) return;
            const list = [...this.layout];
            const item = list.splice(list.findIndex((l) => l.key === key), 1)[0];
            const at = list.findIndex((l) => l.key === target);
            const fromBefore = this.layout.findIndex((l) => l.key === key) < this.layout.findIndex((l) => l.key === target);
            list.splice(fromBefore ? at + 1 : at, 0, item);
            this.layout = list;
            this.save();
        },

        dragStart(key, event) {
            this.dragging = key;
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', key);
        },

        drop(target) {
            this.reorder(this.dragging, target);
            this.dragging = null;
            this.over = null;
        },

        /** Kaydeder (kısa gecikmeyle; art arda değişiklik tek istek). `now`: hemen (gizli kart açıldı, veri gerek). */
        save(now = false) {
            clearTimeout(this.saveTimer);
            const run = async () => {
                try {
                    this.apply(await api.dashboardSave({ items: this.layout }, surface));
                } catch (error) {
                    toast.error(error);
                }
            };
            if (now) run();
            else this.saveTimer = setTimeout(run, 400);
        },

        async reset() {
            clearTimeout(this.saveTimer);
            try {
                this.apply(await api.dashboardReset(surface));
                toast.success(t('overview.reset'));
            } catch (error) {
                toast.error(error);
            }
        },

        // ------------------------------------------------------------ kart içeriği
        link(item) {
            if (item.url) return item.url;
            return item.route ? href(item.route, item.params || {}) : null;
        },

        badgeClass(badge) {
            return BADGE[badge?.[1]] || 'badge-neutral';
        },

        when(time) {
            return time ? relative(String(time).replace(' ', 'T')) : '';
        },

        /** İçerik türünün paneldeki adı ve ikonu (kısayol, hızlı taslak). */
        typeMeta(name) {
            const t = TYPES[name] || {};
            return { label: t.label || name, icon: t.icon || 'layers', singular: t.singular || t.label || name };
        },

        /** Yaklaşan teslim kutusu: gün ve kısa ay; kalan gün metni. */
        agendaDate(date) {
            if (!date) return { day: '—', month: '' };
            const d = new Date(`${String(date).slice(0, 10)}T12:00:00`);
            return { day: d.getDate(), month: d.toLocaleDateString('tr-TR', { month: 'short' }).replace('.', '') };
        },

        agendaLeft(date) {
            if (!date) return '';
            const start = new Date();
            start.setHours(0, 0, 0, 0);
            const days = Math.round((new Date(`${String(date).slice(0, 10)}T00:00:00`) - start) / 86400000);
            if (days < 0) return t('overview.overdue', { count: -days });
            if (days === 0) return t('ui.today');
            if (days === 1) return t('ui.tomorrow');
            return t('overview.daysLeft', { count: days });
        },

        /** Görevlerim: işaretleyince tamamlanır (onay isteyen onaya düşer), kaldırınca yeniden açılır. */
        async toggleItem(w, item) {
            if (!item.toggle || item.pending) return;
            const on = !item.done;
            try {
                const res = await http.post(item.toggle.url, on ? item.toggle.on : item.toggle.off);
                item.done = res?.status === 'done';
                item.pending = res?.status === 'review';
                if (item.pending) toast.success(t('overview.sentForApproval'));
                this.$store.panel.refreshBadges?.();
            } catch (error) {
                toast.error(error);
            }
        },

        /** Onaylar kartı: onayla / geri gönder (geri göndermede not sorulur, sayfasında yazılır). */
        async decide(w, item, approve) {
            if (!approve) {
                navigate(this.link(item));
                return;
            }
            try {
                await http.post(item.approve, {});
                w.data.items = w.data.items.filter((i) => i !== item);
                toast.success(t('overview.approved'));
                this.$store.panel.refreshBadges?.();
            } catch (error) {
                toast.error(error);
            }
        },

        // Hızlı taslak: tür + başlık → düzenleyici taslak olarak açılır.
        draft: { type: '', title: '' },

        draftTypes(w) {
            return (w.data?.types || []).map((key) => ({ key, ...this.typeMeta(key) }));
        },

        startDraft(w) {
            const type = this.draft.type || w.data?.types?.[0];
            if (!type) return;
            navigate(href('editor', { type, id: 0 }, this.draft.title.trim() ? { baslik: this.draft.title.trim() } : {}));
        },

        /** Proje modülleri: menüdeki İçerik ve İş yönetimi sayfaları (kısayol), Araç Pazarı'na bağlantı. */
        get moduleLinks() {
            const sections = this.sections || [];
            return sections.filter((s) => ['content', 'work'].includes(s.key)).flatMap((s) => s.pages).filter((p) => !p.fullscreen).slice(0, 11);
        },

        /** İçerik ekle menüsü (selamlama bandı): yetkisi olan türler. */
        get addTypes() {
            return Object.entries(TYPES).filter(([, t]) => this.$store.session.can(t.can)).map(([key, t]) => ({ key, label: t.singular || t.label, icon: t.icon || 'layers' }));
        },

        /** Görevler modülü açık ve yetkili mi (Yeni görev düğmesi). */
        get canTasks() {
            return this.$store.session.can('km_use_tasks') && hasRoute('tasks');
        },

        newTaskHref() {
            return href('tasks', {}, { yeni: 1 });
        },

        /** İçerik türleri (üstteki "Yeni …" düğmesi için). */
        get types() {
            return Object.fromEntries(Object.entries(TYPES).filter(([key]) => !this.data || this.data.counts?.[key]));
        },

        /** Üstteki "Yeni …" düğmesi: projenin yetkisi olan ilk içerik türü (kodmob.com: proje); blog ayrı düğme. */
        get firstType() {
            const entry = Object.entries(TYPES).find(([key, t]) => key !== 'posts' && this.$store.session.can(t.can));
            return entry ? { key: entry[0], ...entry[1] } : null;
        },

        get projectKey() {
            return this.$store.session.me?.project?.key || 'main';
        },

        /** Sıradaki adımlar (yetkiye göre; sunucu verir). */
        get steps() {
            return this.data?.steps || [];
        },

        get stepsDone() {
            return this.steps.filter((s) => s.done).length;
        },

        /** Sıradaki iş: yapılmamış ilk adım. */
        get nextStep() {
            return this.steps.find((s) => !s.done) || null;
        },

        /** Adımın ekranı; ayar adımında alanın kendisine (`#ayar=`: sekmesi açılır, alan vurgulanır). */
        stepHref(step) {
            if (step.url) return step.url; // yönetimin dışındaki ekran (ör. paketin app sayfası; 1.5)
            const url = href(step.route, { ...step.params, ...(step.tab ? { tab: step.tab } : {}) });
            return step.anchor ? `${url}#ayar=${encodeURIComponent(step.anchor)}` : url;
        },

        toggleSteps(hidden) {
            const list = (storage.getJSON(HIDDEN, []) || []).filter((k) => k !== this.projectKey);
            storage.setJSON(HIDDEN, hidden ? [...list, this.projectKey] : list);
            this.stepsHidden = hidden;
        },

        get greeting() {
            const hour = new Date().getHours();
            const name = (this.$store.panel.user?.name || '').split(' ')[0];
            const hello = hour < 6 ? t('overview.greeting.night') : hour < 12 ? t('overview.greeting.morning') : hour < 18 ? t('overview.greeting.day') : t('overview.greeting.evening');
            return name ? t('overview.greetingNamed', { hello, name }) : hello;
        },
    };
}
