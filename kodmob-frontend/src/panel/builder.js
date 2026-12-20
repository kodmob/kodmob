/**
 * Sayfa düzenleyici (/panel/sayfa-duzenleyici; docs/done-onyuz-raporu.md §4). Sitenin gerçek sayfası çerçevede
 * (builder/stage.js); solda katmanlar ve blok kitaplığı, sağda seçili bloğun alanları.
 *
 * - Her değişiklik bölgenin taslağına kendiliğinden kaydedilir (PUT /admin/layouts/{bölge}); ziyaretçi yalnızca
 *   "Yayınla" sonrasını görür. Taslak bekleyen bölge sayısı yayın düğmesinde.
 * - Değişen blok sunucuda çizilir (POST /admin/layouts/render) ve yalnızca o blok çerçevede değişir.
 * - Sürükle-bırak (builder/drag.js): kitaplıktan ya da katmanlardan sayfaya / katmanlara.
 * - Kısayollar: Ctrl+Z / Ctrl+Y, Delete, Ctrl+D çoğalt, Alt+↑/↓ taşı, Ctrl+C / Ctrl+V (sayfalar arası da),
 *   Ctrl+S taslağı hemen kaydet, Esc seçimi bırak. Yazıya çift tık: yerinde düzenleme.
 * - Jarvis: seçili bloğu isteğe göre yaz, diğer dillere çevir; sayfaya bölüm öner (BlockAssist).
 *
 * Burada durum, sayfa / çerçeve, değişiklik akışı ve kısayollar; parçalar builder/'da: actions (blok işlemleri,
 * kitaplık, sürükle-bırak), fields (sağ panel, yerinde düzenleme), publish (yayın, eski haller, yeni sayfa), jarvis.
 * Parçalar aynı bileşenin yöntemleridir (`this`); çerçeve, zamanlayıcılar ve geçmiş `ctx`'te paylaşılır.
 */
import { api } from './api.js';
import { href, replaceUrl, navigate } from './routes.js';
import { toast } from '../ui/toast.js';
import { createStage } from './builder/stage.js';
import * as M from './builder/model.js';
import { actionsPart } from './builder/actions.js';
import { fieldsPart } from './builder/fields.js';
import { publishPart } from './builder/publish.js';
import { jarvisPart } from './builder/jarvis.js';
import { fmt } from '../domain/format.js';
import { t } from '../shell/i18n.js';

const DEVICES = [
    { key: 'desktop', label: t('builder.desktop'), icon: 'monitor', width: 0 },
    { key: 'tablet', label: t('builder.tablet'), icon: 'smartphone', width: 820 },
    { key: 'mobile', label: t('builder.phone'), icon: 'smartphone', width: 390 },
];

/** Jarvis'in hazır istekleri (seçili blok). */
const PROMPTS = [t('builder.prompt.shorter'), t('builder.prompt.friendlier'), t('builder.prompt.corporate'), t('builder.prompt.sales')];

const SAVE_DELAY = 700;
const RENDER_DELAY = 160;

const px = (n) => `${Math.round(n)}px`;

/** Parçaları tek bileşende birleştirir; getter'lar korunur (`...` onları o anki değere çevirirdi). */
function compose(...parts) {
    return parts.reduce((all, part) => Object.defineProperties(all, Object.getOwnPropertyDescriptors(part)), {});
}

export function kmBuilder() {
    // Alpine'ın reaktif vekili dışında: çerçeve, zamanlayıcılar, geçmiş.
    const ctx = {
        stage: null,
        timers: {},
        renders: {},
        history: M.createHistory(),
        lastEdit: { key: '', at: 0 },
        token: { value: '', expires: 0 },
        scrollKeep: null,
    };

    const core = {
        // init / destroy'da atananlar burada tanımlı olmalı: Alpine bileşende olmayan özelliği en dıştaki bileşene
        // (panel) yazar; ör. kapanan görünümün `destroyed`'ı sonraki görünüme geçerdi.
        _resize: null,
        _key: null,
        _unload: null,
        destroyed: false,
        devices: DEVICES,
        prompts: PROMPTS,
        loading: true,
        built: true,
        defs: {},
        categories: {},
        icons: [],
        pages: [],
        zones: {},
        locales: [],
        defaultLocale: 'tr',
        aiOn: false,
        /** Panelin bloklarının görünürlüğü için roller: [{ key, label }]. */
        roles: [],
        /** Bloklardaki görsellerin küçük resmi: kimlik → adres. */
        media: {},
        layout: {},
        pageName: '',
        locale: '',
        device: 'desktop',
        mode: 'edit',
        selected: null,
        hover: null,
        insertAt: null,
        tab: 'layers',
        query: '',
        category: 'all',
        pending: {},
        saving: 0,
        savedAt: null,
        frameReady: false,
        frameNote: '',
        boxes: { hover: null, selected: null, insert: null, drop: null, zones: [] },
        layerDrop: null,
        dragging: false,
        canUndo: false,
        canRedo: false,
        pagePicker: false,
        pageQuery: '',
        /** Yeni blok sayfası penceresi (Blok sayfaları; kodmob-core Site/Pages/PageType). */
        newPage: { open: false, title: '', slug: '', busy: false, errors: {} },
        publishing: false,
        menu: false,
        revisions: { open: false, zone: '', items: [], loading: false },
        ai: { busy: false, prompt: '', translating: false, suggest: false, brief: '', suggesting: false },
        leftOpen: false,
        rightOpen: false,
        /** Alan formunu yeniden kurar (geri al, Jarvis, eski hal: zengin metin değeri yalnızca açılışta okur). */
        rev: 0,
        fit: { scale: 1, width: 0 },

        async init() {
            const query = new URLSearchParams(window.location.search);
            try {
                const data = await api.layouts();
                this.built = data.built;
                this.defs = data.blocks || {};
                this.categories = data.categories || {};
                this.icons = data.icons || [];
                this.pages = data.pages || [];
                this.zones = data.zones || {};
                this.locales = data.locales || [];
                this.defaultLocale = data.defaultLocale || this.locales[0] || 'tr';
                this.aiOn = !!data.ai;
                this.roles = data.roles || [];
                this.media = data.media || {};
                this.layout = Object.fromEntries(Object.entries(this.zones).map(([key, zone]) => [key, M.workingCopy(zone)]));
                const wanted = query.get('sayfa');
                const choosable = this.pages.filter((p) => !p.records);
                this.pageName = choosable.some((p) => p.name === wanted) ? wanted : choosable.find((p) => p.name === 'home')?.name || choosable[0]?.name || '';
                const lang = query.get('dil');
                this.locale = this.locales.includes(lang) ? lang : this.defaultLocale;
            } catch (error) {
                toast.error(error);
            } finally {
                this.loading = false;
            }
            // Veri gelmeden ekrandan çıkıldıysa (Panele dön) açılış sürmez.
            if (this.destroyed || !this.pageName) return;

            ctx.stage = createStage({
                onReady: () => {
                    if (this.destroyed) return;
                    this.frameReady = true;
                    if (ctx.scrollKeep !== null) {
                        ctx.stage.scrollTo(ctx.scrollKeep);
                        ctx.scrollKeep = null;
                    }
                    this.overlay();
                },
                onLayout: () => this.overlay(),
                onSelect: (hit) => this.select(hit),
                onHover: (hit) => {
                    this.hover = hit;
                    this.overlay();
                },
                onInlineStart: (hit) => this.inline(hit),
                onNavigate: (path, hash) => this.followLink(path, hash),
                onKey: (event) => this.key(event),
            });
            this.$nextTick(() => {
                if (this.destroyed || !this.$refs.frame) return;
                ctx.stage.mount(this.$refs.frame);
                this.resize();
                this.openPage();
            });
            this._resize = () => this.resize();
            this._key = (event) => this.key(event);
            this._unload = (event) => {
                if (this.pendingCount) {
                    this.flush();
                    event.preventDefault();
                }
            };
            window.addEventListener('resize', this._resize);
            window.addEventListener('keydown', this._key);
            window.addEventListener('beforeunload', this._unload);
            // İşlev biçimi: görünüm kaldırılırken çalışan bir hesap `device is not defined` atmasın.
            this.$watch(() => this.device, () => !this.destroyed && this.$nextTick(() => this.resize()));
        },

        destroy() {
            this.destroyed = true;
            window.removeEventListener('resize', this._resize);
            window.removeEventListener('keydown', this._key);
            window.removeEventListener('beforeunload', this._unload);
            this.flush();
            this.$store.panel.dirty = false;
        },

        // ------------------------------------------------------------ sayfa ve çerçeve
        get page() {
            return this.pages.find((p) => p.name === this.pageName) || null;
        },

        get pageZones() {
            return (this.page?.zones || []).filter((key) => this.zones[key]);
        },

        /** Seçicideki sayfalar: blok sayfasının şablonu (`records`) değil, kayıtları (`record`) listelenir. */
        get filteredPages() {
            const q = this.pageQuery.trim().toLocaleLowerCase('tr');
            return this.pages.filter((p) => !p.records && (!q || p.label.toLocaleLowerCase('tr').includes(q) || p.name.toLowerCase().includes(q)));
        },

        get sitePages() {
            return this.filteredPages.filter((p) => !p.record);
        },

        get blockPages() {
            return this.filteredPages.filter((p) => p.record);
        },

        /** Blok sayfası açılabiliyor mu (derlemede şablonu var). */
        get canCreatePages() {
            return this.pages.some((p) => p.records);
        },

        /** Açık sayfa taslaktaki bir blok sayfası mı (Yayınla onu da yayına alır). */
        get pageIsDraft() {
            return this.page?.record?.status === 'draft';
        },

        /** Sayfanın bu dildeki adresi; kayıt şablonunda yayındaki son kayıt. */
        pageUrl(page = this.page, locale = this.locale) {
            if (!page) return '';
            return page.dynamic ? page.samples?.[locale] || '' : page.paths?.[locale] || '';
        },

        pageHasDraft(page) {
            return (page.zones || []).some((key) => this.zones[key]?.draft || this.pending[key]);
        },

        async previewKey() {
            if (!ctx.token.value || ctx.token.expires * 1000 - Date.now() < 5 * 60 * 1000) {
                const res = await api.previewToken();
                ctx.token = { value: res.token, expires: res.expires };
            }
            return ctx.token.value;
        },

        async openPage({ keepScroll = false } = {}) {
            this.selected = null;
            this.hover = null;
            this.insertAt = null;
            this.frameReady = false;
            this.overlay();
            replaceUrl(href('builder', {}, { sayfa: this.pageName, ...(this.locale !== this.defaultLocale ? { dil: this.locale } : {}) }));
            const url = this.pageUrl();
            if (!url) {
                this.frameNote = this.page?.dynamic
                    ? t('builder.note.noRecord')
                    : this.page?.record
                      ? t('builder.note.noTitle')
                      : t('builder.note.missing');
                return;
            }
            this.frameNote = '';
            ctx.scrollKeep = keepScroll && ctx.stage.ready ? ctx.stage.scrollY() : null;
            try {
                const key = await this.previewKey();
                ctx.stage.load(`${url}${url.includes('?') ? '&' : '?'}km-preview=${key}`);
            } catch (error) {
                toast.error(error);
            }
        },

        async choosePage(name) {
            this.pagePicker = false;
            this.pageQuery = '';
            if (name === this.pageName) return;
            await this.flush();
            this.pageName = name;
            this.openPage();
        },

        setLocale(code) {
            if (code === this.locale) return;
            this.locale = code;
            this.openPage({ keepScroll: true });
        },

        /** Gezinme kipinde sitedeki bağlantı: o sayfa düzenleyicide açılır (yoksa yeni sekmede). */
        followLink(path, hash) {
            const page = this.pages.find((p) => !p.dynamic && !p.records && Object.entries(p.paths || {}).some(([, v]) => v === path));
            if (page) {
                const locale = Object.entries(page.paths).find(([, v]) => v === path)[0];
                this.locale = locale;
                this.choosePage(page.name);
                return;
            }
            window.open(path + (hash || ''), '_blank', 'noopener');
        },

        setMode(mode) {
            this.mode = mode;
            ctx.stage?.setMode(mode);
            if (mode !== 'edit') this.selected = null;
            this.overlay();
        },

        /** Cihaz genişliği: çerçeve sahneye sığmazsa küçültülür. */
        resize() {
            const box = this.$refs.viewport;
            if (!box) return;
            const device = DEVICES.find((d) => d.key === this.device);
            const available = box.clientWidth - (device.width ? 48 : 0);
            const width = device.width || box.clientWidth;
            const scale = device.width && width > available ? available / width : 1;
            this.fit = { scale, width };
            ctx.stage?.setScale(scale);
        },

        get deviceStyle() {
            const { scale, width } = this.fit;
            if (this.device === 'desktop') return { width: '100%', height: '100%' };
            return { width: px(width), height: `${100 / scale}%`, transform: scale < 1 ? `scale(${scale})` : 'none' };
        },

        // ------------------------------------------------------------ katman (çerçeveler, araç çubuğu)
        overlay() {
            const container = this.$refs.stage;
            if (!ctx.stage || !container || !this.frameReady || this.mode !== 'edit') {
                this.boxes = { hover: null, selected: null, insert: null, drop: this.boxes.drop, zones: [] };
                return;
            }
            const sel = this.selected;
            const hov = this.hover && !(sel && sel.zone === this.hover.zone && sel.id === this.hover.id) ? this.hover : null;
            this.boxes = {
                hover: hov ? ctx.stage.blockRect(hov.zone, hov.id, container) : null,
                selected: sel ? ctx.stage.blockRect(sel.zone, sel.id, container) : null,
                insert: this.insertAt ? this.insertLine(this.insertAt, container) : null,
                drop: this.boxes.drop,
                zones: this.pageZones.map((key) => ({ key, label: this.zoneLabel(key), empty: !(this.layout[key] || []).length, rect: ctx.stage.zoneRect(key, container) })).filter((z) => z.rect),
            };
        },

        insertLine({ zone, index }, container) {
            const blocks = this.layout[zone] || [];
            const zr = ctx.stage.zoneRect(zone, container);
            if (!zr) return null;
            const at = blocks[index] ? ctx.stage.blockRect(zone, blocks[index].id, container) : blocks.length ? ctx.stage.blockRect(zone, blocks[blocks.length - 1].id, container) : null;
            const top = blocks[index] && at ? at.top : at ? at.top + at.height : zr.top + zr.height / 2;
            return { top, left: zr.left, width: zr.width };
        },

        box(rect, extra = {}) {
            return rect ? { top: px(rect.top), left: px(rect.left), width: px(rect.width), height: px(rect.height), ...extra } : { display: 'none' };
        },

        line(rect) {
            return rect ? { top: px(rect.top - 2), left: px(rect.left + 8), width: px(Math.max(0, rect.width - 16)) } : { display: 'none' };
        },

        /** Seçili bloğun araç çubuğu: kutunun üstünde; sayfanın en üstündeyse içinde. */
        get toolbarStyle() {
            const r = this.boxes.selected;
            if (!r) return { display: 'none' };
            return { top: px(r.top < 44 ? r.top + 8 : r.top - 40), left: px(Math.max(8, r.left + r.width - 8)) };
        },

        // ------------------------------------------------------------ bloklar
        blocksOf(zone) {
            return this.layout[zone] || [];
        },

        def(type) {
            return this.defs[type] || null;
        },

        zoneLabel(key) {
            return M.zoneLabel(key, this.zones[key], this.page);
        },

        isGlobal: M.isGlobal,

        label(block) {
            return this.def(block.type)?.label || block.type;
        },

        summary(block) {
            return M.summary(block, this.def(block.type), this.locale, this.defaultLocale);
        },

        isSelected(zone, id) {
            return this.selected?.zone === zone && this.selected?.id === id;
        },

        get selectedBlock() {
            return this.selected ? this.blocksOf(this.selected.zone).find((b) => b.id === this.selected.id) || null : null;
        },

        get selectedDef() {
            return this.selectedBlock ? this.def(this.selectedBlock.type) : null;
        },

        select(hit) {
            ctx.stage?.endInline(true);
            this.selected = hit && this.blocksOf(hit.zone).some((b) => b.id === hit.id) ? hit : null;
            this.insertAt = null;
            if (this.selected) {
                this.rightOpen = true;
                ctx.stage?.reveal(hit.zone, hit.id);
            }
            this.overlay();
        },

        /** Bölgedeki bloğu değiştirir (değişmez nesne; Alpine görsün). */
        replace(zone, block) {
            this.layout[zone] = this.blocksOf(zone).map((b) => (b.id === block.id ? block : b));
        },

        // ------------------------------------------------------------ değişiklik akışı
        snapshot() {
            return M.deepClone(this.layout);
        },

        /** Geri al noktası; aynı alana art arda yazmak tek adımdır. */
        remember(key = '') {
            const now = Date.now();
            if (key && key === ctx.lastEdit.key && now - ctx.lastEdit.at < 1200) {
                ctx.lastEdit.at = now;
                return;
            }
            ctx.lastEdit = { key, at: now };
            ctx.history.push(this.snapshot());
            this.canUndo = true;
            this.canRedo = false;
        },

        queueSave(zone) {
            this.pending = { ...this.pending, [zone]: true };
            this.$store.panel.dirty = true;
            clearTimeout(ctx.timers[zone]);
            ctx.timers[zone] = setTimeout(() => this.save(zone), SAVE_DELAY);
        },

        async save(zone) {
            clearTimeout(ctx.timers[zone]);
            const sent = JSON.stringify(this.blocksOf(zone));
            this.saving++;
            try {
                const res = await api.saveLayout(zone, this.blocksOf(zone));
                this.zones[zone] = { ...this.zones[zone], draft: res.draft, draftAt: res.draftAt, draftBy: res.draftBy };
                // Kayıt sırasında yeni değişiklik yoksa sunucunun temizlediği hal alınır.
                if (JSON.stringify(this.blocksOf(zone)) === sent) {
                    this.layout[zone] = res.draft.map(M.normalizeBlock);
                    const { [zone]: _, ...rest } = this.pending;
                    this.pending = rest;
                }
                this.savedAt = new Date();
            } catch (error) {
                toast.error(error);
            } finally {
                this.saving--;
                this.$store.panel.dirty = this.pendingCount > 0;
            }
        },

        /** Bekleyen taslakları hemen yazar (sayfa değişimi, yayın, çıkış). */
        async flush() {
            await Promise.all(Object.keys(this.pending).map((zone) => this.save(zone)));
        },

        get pendingCount() {
            return Object.keys(this.pending).length;
        },

        /** Yayında olmayan değişikliği olan bölgeler (sunucudaki taslak ya da kaydı bekleyen). */
        get draftZones() {
            return Object.keys(this.zones).filter((key) => this.zones[key].draft || this.pending[key]);
        },

        get status() {
            if (this.saving || this.pendingCount) return t('ui.saving');
            if (this.draftZones.length) return t('builder.status.draftSaved');
            if (this.pageIsDraft) return t('builder.status.pageDraft');
            return t('editor.live');
        },

        /** Yayınla düğmesinin sayısı: taslak bölgeler (+ taslaktaki blok sayfası). */
        get publishCount() {
            return this.draftZones.length + (this.pageIsDraft ? 1 : 0);
        },

        // ------------------------------------------------------------ önizlemeyi güncelleme
        /** Tek blok (alan değişti): kısa beklemeyle, yalnızca son istek uygulanır. */
        renderBlock(zone, id, { now = false } = {}) {
            const key = `${zone}:${id}`;
            clearTimeout(ctx.renders[key]?.timer);
            const run = async () => {
                const block = this.blocksOf(zone).find((b) => b.id === id);
                if (!block || !ctx.stage) return;
                const seq = (ctx.renders[key]?.seq || 0) + 1;
                ctx.renders[key] = { seq };
                try {
                    const res = await api.renderBlocks({ block, locale: this.locale });
                    if (ctx.renders[key]?.seq === seq) {
                        ctx.stage.replaceBlock(zone, id, res.html);
                        this.overlay();
                    }
                } catch (error) {
                    toast.error(error);
                }
            };
            if (now) run();
            else ctx.renders[key] = { ...(ctx.renders[key] || {}), timer: setTimeout(run, RENDER_DELAY) };
        },

        /** Bölgenin tamamı (geri al, yapıştır, eski hal, Jarvis önerisi). */
        async renderZone(zone) {
            if (!ctx.stage?.hasZone(zone)) return;
            try {
                const res = await api.renderBlocks({ blocks: this.blocksOf(zone), locale: this.locale });
                ctx.stage.replaceZone(zone, res.items);
                this.overlay();
            } catch (error) {
                toast.error(error);
            }
        },

        /** Bloğun veri ihtiyacı (ör. Son yazılar → posts) sayfada yoksa çerçeve taslakla yeniden açılır. */
        async needsReload(def) {
            if (!def?.needs?.length) return false;
            await this.flush();
            this.openPage({ keepScroll: true });
            return true;
        },

        // ------------------------------------------------------------ kısayollar
        key(event) {
            const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(event.target?.tagName) || event.target?.isContentEditable;
            const mod = event.ctrlKey || event.metaKey;
            const k = event.key.toLowerCase();
            if (mod && k === 's') {
                event.preventDefault();
                this.flush().then(() => toast.success(t('builder.draftSaved')));
                return;
            }
            if (typing) return;
            if (mod && k === 'z' && !event.shiftKey) {
                event.preventDefault();
                this.undo();
            } else if (mod && (k === 'y' || (k === 'z' && event.shiftKey))) {
                event.preventDefault();
                this.redo();
            } else if (mod && k === 'd' && this.selected) {
                event.preventDefault();
                this.duplicate();
            } else if (mod && k === 'c' && this.selected) {
                this.copy();
            } else if (mod && k === 'v') {
                event.preventDefault();
                this.paste();
            } else if ((k === 'delete' || k === 'backspace') && this.selected) {
                event.preventDefault();
                this.remove();
            } else if (event.altKey && (k === 'arrowup' || k === 'arrowdown') && this.selected) {
                event.preventDefault();
                this.move(k === 'arrowup' ? -1 : 1);
            } else if (k === 'escape') {
                this.insertAt = null;
                this.pagePicker = false;
                this.select(null);
            }
        },

        hoverLabel() {
            const block = this.hover && this.blocksOf(this.hover.zone).find((b) => b.id === this.hover.id);
            return block ? this.label(block) : '';
        },

        when(iso) {
            return fmt.dateTime(iso);
        },

        /** Sayfalar listesine (düzenleyici oradan açılır; yetkisi km_edit_layout'u kapsar). */
        backToPanel() {
            navigate(href('sitePages'));
        },

        siteUrl() {
            return this.pageUrl() || '/';
        },
    };
    return compose(core, actionsPart(ctx), fieldsPart(ctx), publishPart(ctx), jarvisPart());
}
