/**
 * App › Hesabım › Giriş yöntemleri › Bağlı hesaplar (`kmIdentities`; 6.0, 3g1, K61): Google, Apple… (paketlerden,
 * yönlendirmeli giriş yöntemleri). Bağlama sağlayıcıya gider; dönüş bu sayfaya `?linked=` ya da `?link_error=` ile.
 * Son giriş yöntemi kaldırılamaz (sunucu söyler).
 */
import { accountApi } from './api.js';
import { toast } from '../../ui/toast.js';
import { confirmAction } from '../../ui/confirm/confirm.js';
import { t } from '../../shell/i18n.js';

const LINK_ERRORS = ['elsewhere', 'expired', 'failed'];

/** Adresten okur ve siler (geçmişte kalmasın). */
function take(name) {
    const params = new URLSearchParams(window.location.search);
    const value = params.get(name);
    if (value === null) return null;
    params.delete(name);
    const query = params.toString();
    window.history.replaceState(window.history.state, '', window.location.pathname + (query ? `?${query}` : '') + window.location.hash);
    return value;
}

export function kmIdentities() {
    return {
        accounts: [],
        loaded: false,
        busy: '',

        async init() {
            const linked = take('linked');
            const failed = take('link_error');
            if (linked) toast.success(t('app.account.identityLinked'));
            if (failed) toast.error(t(`app.account.linkError.${LINK_ERRORS.includes(failed) ? failed : 'failed'}`));
            await this.load();
        },

        async load() {
            try {
                this.accounts = (await accountApi.identities()).accounts || [];
            } catch (error) {
                toast.error(error);
            } finally {
                this.loaded = true;
            }
        },

        async link(item) {
            if (this.busy) return;
            this.busy = item.key;
            try {
                const res = await accountApi.linkIdentity(item.key, document.documentElement.lang || '');
                window.location.assign(res.url);
            } catch (error) {
                toast.error(error);
                this.busy = '';
            }
        },

        async unlink(item) {
            if (this.busy) return;
            const ok = await confirmAction({
                title: t('app.account.unlinkTitle'),
                message: t('app.account.unlinkMessage', { name: item.label }),
                confirmText: t('app.account.unlink'),
                danger: true,
            });
            if (!ok) return;
            this.busy = item.key;
            try {
                this.accounts = (await accountApi.unlinkIdentity(item.key)).accounts || [];
                toast.success(t('app.account.unlinked'));
            } catch (error) {
                toast.error(error);
            } finally {
                this.busy = '';
            }
        },
    };
}
