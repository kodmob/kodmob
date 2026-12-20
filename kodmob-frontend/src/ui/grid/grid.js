/**
 * km-grid (dfGrid): panelde ve sitede
 * aynı tablo: sunucu ya da bellek içi kaynak, sayfalama, sıralama, durum sekmeleri
 * (sayılarıyla), filtre paneli ve çipleri, "Seç" ile çoklu seçim ve Toplu İşlem menüsü,
 * genel Sil ve Silinenler, gruplama, sürükle-bırak sıralama, sütun seçimi, CSV, mobilde kart, canlı güncelleme; Görünüm
 * menüsünde kart görünümü, tümünü göster, tam ekran ve yazdır (grid-view.js).
 * Her özelliğin canlı örneği /_ui/ (site) ve /_ui/panel/ (panel) sayfalarındadır.
 *
 * Dosyalar: grid.js (çekirdek: kaynak, adres, sıralama, sayfa, durum, CSV), grid-filter-state.js (süzgeçler,
 * çipler), grid-cells.js (sütunlar, hücreler, kart), grid-rows.js (satır işlemleri, menü, Sil, seçim), grid-live.js (canlı
 * güncelleme, vurgu), grid-groups.js (gruplama), grid-reorder.js (sürükle-bırak sıralama), grid-view.js (kart görünümü, tümünü göster, tam ekran, yazdır),
 * grid-format.js (biçimleme, compose), grid-actions.js (satırdaki işlem düğmeleri), local-source.js (bellek içi kaynak),
 * grid.html, grid.css.
 *
 *     <div x-data="kmGrid(usersGrid)"
 *          @grid-open="openDetail($event.detail.row)"
 *          @grid-action="onAction($event.detail.action, $event.detail.row)"
 *          @grid-bulk="onBulk($event.detail.action, $event.detail.rows)">
 *       {% include "ui/grid/grid.html" %}
 *     </div>
 *
 * Yapılandırma (sayfa bileşeninde, ör. `usersGrid: { … }`):
 *   id          benzersiz ad (sütun tercihleri bununla saklanır)
 *   source      async (query) => { items, total, totals?, facets?, record_type? }  (kodmob-core ListResult)
 *               ya da bellek içi: localSource(rows, { search, facets, sums })   (ui/grid/local-source.js)
 *   columns     [{ key, label, sortable, sortKey, format, badge, badgeLabel, align, hideBelow, card, hidden,
 *                  cell, sub, chips, exportValue, export, filterBy, filterValue, strong, mono, muted, class, icon, thumb }]
 *               sub:    (row) => metin; hücrenin altında küçük açıklama satırı (kartta başlığın altında, iki satır)
 *               toggle: { on: (row) => bool, action?, locked?: (row) => bool | 'neden', text?: (row) => metin }
 *                       aç / kapa anahtarı (iOS); dokununca grid-action { action (varsayılan sütunun anahtarı), row }.
 *                       Anahtar kendiliğinden dönmez: sayfa işi yapıp tabloyu yeniler (grid-reload). Kartta işlemlerin
 *                       solunda
 *               chips:  (row) => [{ label, tone: 'success' | 'warning' | 'danger' | 'primary' | 'neutral' | 'muted', title }]
 *                       küçük etiketler (ör. dil rozetleri); CSV ve kartta etiketler metin olur
 *               format: 'number' | 'tl' | 'percent' | 'date' | 'time' | 'dateTime' | 'relative' | 'code' | 'image'
 *               ('image': değer adres ya da { src }; küçük önizleme basılır. Görsel yoksa `icon` (ad ya da
 *               (row) => ad); `thumb: 'wide'` 16:9 geniş önizleme (ör. ekran görüntüsü))
 *               badge:  domain/status.js türü (ör. 'brief'); card: 'title' | 'subtitle' | 'badge' | 'spec' | 'meta'
 *               filterBy: hücreye tıklayınca liste o değere süzülür (ör. 'user_id'; değer row[filterValue || filterBy])
 *   filters     [{ key, type: 'tabs' | 'search' | 'select' | 'date-range' | 'number-range', label, options | statusKind | loadOptions, format, placeholder }]
 *   columnFilters true: her sütun türüne göre süzgeç olur (tarih aralık, sayı en az / en çok, metin seçim; grid-filters.js);
 *               sütunda filter: false, filterKey, filterLabel, filterFormat. Bellek içi kaynakta localSource(…, { autoFacets: true })
 *               select seçenekleri verilmezse sunucunun `facets` sayılarından üretilir.
 *   rowActions  [{ key, label, icon, tone: 'primary' | 'secondary' | 'ghost' | 'danger', can, when: (row) => bool, primary, inline, menu }]
 *               (`menu: true`: yalnızca "⋮" menüsünde)
 *   bulkActions [{ key, label, icon, tone, can, when }]  "Seç" ile seçilen satırlara (grid-bulk olayı; `when()`
 *               false ise görünmez). Yapılacak toplu iş
 *               yoksa "Seç" görünmez; silme yetkisi varsa menüde genel "Seçilenleri Sil" de çıkar.
 *   totals      [{ key, label, format }]  sunucunun `totals` alanı (filtreye uyan bütün kayıtlar)
 *   groupBy     { key, label: (row) => string, summary?: (members) => string, totals: ['amount'], minSize?: 1,
 *                 toggle?: true, when?: () => bool }
 *               Aynı anahtarlı satırlar sayfada bir araya toplanır (ilk görüldüğü sırada); başlığa tıklanınca açılır /
 *               kapanır. `minSize`: bu kadardan az satırlı grup başlıksız kalır (ör. çevirisi olmayan yazı).
 *               `toggle`: araç çubuğunda "Grupla" düğmesi (seçim tarayıcıda hatırlanır).
 *   reorder     { save: async (keys, { row, from, to }) => void, sortKey?: 'order', order?: 'asc', can?, when?: (grid) => bool, hint? }
 *               Solda tutamak: sürükle-bırak ya da tutamakta ↑/↓ ile sıralama; yeni sıra `save` ile kaydedilir (hata
 *               atarsa eski sıraya döner). Varsayılan: arama/süzgeç yokken, `sortKey`'e göre sıralıyken ve bütün
 *               kayıtlar tek sayfadayken açık; değilse tablonun üstünde ipucu çıkar.
 *   recordType  genel Sil türü (ör. 'post'); sunucu `record_type` dönerse o geçerli. `deleteCan`: silebilecek yetki(ler),
 *               `deleteWhen(row)`: satıra göre sınır, `deletable: false`: Sil kapalı. Silinenler `km_restore_records` ile.
 *               `records: { remove(item), removeMany(items), restore(item), hidden(type) }` sunucu yerine kullanılır
 *               (bellek içi listeler, vitrin).
 *   dense       true: sık satır (veri yoğun listeler; masaüstü tablo)
 *   rowClick    true: satıra tıklayınca grid-open (düğme, bağlantı, alan ve metin seçimi hariç); Enter her zaman açar
 *   actionsMenu true: satır işlemleri satırda düğme olmaz, hepsi "⋮" menüsünde (rowClick ile "Aç" gereksizleşir);
 *               sağ tık her tabloda satırın bütün işlemlerini imlecin yerinde açar (onRowMenu)
 *   pageSize, pageSizes, sort: { key, order }, values: { filtre: değer } (başlangıç), syncUrl, exportName,
 *   exportCsv: (query) => … (sunucu CSV'si), empty: { title, text, icon }, columnsVersion, rowKey
 *   live        { types: ['project'], rowType? }  bu türde kayıt eklenince/değişince (başka
 *               kullanıcı ya da başka sekme) tablonun üstünde şerit: "1 yeni kayıt · 1 güncelleme — yüklemek için
 *               tıklayın". Tablo kendiliğinden kaymaz; tıklayınca yeni ve değişen satırlar sarıdan sönerek gösterilir.
 *               Değişiklikler kodmob-core `GET /changes` (olay defteri); nabız ($store.pulse) türün konusu artınca sorulur.
 *               Sayfanın kendi işleminden sonraki yenileme (grid-reload) değişen satırları doğrudan vurgular.
 *               { topics: ['events'], auto?: true }  türü olmayan nabız konusu: auto → sessizce yeniden yüklenir,
 *               değilse "Liste değişti" şeridi.
 *
 * Yetki (`can`): panelde `$store.session.can()`. Sitede oturum deposu yoktur: `can` isteyen işlem görünmez.
 *
 * Olaylar (kabarcıklanır): grid-open { row } (satırda Enter ya da birincil işlem), grid-action { action, row },
 * grid-bulk { action, rows }, grid-records-changed { id }.
 * Dışarıdan: window.dispatchEvent(new CustomEvent('grid-reload', { detail: { id, options? } }))
 *            window.dispatchEvent(new CustomEvent('grid-filter', { detail: { id, values: { user_id: '3' } } }))
 *            window.dispatchEvent(new CustomEvent('grid-group', { detail: { id, on: true } }))
 */
import { fmt } from '../../domain/format.js';
import { statusOptions } from '../../domain/status.js';
import { storage } from '../../services/storage.js';
import { toCsv, downloadCsv } from './csv.js';
import { viewFeature } from './grid-view.js';
import { NUMERIC, formatValue, compose } from './grid-format.js';
import { liveFeature } from './grid-live.js';
import { groupFeature } from './grid-groups.js';
import { reorderFeature } from './grid-reorder.js';
import { filterFeature } from './grid-filter-state.js';
import { cellsFeature } from './grid-cells.js';
import { rowsFeature } from './grid-rows.js';
import { columnFilters, isRange } from './grid-filters.js';
import { t } from '../../shell/i18n.js';

/** Liste sorgusunun kendi parametreleri: süzgeç değeri olarak adrese yazılmaz. */
const RESERVED = ['page', 'per_page', 'sort', 'order', 'q'];

export function kmGrid(config = {}) {
    const columns = (config.columns || []).map((c) => ({ align: NUMERIC.includes(c.format) ? 'end' : 'start', ...c }));
    const hasCardRoles = columns.some((c) => c.card !== undefined);
    const explicit = (config.filters || []).map((f) => ({ ...f, options: f.options || (f.statusKind ? statusOptions(f.statusKind) : []) }));
    // `columnFilters`: sütunlardan süzgeç (grid-filters.js); arama ve sekmelerden sonra, elle yazılanlardan önce.
    const top = (f) => f.type === 'tabs' || f.type === 'search';
    const filters = config.columnFilters ? [...explicit.filter(top), ...columnFilters(columns, explicit), ...explicit.filter((f) => !top(f))] : explicit;
    // `columnsVersion`: varsayılan sütunlar değişince artırılır; kişinin eski seçimi bir kez bırakılır.
    const prefsKey = `km_grid_cols:${config.id || 'grid'}${config.columnsVersion ? `:v${config.columnsVersion}` : ''}`;

    const core = {
        id: config.id || 'grid',
        columns,
        filters,
        rowActions: config.rowActions || [],
        bulkActions: config.bulkActions || [],
        totalsDef: config.totals || [],
        /** Genel Sil türü; `showHidden`: Silinenler görünümü. */
        recordType: config.recordType || null,
        showHidden: false,
        hiddenRows: [],
        /** Seçim kipi: "Seç" ile açılır; satırlarda onay kutusu ve toplu işlem çubuğu görünür. */
        selectMode: false,
        bulkMenuOpen: false,
        bulkBusy: false,
        pageSizes: config.pageSizes || [10, 20, 50, 100],
        emptyState: config.empty || {},
        /** `dense`: sık satır (veri yoğun listeler); `rowClick`: satıra tıklayınca grid-open; `actionsMenu`: işlemler hep "⋮"de. */
        dense: !!config.dense,
        rowClick: !!config.rowClick,
        actionsMenuOnly: !!config.actionsMenu,

        rows: [],
        total: 0,
        totals: {},
        facets: {},
        loading: false,
        loadedOnce: false,
        error: null,
        exporting: false,

        page: 1,
        perPage: config.pageSize || 20,
        sort: config.sort?.key || null,
        order: config.sort?.order || 'desc',
        q: '',
        values: { ...(config.values || {}) },
        selected: [],
        hidden: storage.getJSON(prefsKey, null) ?? columns.filter((c) => c.hidden).map((c) => c.key),
        menuFor: null,
        menuAll: false,
        menuTimer: null,
        menuPos: { top: '0px', left: '0px' },
        columnsMenu: false,
        filtersOpen: false,
        seq: 0,
        timer: null,

        // ------------------------------------------------------------ yaşam döngüsü
        init() {
            if (config.syncUrl) {
                this.readUrl();
                // Yalnızca aynı sayfada kalan geri/ileri: başka sayfaya dönülüyorsa (panelde görünüm değişir) yükleme yok.
                const path = window.location.pathname;
                this._onPop = () => {
                    if (window.location.pathname !== path) return;
                    this.readUrl();
                    this.load();
                };
                window.addEventListener('popstate', this._onPop);
            }
            this._onReload = (e) => {
                if (e.detail?.id && e.detail.id !== this.id) return;
                // `options: true`: sunucudan gelen süzgeç seçenekleri de yenilenir.
                if (e.detail?.options) this.loadFilterOptions();
                this.load({ silent: true, flashChanges: true });
            };
            this._onGroup = (e) => {
                if (e.detail?.id === this.id) this.setGrouping(!!e.detail.on, false);
            };
            this._onFilter = (e) => {
                if (e.detail?.id !== this.id) return;
                this.values = { ...this.values, ...(e.detail.values || {}) };
                this.refresh();
            };
            window.addEventListener('grid-reload', this._onReload);
            window.addEventListener('grid-group', this._onGroup);
            window.addEventListener('grid-filter', this._onFilter);
            this.loadFilterOptions();
            this.watchLive();
            this.load();
        },

        destroy() {
            window.removeEventListener('grid-reload', this._onReload);
            window.removeEventListener('grid-group', this._onGroup);
            window.removeEventListener('grid-filter', this._onFilter);
            if (this._onPop) window.removeEventListener('popstate', this._onPop);
            this.destroyLive();
            clearTimeout(this.menuTimer);
        },

        /**
         * `silent`: arka planda yenile (canlı güncelleme, sayfanın kendi işlemi). İskelet çıkmaz,
         * yeni gelen satırlar sarı vurguyla görünür.
         * `flashChanges` (sayılı canlı kip): son yoklamadan beri değişen satırlar (işlemi yapanın kendi
         * değişikliği dahil) vurgulanır.
         */
        async load({ silent = false, flashChanges = false } = {}) {
            if (typeof config.source !== 'function') {
                this.error = { message: t('grid.noSource') };
                return;
            }
            const current = ++this.seq;
            const isCurrent = () => current === this.seq;
            const before = new Set(this.rows.map((r) => String(this.keyOf(r))));
            if (!silent) this.loading = true;
            this.error = null;
            const live = this.liveBeforeLoad({ flashChanges });
            try {
                // Tümünü göster (grid-view.js): kaynağın bütün sayfaları, en çok ALL_MAX kayıt.
                const result = this.showAll ? await this.fetchAll() : await config.source(this.query());
                if (!isCurrent() || !(await this.liveCursor(live, isCurrent))) return;
                this.rows = result?.items || [];
                this.total = Number(result?.total ?? this.rows.length);
                this.totals = result?.totals || {};
                this.facets = result?.facets || {};
                this.recordType = result?.record_type || config.recordType || null;
                this.liveChanged = false;
                this.selected = this.selected.filter((key) => this.rows.some((r) => this.keyOf(r) === key));
                this.rebuildView();
                const freshKeys = await this.liveFreshKeys(live, { silent, before }, isCurrent);
                if (freshKeys === null) return;
                if (freshKeys.length) this.flash(freshKeys);
                // Son sayfadaki kayıtlar silindiyse geçerli son sayfaya dön.
                if (!this.rows.length && this.page > 1 && this.total > 0) {
                    this.page = this.pages;
                    return this.load();
                }
            } catch (error) {
                if (current === this.seq && !silent) this.error = error;
            } finally {
                if (current === this.seq) {
                    this.loading = false;
                    this.liveLoading = false;
                    this.loadedOnce = true;
                }
            }
        },

        query(overrides = {}) {
            const q = { page: this.page, per_page: this.perPage, ...overrides };
            if (this.sort) {
                q.sort = this.sort;
                q.order = this.order;
            }
            if (this.q.trim()) q.q = this.q.trim();
            Object.entries(this.values).forEach(([key, value]) => {
                if (value !== '' && value !== null && value !== undefined && !(Array.isArray(value) && !value.length)) q[key] = value;
            });
            return q;
        },

        /** Yetki: panelde oturumun yetkisi; sitede (oturum yok) yalnızca yetki istemeyen işlemler. */
        allowed(cap) {
            if (!cap || (Array.isArray(cap) && !cap.length)) return true;
            const session = this.$store.session;
            return session ? [].concat(cap).some((c) => session.can(c)) : false;
        },

        // ------------------------------------------------------------ adres çubuğu
        /** `syncUrl`: süzgeç, sayfa ve sıralama adresin sorgusunda durur (paylaşılabilir, yenilemede korunur). */
        params() {
            return new URLSearchParams(window.location.search);
        },

        readUrl() {
            const params = this.params();
            this.page = Math.max(1, Number(params.get('page')) || 1);
            this.perPage = this.pageSizes.includes(Number(params.get('per_page'))) ? Number(params.get('per_page')) : this.perPage;
            this.sort = params.get('sort') || config.sort?.key || null;
            this.order = params.get('order') === 'asc' ? 'asc' : params.get('order') === 'desc' ? 'desc' : config.sort?.order || 'desc';
            this.q = params.get('q') || '';
            const values = {};
            this.filterKeys().forEach((key) => {
                const all = params.getAll(`${key}[]`);
                if (all.length) values[key] = all;
                else if (params.has(key)) values[key] = params.get(key);
            });
            // Adreste filtre yoksa yapılandırmadaki başlangıç filtreleri geçerli.
            this.values = Object.keys(values).length || params.has('page') || params.has('q') ? values : { ...(config.values || {}) };
        },

        writeUrl() {
            if (!config.syncUrl) return;
            const params = this.params();
            RESERVED.concat(this.filterKeys()).forEach((k) => {
                params.delete(k);
                params.delete(`${k}[]`);
            });
            // Varsayılanlar adrese yazılmaz (kısa adres): sıralama ve başlangıç süzgeçleri. Süzgeçler
            // ya hep birlikte yazılır ya hiç (readUrl adreste süzgeç yoksa başlangıç süzgeçlerini alır);
            // başlangıçta dolu olup boşaltılan süzgeç (ör. "Tümü") `status=` olarak yazılır.
            const defaults = config.values || {};
            const same = (a, b) => JSON.stringify(a ?? '') === JSON.stringify(b ?? '');
            const keys = new Set([...Object.keys(defaults), ...Object.keys(this.values)]);
            const atDefaults = [...keys].every((k) => same(this.values[k], defaults[k]));
            const defaultSort = config.sort?.key || null;
            const defaultOrder = config.sort?.order || 'desc';
            Object.entries(this.query()).forEach(([key, value]) => {
                if (key === 'page' && value === 1) return;
                if (key === 'per_page' && value === (config.pageSize || 20)) return;
                if ((key === 'sort' || key === 'order') && this.sort === defaultSort && this.order === defaultOrder) return;
                if (atDefaults && this.filterKeys().includes(key)) return;
                if (Array.isArray(value)) value.forEach((v) => params.append(`${key}[]`, v));
                else params.set(key, value);
            });
            if (!atDefaults) {
                Object.keys(defaults).forEach((k) => {
                    const v = this.values[k];
                    if (v === '' || v === null || v === undefined || (Array.isArray(v) && !v.length)) params.set(k, '');
                });
            }
            const search = params.toString();
            const url = new URL(window.location.href);
            url.search = search;
            // Görünüm yeniden kurulmasın: replaceState; panel yönlendiricisi yeni adresi öğrenir (km-url-replaced).
            if (url.toString() !== window.location.href) {
                history.replaceState(history.state, '', url);
                window.dispatchEvent(new CustomEvent('km-url-replaced', { detail: url.pathname + url.search }));
            }
        },

        filterKeys() {
            return this.filters.flatMap((f) => (isRange(f) ? [`${f.key}_from`, `${f.key}_to`] : f.type === 'search' ? [] : [f.key]));
        },

        refresh({ resetPage = true } = {}) {
            if (resetPage) this.page = 1;
            this.writeUrl();
            this.load();
        },

        // ------------------------------------------------------------ sıralama ve sayfalama
        toggleSort(col) {
            if (!col.sortable) return;
            if (this.sort === (col.sortKey || col.key)) this.order = this.order === 'asc' ? 'desc' : 'asc';
            else {
                this.sort = col.sortKey || col.key;
                this.order = col.format === 'date' || col.format === 'dateTime' || col.format === 'relative' || col.align === 'end' ? 'desc' : 'asc';
            }
            this.refresh();
        },

        ariaSort(col) {
            if (!col.sortable) return null;
            return this.sort === (col.sortKey || col.key) ? (this.order === 'asc' ? 'ascending' : 'descending') : 'none';
        },

        sortIcon(col) {
            return this.sort !== (col.sortKey || col.key) ? 'opacity-30' : this.order === 'asc' ? 'rotate-180' : '';
        },

        get pages() {
            return this.showAll ? 1 : Math.max(1, Math.ceil(this.total / this.perPage));
        },

        get pageWindow() {
            const last = this.pages;
            const set = new Set([1, last, this.page - 1, this.page, this.page + 1].filter((p) => p >= 1 && p <= last));
            const list = [...set].sort((a, b) => a - b);
            const out = [];
            list.forEach((p, i) => {
                if (i && p - list[i - 1] > 1) out.push(null);
                out.push(p);
            });
            return out;
        },

        go(page) {
            if (!page || page < 1 || page > this.pages || page === this.page) return;
            this.page = page;
            this.writeUrl();
            this.load();
            this.$root.scrollIntoView?.({ block: 'start', behavior: 'smooth' });
        },

        setPerPage(value) {
            this.perPage = Number(value);
            this.refresh();
        },

        get rangeText() {
            if (!this.total) return t('grid.records', { count: 0, n: '0' });
            if (this.showAll) return this.allRangeText;
            const from = (this.page - 1) * this.perPage + 1;
            const to = Math.min(this.total, this.page * this.perPage);
            return t('grid.range', { from: fmt.number(from), to: fmt.number(to), count: this.total, n: fmt.number(this.total) });
        },

        // ------------------------------------------------------------ toplamlar
        totalText(def) {
            return formatValue(def.format || 'number', this.totals[def.key]);
        },

        // ------------------------------------------------------------ durum
        get isEmpty() {
            return this.loadedOnce && !this.loading && !this.error && this.rows.length === 0;
        },

        get showSkeleton() {
            return this.loading && !this.loadedOnce;
        },

        get emptyTitle() {
            return this.emptyByFilter ? t('grid.emptyFiltered') : this.emptyState.title || t('grid.empty');
        },

        get emptyText() {
            return this.emptyByFilter ? t('grid.emptyFilteredText') : this.emptyState.text || '';
        },

        // ------------------------------------------------------------ CSV
        get canExport() {
            return config.export !== false;
        },

        async exportCsv() {
            if (this.exporting) return;
            const ok = await this.$store.confirm.ask({
                title: t('grid.exportTitle'),
                message: t('grid.exportMessage', { count: Math.min(Number(this.total) || 0, 10000), n: fmt.number(Math.min(Number(this.total) || 0, 10000)) }),
                confirmText: t('ui.download'),
            });
            if (!ok) return;
            this.exporting = true;
            try {
                // Sunucu kendi CSV'sini üretiyorsa (büyük tablolar) o kullanılır.
                if (typeof config.exportCsv === 'function') {
                    await config.exportCsv(this.query());
                    return;
                }
                const rows = [];
                const per = 100;
                for (let page = 1; rows.length < 10000; page++) {
                    const res = await config.source(this.query({ page, per_page: per }));
                    rows.push(...(res?.items || []));
                    if (!res?.items?.length || rows.length >= Number(res.total ?? 0)) break;
                }
                const cols = this.visibleColumns.filter((c) => c.export !== false && c.format !== 'image');
                const csv = toCsv(cols.map((c) => ({
                    label: c.label,
                    value: (row) => (c.exportValue ? c.exportValue(row) : c.badge ? this.badge(c, row).label : c.cell ? c.cell(row) : row[c.key]),
                })), rows);
                downloadCsv(`${config.exportName || this.id}-${new Date().toISOString().slice(0, 10)}.csv`, csv);
                this.$store.toast.success(t('grid.exported', { count: rows.length, n: fmt.number(rows.length) }));
            } catch (error) {
                this.$store.toast.error(error);
            } finally {
                this.exporting = false;
            }
        },
    };

    return compose(core, filterFeature(), cellsFeature({ prefsKey, hasCardRoles }), rowsFeature({ config }), liveFeature(config), groupFeature(config), reorderFeature(config), viewFeature(config));
}

/** Eski adıyla. */
export const dfGrid = kmGrid;
