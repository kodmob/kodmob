/**
 * dfGrid satırları: açma, klavye, satır işlemleri ve menüsü, genel Sil ve Silinenler, seçim ve toplu işlemler. grid.js'e karışır (compose).
 */
import { fmt } from '../../domain/format.js';
import { deleteRecord, deleteRecords, restoreRecord, hiddenRecords } from '../records/records.js';
import { inlineActions as pickInline } from './grid-actions.js';
import { t } from '../../shell/i18n.js';

// Etiket okunduğu anda çevrilir: sitede tablo sözlükten önce yüklenir (ui/site-widgets.js).
const HIDE_ACTION = { key: 'km-hide', get label() { return t('ui.delete'); }, icon: 'trash', tone: 'danger' };
const RECORD_MANAGER = 'km_restore_records';

export function rowsFeature({ config }) {
    return {
        // ------------------------------------------------------------ satırlar ve işlemler
        keyOf(row) {
            return row[config.rowKey || 'id'];
        },

        open(row) {
            this.$dispatch('grid-open', { row });
        },

        /** `rowClick`: satıra tıklama açar; düğme, bağlantı, alan ya da metin seçimi açmaz. */
        onRowClick(event, row) {
            if (!this.rowClick || this.selectMode || event.target.closest('button, a, input, select, textarea, label')) return;
            if (String(window.getSelection?.() || '').trim()) return;
            this.open(row);
        },

        onRowKey(event, row) {
            if (event.key === 'Enter' && event.target === event.currentTarget) return this.open(row);
            if (event.key === 'Escape' && this.menuFor !== null) {
                this.menuFor = null;
                return event.stopPropagation();
            }
            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
            event.preventDefault();
            // Satırlar ayrı <tbody>'lerde (grup başlığı için); sıradaki satırı kök içinde bul.
            const rowsEls = [...this.$root.querySelectorAll('tr[data-grid-row]')];
            const next = rowsEls[rowsEls.indexOf(event.currentTarget) + (event.key === 'ArrowDown' ? 1 : -1)];
            next?.focus();
        },

        actionsFor(row) {
            const list = this.rowActions.filter((a) => this.allowed(a.can) && (!a.when || a.when(row)));
            return this.canHideRow(row) ? [...list, HIDE_ACTION] : list;
        },

        // ------------------------------------------------------------ genel Sil — ui/records, kodmob-core Modules/Records
        /**
         * Her tabloda aynı "Sil". Kaydın türü `recordType` (ya da liste yanıtındaki `record_type`).
         * Silinenleri yöneten (`km_restore_records`) her kaydı siler; `deleteCan` verilirse o yetki de
         * siler, `deleteWhen(row)` satıra göre sınırlar (sunucu aynı kuralı denetler).
         * Sayfa kendi silme düğmesini yazmaz; `deletable: false` tabloda Sil'i kapatır.
         */
        get canHide() {
            if (!this.recordType || config.deletable === false) return false;
            return this.isRecordManager || [].concat(config.deleteCan || []).some((cap) => this.allowed(cap));
        },

        get isRecordManager() {
            return this.allowed(RECORD_MANAGER);
        },

        /** Silinenler düğmesi: kalıcı silinen türlerde (talep) yoktur. */
        get canShowHidden() {
            return this.canHide && this.isRecordManager && config.restorable !== false;
        },

        canHideRow(row) {
            return this.canHide && (!config.deleteWhen || config.deleteWhen(row));
        },

        get hasActions() {
            return this.rowActions.length > 0 || this.canHide;
        },

        rowLabel(row) {
            return String((this.cardTitle ? this.text(this.cardTitle, row) : '') || `#${this.keyOf(row)}`);
        },

        async hideRow(row) {
            const done = await (config.records?.remove || deleteRecord)({
                type: row.record_type || this.recordType,
                id: row.record_key ?? this.keyOf(row),
                label: this.rowLabel(row),
                onRestored: () => this.afterRecordChange(),
            });
            if (done) this.afterRecordChange();
        },

        async restoreHidden(h) {
            if (await (config.records?.restore || restoreRecord)({ type: h.object_type || this.recordType, id: h.object_id, label: h.label })) this.afterRecordChange();
        },

        /** Silme ve geri yükleme göstergeleri de değiştirir: tablo yenilenir, sayfaya haber verilir. */
        afterRecordChange() {
            this.load({ silent: true, flashChanges: true });
            if (this.showHidden) this.loadHidden();
            this.$dispatch('grid-records-changed', { id: this.id });
        },

        /** "Silinenler": bu tabloda silinen kayıtlar tablonun üstünde listelenir, her biri geri yüklenebilir. */
        toggleHidden() {
            this.showHidden = !this.showHidden;
            if (this.showHidden) this.loadHidden();
        },

        async loadHidden() {
            this.hiddenRows = await (config.records?.hidden || hiddenRecords)(this.recordType);
        },

        hiddenMeta(h) {
            return fmt.dateTime(h.hidden_at) + (h.hidden_by_name ? ` · ${h.hidden_by_name}` : '') + (h.linked ? ` · ${t('grid.linked', { count: h.linked })}` : '');
        },

        /** Satırdaki düğmeler (kural grid-actions.js'te); kalanı "⋮" menüsünde. */
        inlineActions(row) {
            if (this.actionsMenuOnly) return [];
            return pickInline(this.actionsFor(row), HIDE_ACTION.key);
        },

        menuActions(row) {
            const inline = this.inlineActions(row);
            return this.actionsFor(row).filter((a) => !inline.some((i) => i.key === a.key));
        },

        actionClass(action) {
            return { primary: 'btn-primary', danger: 'btn-danger', ghost: 'btn-ghost' }[action.tone] || 'btn-secondary';
        },

        run(action, row) {
            this.menuFor = null;
            // Anahtarla karşılaştırılır: x-for işlemi tepkisel vekile sarar, nesne eşitliği tutmaz.
            if (action?.key === HIDE_ACTION.key) return this.hideRow(row);
            if (action?.open) return this.open(row);
            this.$dispatch('grid-action', { action: action.key, row });
        },

        /**
         * Satır menüsü ekrana sabit konumlanır (tablo kabının `overflow`'u son satırlarda menüyü
         * kırpmasın). Altta yer yoksa yukarı açılır; kaydırınca ya da pencere boyutu değişince kapanır.
         */
        toggleMenu(row, event) {
            const key = this.keyOf(row);
            if (this.menuFor === key) {
                this.menuFor = null;
                return;
            }
            this.menuAll = false;
            const r = event.currentTarget.getBoundingClientRect();
            const height = this.menuHeight(row);
            const width = 208;
            const openUp = window.innerHeight - r.bottom < height + 8 && r.top > height + 8;
            this.menuPos = {
                top: `${Math.round(openUp ? r.top - height - 4 : r.bottom + 4)}px`,
                left: `${Math.round(Math.min(Math.max(8, r.right - width), window.innerWidth - width - 8))}px`,
            };
            this.armMenu(key);
        },

        /**
         * Sağ tık (klavyede Menü tuşu ya da Shift+F10 da bu olayı verir): satırın bütün işlemleri, satırdaki düğmeler
         * dahil, imlecin yerinde. İşlemi olmayan satırda, bağlantıda ve alanda tarayıcının kendi menüsü kalır.
         */
        onRowMenu(event, row) {
            if (this.selectMode || !this.actionsFor(row).length || event.target.closest('a, input, select, textarea')) return;
            event.preventDefault();
            event.currentTarget.focus?.({ preventScroll: true });
            this.menuAll = true;
            // Klavyeden açılınca olayın konumu yoktur: satırın sol altı.
            const r = event.currentTarget.getBoundingClientRect();
            const x = event.clientX || r.left + 24;
            const y = event.clientY || r.bottom;
            const height = this.menuHeight(row);
            const width = 208;
            this.menuPos = {
                top: `${Math.round(window.innerHeight - y < height + 8 ? Math.max(8, y - height) : y)}px`,
                left: `${Math.round(Math.max(8, Math.min(x, window.innerWidth - width - 8)))}px`,
            };
            this.armMenu(this.keyOf(row));
        },

        /** Menüdeki işlemler: "⋮"den açılınca satırda düğmesi olmayanlar, sağ tıkla hepsi. */
        menuItems(row) {
            return this.menuAll ? this.actionsFor(row) : this.menuActions(row);
        },

        menuHeight(row) {
            return this.menuItems(row).length * (window.innerWidth < 768 ? 44 : 40) + 16;
        },

        armMenu(key) {
            this.menuFor = key;
            this.closeMenu ??= () => (this.menuFor = null);
            // Açılıştan önceki kaydırmanın geç gelen olayı menüyü hemen kapatmasın.
            clearTimeout(this.menuTimer);
            this.menuTimer = setTimeout(() => {
                if (this.menuFor !== key) return;
                window.addEventListener('scroll', this.closeMenu, { passive: true, capture: true, once: true });
                window.addEventListener('resize', this.closeMenu, { once: true });
            }, 250);
        },

        isMenuOpen(row) {
            return this.menuFor === this.keyOf(row);
        },

        // ------------------------------------------------------------ seçim
        isSelected(row) {
            return this.selected.includes(this.keyOf(row));
        },

        toggleRow(row) {
            const key = this.keyOf(row);
            this.selected = this.isSelected(row) ? this.selected.filter((k) => k !== key) : [...this.selected, key];
        },

        get allSelected() {
            return this.rows.length > 0 && this.rows.every((r) => this.isSelected(r));
        },

        toggleAll() {
            this.selected = this.allSelected ? [] : this.rows.map((r) => this.keyOf(r));
        },

        get selectedRows() {
            return this.rows.filter((r) => this.isSelected(r));
        },

        /** Yetkisi olmayan ya da `when()` false olan toplu işlem görünmez (satır işlemlerindeki gibi). */
        get allowedBulkActions() {
            return this.bulkActions.filter((a) => this.allowed(a.can) && (!a.when || a.when()));
        },

        /** "Toplu İşlem" menüsü: sayfanın işlemleri, sonra (silebiliyorsa) genel Sil. */
        get bulkMenu() {
            return this.canHide ? [...this.allowedBulkActions, { ...HIDE_ACTION, label: t('grid.deleteSelected') }] : this.allowedBulkActions;
        },

        /** Yapılacak toplu iş varsa "Seç" düğmesi görünür. */
        get canSelect() {
            return this.bulkMenu.length > 0;
        },

        toggleSelectMode() {
            this.selectMode = !this.selectMode;
            this.bulkMenuOpen = false;
            if (!this.selectMode) this.selected = [];
        },

        bulk(action) {
            this.bulkMenuOpen = false;
            if (action?.key === HIDE_ACTION.key) return this.bulkHide();
            this.$dispatch('grid-bulk', { action: action.key, rows: this.selectedRows });
        },

        /** Seçilenleri sil: silinebilenler tek onayla gider, silinemeyenler nedeniyle bildirilir. */
        async bulkHide() {
            const rows = this.selectedRows.filter((row) => this.canHideRow(row));
            const skipped = this.selectedRows.length - rows.length;
            if (!rows.length) {
                this.$store.toast.info(t('grid.cannotDelete'));
                return;
            }
            this.bulkBusy = true;
            try {
                const result = await (config.records?.removeMany || deleteRecords)(rows.map((row) => ({
                    type: row.record_type || this.recordType,
                    id: row.record_key ?? this.keyOf(row),
                    label: this.rowLabel(row),
                })));
                if (!result) return;
                if (skipped) this.$store.toast.info(t('grid.skipped', { count: skipped, n: fmt.number(skipped) }));
                this.selected = [];
                if (result.done) this.afterRecordChange();
            } finally {
                this.bulkBusy = false;
            }
        },
    };
}
