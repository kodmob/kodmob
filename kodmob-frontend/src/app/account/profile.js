/**
 * App › Hesabım › Profil (`kmAccountProfile`; 6.0, 3f3a; kodmob-core Account\Http\MeController):
 *
 * - Fotoğraf: yüklenen görsel (Medya'da kişinin; eskisi silinir), yoksa adın baş harfleri.
 * - Bilgiler: ad ve e-posta. Yeni e-posta adresi doğrulanınca geçer (K54): kod yeni adrese gider, kod girilene kadar
 *   şu anki adres geçerli; geçince eski adrese bilgi gider.
 * - Telefon (K57): SMS ile doğrulama sitede varsa yeni numaraya kod gider, kod girilince numara değişir ve girişte
 *   kullanılır; yoksa numara doğrudan, doğrulanmamış kaydedilir. Doğrulanmamış bugünkü numara "Doğrula" ile aynı yoldan.
 * - Hesabı sil (K58; yalnızca yönetime giremeyen kişi): şifre ve onay sözcüğü; silinince sitenin ana sayfası.
 * - Yetkilerim (yönetime girebilene): rolün verdiği yetkiler (bilgi; rolü Yönetici değiştirir; K55).
 */
import { accountApi } from './api.js';
import { fmt } from '../../domain/format.js';
import { toast } from '../../ui/toast.js';
import { confirmAction } from '../../ui/confirm/confirm.js';
import { t } from '../../shell/i18n.js';
import { auth } from '../../services/auth.js';
import { appBase } from '../routes.js';

export function kmAccountProfile() {
    return {
        form: { display_name: '', email: '' },
        original: '',
        errors: {},
        saving: false,
        code: '',
        codeError: '',
        confirming: false,
        photoBusy: false,
        phone: '',
        phoneError: '',
        phoneBusy: false,
        phoneCode: '',
        phoneCodeError: '',
        deleting: false,
        deleteOpen: false,
        deleteForm: { password: '', confirm: '' },
        deleteErrors: {},
        fmt,

        init() {
            if (this.$store.session.me) this.fill(this.me);
            // Oturum sonradan gelir (app açılışı) ya da başka yerde değişir: düzenlenmiyorsa form da güncellenir.
            this.$watch('$store.session.me', (me) => me && (!this.original || !this.dirty) && this.fill(me));
        },

        get me() {
            return this.$store.session.me || {};
        },

        get dirty() {
            return JSON.stringify(this.form) !== this.original;
        },

        /** Doğrulanmayı bekleyen yeni adres. */
        get pending() {
            return this.me.email_pending || '';
        },

        get capabilityGroups() {
            return this.me.capability_groups || [];
        },

        fill(me) {
            this.form = { display_name: me.display_name || '', email: me.email || '' };
            this.original = JSON.stringify(this.form);
            this.phone = me.phone || '';
        },

        /** SMS ile doğrulanmayı bekleyen yeni numara. */
        get phonePending() {
            return this.me.phone_pending || '';
        },

        /** Numara bugünkünden farklı mı (boşluk ve yazım farkı sunucuda; burada yalnızca düğme için). */
        get phoneDirty() {
            return this.phone.trim() !== (this.me.phone || '');
        },

        /** Bugünkü numara doğrulanmamış ve SMS var: aynı numarayla kod istenir. */
        get phoneVerifiable() {
            return !!this.me.sms && !!this.me.phone && !this.me.phone_verified && !this.phonePending && !this.phoneDirty;
        },

        /** Hesabın uçları güncel hesabı döndürür: oturuma ve forma yazılır. */
        apply(me) {
            const account = this.$store.session.set(me);
            this.fill(account);
            return account;
        },

        async save() {
            if (!this.dirty || this.saving) return;
            this.saving = true;
            this.errors = {};
            const before = this.pending;
            try {
                const me = this.apply(await accountApi.save(this.form));
                if (me.email_pending && me.email_pending !== before) toast.info(t('app.account.codeSent', { email: me.email_pending }), { duration: 8000 });
                else toast.success(t('profile.saved'));
            } catch (error) {
                this.errors = error.details?.fields || {};
                toast.error(error);
            } finally {
                this.saving = false;
            }
        },

        async confirmEmail() {
            if (this.confirming || this.code.trim().length < 6) return;
            this.confirming = true;
            this.codeError = '';
            try {
                this.apply(await accountApi.confirmEmail(this.code.trim()));
                this.code = '';
                toast.success(t('app.account.emailChanged'));
            } catch (error) {
                this.codeError = error.details?.fields?.code || error.message;
            } finally {
                this.confirming = false;
            }
        },

        async resendCode() {
            try {
                this.apply(await accountApi.resendEmail());
                toast.success(t('app.account.codeResent', { email: this.pending }));
            } catch (error) {
                toast.error(error);
            }
        },

        async cancelEmail() {
            try {
                this.apply(await accountApi.cancelEmail());
                this.code = '';
                this.codeError = '';
                toast.success(t('app.account.emailCancelled'));
            } catch (error) {
                toast.error(error);
            }
        },

        async savePhone(value = this.phone) {
            if (this.phoneBusy) return;
            this.phoneBusy = true;
            this.phoneError = '';
            const before = this.phonePending;
            try {
                const me = this.apply(await accountApi.savePhone(String(value).trim()));
                if (me.phone_pending && me.phone_pending !== before) toast.info(t('app.account.phoneCodeSent', { phone: me.phone_pending }), { duration: 8000 });
                else toast.success(t(me.phone ? 'app.account.phoneSaved' : 'app.account.phoneRemoved'));
            } catch (error) {
                this.phoneError = error.details?.fields?.phone || error.message;
            } finally {
                this.phoneBusy = false;
            }
        },

        removePhone() {
            this.phone = '';
            return this.savePhone('');
        },

        async confirmPhone() {
            if (this.phoneBusy || this.phoneCode.trim().length < 6) return;
            this.phoneBusy = true;
            this.phoneCodeError = '';
            try {
                this.apply(await accountApi.confirmPhone(this.phoneCode.trim()));
                this.phoneCode = '';
                toast.success(t('app.account.phoneChanged'));
            } catch (error) {
                this.phoneCodeError = error.details?.fields?.code || error.details?.fields?.phone || error.message;
            } finally {
                this.phoneBusy = false;
            }
        },

        async resendPhone() {
            try {
                this.apply(await accountApi.resendPhone());
                toast.success(t('app.account.phoneCodeResent', { phone: this.phonePending }));
            } catch (error) {
                toast.error(error);
            }
        },

        async cancelPhone() {
            try {
                this.apply(await accountApi.cancelPhone());
                this.phoneCode = '';
                this.phoneCodeError = '';
                toast.success(t('app.account.phoneCancelled'));
            } catch (error) {
                toast.error(error);
            }
        },

        async deleteAccount() {
            if (this.deleting) return;
            this.deleting = true;
            this.deleteErrors = {};
            try {
                await accountApi.deleteAccount(this.deleteForm);
                auth.clear();
                this.$store.session.clear();
                toast.success(t('app.account.deleted'));
                // Sitenin bu dildeki ana sayfası (`/app/` → `/`, `/en/app/` → `/en/`).
                window.location.replace(appBase().replace(/app\/$/, '') || '/');
            } catch (error) {
                this.deleteErrors = error.details?.fields || {};
                if (!error.details?.fields) toast.error(error);
                this.deleting = false;
            }
        },

        pickPhoto() {
            this.$refs.photo?.click();
        },

        async uploadPhoto(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (!file || this.photoBusy) return;
            this.photoBusy = true;
            try {
                this.apply(await accountApi.uploadAvatar(file));
                toast.success(t('app.account.photoSaved'));
            } catch (error) {
                toast.error(error);
            } finally {
                this.photoBusy = false;
            }
        },

        async removePhoto() {
            const ok = await confirmAction({ title: t('app.account.photoRemoveTitle'), message: t('app.account.photoRemoveMessage'), confirmText: t('app.account.photoRemove'), tone: 'danger' });
            if (!ok) return;
            this.photoBusy = true;
            try {
                this.apply(await accountApi.removeAvatar());
                toast.success(t('app.account.photoRemoved'));
            } catch (error) {
                toast.error(error);
            } finally {
                this.photoBusy = false;
            }
        },
    };
}
