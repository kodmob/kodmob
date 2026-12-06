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
import { href, navigate, replaceUrl } from './routes.js';
import { api } from './api.js';
import { toast } from '../ui/toast.js';
import { confirmAction } from '../ui/confirm/confirm.js';
import { localSource } from '../ui/grid/local-source.js';
import { flashAfterReload, runtimePagesChanged } from './runtime-pages.js';

const TABS = [
    { key: 'installed', label: 'Kurulu', icon: 'package', hint: 'Sitenizde kullandığınız özellikler. Kapattığınızda menüsü ve sitedeki sayfaları gizlenir; bilgileri silinmez, yeniden açınca geri gelir.' },
    { key: 'discover', label: 'Keşfet', icon: 'compass', hint: 'Sitenize yeni özellik ekleyin (mağaza, bülten, alan adı arama…). Resmi araçlar ve topluluk paketleri tek tıkla, derlemesiz kurulur; elinizdeki paketi "Zip’ten yükle" ile kurun.' },
    { key: 'blocks', label: 'Sayfa blokları', icon: 'layers', hint: 'Sayfalarınıza ekleyebileceğiniz hazır bölümler (karşılama, sık sorulanlar, yorumlar…). Kitaplığa eklediğiniz blok Sayfa düzenleyicide "Ekle" listesinde çıkar.' },
];

/** Tabloların adları (grid-reload olayı bunlarla). */
const GRIDS = { installed: 'tools-installed', discover: 'tools-discover', blocks: 'tools-blocks' };

/** Aracın ikonu (modül anahtarı). */
const ICONS = { blog: 'pencil', estimate: 'clipboard', jarvis: 'sparkles', domains: 'link', sms: 'message', sites: 'layers', commerce: 'cart', booking: 'calendar', hotels: 'home', stripe: 'lock', paytr: 'lock' };

const STATE = {
    on: { label: 'Açık', tone: 'success' },
    waiting: { label: 'Bekliyor', tone: 'warning' },
    off: { label: 'Kapalı', tone: 'muted' },
};

const AVAILABILITY = {
    ready: { label: 'Her projede hazır', tone: 'neutral', title: 'Düzenleyicide her zaman eklenebilir' },
    library: { label: 'Kitaplıkta', tone: 'success', title: 'Düzenleyicide eklenebilir' },
    offer: { label: 'Eklenebilir', tone: 'muted', title: 'Kitaplığa ekleyince düzenleyicide çıkar' },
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
                if (this.catalogSource?.error) toast.warning(`Katalog okunamadı (${this.catalogSource.error}); son kopya gösteriliyor.`);
                else toast.success('Katalog güncellendi.');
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
            const title = { key: 'label', label: 'Ad', strong: true, sortable: true, card: 'title' };
            const paging = { pageSize: 10, pageSizes: [10, 20, 50], sort: { key: 'label', order: 'asc' } };

            this.installedGrid = {
                id: GRIDS.installed,
                rowKey: 'key',
                ...paging,
                source: (q) => localSource(self.installed.map((t) => ({ ...t, state: self.stateKey(t) })), { search: ['label', 'description'], facets: ['state'] })(q),
                empty: { title: 'Kurulu araç yok', text: 'Keşfet sekmesinden sitenize özellik ekleyin.', icon: 'package' },
                columns: [
                    { key: 'icon', label: 'Simge', format: 'image', icon: (r) => self.icon(r), export: false },
                    { ...title, sub: (r) => [r.description, r.requires.length ? `${self.labels(r.requires)} aracına takılır.` : '', r.source === 'extension' ? self.meta(r) : '', self.updates[r.key] ? `Yeni sürüm: v${self.updates[r.key]}` : ''].filter(Boolean).join(' ') },
                    { key: 'kind', label: 'Tür', chips: (r) => self.kindChips(r), card: 'spec', hideBelow: 'lg' },
                    {
                        key: 'state', label: 'Bu projede', card: 'spec',
                        toggle: {
                            on: (r) => self.switchedOn(r),
                            text: (r) => STATE[r.state].label,
                            // Temel yapı profilden açılıp kapanır; ipucu nedenini söyler.
                            locked: (r) => (r.kind === 'base' && r.source !== 'extension' ? 'Temel yapı: projenin profilinden açılıp kapanır' : self.busy !== null),
                        },
                    },
                ],
                filters: [
                    { key: 'q', type: 'search', placeholder: 'Araç adı ya da açıklama' },
                    { key: 'state', type: 'tabs', label: 'Durum', options: Object.entries(STATE).map(([value, s]) => ({ value, label: s.label })) },
                ],
                rowActions: [
                    { key: 'update', label: 'Güncelle', icon: 'download', tone: 'primary', inline: true, when: (r) => r.source === 'extension' && self.installable && !!self.updates[r.key] },
                    { key: 'uninstall', label: 'Projeden çıkar', icon: 'trash', tone: 'danger', when: (r) => r.added },
                    { key: 'remove-package', label: 'Paketi kaldır', icon: 'trash', tone: 'danger', when: (r) => r.source === 'extension' && self.installable },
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
                empty: { title: 'Eklenecek araç yok', text: 'Çatının bütün araçları bu projede kurulu; Keşfet kataloğunda da yeni paket yok.', icon: 'compass' },
                columns: [
                    { key: 'icon', label: 'Simge', format: 'image', icon: (r) => (r.origin === 'community' ? 'package' : self.icon(r)), export: false },
                    { ...title, sub: (r) => [r.description, self.discoverNote(r)].filter(Boolean).join(' ') },
                    { key: 'origin', label: 'Kaynak', chips: (r) => self.originChips(r), card: 'spec' },
                    { key: 'setup', label: 'Kurulum', muted: true, cell: (r) => (r.origin === 'official' || self.installable ? 'Tek tıkla, derlemesiz' : self.adminOnly ? 'Yönetici kurar' : 'Ana projeden kurulur'), hideBelow: 'xl', card: false },
                ],
                filters: [
                    { key: 'q', type: 'search', placeholder: 'Araç adı, açıklama ya da yazar' },
                    { key: 'origin', type: 'tabs', label: 'Kaynak', options: [{ value: 'official', label: 'Çatı' }, { value: 'community', label: 'Keşfet' }] },
                ],
                rowActions: [
                    { key: 'install', label: 'Projeye ekle', icon: 'plus', tone: 'primary', inline: true, when: (r) => r.origin === 'official' },
                    { key: 'buy', label: 'Satın al', icon: 'cart', tone: 'primary', inline: true, when: (r) => r.origin === 'community' && !!r.commercial?.purchase_url },
                    { key: 'package', label: 'Kur', icon: 'download', tone: 'primary', inline: true, when: (r) => r.origin === 'community' && self.installable && r.compatible !== false && r.downloadable !== false && !r.licensed },
                    // Ücretli paket: satın alınca gelen lisans anahtarıyla; kod lisans sunucusundan iner.
                    { key: 'license', label: 'Anahtarla kur', icon: 'key', inline: true, when: (r) => r.origin === 'community' && self.installable && r.compatible !== false && !!r.licensed },
                    { key: 'repository', label: 'Kaynak kodu', icon: 'external', when: (r) => r.origin === 'community' && !!r.repository },
                ],
            };

            const categories = Object.entries(this.blockCategories).filter(([key]) => this.blocks.some((b) => b.category === key));
            this.blocksGrid = {
                id: GRIDS.blocks,
                rowKey: 'type',
                ...paging,
                source: (q) => localSource(self.blocks.map((b) => ({ ...b, availability: self.availability(b) })), { search: ['label', 'description'], facets: ['category'] })(q),
                empty: { title: 'Blok yok', text: 'Bu derlemede sayfa düzenleyicinin blokları yok.', icon: 'layers' },
                columns: [
                    { key: 'preview', label: 'Önizleme', format: 'image', thumb: 'wide', icon: (r) => r.icon, export: false },
                    { ...title, sub: (r) => r.description },
                    // Kartta yok: kategori üstteki sekmelerde.
                    { key: 'category', label: 'Kategori', cell: (r) => self.categoryLabel(r.category), card: false, hideBelow: 'lg' },
                    { key: 'availability', label: 'Durum', chips: (r) => [AVAILABILITY[r.availability]], card: 'spec' },
                ],
                filters: [
                    { key: 'q', type: 'search', placeholder: 'Blok adı ya da açıklama' },
                    ...(categories.length > 1 ? [{ key: 'category', type: 'tabs', label: 'Kategori', options: categories.map(([value, label]) => ({ value, label })) }] : []),
                ],
                rowActions: [
                    { key: 'add', label: 'Kitaplığa ekle', icon: 'plus', tone: 'primary', inline: true, when: (r) => !r.core && !r.inLibrary },
                    { key: 'use', label: 'Düzenleyicide kullan', icon: 'pencil', inline: true, when: (r) => r.core || r.inLibrary },
                    { key: 'remove', label: 'Kitaplıktan çıkar', icon: 'minus', tone: 'danger', when: (r) => !r.core && r.inLibrary },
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
                case 'repository': return window.open(row.repository, '_blank', 'noopener');
                case 'add':
                case 'remove': return this.toggleBlock(block);
                case 'use': return navigate(href('builder'));
                default: return undefined;
            }
        },

        kindChips(item) {
            const chips = [item.kind === 'base'
                ? { label: 'Temel', tone: 'neutral', title: 'Projenin profilinden açılıp kapanır' }
                : { label: 'Araç', tone: 'primary', title: 'Buradan açılıp kapanır' }];
            if (item.source === 'extension') chips.push({ label: 'Paket', tone: 'muted', title: 'Kurulu paket (kodmob-core/extensions; Keşfet)' });
            return chips;
        },

        originChips(item) {
            if (item.origin === 'official') return [{ label: 'Çatı', tone: 'success', title: 'Çatıyla gelir; tek tıkla eklenir' }];
            return [
                { label: 'Keşfet', tone: 'primary', title: 'Keşfet kataloğu (github.com/kodmob/kodmob-explore)' },
                item.commercial ? { label: this.commercialBadge(item.commercial), tone: 'warning', title: 'Ücretli modül' } : null,
                item.verified ? { label: 'Doğrulanmış', tone: 'success', title: 'İncelenen sürüm' } : null,
                item.compatible === false ? { label: 'Uyumsuz', tone: 'warning', title: `Uyumlu çatı: ${item.kodmob}` } : null,
            ];
        },

        /** "Ücretli · 1000 ₺ · 20 $ · 20 €" (+ "/ay", "/yıl"; tek seferlikte "tek sefer"). */
        commercialBadge(c) {
            const per = { monthly: '/ay', yearly: '/yıl', once: '' }[c.period] ?? '';
            const prices = c.prices && Object.keys(c.prices).length ? c.prices : { [c.currency]: c.price };
            const amounts = Object.entries(prices).map(([code, value]) => {
                const num = Number(value);
                return `${Number.isInteger(num) ? String(num) : num.toFixed(2)} ${{ TRY: '₺', USD: '$', EUR: '€' }[code] || code}${per}`;
            });
            return ['Ücretli', ...amounts, c.period === 'once' ? 'tek sefer' : ''].filter(Boolean).join(' · ');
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
            return [extra.length ? `${this.labels(extra)} aracına takılır; birlikte eklenir.` : '', this.pagesNote(item)].filter(Boolean).join(' ');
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
                toast.success(block.inLibrary ? `${block.label} kitaplığa eklendi; Sayfa düzenleyici › Ekle'de.` : `${block.label} kitaplıktan çıkarıldı (sayfalardaki kalır).`);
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
            const field = withKey ? { label: 'Lisans anahtarı (KML1…)', type: 'text', value: '' } : null;
            const ok = await confirmAction(withKey ? {
                title: `${row.label} lisans anahtarıyla kurulsun mu?`,
                message: 'Satın alınca e-postayla gelen anahtarı girin. Paket lisans sunucusundan indirilir, bütünlüğü doğrulanır ve hemen çalışır; anahtar bu kurulumda şifreli saklanır, güncellemede yeniden sorulmaz.',
                confirmText: 'Kur',
                field,
            } : {
                title: update ? `${row.label} güncellensin mi?` : `${row.label} kurulsun mu?`,
                message: update
                    ? `v${this.updates[row.key]} topluluk kataloğundan indirilip kurulur; ayarları ve verisi korunur.`
                    : `Paket topluluk kataloğundan indirilir, bütünlüğü doğrulanır ve hemen çalışır. ${row.verified ? 'İncelenmiş (doğrulanmış) bir sürüm.' : 'Doğrulanmamış bir paket: yalnızca güvendiğiniz yazarın paketini kurun.'} Bütün projelerde kurulu olur; her proje Kurulu sekmesinden kapatabilir.`,
                confirmText: update ? 'Güncelle' : 'Kur',
            });
            if (!ok) return;
            const license = field ? field.value.trim() : '';
            if (field && !license) {
                toast.error('Lisans anahtarı girilmedi.');
                return;
            }
            this.busy = `package:${row.key}`;
            try {
                const res = await api.installPackage(row.key, license);
                this.apply(res);
                this.reload(['installed', 'discover']);
                const failed = res.installed?.failed || [];
                if (failed.length) toast.warning(`${row.label} kuruldu; şu projelerde tabloları kurulamadı: ${failed.join(', ')} (Projeler › Tabloları güncelle).`);
                else await this.done(update ? `${row.label} v${res.installed.version} sürümüne güncellendi.` : `${row.label} kuruldu; Kurulu sekmesinde.`);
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
                title: `${file.name} yüklensin mi?`,
                message: 'Paket sunucuda çatıyla aynı yetkiyle çalışır (veritabanı, dosyalar): yalnızca güvendiğiniz kaynaktan gelen paketi yükleyin. Paket bütün projelere kurulur, tabloları kurulur; her proje Kurulu sekmesinden kapatabilir.',
                confirmText: 'Yükle ve kur',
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
                        message: `Kurulu sürüm v${pkg.installed}, yüklenen v${pkg.version}. Kurulu paket bununla değiştirilsin mi? Ayarları ve verisi korunur.`,
                        confirmText: 'Değiştir',
                    });
                    if (!again) return;
                    res = await api.uploadPackage(file, true);
                }
                this.apply(res);
                this.reload(['installed', 'discover']);
                const done = res.installed;
                const failed = done.failed || [];
                if (failed.length) toast.warning(`Paket kuruldu; şu projelerde tabloları kurulamadı: ${failed.join(', ')} (Projeler › Tabloları güncelle).`);
                else await this.done(done.updated ? `Paket v${done.version} sürümüne güncellendi.` : 'Paket kuruldu; Kurulu sekmesinde.');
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
                title: `${row.label} kaldırılsın mı?`,
                message: 'Paketin dosyaları bütün projelerden silinir; tabloları ve verisi kalır, yeniden kurulunca geri gelir.',
                confirmText: 'Kaldır',
                tone: 'danger',
            });
            if (!ok) return;
            this.busy = `package:${row.key}`;
            try {
                this.apply(await api.removePackage(row.key));
                this.reload(['installed', 'discover']);
                await this.done(`${row.label} kaldırıldı.`);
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
            if (item.enabled) return 'Bu projede açık';
            if (item.waiting) return `${this.labels(item.requires)} kapalı olduğu için çalışmıyor`;
            return 'Bu projede kapalı';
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
            return item.pages?.length ? `Sitede ${item.pages.length} sayfası açılır.` : '';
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
                    title: `${item.label} eklensin mi?`,
                    message: `${item.label}, ${this.labels(extra)} aracına takılı; birlikte eklenir. Menüleri ve yetkileri bu projede açılır.`,
                    confirmText: 'Ekle',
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
            await this.done(`${item.label} eklendi${extra.length ? ` (birlikte: ${this.labels(extra)})` : ''}. Kurulu sekmesinde açılıp kapanır.`);
        },

        /** Panelden eklenmiş aracı çıkarır (verisi silinmez; yeniden eklenince geri gelir). */
        async uninstall(item) {
            if (this.busy || !item) return;
            const ok = await confirmAction({
                title: `${item.label} çıkarılsın mı?`,
                message: 'Menüsü, yetkileri ve sitedeki sayfaları bu projede kapanır; verisi silinmez, yeniden eklenince geri gelir.',
                confirmText: 'Çıkar',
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
            await this.done(`${item.label} çıkarıldı.`);
        },


        async toggle(item) {
            if (this.busy || !item) return;
            const on = !this.switchedOn(item);
            if (!on) {
                const linked = this.items.filter((i) => item.dependents.includes(i.key) && i.enabled);
                const ok = await confirmAction({
                    title: `${item.label} kapatılsın mı?`,
                    message: 'Menüsü, yetkileri ve işlemleri bu projede kapanır; verisi silinmez, yeniden açınca geri gelir.'
                        + (linked.length ? ` Ona takılı ${this.labels(linked.map((i) => i.key))} de çalışmaz.` : ''),
                    confirmText: 'Kapat',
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
            await this.done(on ? `${item.label} açıldı.` : `${item.label} kapatıldı.`);
        },
    };
}
