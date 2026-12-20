import { t } from '../../shell/i18n.js';
import { storage } from '../../services/storage.js';
/**
 * dfGrid görünüm özellikleri (tema motoru; "Görünüm" menüsünde, sütunların altında). grid.js'e karışır (compose).
 *
 *   Kart görünümü   tablo genişte de kart olur (kişinin seçimi bu tarayıcıda tabloya göre saklanır: km_grid_view:<id>)
 *   Tümünü göster   bütün kayıtlar tek sayfada (en çok ALL_MAX); sunucu kaynağında 100'erli sayfalarla okunur
 *   Tam ekran       tablo pencereyi kaplar (Esc ya da düğmeyle çıkılır)
 *   Yazdır          yalnızca tablo, bütün kayıtlarıyla (en çok ALL_MAX); araç çubuğu, sayfalama ve kartlar yazılmaz
 *
 * Yapılandırma: `showAll: false`, `print: false` o düğmeyi kaldırır; `printTitle` yazdırılan sayfanın başlığı
 * (varsayılan: sayfanın başlığı).
 */
export const ALL_MAX = 1000;
const PER = 100;

export function viewFeature(config) {
    const viewKey = `km_grid_view:${config.id || 'grid'}`;

    return {
        cardView: storage.get(viewKey) === 'cards',
        showAll: false,
        maximized: false,
        printing: false,
        printTitle: config.printTitle || '',

        get canShowAll() {
            return config.showAll !== false;
        },

        get canPrint() {
            return config.print !== false;
        },

        /** Kök öğenin görünüm sınıfları (grid.html). */
        get viewClass() {
            return { 'is-cards': this.cardView, 'is-maximized': this.maximized, 'is-printing': this.printing };
        },

        setCardView(on) {
            this.cardView = !!on;
            storage.set(viewKey, this.cardView ? 'cards' : 'table');
        },

        setShowAll(on) {
            this.showAll = !!on;
            this.page = 1;
            this.load();
        },

        toggleMaximize(on = !this.maximized) {
            this.maximized = !!on;
            document.documentElement.classList.toggle('km-grid-maximized', this.maximized);
        },

        /** Bütün kayıtlar (en çok ALL_MAX): kaynağın sayfaları sırayla; ilk yanıtın biçimi (toplamlar, olanaklar) korunur. */
        async fetchAll() {
            const items = [];
            let first = null;
            for (let page = 1; items.length < ALL_MAX; page++) {
                const res = await config.source(this.query({ page, per_page: PER }));
                first ??= res || {};
                items.push(...(res?.items || []));
                if (!res?.items?.length || items.length >= Number(res.total ?? 0)) break;
            }
            return { ...first, items: items.slice(0, ALL_MAX) };
        },

        get allRangeText() {
            const shown = this.rows.length;
            return shown < this.total ? t('grid.allCapped', { shown, total: this.total }) : t('grid.allShown', { count: this.total, n: String(this.total) });
        },

        /** Yalnızca tabloyu yazdırır; sayfadaki satırlar eksikse önce hepsi okunur, sonra eski hâline döner. */
        async print() {
            if (this.printing) return;
            const before = this.rows;
            this.printing = true;
            try {
                if (!this.showAll && this.total > this.rows.length) {
                    this.rows = (await this.fetchAll()).items;
                    this.rebuildView();
                }
                this.printTitle ||= document.querySelector('h1')?.textContent?.trim() || document.title;
                document.documentElement.classList.add('km-printing');
                await new Promise((resolve) => this.$nextTick(resolve));
                window.print();
            } catch (error) {
                this.$store.toast.error(error);
            } finally {
                document.documentElement.classList.remove('km-printing');
                if (this.rows !== before) {
                    this.rows = before;
                    this.rebuildView();
                }
                this.printing = false;
            }
        },
    };
}
