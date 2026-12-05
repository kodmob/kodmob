/**
 * Lisans (/panel/lisans): programın ve ayrı lisanslı modüllerin lisansı (kodmob-core Core\License;
 * docs/lisans-kilidi-raporu.md). Anahtar girme / kaldırma, "Şimdi yenile" (sunucudan kira) ve internetsiz yenileme
 * için kira dosyası. Anahtarın kendisi sunucudan hiç dönmez; ekranda lisans kodu görünür.
 *
 * Kilit yalnızca `KODMOB_LICENSE=enforce` iken çalışır (masaüstü ve canlı paket); geliştirmede ekran "kapalı" der.
 */
import { api } from './api.js';
import { toast } from '../ui/toast.js';
import { confirmAction } from '../ui/confirm/confirm.js';
import { copyText } from '../ui/clipboard.js';

/** Durum → rozet. */
const TONE = { allow: 'badge-success', readonly: 'badge-warning', blocked: 'badge-danger' };
const STATE_TONE = { off: 'badge-neutral', trial: 'badge-primary', grace: 'badge-warning' };
const USAGE = { users: 'Etkin kullanıcı', sites: 'Proje', modules: 'Açık araç' };

export function kmLicense() {
    return {
        info: null,
        loading: true,
        error: '',
        busy: false,
        key: '',
        lease: '',
        showLease: false,

        async init() {
            await this.load();
        },

        async load() {
            this.loading = true;
            this.error = '';
            try {
                this.info = await api.license();
            } catch (e) {
                this.error = e?.message || 'Lisans bilgisi alınamadı.';
            } finally {
                this.loading = false;
            }
        },

        get items() {
            return this.info?.items || [];
        },
        get enforced() {
            return this.info?.mode === 'enforce';
        },
        get canManage() {
            return this.$store.session.can('km_manage_license') && this.info?.main !== false;
        },
        get usage() {
            const u = this.info?.usage || {};
            return Object.keys(USAGE).filter((k) => k in u).map((k) => ({ label: USAGE[k], value: Array.isArray(u[k]) ? (u[k].join(', ') || 'yok') : u[k] }));
        },

        badge(item) {
            return STATE_TONE[item.state] || TONE[item.effect] || 'badge-neutral';
        },
        scopeText: (item) => (item.scope === 'module' ? 'Modül' : 'Program'),
        date: (d) => (d ? new Date(`${d}T00:00:00`).toLocaleDateString('tr-TR', { day: 'numeric', month: 'long', year: 'numeric' }) : '—'),

        /** Ekranda gösterilen tarih satırları (boş olanlar gizli). */
        dates(item) {
            return [
                ['Deneme bitişi', item.trial_until],
                ['Lisans bitişi', item.key ? (item.expires_at || 'süresiz') : null],
                ['Hoşgörü bitişi', item.grace_until && item.state === 'grace' ? item.grace_until : null],
                ['Son yenileme', item.lease_issued],
                ['Yenilenmesi gereken', item.key ? item.lease_until : null],
            ].filter(([, v]) => v).map(([label, v]) => ({ label, value: v === 'süresiz' ? v : this.date(v) }));
        },

        async saveKey() {
            if (!this.key.trim()) return;
            this.busy = true;
            try {
                const state = await api.saveLicenseKey(this.key.trim());
                this.key = '';
                await this.afterChange();
                if (state.effect === 'allow') toast.success(`${state.label}: ${state.message}.`);
                else toast.warning(`${state.label}: ${state.message}.`);
            } catch (e) {
                toast.error(e);
            } finally {
                this.busy = false;
            }
        },

        async removeKey(item) {
            const ok = await confirmAction({
                title: 'Lisans anahtarı kaldırılsın mı?',
                message: `${item.label} lisanssız kalır: deneme süresi bittiyse kayıtlar salt okunur olur. Anahtarı sonra yeniden girebilirsiniz.`,
                confirmText: 'Kaldır',
                tone: 'danger',
            });
            if (!ok) return;
            this.busy = true;
            try {
                await api.removeLicenseKey(item.product);
                await this.afterChange();
                toast.success('Lisans anahtarı kaldırıldı.');
            } catch (e) {
                toast.error(e);
            } finally {
                this.busy = false;
            }
        },

        async refresh() {
            this.busy = true;
            try {
                const { items } = await api.refreshLicense();
                await this.afterChange();
                const failed = (items || []).find((i) => i.error);
                if (!items?.length) toast.info('Yenilenecek lisans anahtarı yok.');
                else if (failed) toast.warning(failed.error);
                else toast.success('Lisans yenilendi.');
            } catch (e) {
                toast.error(e);
            } finally {
                this.busy = false;
            }
        },

        async readLeaseFile(event) {
            const file = event.target.files?.[0];
            if (file) this.lease = (await file.text()).trim();
            event.target.value = '';
        },

        async importLease() {
            if (!this.lease.trim()) return;
            this.busy = true;
            try {
                const state = await api.importLicenseLease(this.lease.trim());
                this.lease = '';
                this.showLease = false;
                await this.afterChange();
                toast.success(`${state.label}: ${state.message}.`);
            } catch (e) {
                toast.error(e);
            } finally {
                this.busy = false;
            }
        },

        async copyDevice() {
            if (await copyText(this.info?.device || '')) toast.success('Cihaz kimliği kopyalandı.');
        },

        /** Ekran ve üst şerit (oturumun /me'si) birlikte güncellenir. */
        async afterChange() {
            await Promise.all([this.load(), this.$store.session.load().catch(() => {})]);
        },
    };
}
