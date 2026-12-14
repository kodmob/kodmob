/**
 * Araç Pazarı (/panel/araclar; docs/done-panel-yapisi-raporu.md §6). Araç: projeye eklenen, açılıp kapanan modül
 * (kodmob-core Core\Modules::optional(); `kind`: temel ya da araç; `source`: çatı ya da paket).
 *
 * Üç sekme, kullanıcının sorusuna göre (araç siteye özellik ekler: menü, sayfa; blok sayfaya bölüm ekler):
 * - Kurulu: projenin araçları (profilin `modules`'ü, alt projede kaydı, ve panelden eklenenler). Projeye göre
 *   aç / kapat: çalışma anında (projenin depolamasında), derleme gerekmez. Kapalı aracın menüsü, yetkileri, uçları
 *   ve site sayfaları yok olur; verisi silinmez. Panelden eklenen "Projeden çıkar"la çıkar.
 * - Keşfet: eklenebilecek araçlar tek listede, kaynağıyla: çatının kurulu olmayanları ("Resmi": "Projeye ekle",
 *   derlemesiz, takıldıklarıyla birlikte; PUT /system/tools/{key}/install) ve topluluk kataloğundaki paketler
 *   ("Topluluk": Kur ile katalogdan indirilir, özeti doğrulanır, derlemesiz çalışır; yalnızca ana projede. Kurulu'da
 *   Güncelle ve Paketi kaldır; PUT / DELETE /system/tools/{key}/package; docs/modul-sozlesmesi-raporu.md). Yüklenemeyen
 *   paketler uyarı olarak.
 * - Sayfa blokları: sayfa düzenleyicinin hazır bölümleri, ekran görüntüleriyle (`npm run blocks:previews`) ve
 *   kategoriyle; "Kitaplığa ekle" bloğu düzenleyicide eklenebilir yapar (GET/PUT /admin/blocks; kodmob-core
 *   Site\Blocks\BlockLibrary).
 *
 * Üç liste de dfGrid (ui/grid): arama, sekmeli süzgeç, sayfalama, mobilde kart.
 */
import { hasRoute, href, navigate, replaceUrl } from './routes.js';
import { api } from './api.js';
import { toast } from '../ui/toast.js';
import { confirmAction } from '../ui/confirm/confirm.js';
import { localSource } from '../ui/grid/local-source.js';
import { flashAfterReload, runtimePagesChanged } from './runtime-pages.js';
import { t } from '../shell/i18n.js';

const TABS = [
    { key: 'installed', label: t('tools.tab.installed'), icon: 'package', hint: t('tools.tab.installedHint') },
    { key: 'discover', label: t('tools.tab.discover'), icon: 'compass', hint: t('tools.tab.discoverHint') },
    { key: 'blocks', label: t('tools.tab.blocks'), icon: 'layers', hint: t('tools.tab.blocksHint') },
];

/** Tabloların adları (grid-reload olayı bunlarla). */
const GRIDS = { installed: 'tools-installed', discover: 'tools-discover', blocks: 'tools-blocks' };

/** Aracın ikonu (modül anahtarı). */
const ICONS = { blog: 'pencil', jarvis: 'sparkles', sms: 'message', sites: 'layers' };

const STATE = {
    on: { label: t('ui.on'), tone: 'success' },
    waiting: { label: t('tools.state.waiting'), tone: 'warning' },
    off: { label: t('ui.off'), tone: 'muted' },
};

const AVAILABILITY = {
    ready: { label: t('tools.avail.ready'), tone: 'neutral', title: t('tools.avail.readyTitle') },
    library: { label: t('tools.avail.library'), tone: 'success', title: t('tools.avail.libraryTitle') },
    offer: { label: t('tools.avail.offer'), tone: 'muted', title: t('tools.avail.offerTitle') },
};

export function kmTools(route = {}) {
    return {
        // init / destroy'da atananlar burada tanımlı olmalı: Alpine bileşende olmayan özelliği en dıştaki bileşene
        // (panel) yazar; ör. kapanan görünümün `destroyed`'ı sonraki görünüme geçerdi.
        _onRoute: null,
        tabs: TABS,
        tab: 'installed',
        items: [],
        catalog: [],
        catalogSource: null,
        refreshing: false,
        problems: [],
        loading: true,
        busy: null,
        blocks: [],
        blockCategories: {},
        // Topluluk paketi kurulabilir mi (yalnızca ana projede) ve kurulu paketlerin yeni sürümleri.
        installable: true,
        adminOnly: false,
        // Zip'ten yükleme açık mı (ana proje ve .env KODMOB_PACKAGE_UPLOAD).
        uploadable: false,
        updates: {},
        installedGrid: null,
        discoverGrid: null,
        blocksGrid: null,

        async init() {
            this.show(route.tab);
            this._onRoute = (e) => this.show(e.detail?.tab);
            window.addEventListener('km-route', this._onRoute);
            await this.load();
            this.buildGrids();
        },

        destroy() {
            window.removeEventListener('km-route', this._onRoute);
        },

        show(key) {
            this.tab = TABS.some((t) => t.key === key) ? key : 'installed';
            replaceUrl(href('tools', { tab: this.tab }));
        },

        get hint() {
            return TABS.find((t) => t.key === this.tab)?.hint || '';
        },

        /** Sekmedeki sayı. */
        count(key) {
            return { installed: this.installed.length, discover: this.available.length + this.catalog.length, blocks: this.blocks.length }[key] ?? 0;
        },

        /** Keşfet › Yenile: topluluk kataloğunu (github.com/kodmob/kodmob-explore) hemen okur. */
        async refreshCatalog() {
            this.refreshing = true;
            try {
                this.apply(await api.toolsCatalogRefresh());
                this.reload('discover');
                if (this.catalogSource?.error) toast.warning(t('tools.catalogFailed', { error: this.catalogSource.error }));
                else toast.success(t('tools.catalogUpdated'));
            } catch (error) {
                toast.error(error);
            } finally {
                this.refreshing = false;
            }
        },

        /** Sunucunun Araç Pazarı yanıtı (GET /system/tools ve paket kur / kaldır yanıtları). */
        apply(data) {
            this.items = data.items || this.items;
            this.catalog = data.catalog || [];
            this.catalogSource = data.catalog_source || null;
            this.problems = data.problems || [];
            this.installable = data.installable !== false;
            this.adminOnly = !!data.admin_only;
            this.uploadable = !!data.uploadable;
            this.updates = data.updates || {};
        },

        async load() {
            try {
                const data = await api.tools();
                this.apply(data);
                // Bloklar (yetki yoksa ya da derlemede kitaplık yoksa boş).
                const blocks = await api.blocks().catch(() => null);
                this.blocks = blocks?.items || [];
                this.blockCategories = blocks?.categories || {};
            } catch (error) {
                toast.error(error);
            } finally {
                this.loading = false;
            }
        },

        /** Tabloları güncel listeden yeniden çizer. */
        reload(which = Object.keys(GRIDS)) {
            for (const key of [].concat(which)) window.dispatchEvent(new CustomEvent('grid-reload', { detail: { id: GRIDS[key] } }));
        },

        icon(item) {
            return item.icon || ICONS[item.key] || 'package';
        },

        get installed() {
            return this.items.filter((i) => i.installed);
        },

        get available() {
            return this.items.filter((i) => !i.installed);
        },

        categoryLabel(key) {
            return this.blockCategories[key] || key;
        },

        // ------------------------------------------------------------ tablolar
        buildGrids() {
            const self = this;
            const title = { key: 'label', label: t('users.col.name'), strong: true, sortable: true, card: 'title' };
            const paging = { pageSize: 10, pageSizes: [10, 20, 50], sort: { key: 'label', order: 'asc' } };

            this.installedGrid = {
                id: GRIDS.installed,
                rowKey: 'key',
                ...paging,
                source: (q) => localSource(self.installed.map((t) => ({ ...t, state: self.stateKey(t) })), { search: ['label', 'description'], facets: ['state'] })(q),
                empty: { title: t('tools.noInstalled'), text: t('tools.noInstalledText'), icon: 'package' },
                columns: [
                    { key: 'icon', label: t('tools.icon'), format: 'image', icon: (r) => self.icon(r), export: false },
                    { ...title, sub: (r) => [r.description, r.requires.length ? t('tools.requires', { tools: self.labels(r.requires) }) : '', r.source === 'extension' ? self.meta(r) : '', self.updates[r.key] ? t('tools.newVersion', { version: self.updates[r.key] }) : ''].filter(Boolean).join(' ') },
                    { key: 'kind', label: t('tools.kind'), chips: (r) => self.kindChips(r), card: 'spec', hideBelow: 'lg' },
                    {
                        key: 'state', label: t('tools.inProject'), card: 'spec',
                        toggle: {
                            on: (r) => self.switchedOn(r),
                            text: (r) => STATE[r.state].label,
                            // Temel yapı profilden açılıp kapanır; ipucu nedenini söyler.
                            locked: (r) => (r.kind === 'base' && r.source !== 'extension' ? t('tools.baseLocked') : self.busy !== null),
                        },
                    },
                ],
                filters: [
                    { key: 'q', type: 'search', placeholder: t('tools.search') },
                    { key: 'state', type: 'tabs', label: t('grid.status'), options: Object.entries(STATE).map(([value, s]) => ({ value, label: s.label })) },
                ],
                rowActions: [
                    // Aracın kendisine: yönetimdeki ve sitedeki sayfası (sunucunun `panel` / `site`'i; araç açıkken).
                    { key: 'open-panel', label: t('tools.openPanel'), icon: 'arrow-right', menu: true, when: (r) => r.enabled && !!r.panel && hasRoute(r.panel) },
                    { key: 'open-site', label: t('tools.openSite'), icon: 'external', menu: true, when: (r) => r.enabled && !!r.site },
                    { key: 'update', label: t('tools.update'), icon: 'download', tone: 'primary', inline: true, when: (r) => r.source === 'extension' && self.installable && !!self.updates[r.key] },
                    { key: 'uninstall', label: t('tools.uninstall'), icon: 'trash', tone: 'danger', when: (r) => r.added },
                    { key: 'remove-package', label: t('tools.removePackage'), icon: 'trash', tone: 'danger', when: (r) => r.source === 'extension' && self.installable },
                ],
            };

            this.discoverGrid = {
                id: GRIDS.discover,
                rowKey: 'id',
                ...paging,
                source: (q) => localSource([
                    ...self.available.map((t) => ({ ...t, id: `core-${t.key}`, origin: 'official' })),
                    ...self.catalog.map((t) => ({ ...t, id: `pkg-${t.key}`, origin: 'community' })),
                ], { search: ['label', 'description', 'author'], facets: ['origin'] })(q),
                empty: { title: t('tools.nothingToAdd'), text: t('tools.nothingToAddText'), icon: 'compass' },
                columns: [
                    { key: 'icon', label: t('tools.icon'), format: 'image', icon: (r) => (r.origin === 'community' ? 'package' : self.icon(r)), export: false },
                    { ...title, sub: (r) => [r.description, self.discoverNote(r)].filter(Boolean).join(' ') },
                    { key: 'origin', label: t('tools.source'), chips: (r) => self.originChips(r), card: 'spec' },
                    { key: 'setup', label: t('tools.setup'), muted: true, cell: (r) => (r.origin === 'official' || self.installable ? t('tools.oneClick') : self.adminOnly ? t('tools.adminInstalls') : t('tools.mainInstalls')), hideBelow: 'xl', card: false },
                ],
                filters: [
                    { key: 'q', type: 'search', placeholder: t('tools.searchDiscover') },
                    { key: 'origin', type: 'tabs', label: t('tools.source'), options: [{ value: 'official', label: t('tools.framework') }, { value: 'community', label: t('tools.tab.discover') }] },
                ],
                rowActions: [
                    { key: 'install', label: t('tools.addToProject'), icon: 'plus', tone: 'primary', inline: true, when: (r) => r.origin === 'official' },
                    { key: 'buy', label: t('tools.buy'), icon: 'cart', tone: 'primary', inline: true, when: (r) => r.origin === 'community' && !!r.commercial?.purchase_url },
                    { key: 'package', label: t('tools.install'), icon: 'download', tone: 'primary', inline: true, when: (r) => r.origin === 'community' && self.installable && r.compatible !== false && r.downloadable !== false && !r.licensed },
                    // Ücretli paket: satın alınca gelen lisans anahtarıyla; kod lisans sunucusundan iner.
                    { key: 'license', label: t('tools.installWithKey'), icon: 'key', inline: true, when: (r) => r.origin === 'community' && self.installable && r.compatible !== false && !!r.licensed },
                    { key: 'repository', label: t('tools.sourceCode'), icon: 'external', when: (r) => r.origin === 'community' && !!r.repository },
                ],
            };

            const categories = Object.entries(this.blockCategories).filter(([key]) => this.blocks.some((b) => b.category === key));
            this.blocksGrid = {
                id: GRIDS.blocks,
                rowKey: 'type',
                ...paging,
                source: (q) => localSource(self.blocks.map((b) => ({ ...b, availability: self.availability(b) })), { search: ['label', 'description'], facets: ['category'] })(q),
                empty: { title: t('tools.noBlocks'), text: t('tools.noBlocksText'), icon: 'layers' },
                columns: [
                    { key: 'preview', label: t('tools.preview'), format: 'image', thumb: 'wide', icon: (r) => r.icon, export: false },
                    { ...title, sub: (r) => r.description },
                    // Kartta yok: kategori üstteki sekmelerde.
                    { key: 'category', label: t('tools.category'), cell: (r) => self.categoryLabel(r.category), card: false, hideBelow: 'lg' },
                    { key: 'availability', label: t('grid.status'), chips: (r) => [AVAILABILITY[r.availability]], card: 'spec' },
                ],
                filters: [
                    { key: 'q', type: 'search', placeholder: t('tools.searchBlocks') },
                    ...(categories.length > 1 ? [{ key: 'category', type: 'tabs', label: t('tools.category'), options: categories.map(([value, label]) => ({ value, label })) }] : []),
                ],
                rowActions: [
                    { key: 'add', label: t('tools.addToLibrary'), icon: 'plus', tone: 'primary', inline: true, when: (r) => !r.core && !r.inLibrary },
                    { key: 'use', label: t('tools.useInEditor'), icon: 'pencil', inline: true, when: (r) => r.core || r.inLibrary },
                    { key: 'remove', label: t('tools.removeFromLibrary'), icon: 'minus', tone: 'danger', when: (r) => !r.core && r.inLibrary },
                ],
            };
        },

        /** Satır işlemleri (grid-action). */
        onAction({ action, row }) {
            const tool = this.items.find((i) => i.key === row.key);
            const block = this.blocks.find((b) => b.type === row.type);
            switch (action) {
                case 'state': return this.toggle(tool);
                case 'uninstall': return this.uninstall(tool);
                case 'install': return this.install(tool);
                case 'package':
                case 'update': return this.installPackage(row);
                case 'license': return this.installPackage(row, true);
                case 'buy': return this.openPurchase(row);
                case 'remove-package': return this.removePackage(row);
                case 'open-panel': return navigate(href(row.panel));
                case 'open-site': return window.open(row.site, '_blank', 'noopener');
                case 'repository': return window.open(row.repository, '_blank', 'noopener');
                case 'add':
                case 'remove': return this.toggleBlock(block);
                case 'use': return navigate(href('builder'));
                default: return undefined;
            }
        },

        kindChips(item) {
            const chips = [item.kind === 'base'
                ? { label: t('tools.base'), tone: 'neutral', title: t('tools.baseTitle') }
                : { label: t('tools.tool'), tone: 'primary', title: t('tools.toolTitle') }];
            if (item.source === 'extension') chips.push({ label: t('tools.package'), tone: 'muted', title: t('tools.packageTitle') });
            return chips;
        },

        originChips(item) {
            if (item.origin === 'official') return [{ label: t('tools.framework'), tone: 'success', title: t('tools.frameworkTitle') }];
            return [
                { label: t('tools.tab.discover'), tone: 'primary', title: t('tools.discoverTitle') },
                item.commercial ? { label: this.commercialBadge(item.commercial), tone: 'warning', title: t('tools.paidTitle') } : null,
                item.verified ? { label: t('tools.verified'), tone: 'success', title: t('tools.verifiedTitle') } : null,
                item.compatible === false ? { label: t('tools.incompatible'), tone: 'warning', title: t('tools.compatible', { version: item.kodmob }) } : null,
            ];
        },

        /** "Ücretli · 1000 ₺ · 20 $ · 20 €" (+ "/ay", "/yıl"; tek seferlikte "tek sefer"). */
        commercialBadge(c) {
            const per = { monthly: t('tools.perMonth'), yearly: t('tools.perYear'), once: '' }[c.period] ?? '';
            const prices = c.prices && Object.keys(c.prices).length ? c.prices : { [c.currency]: c.price };
            const amounts = Object.entries(prices).map(([code, value]) => {
                const num = Number(value);
                return `${Number.isInteger(num) ? String(num) : num.toFixed(2)} ${{ TRY: '₺', USD: '$', EUR: '€' }[code] || code}${per}`;
            });
            return [t('tools.paid'), ...amounts, c.period === 'once' ? t('tools.once') : ''].filter(Boolean).join(' · ');
        },

        openPurchase(row) {
            const raw = row?.commercial?.purchase_url;
            if (!raw || !raw.startsWith('https://')) return;
            try {
                const url = new URL(raw);
                url.searchParams.set('return_url', window.location.origin + href('tools', { tab: 'installed' }));
                window.open(url.toString(), '_blank', 'noopener');
            } catch {
                window.open(raw, '_blank', 'noopener');
            }
        },

        /** Keşfet satırının ek bilgisi: birlikte gelecek araçlar ve sitedeki sayfaları; paketin sürümü, yazarı. */
        discoverNote(item) {
            if (item.origin === 'community') return this.meta(item);
            const extra = this.missingRequires(item);
            return [extra.length ? t('tools.requiresAdd', { tools: this.labels(extra) }) : '', this.pagesNote(item)].filter(Boolean).join(' ');
        },

        availability(block) {
            return block.core ? 'ready' : block.inLibrary ? 'library' : 'offer';
        },

        /** Bloğu düzenleyicinin kitaplığına ekler ya da çıkarır (sayfadaki kullanımı silinmez). */
        async toggleBlock(block) {
            if (this.busy || !block) return;
            this.busy = `block:${block.type}`;
            try {
                Object.assign(block, await api.toggleBlock(block.type, !block.inLibrary));
                this.reload('blocks');
                toast.success(block.inLibrary ? t('tools.blockAdded', { name: block.label }) : t('tools.blockRemoved', { name: block.label }));
            } catch (error) {
                toast.error(error);
            } finally {
                this.busy = null;
            }
        },

        /**
         * Topluluk paketini katalogdan kurar ya da günceller: indirilir, özeti doğrulanır, tabloları her projede kurulur;
         * derleme gerekmez. Paket kurulumun tamamınındır (her projede Araç Pazarı'ndan kapatılabilir).
         */
        /** Keşfet › Kur / Anahtarla kur (`withKey`: ücretli paket, lisans anahtarı sorulur) ya da Kurulu › Güncelle. */
        async installPackage(row, withKey = false) {
            if (this.busy) return;
            const update = row.source === 'extension';
            const field = withKey ? { label: t('tools.licenseKey'), type: 'text', value: '' } : null;
            const ok = await confirmAction(withKey ? {
                title: t('tools.licenseTitle', { name: row.label }),
                message: t('tools.licenseText'),
                confirmText: t('tools.install'),
                field,
            } : {
                title: update ? t('tools.updateTitle', { name: row.label }) : t('tools.installTitle', { name: row.label }),
                message: update
                    ? t('tools.updateText', { version: this.updates[row.key] })
                    : [t('tools.installText'), row.verified ? t('tools.verifiedText') : t('tools.unverifiedText'), t('tools.installAll')].join(' '),
                confirmText: update ? t('tools.update') : t('tools.install'),
            });
            if (!ok) return;
            const license = field ? field.value.trim() : '';
            if (field && !license) {
                toast.error(t('tools.noKey'));
                return;
            }
            this.busy = `package:${row.key}`;
            try {
                const res = await api.installPackage(row.key, license);
                this.apply(res);
                this.reload(['installed', 'discover']);
                const failed = res.installed?.failed || [];
                if (failed.length) toast.warning(t('tools.installedPartly', { name: row.label, sites: failed.join(', ') }));
                else await this.done(update ? t('tools.updated', { name: row.label, version: res.installed.version }) : t('tools.installed', { name: row.label }));
            } catch (error) {
                toast.error(error);
                return;
            } finally {
                this.busy = null;
            }
            await this.$store.session.load();
        },

        /**
         * Keşfet › Zip'ten yükle: paket zip'i kurulur (derlemesiz). Paket zaten kuruluysa sunucu sürümleri söyler (409),
         * onaylanırsa aynı dosya güncelleme olarak yeniden gönderilir.
         */
        async uploadPackage(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (!file || this.busy) return;
            const ok = await confirmAction({
                title: t('tools.uploadTitle', { name: file.name }),
                message: t('tools.uploadText'),
                confirmText: t('tools.uploadInstall'),
            });
            if (!ok) return;
            this.busy = 'upload';
            try {
                let res;
                try {
                    res = await api.uploadPackage(file);
                } catch (error) {
                    const pkg = error.details?.package;
                    if (error.code !== 'km_package_installed' || !pkg) throw error;
                    const again = await confirmAction({
                        title: `${pkg.label} zaten kurulu`,
                        message: t('tools.replaceText', { installed: pkg.installed, version: pkg.version }),
                        confirmText: t('tools.replace'),
                    });
                    if (!again) return;
                    res = await api.uploadPackage(file, true);
                }
                this.apply(res);
                this.reload(['installed', 'discover']);
                const done = res.installed;
                const failed = done.failed || [];
                if (failed.length) toast.warning(t('tools.packageInstalledPartly', { sites: failed.join(', ') }));
                else await this.done(done.updated ? t('tools.packageUpdated', { version: done.version }) : t('tools.packageInstalled'));
            } catch (error) {
                toast.error(error);
            } finally {
                this.busy = null;
            }
        },

        /** Paketi kaldırır: dosyaları silinir, tabloları ve verisi kalır (yeniden kurulunca döner). */
        async removePackage(row) {
            if (this.busy) return;
            const ok = await confirmAction({
                title: t('tools.removeTitle', { name: row.label }),
                message: t('tools.removeText'),
                confirmText: t('tools.remove'),
                tone: 'danger',
            });
            if (!ok) return;
            this.busy = `package:${row.key}`;
            try {
                this.apply(await api.removePackage(row.key));
                this.reload(['installed', 'discover']);
                await this.done(t('tools.removed', { name: row.label }));
            } catch (error) {
                toast.error(error);
                return;
            } finally {
                this.busy = null;
            }
            await this.$store.session.load();
        },

        /** Paketin alt satırı: sürümü, yazarı, lisansı. */
        meta(item) {
            return [item.version && `v${item.version}`, item.author, item.license].filter(Boolean).join(' · ');
        },

        /** Anahtarın konumu: bu projede kapatılmamış (açık ya da takıldığı modülü bekliyor). */
        switchedOn(item) {
            return item.enabled || item.waiting;
        },

        stateKey(item) {
            return item.enabled ? 'on' : item.waiting ? 'waiting' : 'off';
        },

        /** Modül anahtarlarından adlar (takıldığı / ona takılı modüller). */
        labels(keys = []) {
            return keys.map((key) => this.items.find((i) => i.key === key)?.label || key).join(', ');
        },

        /** Durumun açıklaması (rozetin ipucu). */
        state(item) {
            if (item.enabled) return t('tools.onHere');
            if (item.waiting) return t('tools.waitingFor', { tools: this.labels(item.requires) });
            return t('tools.offHere');
        },

        /** Eklenince birlikte gelecek (kurulu olmayan) takıldığı araçlar: Oteller → Rezervasyon, Mağaza. */
        missingRequires(item, seen = new Set()) {
            const out = [];
            for (const key of item.requires || []) {
                const req = this.items.find((i) => i.key === key);
                if (!req || seen.has(key)) continue;
                seen.add(key);
                out.push(...this.missingRequires(req, seen));
                if (!req.installed) out.push(key);
            }
            return out;
        },

        /** Sitedeki sayfaları (araç açıkken görünür): "Mağaza, Sepet, Ödeme…" yerine sayısı. */
        pagesNote(item) {
            return item.pages?.length ? t('tools.pagesNote', { count: item.pages.length }) : '';
        },

        /**
         * İşlem bitti: modülün panel sayfaları değiştiyse panel olduğu adreste yeniden açılır (menü, adresler ve
         * yetkiler açılışta kurulur), bildirim açıldıktan sonra görünür; değişmediyse oturum bilgisi tazelenir.
         */
        async done(message) {
            if (await runtimePagesChanged()) {
                flashAfterReload(message);
                window.location.reload();
                return;
            }
            toast.success(message);
            await this.$store.session.load();
        },

        /** Çatının aracını bu projeye ekler (derleme gerekmez; takıldığı araçlar da gelir). */
        async install(item) {
            if (this.busy || !item) return;
            const extra = this.missingRequires(item);
            if (extra.length) {
                const ok = await confirmAction({
                    title: t('tools.addTitle', { name: item.label }),
                    message: t('tools.addWithText', { name: item.label, tools: this.labels(extra) }),
                    confirmText: t('media.add'),
                });
                if (!ok) return;
            }
            this.busy = `install:${item.key}`;
            try {
                const res = await api.installTool(item.key, true);
                this.items = res.items;
            } catch (error) {
                toast.error(error);
                return;
            } finally {
                this.busy = null;
            }
            this.reload(['installed', 'discover']);
            await this.done(extra.length ? t('tools.addedWith', { name: item.label, tools: this.labels(extra) }) : t('tools.added', { name: item.label }));
        },

        /** Panelden eklenmiş aracı çıkarır (verisi silinmez; yeniden eklenince geri gelir). */
        async uninstall(item) {
            if (this.busy || !item) return;
            const ok = await confirmAction({
                title: t('tools.uninstallTitle', { name: item.label }),
                message: t('tools.uninstallText'),
                confirmText: t('tools.uninstallConfirm'),
                tone: 'danger',
            });
            if (!ok) return;
            this.busy = `install:${item.key}`;
            try {
                this.items = (await api.installTool(item.key, false)).items;
            } catch (error) {
                toast.error(error);
                return;
            } finally {
                this.busy = null;
            }
            this.reload(['installed', 'discover']);
            await this.done(t('tools.uninstalled', { name: item.label }));
        },


        async toggle(item) {
            if (this.busy || !item) return;
            const on = !this.switchedOn(item);
            if (!on) {
                const linked = this.items.filter((i) => item.dependents.includes(i.key) && i.enabled);
                const ok = await confirmAction({
                    title: t('tools.offTitle', { name: item.label }),
                    message: t('tools.offText')
                        + (linked.length ? ` ${t('tools.linkedStop', { tools: this.labels(linked.map((i) => i.key)) })}` : ''),
                    confirmText: t('ui.close'),
                    tone: 'danger',
                });
                if (!ok) return;
            }
            this.busy = item.key;
            try {
                Object.assign(item, await api.toggleTool(item.key, on));
            } catch (error) {
                toast.error(error);
                return;
            } finally {
                this.busy = null;
            }
            // Ona takılı araçların durumu da değişir; menü ve yetkiler oturum bilgisinden (/me) gelir.
            if (item.dependents.length) await this.load();
            this.reload('installed');
            await this.done(on ? t('tools.turnedOn', { name: item.label }) : t('tools.turnedOff', { name: item.label }));
        },
    };
}
