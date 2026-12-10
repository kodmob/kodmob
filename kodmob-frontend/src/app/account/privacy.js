/**
 * App › Hesabım › Gizlilik (`kmAccountPrivacy`; 6.0, 3f4b, K59; kodmob-core Account\Privacy, Account\AccountExport):
 *
 * - Herkese açık profil açık mı, arama motorlarına açık mı.
 * - Profil bilgileri (Hakkında ve projenin alanları) ve her birinin herkese açıklığı; telefonun açıklığı (değeri
 *   Profil'de). E-posta hiçbir zaman görünmez.
 * - Verimi indir: hesabın ve modüllerdeki verinin JSON dosyası (KVKK).
 */
import { accountApi } from './api.js';
import { toast } from '../../ui/toast.js';
import { t } from '../../shell/i18n.js';

export function kmAccountPrivacy() {
    return {
        loading: true,
        saving: false,
        exporting: false,
        fields: [],
        hasPhone: false,
        form: { profile: true, searchable: true, visible: {}, values: {} },
        original: '',
        errors: {},

        async init() {
            try {
                this.fill(await accountApi.privacy());
            } catch (error) {
                toast.error(error);
            } finally {
                this.loading = false;
            }
        },

        get dirty() {
            return JSON.stringify(this.form) !== this.original;
        },

        fill(data) {
            this.fields = data.fields || [];
            this.hasPhone = !!data.has_phone;
            this.form = { profile: !!data.profile, searchable: !!data.searchable, visible: { ...(data.visible || {}) }, values: { ...(data.values || {}) } };
            this.original = JSON.stringify(this.form);
        },

        /** Çoklu seçimin işaretleri (değer dizi). */
        toggleOption(name, value) {
            const list = Array.isArray(this.form.values[name]) ? [...this.form.values[name]] : [];
            const at = list.indexOf(value);
            if (at >= 0) list.splice(at, 1);
            else list.push(value);
            this.form.values[name] = list;
        },

        async save() {
            if (!this.dirty || this.saving) return;
            this.saving = true;
            this.errors = {};
            try {
                this.fill(await accountApi.savePrivacy(this.form));
                toast.success(t('app.privacy.saved'));
            } catch (error) {
                this.errors = error.details?.fields || {};
                toast.error(error);
            } finally {
                this.saving = false;
            }
        },

        async download() {
            if (this.exporting) return;
            this.exporting = true;
            try {
                const response = await accountApi.exportData();
                const blob = await response.blob();
                const name = /filename="?([^";]+)"?/.exec(response.headers.get('Content-Disposition') || '')?.[1] || 'hesabim.json';
                const url = URL.createObjectURL(blob);
                const link = Object.assign(document.createElement('a'), { href: url, download: name });
                document.body.append(link);
                link.click();
                link.remove();
                setTimeout(() => URL.revokeObjectURL(url), 1000);
            } catch (error) {
                toast.error(error);
            } finally {
                this.exporting = false;
            }
        },
    };
}
