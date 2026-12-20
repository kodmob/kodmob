/**
 * Sayfa düzenleyicinin alanları (sağ panel) ve yerinde düzenleme.
 * Parçası olduğu bileşen: ../builder.js (`this` düzenleyici; `ctx` çerçeve, zamanlayıcılar, geçmiş).
 */
import * as M from './model.js';
import { t } from '../../shell/i18n.js';

/** @param {object} ctx */
export function fieldsPart(ctx) {
    return {
        // ------------------------------------------------------------ alanlar (sağ panel)
        get fields() {
            return this.selectedDef?.fields || [];
        },

        value(field) {
            return M.valueOf(this.selectedBlock, this.selectedDef, field, this.locale, this.defaultLocale);
        },

        /** Alanı yazar; önizlemedeki blok kısa beklemeyle yenilenir. */
        set(field, value) {
            const sel = this.selected;
            const block = this.selectedBlock;
            if (!block) return;
            this.remember(`${sel.zone}:${sel.id}:${field.name}`);
            this.replace(sel.zone, M.setValue(block, field, this.locale, value));
            this.queueSave(sel.zone);
            this.renderBlock(sel.zone, sel.id);
        },

        /** Panelin bölgesinde bloğun görünürlüğü (1.6): seçili roller; boşsa herkes. */
        get selectedRoles() {
            return this.selectedBlock?.roles || [];
        },

        toggleRole(key) {
            const sel = this.selected;
            const block = this.selectedBlock;
            if (!block) return;
            this.remember();
            this.replace(sel.zone, M.withRoles(block, block.roles?.includes(key) ? block.roles.filter((r) => r !== key) : [...(block.roles || []), key]));
            this.queueSave(sel.zone);
            this.renderBlock(sel.zone, sel.id, { now: true });
        },

        rows(field) {
            const value = this.value(field);
            return Array.isArray(value) ? value : [];
        },

        setCell(field, index, column, value) {
            const rows = M.deepClone(this.rows(field));
            if (!rows[index]) return;
            rows[index] = { ...rows[index], [column.name]: value };
            this.set(field, rows);
        },

        addRow(field) {
            if (field.max && this.rows(field).length >= field.max) return;
            ctx.lastEdit = { key: '', at: 0 };
            this.set(field, [...M.deepClone(this.rows(field)), M.blankRow(field)]);
        },

        removeRow(field, index) {
            ctx.lastEdit = { key: '', at: 0 };
            this.set(field, this.rows(field).filter((_, i) => i !== index));
        },

        moveRow(field, index, step) {
            const rows = M.deepClone(this.rows(field));
            const to = index + step;
            if (to < 0 || to >= rows.length) return;
            const [row] = rows.splice(index, 1);
            rows.splice(to, 0, row);
            ctx.lastEdit = { key: '', at: 0 };
            this.set(field, rows);
        },

        /** Seçenekler `{ değer: etiket }` → liste. */
        options(field) {
            return Object.entries(field.options || {}).map(([value, label]) => ({ value, label }));
        },

        /** Bağlantı alanı: sitenin sayfaları (`route:<ad>`), blok sayfaları (`page:<kimlik>`) ya da elle adres. */
        get linkPages() {
            return [
                ...this.pages.filter((p) => !p.dynamic && !p.records && !p.record).map((p) => ({ value: `route:${p.name}`, label: p.label })),
                ...this.pages.filter((p) => p.record).map((p) => ({ value: `page:${p.record.id}`, label: t('builder.blockPageValue', { name: p.label }) })),
            ];
        },

        linkKind(value) {
            return /^(route|page):/.test(String(value || '')) ? 'page' : value ? 'url' : 'none';
        },

        async pickImage(field, row = null, column = null) {
            const picked = await this.$store.media.pick({});
            if (!picked?.[0]) return;
            const value = { id: picked[0].id, src: picked[0].thumb || picked[0].src };
            this.media = { ...this.media, [value.id]: value.src };
            if (row === null) this.set(field, value);
            else this.setCell(field, row, column, value);
        },

        /** Görsel alanının küçük resmi: seçilen nesne ya da kayıtlı kimlik (sunucunun `media` haritası). */
        imageSrc(value) {
            if (value && typeof value === 'object') return value.src || this.media[value.id] || '';
            return value ? this.media[value] || '' : '';
        },

        /** Bu dilde kendi metni olmayan (varsayılan dilinkini gösteren) alan. */
        untranslated(field) {
            const block = this.selectedBlock;
            return !!(field.localized && this.locale !== this.defaultLocale && block && block.i18n?.[this.locale]?.[field.name] === undefined && block.i18n?.[this.defaultLocale]?.[field.name] !== undefined);
        },

        // ------------------------------------------------------------ yerinde düzenleme
        inline({ zone, id, path, el }) {
            this.select({ zone, id });
            const block = this.blocksOf(zone).find((b) => b.id === id);
            const def = this.def(block?.type);
            const target = M.resolvePath(def, path);
            if (!target) return;
            const current = target.row === null ? M.valueOf(block, def, target.field, this.locale, this.defaultLocale) : this.rowsValue(block, def, target);
            const type = (target.column || target.field).type;
            if (!['text', 'textarea'].includes(type)) return;
            this.remember();
            ctx.stage.beginInline(el, String(current ?? ''), {
                multiline: type === 'textarea',
                onInput: (text) => {
                    const fresh = this.blocksOf(zone).find((b) => b.id === id);
                    if (!fresh) return;
                    this.replace(zone, M.setPath(fresh, def, path, this.locale, this.defaultLocale, text));
                    this.queueSave(zone);
                },
                onDone: () => this.renderBlock(zone, id, { now: true }),
            });
        },

        rowsValue(block, def, target) {
            const rows = M.valueOf(block, def, target.field, this.locale, this.defaultLocale) || [];
            return rows[target.row]?.[target.column.name] ?? '';
        },
    };
}
