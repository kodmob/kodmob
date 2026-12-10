/**
 * Duyurular (/yonetim/duyurular; 6.0, K39; kodmob-core Modules\Announcements). Yazılan duyuru app'te giriş yapmış
 * herkese açılır pencereyle çıkar; kişi kapatınca bir daha çıkmaz. Yayın zamanı geleceğe zamanlanabilir, bitiş günü
 * geçen app'ten kalkar (burada "Bitti" olarak kalır). Kartta kaç kişinin okuduğu.
 *
 * Ayarlar (yalnızca Sistem Yöneticisi): telefon uygulamasının Firebase servis hesabı; bütün anlık bildirimlerin ortak
 * anahtarı, ekrandaki yeri burası (eskiden Sistem Ayarları › Anlık bildirim).
 */
import { api } from './api.js';
import { fmt } from '../domain/format.js';
import { fieldErrors } from '../domain/errors.js';
import { toast } from '../ui/toast.js';
import { confirmAction } from '../ui/confirm/confirm.js';
import { t } from '../shell/i18n.js';

const GROUP = 'Duyurular';
const blank = () => ({ id: null, title: '', body: '', link: '', pinned: false, starts_at: '', ends_at: '' });

export function kmAnnouncements() {
    return {
        fmt,
        loading: true,
        items: [],
        // Pencere açık / kapalı ayrı (form boşalmaz; kapanırken şablonun ifadeleri null okumasın).
        editing: false,
        form: blank(),
        busy: false,
        errors: {},
        settings: { items: [], values: {}, original: {}, errors: {}, saving: false },

        async init() {
            await this.load();
            if (this.$store.session.can('km_manage_system')) this.loadSettings();
        },

        async load() {
            try {
                this.items = (await api.announcements()).items;
            } catch (error) {
                toast.error(error);
            } finally {
                this.loading = false;
            }
        },

        statusLabel(item) {
            return t(`announcements.status.${item.status}`);
        },

        statusTone(item) {
            return { live: 'badge-success', scheduled: 'badge-info', ended: 'badge-neutral' }[item.status] || 'badge-neutral';
        },

        create() {
            this.form = blank();
            this.errors = {};
            this.editing = true;
        },

        edit(item) {
            this.form = { ...blank(), ...item, link: item.link || '', starts_at: (item.starts_at || '').slice(0, 16), ends_at: item.ends_at || '' };
            this.errors = {};
            this.editing = true;
        },

        async save() {
            if (this.busy) return;
            this.busy = true;
            this.errors = {};
            const { id, title, body, link, pinned, starts_at, ends_at } = this.form;
            const payload = { title, body, link, pinned, starts_at, ends_at };
            try {
                await (id ? api.updateAnnouncement(id, payload) : api.createAnnouncement(payload));
                toast.success(t(id ? 'announcements.updated' : 'announcements.created'));
                this.editing = false;
                await this.load();
            } catch (error) {
                this.errors = fieldErrors(error);
                if (!Object.keys(this.errors).length) toast.error(error);
            } finally {
                this.busy = false;
            }
        },

        async remove(item) {
            if (!(await confirmAction({ title: t('announcements.deleteTitle'), message: t('announcements.deleteText', { title: item.title }), confirmText: t('ui.delete'), tone: 'danger' }))) return;
            try {
                await api.deleteAnnouncement(item.id);
                toast.success(t('announcements.deleted'));
                await this.load();
            } catch (error) {
                toast.error(error);
            }
        },

        // ------------------------------------------------------------ ayarlar (Firebase servis hesabı)
        async loadSettings() {
            try {
                const items = (await api.settingsGroup(GROUP)).items;
                const values = Object.fromEntries(items.map((i) => [i.key, i.value]));
                this.settings = { items, values, original: { ...values }, errors: {}, saving: false };
            } catch {
                /* ayar okunamazsa kutu çıkmaz */
            }
        },

        hasOptions(item) {
            return item.options && Object.keys(item.options).length > 0;
        },

        get changedSettings() {
            return Object.keys(this.settings.values).filter((k) => this.settings.values[k] !== this.settings.original[k]);
        },

        async saveSettings() {
            const st = this.settings;
            if (!this.changedSettings.length || st.saving) return;
            st.saving = true;
            try {
                const result = await api.saveSettings(Object.fromEntries(this.changedSettings.map((k) => [k, st.values[k]])));
                st.errors = result.errors || {};
                const items = result.items.filter((i) => i.group === GROUP);
                st.items = items;
                st.values = Object.fromEntries(items.map((i) => [i.key, i.value]));
                st.original = { ...st.values };
                Object.keys(st.errors).length ? toast.error(t('announcements.settingsFailed')) : toast.success(t('announcements.settingsSaved'));
            } catch (error) {
                toast.error(error);
            } finally {
                st.saving = false;
            }
        },
    };
}
