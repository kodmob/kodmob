/**
 * Kullanıcılar (/panel/kullanicilar): ortak çoklu kullanıcı yönetimi (kodmob-core Modules/Users).
 *
 * - Liste ortak tablodur: aktif / pasif sekmeleri, rol süzgeci, arama, CSV. Satırda
 *   "Düzenle", menüde "Pasife al / Aktifleştir", "Oturumlarını kapat".
 * - Yan panel: ekleme ve düzenleme formu (ad, kullanıcı adı, e-posta, telefon, rol, şifre),
 *   açık oturumları ve son işlemleri. `/panel/kullanicilar/4` doğrudan açar (İşlem Geçmişi bağlantısı).
 * - Kullanıcı silinmez, pasife alınır: işlem geçmişindeki adı korunur, oturumları hemen kapanır.
 * - SMS ve e-posta (`km_message_users`): satır menüsü, toplu işlem ve yan panelden; yazma penceresi
 *   (`compose`). SMS düğmeleri yalnızca Ayarlar > SMS ayarlıyken görünür; telefonu / e-postası
 *   olmayan atlanır. SMS boy sayısı yazarken hesaplanır (domain/sms.js). Tek kişiye e-posta hemen,
 *   çok kişiye arka planda gider.
 *
 * Görmek `km_view_users`, değiştirmek `km_manage_users`. Yönetici hesabını yalnızca
 * Yönetici düzenler; son aktif Yönetici korunur (sunucu denetler).
 */
import { api } from './api.js';
import { fmt } from '../domain/format.js';
import { toast } from '../ui/toast.js';
import { confirmAction } from '../ui/confirm/confirm.js';
import { analyze, MAX_PARTS } from '../domain/sms.js';
import { passwordStrength } from '../domain/password-strength.js';
import { t } from '../shell/i18n.js';

const EMPTY = { username: '', display_name: '', email: '', phone: '', role: 'editor', password: '', weak_password: false };

/** Şifre gücü göstergesinin dolu dilim rengi (Tailwind sınıfları burada yazılı olmalı). */
const METER_FILL = { danger: 'bg-danger', warning: 'bg-warning', success: 'bg-success' };
const METER_TEXT = { danger: 'text-danger', warning: 'text-warning-ink', success: 'text-success-ink' };

/** Okunabilir rastgele şifre: harf + rakam + işaret (karışan 0/O, 1/l yok). */
export function generatePassword(length = 14) {
    const sets = ['abcdefghjkmnpqrstuvwxyz', 'ABCDEFGHJKMNPQRSTUVWXYZ', '23456789', '-_.!?'];
    const bytes = crypto.getRandomValues(new Uint32Array(length));
    const all = sets.join('');
    const chars = [...bytes].map((b, i) => (i < sets.length ? sets[i][b % sets[i].length] : all[b % all.length]));
    for (let i = chars.length - 1; i > 0; i--) {
        const j = bytes[i] % (i + 1);
        [chars[i], chars[j]] = [chars[j], chars[i]];
    }
    return chars.join('');
}

export function kmUsers(route = {}) {
    return {
        // init / destroy'da atananlar burada tanımlı olmalı: Alpine bileşende olmayan özelliği en dıştaki bileşene
        // (panel) yazar; ör. kapanan görünümün `destroyed`'ı sonraki görünüme geçerdi.
        _onRoute: null,
        _options: null,
        options: { roles: [], statuses: [], password_min: 10, password_weak_min: 4, messaging: { sms: false, mail: true } },
        grid: null,
        user: null,
        tab: 'info',
        form: { ...EMPTY },
        errors: {},
        saving: false,
        loadingDetail: false,
        showPassword: false,
        compose: { open: false, channel: 'sms', rows: [], subject: '', message: '', sending: false, errors: {} },
        MAX_PARTS,
        fmt,

        async init() {
            this.grid = this.gridConfig();
            await this.loadOptions();
            if (route.id) this.edit({ id: route.id });
            this._onRoute = (e) => e.detail?.id && this.edit({ id: e.detail.id });
            window.addEventListener('km-route', this._onRoute);
        },

        destroy() {
            window.removeEventListener('km-route', this._onRoute);
        },

        get canManage() {
            return this.$store.session.can('km_manage_users');
        },

        get canSms() {
            return this.$store.session.can('km_message_users') && !!this.options.messaging?.sms;
        },

        get canMail() {
            return this.$store.session.can('km_message_users') && this.options.messaging?.mail !== false;
        },

        gridConfig() {
            return {
                id: 'users',
                syncUrl: true,
                source: (q) => api.users(q),
                pageSize: 25,
                pageSizes: [25, 50, 100],
                sort: { key: 'display_name', order: 'asc' },
                values: { status: 'active' },
                live: { types: ['user'] },
                exportName: 'kullanicilar',
                empty: { title: t('users.empty'), text: t('users.emptyText'), icon: 'users' },
                columns: [
                    { key: 'display_name', label: t('users.col.name'), sortable: true, strong: true, card: 'title' },
                    { key: 'username', label: t('users.username'), sortable: true, mono: true, card: 'subtitle' },
                    { key: 'role_label', label: t('users.role'), sortable: true, sortKey: 'role', filterBy: 'role', filterValue: 'role', card: 'spec' },
                    { key: 'status', label: t('grid.status'), badge: 'user', card: 'badge' },
                    { key: 'email', label: t('profile.email'), hideBelow: 'lg', muted: true, card: 'meta' },
                    { key: 'phone', label: t('profile.phone'), hideBelow: 'xl', muted: true, hidden: true },
                    { key: 'sessions', label: t('users.col.session'), format: 'number', hideBelow: 'lg', card: 'spec' },
                    { key: 'two_factor', label: t('users.col.twoFactor'), chips: (r) => (r?.two_factor ? [{ label: t('ui.on'), tone: 'success', title: t('users.twoFactorOn') }] : []), hideBelow: 'xl' },
                    { key: 'last_login_at', label: t('users.col.lastLogin'), format: 'relative', sortable: true, hideBelow: 'md', card: 'spec' },
                    { key: 'created_at', label: t('users.col.created'), format: 'date', sortable: true, hidden: true, hideBelow: 'xl' },
                ],
                filters: [
                    { key: 'q', type: 'search', placeholder: t('users.searchPlaceholder') },
                    { key: 'status', type: 'tabs', label: t('grid.status'), statusKind: 'user' },
                    { key: 'role', type: 'select', label: t('users.role'), options: [], loadOptions: async () => (await api.userOptions()).roles },
                ],
                rowActions: [
                    { key: 'edit', label: t('ui.edit'), primary: true, open: true },
                    { key: 'deactivate', label: t('users.deactivate'), icon: 'ban', tone: 'danger', can: 'km_manage_users', when: (r) => r.status === 'active' && !r.is_self },
                    { key: 'activate', label: t('users.activate'), icon: 'check-circle', can: 'km_manage_users', when: (r) => r.status !== 'active' },
                    { key: 'sessions', label: t('users.endSessions'), icon: 'logout', can: 'km_manage_users', when: (r) => r.sessions > 0 && !r.is_self },
                    { key: 'sms', label: t('users.sendSms'), icon: 'message', can: 'km_message_users', when: (r) => !!r.phone && this.canSms },
                    { key: 'mail', label: t('users.sendMail'), icon: 'mail', can: 'km_message_users', when: (r) => !!r.email && this.canMail },
                    { key: 'two_factor', label: t('users.reset2fa'), icon: 'shield', tone: 'danger', can: 'km_manage_users', when: (r) => r.two_factor && !r.is_self },
                ],
                bulkActions: [
                    { key: 'deactivate', label: t('users.deactivate'), icon: 'ban', tone: 'danger', can: 'km_manage_users' },
                    { key: 'activate', label: t('users.activate'), icon: 'check-circle', can: 'km_manage_users' },
                    { key: 'sms', label: t('users.sendSms'), icon: 'message', can: 'km_message_users', when: () => this.canSms },
                    { key: 'mail', label: t('users.sendMail'), icon: 'mail', can: 'km_message_users', when: () => this.canMail },
                ],
                deletable: false,
            };
        },

        reload() {
            window.dispatchEvent(new CustomEvent('grid-reload', { detail: { id: 'users' } }));
        },

        async onAction({ action, row }) {
            if (action === 'deactivate') return this.setActive(row, false);
            if (action === 'activate') return this.setActive(row, true);
            if (action === 'sessions') return this.endSessions(row);
            if (action === 'two_factor') return this.resetTwoFactor(row);
            if (action === 'sms' || action === 'mail') return this.openCompose(action, [row]);
        },

        async onBulk({ action, rows }) {
            if (action === 'sms' || action === 'mail') return this.openCompose(action, rows);
            const list = rows.filter((r) => (action === 'deactivate' ? r.status === 'active' && !r.is_self : r.status !== 'active'));
            if (!list.length) return toast.info(t('users.noneWaiting'));
            const ok = await confirmAction({
                title: action === 'deactivate' ? t('users.bulkDeactivateTitle', { count: list.length }) : t('users.bulkActivateTitle', { count: list.length }),
                message: action === 'deactivate' ? t('users.bulkDeactivateText') : t('users.bulkActivateText'),
                confirmText: action === 'deactivate' ? t('users.deactivate') : t('users.activate'),
                tone: action === 'deactivate' ? 'danger' : 'primary',
            });
            if (!ok) return;
            let done = 0;
            for (const row of list) {
                try {
                    await (action === 'deactivate' ? api.deactivateUser(row.id) : api.activateUser(row.id));
                    done += 1;
                } catch (error) {
                    toast.error(`${row.display_name}: ${error.message}`);
                }
            }
            if (done) toast.success(t('users.bulkDone', { count: done }));
            this.reload();
        },

        async setActive(row, active) {
            if (!active) {
                const ok = await confirmAction({
                    title: t('users.deactivateTitle', { name: row.display_name }),
                    message: t('users.deactivateText'),
                    confirmText: t('users.deactivate'),
                    tone: 'danger',
                });
                if (!ok) return;
            }
            try {
                const user = await (active ? api.activateUser(row.id) : api.deactivateUser(row.id));
                toast.success(active ? t('users.activated', { name: user.display_name }) : t('users.deactivated', { name: user.display_name }));
                if (this.user?.id === row.id) this.user = { ...this.user, ...user };
                this.reload();
            } catch (error) {
                toast.error(error);
            }
        },

        async endSessions(row) {
            const ok = await confirmAction({
                title: t('users.endSessionsTitle', { name: row.display_name }),
                message: t('users.endSessionsText'),
                confirmText: t('users.endSessionsConfirm'),
                tone: 'danger',
            });
            if (!ok) return;
            try {
                const res = await api.endUserSessions(row.id);
                toast.success(t('profile.sessions.endedMany', { count: res.ended }));
                if (this.user?.id === row.id) this.edit(row);
                this.reload();
            } catch (error) {
                toast.error(error);
            }
        },

        /** Telefonunu kaybeden kullanıcı: iki adımlı doğrulama kapanır, oturumları kapatılır. */
        async resetTwoFactor(row) {
            const ok = await confirmAction({
                title: t('users.reset2faTitle', { name: row.display_name }),
                message: t('users.reset2faText'),
                confirmText: t('users.reset'),
                tone: 'danger',
            });
            if (!ok) return;
            try {
                const user = await api.resetUserTwoFactor(row.id);
                toast.success(t('users.reset2faDone', { name: user.display_name }));
                if (this.user?.id === row.id) this.user = { ...this.user, ...user };
                this.reload();
            } catch (error) {
                toast.error(error);
            }
        },

        // ------------------------------------------------------------ SMS / e-posta
        openCompose(channel, rows) {
            const field = channel === 'sms' ? 'phone' : 'email';
            const list = rows.map((r) => ({ id: r.id, name: r.display_name, ok: !!String(r[field] || '').trim() }));
            if (!list.some((r) => r.ok)) {
                return toast.info(channel === 'sms' ? t('users.noPhones') : t('users.noEmails'));
            }
            this.compose = { open: true, channel, rows: list, subject: '', message: '', sending: false, errors: {} };
            this.$nextTick(() => this.$root.querySelector('[data-compose-first]')?.focus());
        },

        closeCompose() {
            if (!this.compose.sending) this.compose.open = false;
        },

        get composeTargets() {
            return (this.compose?.rows || []).filter((r) => r.ok);
        },

        get composeSkipped() {
            return (this.compose?.rows || []).filter((r) => !r.ok);
        },

        get smsInfo() {
            return analyze(this.compose?.message || '');
        },

        get composeReady() {
            const c = this.compose;
            if (!c.open || c.sending || !c.message.trim()) return false;
            if (c.channel === 'mail') return !!c.subject.trim();
            const info = this.smsInfo;
            return !info.unsupported.length && info.parts <= MAX_PARTS;
        },

        names(list, max = 6) {
            const shown = list.slice(0, max).map((r) => r.name).join(', ');
            return list.length > max ? t('users.andMore', { names: shown, count: list.length - max }) : shown;
        },

        async sendCompose() {
            const c = this.compose;
            if (!this.composeReady) return;
            c.sending = true;
            c.errors = {};
            const ids = this.composeTargets.map((r) => r.id);
            try {
                const res = c.channel === 'sms' ? await api.smsUsers(ids, c.message) : await api.mailUsers(ids, c.subject, c.message);
                if (c.channel === 'sms') toast.success(t('users.smsSent', { count: res.sent, parts: res.parts }));
                else if (res.queued) toast.success(t('users.mailQueued', { count: res.sent }));
                else toast.success(t('users.mailSent'));
                if (res.skipped?.length) toast.info(t('users.notSent', { list: res.skipped.map((s) => `${s.name} (${s.reason})`).join(', ') }));
                c.sending = false;
                c.open = false;
            } catch (error) {
                c.errors = error.details?.fields || {};
                toast.error(error);
                c.sending = false;
            }
        },

        // ------------------------------------------------------------ yan panel
        /** Roller ve şifre kuralı; sayfa açılışında bir kez (istek sürerken aynı söz paylaşılır). */
        loadOptions() {
            this._options ??= api.userOptions().then(
                (options) => (this.options = options),
                (error) => {
                    this._options = null;
                    toast.error(error);
                },
            );
            return this._options;
        },

        async create() {
            // Seçenekler gelmeden "Yeni kullanıcı"ya basılırsa rol boş kalmasın.
            if (!this.options.roles.length) await this.loadOptions();
            this.user = { id: 0 };
            this.tab = 'info';
            const offered = this.options.roles.filter((r) => !r.hidden);
            this.form = { ...EMPTY, role: offered.find((r) => r.value === 'editor') ? 'editor' : offered[0]?.value || '', password: generatePassword() };
            this.showPassword = true;
            this.errors = {};
        },

        async edit(row) {
            this.user = { id: row.id, display_name: row.display_name || '' };
            this.tab = 'info';
            this.errors = {};
            this.showPassword = false;
            this.loadingDetail = true;
            try {
                const user = await api.user(row.id);
                this.user = user;
                this.form = { username: user.username, display_name: user.display_name, email: user.email, phone: user.phone, role: user.role, password: '', weak_password: false };
            } catch (error) {
                toast.error(error);
                this.user = null;
            } finally {
                this.loadingDetail = false;
            }
        },

        close() {
            this.user = null;
        },

        get isNew() {
            return this.user && !this.user.id;
        },

        get readonly() {
            return !this.canManage || (this.user?.role === 'admin' && !this.$store.session.isAdmin);
        },

        /** Formdaki roller: projenin gizlediği hazır rol (config/project.php `roles`) yalnızca o roldeki kullanıcıda. */
        get roleChoices() {
            return this.options.roles.filter((r) => !r.hidden || r.value === this.form.role);
        },

        /** Şifre alanının altındaki güç göstergesi (tahmin; kural sunucuda). */
        get strength() {
            return passwordStrength(this.form.password, { username: this.form.username });
        },

        /** Göstergenin dört diliminden i'incisi (1–4) dolu mu; doluysa rengi. */
        meterClass(i) {
            const s = this.strength;
            return i <= Math.max(1, s.score) ? METER_FILL[s.tone] : 'bg-line';
        },

        get meterText() {
            return METER_TEXT[this.strength.tone] || 'text-muted';
        },

        /** Şifre kuralının açıklaması: zayıf şifreye izin verilince yalnızca en az uzunluk. */
        get passwordHelp() {
            const rule = this.form.weak_password
                ? t('users.weakRule', { count: this.options.password_weak_min || 4 })
                : t('users.passwordRule', { count: this.options.password_min });
            return `${rule} ${this.isNew ? t('users.passwordNew') : t('users.passwordChange')}`;
        },

        roleDescription(slug) {
            return this.options.roles.find((r) => r.value === slug)?.description || '';
        },

        newPassword() {
            this.form.password = generatePassword();
            this.showPassword = true;
        },

        async save() {
            if (this.saving || this.readonly) return;
            this.saving = true;
            this.errors = {};
            try {
                const body = { ...this.form };
                if (!this.isNew && !body.password) {
                    delete body.password;
                    delete body.weak_password;
                }
                const user = this.isNew ? await api.createUser(body) : await api.updateUser(this.user.id, body);
                toast.success(this.isNew ? t('users.added', { name: user.display_name }) : t('users.saved'));
                this.reload();
                await this.edit(user);
            } catch (error) {
                this.errors = error.details?.fields || {};
                toast.error(error);
            } finally {
                this.saving = false;
            }
        },

        async copyPassword() {
            try {
                await navigator.clipboard.writeText(this.form.password);
                toast.success(t('users.copied'));
            } catch {
                toast.error(t('users.copyFailed'));
            }
        },
    };
}
