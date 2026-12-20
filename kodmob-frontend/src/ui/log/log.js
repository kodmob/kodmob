/**
 * Günlük paneli (kmLog; "Terminal"): uzun bir işin adım adım kaydı. Döngü oluşturma, içe aktarma, eşitleme… Koyu
 * zemin, eş aralıklı yazı, düzeye göre renk; yeni satır gelince sona kayar (kişi yukarı kaydırdıysa kaymaz). Modül
 * sayfasında `<div x-data="kmLog({ title: 'Terminal' })"><!--km:log--></div>` (çatının şablonunda
 * `{% include "ui/log/log.html" %}`).
 *
 *   cfg = { title?, lines?: [...], max: 2000, empty?: 'metin' }
 *   satır: 'metin' ya da { text, level?: 'info' | 'success' | 'warn' | 'error' | 'muted', time? }
 *
 * Sayfa yazar: bileşenin içinden `push(satır | [satırlar])`, `clear()`; dışından olayla
 * (`$dispatch('log-push', { lines })` hedef öğeye, ya da `document` üzerinde `log-push` ile `{ target: 'ad' }`
 * verilirse `cfg.name`'i tutan panel).
 */
import { copyText } from '../clipboard.js';
import { t } from '../../shell/i18n.js';

const LEVELS = ['info', 'success', 'warn', 'error', 'muted'];

/** Satırı biçime sokar: metin ya da nesne → `{ text, level, time }`. */
export function normalizeLine(line) {
    if (line && typeof line === 'object') {
        return { text: String(line.text ?? ''), level: LEVELS.includes(line.level) ? line.level : 'info', time: line.time ? String(line.time) : '' };
    }
    return { text: String(line ?? ''), level: 'info', time: '' };
}

export function kmLog(cfg = {}) {
    const max = cfg.max ?? 2000;

    return {
        title: cfg.title ?? t('log.title'),
        lines: (Array.isArray(cfg.lines) ? cfg.lines : []).map(normalizeLine),
        follow: true,
        copied: false,

        init() {
            // Öğeye gelen olay belgeye kabarcıklanmasın (adlı panel iki kez yazmasın); belgedeki olay yalnızca adıyla.
            const onPush = (event) => {
                if (event.currentTarget === document && event.detail?.target !== cfg.name) return;
                event.stopPropagation();
                const detail = event.detail || {};
                this.push(detail.lines ?? detail.line ?? []);
            };
            const onClear = (event) => {
                if (event.currentTarget === document && event.detail?.target !== cfg.name) return;
                event.stopPropagation();
                this.clear();
            };
            this.$el.addEventListener('log-push', onPush);
            this.$el.addEventListener('log-clear', onClear);
            if (cfg.name) {
                document.addEventListener('log-push', onPush);
                document.addEventListener('log-clear', onClear);
                this.detach = () => {
                    document.removeEventListener('log-push', onPush);
                    document.removeEventListener('log-clear', onClear);
                };
            }
        },

        destroy() {
            this.detach?.();
        },

        get empty() {
            return cfg.empty ?? t('log.empty');
        },

        push(input) {
            const list = (Array.isArray(input) ? input : [input]).map(normalizeLine);
            if (!list.length) return;
            this.lines.push(...list);
            if (this.lines.length > max) this.lines.splice(0, this.lines.length - max);
            if (this.follow) this.$nextTick(() => this.toEnd());
        },

        clear() {
            this.lines.splice(0, this.lines.length);
            this.follow = true;
        },

        toEnd() {
            const body = this.$refs.body;
            if (body) body.scrollTop = body.scrollHeight;
        },

        /** Kişi yukarı kaydırınca sona kayma durur; sona inince sürer. */
        onScroll() {
            const body = this.$refs.body;
            if (body) this.follow = body.scrollHeight - body.scrollTop - body.clientHeight < 24;
        },

        async copy() {
            const text = this.lines.map((line) => (line.time ? `${line.time}  ${line.text}` : line.text)).join('\n');
            if (await copyText(text)) {
                this.copied = true;
                setTimeout(() => (this.copied = false), 1500);
            }
        },
    };
}
