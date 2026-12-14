/**
 * dfGrid sütunları ve hücreleri: görünür sütunlar, hücre metni ve sınıfı, rozet, görsel, anahtar; kart görünümü. grid.js'e karışır (compose).
 */
import { iconHref } from '../icon.js';
import { status } from '../../domain/status.js';
import { storage } from '../../services/storage.js';
import { NOWRAP, NUMERIC, formatValue } from './grid-format.js';
import { t } from '../../shell/i18n.js';

const HIDE_BELOW = {
    sm: 'hidden sm:table-cell',
    md: 'hidden md:table-cell',
    lg: 'hidden lg:table-cell',
    xl: 'hidden xl:table-cell',
    '2xl': 'hidden 2xl:table-cell',
};
const ALIGN = { start: 'text-left', center: 'text-center', end: 'text-right' };

export function cellsFeature({ prefsKey, hasCardRoles }) {
    return {
        // ------------------------------------------------------------ sütunlar
        get visibleColumns() {
            return this.columns.filter((c) => !this.hidden.includes(c.key));
        },

        isHidden(col) {
            return this.hidden.includes(col.key);
        },

        toggleColumn(col) {
            this.hidden = this.isHidden(col) ? this.hidden.filter((k) => k !== col.key) : [...this.hidden, col.key];
            storage.setJSON(prefsKey, this.hidden);
        },

        cellClass(col) {
            return [HIDE_BELOW[col.hideBelow] || '', ALIGN[col.align] || '', NOWRAP.includes(col.format) ? 'whitespace-nowrap' : '', col.format === 'image' ? (col.thumb === 'wide' ? 'w-40' : 'w-16') : '', col.class || ''].join(' ');
        },

        text(col, row) {
            if (col.cell) return col.cell(row);
            if (col.toggle) return this.toggleText(col, row) || (this.toggleOn(col, row) ? t('ui.on') : t('ui.off'));
            if (col.chips) return this.chipsOf(col, row).map((c) => c.label).join(' ') || '—';
            return formatValue(col.format, row[col.key]);
        },

        /** `toggle` sütunu: anahtarın konumu, kilidi (değer metinse ipucu olur) ve yanındaki yazı. */
        toggleOn(col, row) {
            return !!(row && col.toggle.on(row));
        },

        toggleLocked(col, row) {
            return row ? col.toggle.locked?.(row) || false : true;
        },

        toggleText(col, row) {
            return (row && col.toggle.text?.(row)) || '';
        },

        /** Anahtara dokunma: kilitli değilse sayfaya iletilir (konumu sayfanın yenilemesi değiştirir). */
        flip(col, row) {
            if (this.toggleLocked(col, row)) return;
            this.$dispatch('grid-action', { action: col.toggle.action || col.key, row });
        },

        get cardToggles() {
            return this.columns.filter((c) => c.toggle && c.card !== false && !this.isHidden(c));
        },

        /** `sub` açıklama satırı (yoksa boş). */
        subText(col, row) {
            return (row && col?.sub?.(row)) || '';
        },

        /** 'image' sütununda görsel yokken ikon: sabit ad ya da satıra göre. */
        iconOf(col, row) {
            const icon = typeof col.icon === 'function' ? (row ? col.icon(row) : '') : col.icon;
            return iconHref(icon || 'image');
        },

        /** Önizleme kutusunun ölçüsü: kare (varsayılan) ya da 16:9 geniş. */
        thumbClass(col, card = false) {
            if (col.thumb === 'wide') return card ? 'h-[3.75rem] w-[6.5rem]' : 'h-[5.0625rem] w-36';
            return card ? 'h-12 w-12' : 'h-10 w-10';
        },

        /** `chips` sütunu: [{ label, tone, title }]. */
        chipsOf(col, row) {
            // Satır kaldırılırken Alpine ifadeyi satırsız bir kez daha değerlendirebilir.
            if (!row) return [];
            return (col.chips?.(row) || []).filter((c) => c && c.label !== undefined && c.label !== '');
        },

        textClass(col) {
            return [this.isNumeric(col) ? 'num' : '', col.format === 'code' || col.mono ? 'code' : '', col.strong ? 'font-medium text-ink' : col.muted ? 'text-ink-2' : 'text-ink'];
        },

        /** 'image' sütunu: değer adres ya da { src, thumb }. */
        imageSrc(col, row) {
            const v = row[col.key];
            return typeof v === 'string' ? v : v?.thumb || v?.src || '';
        },

        /** `badgeLabel(row)`: rozetin adı sunucudan gelir; renk ve simge status.js'ten. */
        badge(col, row) {
            const b = status(col.badge, row[col.key]);
            return col.badgeLabel ? { ...b, label: col.badgeLabel(row) || b.label } : b;
        },

        /** Boş değer rozet yerine "—" basılır. */
        hasBadge(col, row) {
            const v = row[col.key];
            return v !== null && v !== undefined && v !== '';
        },

        isNumeric(col) {
            return [...NUMERIC, 'code'].includes(col.format);
        },

        get colspan() {
            return this.visibleColumns.length + (this.selectMode ? 1 : 0) + (this.hasActions ? 1 : 0) + (this.reorderable ? 1 : 0);
        },

        // ------------------------------------------------------------ mobil kart
        get cardTitle() {
            return hasCardRoles ? this.columns.find((c) => c.card === 'title') : this.columns.find((c) => c.format !== 'image');
        },

        get cardImage() {
            return this.columns.find((c) => c.format === 'image' && c.card !== false && !this.isHidden(c)) || null;
        },

        get cardBadges() {
            return hasCardRoles ? this.columns.filter((c) => c.card === 'badge') : this.columns.filter((c) => c.badge);
        },

        get cardSpecs() {
            if (hasCardRoles) return this.columns.filter((c) => c.card === 'spec' && !c.toggle);
            return this.columns.filter((c) => c !== this.cardTitle && !c.badge && !c.toggle && c.format !== 'image').slice(0, 4);
        },

        get cardSubtitle() {
            return hasCardRoles ? this.columns.find((c) => c.card === 'subtitle') : null;
        },

        get cardMeta() {
            return hasCardRoles ? this.columns.filter((c) => c.card === 'meta') : [];
        },

        metaText(row) {
            return this.cardMeta.map((c) => this.text(c, row)).filter((t) => t && t !== '—').join(' · ');
        },
    };
}
