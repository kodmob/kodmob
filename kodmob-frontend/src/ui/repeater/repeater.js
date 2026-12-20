/**
 * Satır tekrarlayıcı (kmRepeater): aynı alanlardan oluşan satırları ekleyip çıkarmak. Eczane çiftleri, tarih aralıkları,
 * fiyat basamakları, bağlantılar… Alanlar sayfanındır (her kullanımda başka), bileşen satırların davranışını ve
 * görünümünü verir:
 *
 *   <div x-data="kmRepeater({ rows: form.pairs, blank: () => ({ a: '', b: '' }), max: 10 })" class="km-rep">
 *     <template x-for="(row, i) in rows" :key="i">
 *       <div class="km-rep-row">
 *         <select class="input" x-model="row.a">…</select>
 *         <select class="input" x-model="row.b">…</select>
 *         <button type="button" class="km-rep-remove" @click="remove(i)" :disabled="!canRemove">Çıkar</button>
 *       </div>
 *     </template>
 *     <button type="button" class="km-rep-add" @click="add()" :disabled="!canAdd">+ Daha fazla ekle</button>
 *   </div>
 *
 * `rows` sayfanın dizisidir, yerinde değişir. `min` satırdan azına inilmez (başta o kadar boş satır açılır), `max`
 * aşılmaz. Ekleyince yeni satırın ilk alanı odaklanır. Değişince `onChange(rows)` ve `repeater-change` olayı.
 */
export function kmRepeater(cfg = {}) {
    const blank = typeof cfg.blank === 'function' ? cfg.blank : () => ({});
    const min = Math.max(0, cfg.min ?? 0);
    const max = cfg.max ?? Infinity;

    return {
        rows: Array.isArray(cfg.rows) ? cfg.rows : [],

        init() {
            while (this.rows.length < min) this.rows.push(blank());
        },

        get canAdd() {
            return this.rows.length < max;
        },

        get canRemove() {
            return this.rows.length > min;
        },

        changed() {
            cfg.onChange?.(this.rows);
            this.$dispatch('repeater-change', { rows: this.rows });
        },

        add() {
            if (!this.canAdd) return;
            this.rows.push(blank());
            this.changed();
            this.$nextTick(() => {
                const rows = this.$root.querySelectorAll('.km-rep-row');
                rows[rows.length - 1]?.querySelector('input, select, textarea, button')?.focus();
            });
        },

        remove(index) {
            if (!this.canRemove || index < 0 || index >= this.rows.length) return;
            this.rows.splice(index, 1);
            this.changed();
        },
    };
}
