/**
 * Kayıtlarım (6.0 aşama 4b2, K69): türün yetkisi olmayan kişi, üye girişli türde (kodmob-core
 * ContentType::memberEntry) kendi kayıtlarını girer. Adresler içerik sayfalarınınki (app/routes.js): liste
 * `icerik/<tür>`, form `olustur/<tür>` ve `icerik/<tür>/<kimlik>`. Sunucu aynı içerik uçlarında kısa formu verir
 * (Modules\Content\MemberEntry: şema `entry: true`, kişinin alanları, sınır, onay, süre; yalnızca kendi kayıtları).
 * Kayıt app'in dilinde yazılır (sitede yoksa sitenin varsayılan dilinde). Görsel önce yüklenir (`POST /media`, kotayla),
 * alana kimliği yazılır. Görünüm pages/app/_entries.njk; Site üyeliğinin (5.x) Hesabım › Kayıtlarım'ının yerine.
 */
import { http } from '../services/http.js';
import { fieldErrors } from '../domain/errors.js';
import { fmt } from '../domain/format.js';
import { toast } from '../ui/toast.js';
import { confirmAction } from '../ui/confirm/confirm.js';
import { t } from '../shell/i18n.js';
import { pageInfo } from '../i18n/client.js';
import { STATUS } from '../panel/content-meta.js';
import { href, navigate } from './routes.js';
// Değer dönüşümleri bağımlılıksız dosyada (Node testleri açar).
import { toApi, toForm } from './entry-values.js';

/** `view`: `list` (kayıtlar) ya da `editor` (form; `id` 0 yeni kayıt). */
export function kmEntries(type, id = 0, view = 'list') {
    const locale = pageInfo().locale || '';
    const query = locale ? `?locale=${encodeURIComponent(locale)}` : '';
    return {
        type,
        id: Number(id) || 0,
        view,
        schema: null,
        items: [],
        record: null,
        form: {},
        errors: {},
        loading: true,
        failed: false,
        busy: false,
        uploading: false,

        get editing() {
            return this.view === 'editor';
        },

        async init() {
            try {
                this.schema = await http.get(`/schema/${type}${query}`);
                await (this.editing ? this.loadForm() : this.loadItems());
            } catch (error) {
                this.failed = true;
                toast.error(error.message);
            } finally {
                this.loading = false;
            }
        },

        async loadItems() {
            // Sayfalı uç (6.2): en yeni 100 kayıt; imleçli "daha fazla" 6.3'te.
            this.items = (await http.get(`/content/${type}`, { ...(locale ? { locale } : {}), per_page: 100 })).items || [];
        },

        /** Sınır ve kayıtlar yeniden (silmeden sonra). */
        async refresh() {
            this.schema = await http.get(`/schema/${type}${query}`);
            await this.loadItems();
        },

        async loadForm() {
            this.record = this.id ? await http.get(`/content/${type}/${this.id}${query}`) : null;
            const values = this.record?.values || {};
            this.form = Object.fromEntries(this.schema.fields.map((field) => [field.name, toForm(field, values[field.name])]));
            this.$nextTick(() => this.$root.querySelector('form input:not([type=file]), form textarea, form select')?.focus());
        },

        // ------------------------------------------------------------ metinler
        get listUrl() {
            return href('list', { type });
        },

        get newUrl() {
            return href('editor', { type, id: 0 });
        },

        editUrl(item) {
            return href('editor', { type, id: item.id });
        },

        get heading() {
            const singular = this.schema?.labels?.singular || '';
            return this.id ? t('app.entry.editTitle', { name: singular }) : t('app.entry.newTitle', { name: singular });
        },

        get quotaText() {
            return this.schema ? t('app.entry.quota', { active: this.schema.active, limit: this.schema.limit }) : '';
        },

        get daysText() {
            return this.schema?.days ? t('app.entry.days', { count: this.schema.days }) : '';
        },

        /** Sınır doldu: yeni kayıt gönderilemez (taslak saklanır; eskisi yayından kalkınca açılır). */
        get full() {
            return !!this.schema && this.schema.active >= this.schema.limit;
        },

        statusLabel(status) {
            return STATUS[status]?.label || status;
        },

        statusBadge(status) {
            return STATUS[status]?.badge || 'badge-neutral';
        },

        dateText(iso) {
            return iso ? fmt.date(iso) : '';
        },

        /** Alanın hatası (dil alanları sunucuda `i18n.<dil>.<alan>`). */
        errorOf(field) {
            return this.errors[field.name] || this.errors[`i18n.${this.schema?.locale}.${field.name}`] || '';
        },

        // ------------------------------------------------------------ işlemler
        /** `publish`: gönderir (onaylı türde onaya); `draft`: taslakta tutar ya da yayından kaldırır. */
        async save(status = 'publish') {
            if (this.busy || this.uploading) return;
            const values = Object.fromEntries(this.schema.fields.map((field) => [field.name, toApi(field, this.form[field.name])]));
            const body = { status, values };
            this.busy = true;
            this.errors = {};
            try {
                const saved = this.id ? await http.put(`/content/${type}/${this.id}${query}`, body) : await http.post(`/content/${type}${query}`, body);
                toast.success(t(saved.status === 'pending' ? 'app.entry.sentForReview' : saved.status === 'publish' ? 'app.entry.published' : 'app.entry.draftSaved'));
                navigate(this.listUrl);
            } catch (error) {
                this.errors = fieldErrors(error);
                if (Object.keys(this.errors).length) this.$nextTick(() => this.$root.querySelector('[aria-invalid="true"]')?.focus());
                else toast.error(error.message);
            } finally {
                this.busy = false;
            }
        },

        async remove(item) {
            const ok = await confirmAction({
                title: t('app.entry.deleteTitle'),
                message: t('app.entry.deleteMessage', { title: item.title || this.schema?.labels?.singular || '' }),
                confirmText: t('app.entry.delete'),
                tone: 'danger',
            });
            if (!ok) return;
            try {
                await http.delete(`/content/${type}/${item.id}`);
                toast.success(t('app.entry.deleted'));
                await this.refresh();
            } catch (error) {
                toast.error(error.message);
            }
        },

        /** Görsel alanı: dosya seçilince yüklenir; galeriye eklenir ya da tek görselin yerine geçer. */
        async upload(field, event) {
            const files = [...(event.target.files || [])];
            event.target.value = '';
            if (!files.length) return;
            this.uploading = true;
            try {
                for (const file of files) {
                    const data = new FormData();
                    data.append('file', file);
                    data.append('alt', '');
                    const image = await http.post('/media', data, { timeout: 90000 });
                    this.form[field.name] = field.type === 'gallery' ? [...(this.form[field.name] || []), image] : image;
                }
                this.errors = { ...this.errors, [field.name]: '' };
            } catch (error) {
                this.errors = { ...this.errors, [field.name]: fieldErrors(error).file || error.message };
            } finally {
                this.uploading = false;
            }
        },

        /** Alanın görselleri (tek görsel de liste). */
        imagesOf(field) {
            const value = this.form[field.name];
            return field.type === 'gallery' ? value || [] : value ? [value] : [];
        },

        removeImage(field, index = 0) {
            if (field.type === 'gallery') this.form[field.name] = this.form[field.name].filter((_, i) => i !== index);
            else this.form[field.name] = null;
        },

        toggleChoice(field, value) {
            const list = this.form[field.name] || [];
            this.form[field.name] = list.includes(value) ? list.filter((v) => v !== value) : [...list, value];
        },
    };
}
