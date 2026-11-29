/**
 * Profilim > Geçiş anahtarları (`kmPasskeys`; kodmob-core Auth\Services\Passkeys, docs/done-giris-kurtarma-raporu.md).
 *
 * Ekle: ad (isteğe bağlı) → cihaz PIN'i / parmak izi / yüzü ister → anahtar kaydedilir. Girişte "Geçiş anahtarıyla
 * giriş" şifresiz açar ve iki adımlı doğrulamanın yerini tutar. Sil onay ister. Tarayıcı ya da adres uygun değilse
 * (IP adresi, HTTPS yok) neden yazılır.
 */
import { api } from './api.js';
import { toast } from '../ui/toast.js';
import { confirmAction } from '../ui/confirm/confirm.js';
import { creationOptions, passkeyError, passkeySupport, registrationJSON } from '../services/webauthn.js';

export function kmPasskeys() {
    return {
        items: [],
        loaded: false,
        name: '',
        busy: false,
        error: '',
        support: passkeySupport(),

        async init() {
            await this.load();
        },

        async load() {
            try {
                this.items = (await api.passkeys()).items || [];
            } catch (error) {
                this.error = error.message;
            } finally {
                this.loaded = true;
            }
        },

        async add() {
            if (this.busy) return;
            this.error = '';
            if (!this.support.ok) {
                this.error = this.support.reason;
                return;
            }
            this.busy = true;
            try {
                const options = await api.passkeyOptions();
                const credential = await navigator.credentials.create({ publicKey: creationOptions(options) });
                if (!credential) return;
                const item = await api.passkeyAdd(registrationJSON(credential, this.name.trim()));
                this.items = [...this.items, item];
                this.name = '';
                toast.success(`"${item.name}" eklendi. Girişte "Geçiş anahtarıyla giriş"i kullanabilirsiniz.`);
            } catch (error) {
                this.error = error.details?.fields ? Object.values(error.details.fields)[0] : passkeyError(error);
            } finally {
                this.busy = false;
            }
        },

        async remove(item) {
            const ok = await confirmAction({
                title: 'Geçiş anahtarını sil',
                message: `"${item.name}" ile artık giriş yapılamaz. Cihazdaki kayıt ayrıca cihazın ayarlarından silinebilir.`,
                confirmText: 'Sil',
                danger: true,
            });
            if (!ok) return;
            try {
                await api.passkeyDelete(item.id);
                this.items = this.items.filter((x) => x.id !== item.id);
                toast.success('Geçiş anahtarı silindi.');
            } catch (error) {
                toast.error(error.message);
            }
        },

        date(value) {
            if (!value) return '—';
            const d = new Date(String(value).replace(' ', 'T'));
            return Number.isNaN(d.getTime()) ? String(value) : d.toLocaleDateString('tr-TR', { day: 'numeric', month: 'long', year: 'numeric' });
        },
    };
}
