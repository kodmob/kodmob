/**
 * Sayfa düzenleyicide Jarvis: seçili bloğu isteğe göre yaz, diğer dillere çevir, sayfaya bölüm öner.
 * Parçası olduğu bileşen: ../builder.js (`this` düzenleyici).
 */
import { api } from '../api.js';
import { toast } from '../../ui/toast.js';
import * as M from './model.js';
import { t } from '../../shell/i18n.js';

export function jarvisPart() {
    return {
        // ------------------------------------------------------------ Jarvis
        async assist(instruction = this.ai.prompt) {
            const sel = this.selected;
            const block = this.selectedBlock;
            if (!block || this.ai.busy || !String(instruction || '').trim()) return;
            this.ai.busy = true;
            try {
                const res = await api.assistBlock({ type: block.type, locale: this.locale, values: M.textsOf(block, this.selectedDef, this.locale, this.defaultLocale), instruction });
                const fresh = this.blocksOf(sel.zone).find((b) => b.id === sel.id);
                if (!fresh) return;
                this.remember();
                this.replace(sel.zone, M.applyTexts(fresh, this.def(fresh.type), this.locale, this.defaultLocale, res.texts));
                this.queueSave(sel.zone);
                this.renderBlock(sel.zone, sel.id, { now: true });
                this.ai.prompt = '';
                this.rev++;
                toast.success(t('builder.aiWrote'));
            } catch (error) {
                toast.error(error);
            } finally {
                this.ai.busy = false;
            }
        },

        async translate() {
            const sel = this.selected;
            const block = this.selectedBlock;
            const to = this.locales.filter((code) => code !== this.locale);
            if (!block || !to.length || this.ai.translating) return;
            this.ai.translating = true;
            try {
                const res = await api.translateBlock({ type: block.type, from: this.locale, to, values: M.textsOf(block, this.selectedDef, this.locale, this.defaultLocale) });
                let next = this.blocksOf(sel.zone).find((b) => b.id === sel.id);
                this.remember();
                for (const [code, texts] of Object.entries(res.i18n || {})) next = M.applyTexts(next, this.def(next.type), code, this.defaultLocale, texts);
                this.replace(sel.zone, next);
                this.queueSave(sel.zone);
                this.rev++;
                toast.success(t('builder.translated', { codes: Object.keys(res.i18n || {}).map((c) => c.toUpperCase()).join(', ') }));
            } catch (error) {
                toast.error(error);
            } finally {
                this.ai.translating = false;
            }
        },

        async suggest() {
            if (this.ai.suggesting) return;
            const at = M.insertTarget(this.page, this.layout, null);
            if (!at) return;
            this.ai.suggesting = true;
            try {
                const res = await api.suggestBlocks({ page: this.page.label, locale: this.locale, brief: this.ai.brief });
                this.remember();
                const blocks = res.blocks.filter((s) => this.def(s.type)).map((s) => M.applyTexts(M.blockFromDefaults(this.def(s.type), s.type), this.def(s.type), this.locale, this.defaultLocale, s.values));
                const list = [...this.blocksOf(at.zone)];
                list.splice(at.index, 0, ...blocks);
                this.layout[at.zone] = list;
                this.queueSave(at.zone);
                this.ai.suggest = false;
                this.ai.brief = '';
                // Veri isteyen blok (Son yazılar) geldiyse çerçeve taslakla yeniden açılır; yoksa yalnızca bölge çizilir.
                const needs = blocks.flatMap((b) => this.def(b.type)?.needs || []);
                if (!(await this.needsReload({ needs }))) await this.renderZone(at.zone);
                if (blocks[0]) this.select({ zone: at.zone, id: blocks[0].id });
                toast.success(t('builder.suggested', { count: blocks.length }));
            } catch (error) {
                toast.error(error);
            } finally {
                this.ai.suggesting = false;
            }
        },
    };
}
