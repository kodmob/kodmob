/**
 * Kayıt düzenleyicisinin JSON'u: kaydı dışa aktarma ve dosyadan içe aktarma (dil alanları, görseller,
 * galeri açıklamaları). editor.js'e karışır (compose).
 */
import { toast } from '../ui/toast.js';
import { downloadJson, readJson } from './files.js';
import { TEXT_TYPES } from './editor-languages.js';
import { t } from '../shell/i18n.js';

const isEmpty = (value) => value === '' || value === null || value === undefined || (Array.isArray(value) && (!value.length || value.every((v) => v === '')));

export function editorTransfer({ type, LOCALE_LABELS, LOCALES }) {
    return {
        // ------------------------------------------------------------ kayıt JSON'u
        /** Dil alanları (yazıda: ortak metin alanları); galeri açıklamaları dahil. */
        recordFields() {
            const localized = this.schema.localized.length > 0;
            const list = localized ? this.schema.localized : this.schema.shared;
            return list.filter((f) => TEXT_TYPES.includes(f.type));
        },

        imageRefs() {
            const refs = [];
            for (const field of this.schema.shared) {
                if (field.type === 'image' && this.item[field.name]) refs.push({ field: field.name, media: this.item[field.name] });
                if (field.type === 'gallery') this.item[field.name].forEach((media, i) => refs.push({ field: `${field.name}.${i + 1}`, media }));
            }
            return refs;
        },

        /** Seçili dilin metinleri ve görsel alt metinleri: başka yerde çevrilip geri aktarılır. */
        exportJson() {
            const localized = this.schema.localized.length > 0;
            const locale = localized ? this.tab : this.item.locale;
            const source = localized ? this.item.i18n[locale] : this.item;
            const fields = {};
            for (const field of this.recordFields()) fields[field.name] = JSON.parse(JSON.stringify(source[field.name] ?? ''));
            const record = {
                format: 'kodmob-record',
                version: 1,
                type,
                id: this.item.id || null,
                locale,
                title: this.title,
                exported: new Date().toISOString(),
                note: t('editor.exportNote'),
                fields,
                images: this.imageRefs().map(({ field, media }) => ({ id: media.id, field, alt: media.alts?.[locale] || '' })),
            };
            const slug = (localized ? this.item.i18n[this.sourceLocale()]?.slug : this.item.slug) || `${type}-${this.item.id || 'yeni'}`;
            downloadJson(record, `${slug}-${locale}.json`);
            navigator.clipboard?.writeText(JSON.stringify(record, null, 2)).catch(() => {});
            toast.success(t('editor.exported', { name: LOCALE_LABELS[locale] || locale }));
        },

        openImport() {
            const localized = this.schema.localized.length > 0;
            Object.assign(this.importer, {
                open: true,
                text: '',
                error: '',
                overwrite: false,
                locale: localized ? (this.tab === this.sourceLocale() ? this.addedLocales().find((l) => l !== this.tab) || this.tab : this.tab) : this.item.locale,
            });
        },

        async importFile(files) {
            if (files?.[0]) this.importer.text = await files[0].text();
        },

        /** JSON'u hedef dile uygular: boş alanlar dolar (istenirse doluların üzerine yazılır). Kaydetmez. */
        async applyImport() {
            this.importer.error = '';
            let record;
            try {
                record = await readJson(this.importer.text.trim());
            } catch (error) {
                this.importer.error = error.message;
                return;
            }
            if (record?.format !== 'kodmob-record' || !record.fields || typeof record.fields !== 'object') {
                this.importer.error = "Bu bir Kodmob kayıt JSON'u değil (format: kodmob-record bekleniyor).";
                return;
            }
            if (record.type && record.type !== type) {
                this.importer.error = t('editor.wrongType', { found: record.type, type });
                return;
            }
            const localized = this.schema.localized.length > 0;
            const locale = localized ? this.importer.locale : this.item.locale;
            const target = localized ? this.item.i18n[locale] : this.item;
            const overwrite = this.importer.overwrite;
            let filled = 0;
            let skipped = 0;

            for (const field of this.recordFields()) {
                if (!(field.name in record.fields)) continue;
                const value = record.fields[field.name];
                if (isEmpty(value)) continue;
                if (!overwrite && !isEmpty(target[field.name])) {
                    skipped++;
                    continue;
                }
                let next = JSON.parse(JSON.stringify(value));
                const gallery = field.hidden ? this.galleries().find((g) => g.captions === field.name) : null;
                if (gallery) {
                    // Galeri açıklamaları galeri uzunluğunda kalır.
                    next = Array.from({ length: this.item[gallery.name].length }, (_, i) => String(next[i] ?? ''));
                }
                target[field.name] = next;
                filled++;
            }

            let alts = 0;
            const refs = this.imageRefs();
            for (const image of Array.isArray(record.images) ? record.images : []) {
                const ref = refs.find((r) => r.media.id === image.id) || refs.find((r) => r.field === image.field);
                const alt = String(image.alt || '').trim().slice(0, 200);
                if (!ref || !alt) continue;
                if (!overwrite && ref.media.alts?.[locale]?.trim()) continue;
                ref.media.alts = { ...Object.fromEntries(LOCALES.map((code) => [code, ''])), ...(ref.media.alts || {}), [locale]: alt };
                this.pendingAlts = { ...this.pendingAlts, [ref.media.id]: { ...ref.media.alts } };
                alts++;
            }

            if (localized) this.tab = locale;
            this.importer.open = false;
            if (!filled && !alts) {
                toast.info(skipped ? t('editor.import.nothingEmpty', { count: skipped }) : t('editor.import.nothingFound'));
                return;
            }
            const parts = [t('editor.import.filled', { count: filled })];
            if (alts) parts.push(t('editor.import.alts', { count: alts }));
            if (skipped) parts.push(t('editor.import.skipped', { count: skipped }));
            toast.success(`${parts.join(', ')}. ${t('editor.writtenOnSave')}`);
        },
    };
}
