/**
 * Sıralanabilir anahtar listesi (kmSortList): satırlar tutamaktan sürüklenerek sıralanır, her satırda kısa kod (ör. kural
 * harfi), ad, açıklama ve aç / kapa anahtarı. Sıranın anlamı olan seçimler için: döngü kuralları, iş adımları, menü sırası…
 * Modül sayfasında `<div x-data="kmSortList({ items: rules })"><!--km:sortlist--></div>` (çatının şablonunda
 * `{% include "ui/sort-list/sort-list.html" %}`).
 *
 *   cfg = {
 *     items: [{ key, label, code?, hint?, on?, locked? }],   // sayfanın dizisi: yerinde değişir (sıra ve `on`)
 *     toggles: true,                                         // anahtarlar (false: yalnızca sıralama)
 *     onChange: (items) => …,                                // sıra ya da anahtar değişince (ayrıca `sort-change` olayı)
 *   }
 * Sürükle-bırak masaüstünde; tutamakta ↑ / ↓ klavyeyle, dar ekranda yukarı / aşağı düğmeleri. `locked` satırın
 * anahtarı değişmez (sırası değişir). Seçili satırların sırası: `enabledKeys` (ör. "A,M,N,B").
 */
export function kmSortList(cfg = {}) {
    return {
        items: Array.isArray(cfg.items) ? cfg.items : [],
        toggles: cfg.toggles !== false,
        dragIndex: null,
        overIndex: null,

        /** Açık satırların anahtarları, sırasıyla. */
        get enabledKeys() {
            return this.items.filter((item) => item.on).map((item) => item.key);
        },

        isOn(key) {
            return !!this.items.find((item) => item.key === key)?.on;
        },

        changed() {
            cfg.onChange?.(this.items);
            this.$dispatch('sort-change', { items: this.items, keys: this.enabledKeys });
        },

        toggle(item, on) {
            if (item.locked) return;
            item.on = !!on;
            this.changed();
        },

        /** `from` sıradaki satırı `to`'ya taşır (dizi yerinde değişir: sayfanın verisi de). */
        move(from, to) {
            if (from === to || from < 0 || to < 0 || from >= this.items.length || to >= this.items.length) return;
            const [moved] = this.items.splice(from, 1);
            this.items.splice(to, 0, moved);
            this.changed();
        },

        dragStart(index, event) {
            this.dragIndex = index;
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', String(this.items[index]?.key ?? index));
            const row = event.target.closest('li');
            if (row) event.dataTransfer.setDragImage(row, 20, 20);
        },

        dragOver(index) {
            if (this.dragIndex !== null) this.overIndex = index;
        },

        drop(index) {
            const from = this.dragIndex;
            this.dragEnd();
            if (from !== null) this.move(from, index);
        },

        dragEnd() {
            this.dragIndex = null;
            this.overIndex = null;
        },

        isOver(index) {
            return this.dragIndex !== null && this.overIndex === index && this.dragIndex !== index;
        },

        /** Tutamakta ↑ / ↓ (ya da dar ekrandaki düğmeler): bir satır yukarı / aşağı; odak tutamakta kalır. */
        moveBy(index, step) {
            const key = this.items[index]?.key;
            this.move(index, index + step);
            this.$nextTick(() => this.$root.querySelector(`[data-handle="${CSS.escape(String(key))}"]`)?.focus());
        },

        handleKey(event, index) {
            const step = { ArrowUp: -1, ArrowDown: 1 }[event.key];
            if (!step) return;
            event.preventDefault();
            this.moveBy(index, step);
        },
    };
}
