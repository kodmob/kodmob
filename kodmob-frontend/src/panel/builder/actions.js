/**
 * Sayfa düzenleyicinin blok işlemleri: ekle, sil, çoğalt, gizle, taşı, kopyala / yapıştır, geri al;
 * blok kitaplığı (sol panel › Ekle) ve sürükle-bırak.
 * Parçası olduğu bileşen: ../builder.js (`this` düzenleyici; `ctx` çerçeve, zamanlayıcılar, geçmiş).
 */
import { api } from '../api.js';
import { toast } from '../../ui/toast.js';
import { startDrag } from './drag.js';
import * as M from './model.js';
import { t } from '../../shell/i18n.js';

const CLIPBOARD = 'km-builder-clipboard';

/** @param {object} ctx */
export function actionsPart(ctx) {
    return {
        // ------------------------------------------------------------ işlemler
        async insert(type, target = null) {
            const def = this.def(type);
            if (!def) return;
            if (!def.inLibrary) {
                try {
                    Object.assign(def, await api.toggleBlock(type, true));
                    toast.success(t('builder.addedToLibrary', { name: def.label }));
                } catch (error) {
                    toast.error(error);
                    return;
                }
            }
            const at = target || this.insertAt || M.insertTarget(this.page, this.layout, this.selected);
            if (!at) return;
            this.remember();
            const block = M.blockFromDefaults(def, type);
            const list = [...this.blocksOf(at.zone)];
            list.splice(at.index, 0, block);
            this.layout[at.zone] = list;
            this.queueSave(at.zone);
            this.insertAt = null;
            this.tab = 'layers';
            this.leftOpen = false;
            if (await this.needsReload(def)) {
                this.selected = { zone: at.zone, id: block.id };
                return;
            }
            try {
                const res = await api.renderBlocks({ block, locale: this.locale });
                ctx.stage.insertBlock(at.zone, at.index, res.html);
            } catch (error) {
                toast.error(error);
            }
            this.select({ zone: at.zone, id: block.id });
        },

        remove(hit = this.selected) {
            if (!hit) return;
            const list = this.blocksOf(hit.zone);
            const index = list.findIndex((b) => b.id === hit.id);
            if (index === -1) return;
            this.remember();
            this.layout[hit.zone] = list.filter((b) => b.id !== hit.id);
            ctx.stage?.removeBlock(hit.zone, hit.id);
            this.queueSave(hit.zone);
            const next = this.layout[hit.zone][index] || this.layout[hit.zone][index - 1];
            this.selected = next ? { zone: hit.zone, id: next.id } : null;
            toast.info(t('builder.removed'));
            this.overlay();
        },

        async duplicate(hit = this.selected) {
            const block = hit && this.blocksOf(hit.zone).find((b) => b.id === hit.id);
            if (!block) return;
            this.remember();
            const copy = M.copyBlock(block);
            const list = [...this.blocksOf(hit.zone)];
            const index = list.findIndex((b) => b.id === hit.id) + 1;
            list.splice(index, 0, copy);
            this.layout[hit.zone] = list;
            this.queueSave(hit.zone);
            const res = await api.renderBlocks({ block: copy, locale: this.locale }).catch((error) => toast.error(error));
            if (res) ctx.stage.insertBlock(hit.zone, index, res.html);
            this.select({ zone: hit.zone, id: copy.id });
        },

        toggleHidden(hit = this.selected) {
            const block = hit && this.blocksOf(hit.zone).find((b) => b.id === hit.id);
            if (!block) return;
            this.remember();
            this.replace(hit.zone, { ...block, hidden: !block.hidden });
            ctx.stage?.setHidden(hit.zone, hit.id, !block.hidden);
            this.queueSave(hit.zone);
            toast.info(block.hidden ? t('builder.shown') : t('builder.hidden'));
        },

        /** Bloğu taşır (aynı ya da başka bölge). */
        moveTo(from, to) {
            if (!from || !to) return;
            const next = M.moveBlock(this.layout, from, to);
            if (next === this.layout) return;
            this.remember();
            this.layout = next;
            const index = next[to.zone].findIndex((b) => b.id === from.id);
            ctx.stage?.moveBlock(from.zone, from.id, to.zone, index);
            this.queueSave(from.zone);
            if (to.zone !== from.zone) this.queueSave(to.zone);
            this.selected = { zone: to.zone, id: from.id };
            this.$nextTick(() => {
                ctx.stage?.reveal(to.zone, from.id);
                this.overlay();
            });
        },

        move(step, hit = this.selected) {
            if (!hit) return;
            const index = this.blocksOf(hit.zone).findIndex((b) => b.id === hit.id);
            const to = index + step;
            if (index === -1 || to < 0 || to >= this.blocksOf(hit.zone).length) return;
            this.moveTo(hit, { zone: hit.zone, index: step > 0 ? to + 1 : to });
        },

        copy(hit = this.selected) {
            const block = hit && this.blocksOf(hit.zone).find((b) => b.id === hit.id);
            if (!block) return;
            try {
                localStorage.setItem(CLIPBOARD, JSON.stringify(block));
                toast.success(t('builder.copied', { name: this.label(block) }));
            } catch {
                // Tarayıcı depolaması kapalı.
            }
        },

        async paste() {
            let block = null;
            try {
                block = JSON.parse(localStorage.getItem(CLIPBOARD) || 'null');
            } catch {
                block = null;
            }
            if (!block?.type || !this.def(block.type)) return;
            const at = this.insertAt || M.insertTarget(this.page, this.layout, this.selected);
            if (!at) return;
            this.remember();
            const copy = M.copyBlock(M.normalizeBlock(block));
            const list = [...this.blocksOf(at.zone)];
            list.splice(at.index, 0, copy);
            this.layout[at.zone] = list;
            this.queueSave(at.zone);
            if (await this.needsReload(this.def(copy.type))) return;
            await this.renderZone(at.zone);
            this.select({ zone: at.zone, id: copy.id });
        },

        async restoreSnapshot(snapshot) {
            const before = this.layout;
            this.layout = snapshot;
            this.canUndo = ctx.history.canUndo;
            this.canRedo = ctx.history.canRedo;
            for (const zone of Object.keys(snapshot)) {
                if (JSON.stringify(before[zone]) === JSON.stringify(snapshot[zone])) continue;
                this.queueSave(zone);
                if (this.pageZones.includes(zone)) await this.renderZone(zone);
            }
            if (this.selected && !this.selectedBlock) this.selected = null;
            this.rev++;
            this.overlay();
        },

        undo() {
            const prev = ctx.history.undo(this.snapshot());
            if (prev) this.restoreSnapshot(prev);
        },

        redo() {
            const next = ctx.history.redo(this.snapshot());
            if (next) this.restoreSnapshot(next);
        },

        // ------------------------------------------------------------ kitaplık (sol panel › Ekle)
        /**
         * Bu sayfada eklenebilen bloklar: "Kayıt sayfası" blokları (`scope: entry`) yalnızca kayıt sayfası şablonunda;
         * panelin sayfasında (app'in Genel bakış'ı) yalnızca panelin blokları (`scope: panel`), sitede onlar hariç.
         */
        get usable() {
            const panel = !!this.page?.panel;
            return Object.entries(this.defs)
                .map(([type, def]) => ({ ...def, type }))
                .filter((b) => (b.scope === 'panel') === panel && (b.scope !== 'entry' || this.page?.dynamic));
        },

        get library() {
            const q = this.query.trim().toLocaleLowerCase('tr');
            return this.usable
                .filter((b) => this.category === 'all' || b.category === this.category)
                .filter((b) => !q || `${b.label} ${b.description}`.toLocaleLowerCase('tr').includes(q));
        },

        get libraryCategories() {
            const used = new Set(this.usable.map((d) => d.category));
            return [{ key: 'all', label: t('ui.all') }, ...Object.entries(this.categories).filter(([key]) => used.has(key)).map(([key, label]) => ({ key, label }))];
        },

        /** Kartın küçük resmi yoksa ikonlu yer tutucu. */
        preview(def) {
            return def.preview || '';
        },

        /** Seçili bloğun üstüne (0) ya da altına (1) ekleme yeri. */
        insertNear(offset) {
            const sel = this.selected;
            if (sel) this.openInsert(sel.zone, this.blocksOf(sel.zone).findIndex((b) => b.id === sel.id) + offset);
        },

        openInsert(zone, index) {
            this.insertAt = { zone, index };
            this.tab = 'add';
            this.leftOpen = true;
            this.overlay();
            this.$nextTick(() => this.$refs.libraryQuery?.focus());
        },

        // ------------------------------------------------------------ sürükle-bırak
        /** Kütüphaneden (`type`) ya da katmandan / sahneden (`from`) sürükleme. */
        drag(event, { type = null, from = null }) {
            const def = type ? this.def(type) : this.def(this.blocksOf(from.zone).find((b) => b.id === from.id)?.type);
            if (!def) return;
            let target = null;
            startDrag(event, {
                label: def.label,
                icon: def.icon,
                onStart: () => {
                    this.dragging = true;
                    this.hover = null;
                    this.overlay();
                },
                onMove: (x, y) => {
                    target = this.dropTarget(x, y);
                    this.layerDrop = target?.where === 'layers' ? target : null;
                    this.boxes.drop = target?.where === 'stage' ? target.line : null;
                    ctx.stage?.autoscroll(y);
                },
                onDrop: () => {
                    this.dragging = false;
                    this.layerDrop = null;
                    this.boxes.drop = null;
                    if (!target) return;
                    if (type) this.insert(type, { zone: target.zone, index: target.index });
                    else this.moveTo(from, { zone: target.zone, index: target.index });
                },
                onCancel: () => {
                    this.dragging = false;
                    this.layerDrop = null;
                    this.boxes.drop = null;
                },
                onClick: () => (type ? this.insert(type) : this.select(from)),
            });
        },

        dropTarget(x, y) {
            const list = document.elementFromPoint(x, y)?.closest?.('[data-layer-zone]');
            if (list) {
                const zone = list.dataset.layerZone;
                const items = [...list.querySelectorAll('[data-layer-id]')];
                let index = items.findIndex((item) => {
                    const r = item.getBoundingClientRect();
                    return y < r.top + r.height / 2;
                });
                if (index === -1) index = items.length;
                return { where: 'layers', zone, index };
            }
            const hit = ctx.stage?.dropAt(x, y, this.$refs.stage, this.pageZones);
            return hit ? { where: 'stage', ...hit } : null;
        },
    };
}
