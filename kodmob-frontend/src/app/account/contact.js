/**
 * App › Hesabım › İletişim tercihleri (`kmAccountContact`; 6.0, 3f4b, K60; kodmob-core Account\ContactPreferences):
 * duyuru ve bilgilendirme iletileri için e-posta ve SMS izni, iletilerin (e-posta, SMS, anlık bildirim) dili. Güvenlik
 * ve hesap iletileri izinden bağımsız gider; anlık bildirim cihaz başına, Bildirimler sayfasında.
 */
import { accountApi } from './api.js';
import { href } from '../routes.js';
import { toast } from '../../ui/toast.js';
import { t } from '../../shell/i18n.js';

export function kmAccountContact() {
    return {
        loading: true,
        saving: false,
        languages: [],
        form: { email: true, sms: true, locale: '' },
        original: '',
        notificationsHref: href('notifications'),

        async init() {
            try {
                this.fill(await accountApi.contact());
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
            this.languages = data.languages || [];
            this.form = { email: !!data.email, sms: !!data.sms, locale: data.locale || '' };
            this.original = JSON.stringify(this.form);
        },

        async save() {
            if (!this.dirty || this.saving) return;
            this.saving = true;
            try {
                this.fill(await accountApi.saveContact(this.form));
                toast.success(t('app.contact.saved'));
            } catch (error) {
                toast.error(error);
            } finally {
                this.saving = false;
            }
        },
    };
}
