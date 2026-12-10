/**
 * App › Hesabım › Giriş yöntemleri (`kmAccountSignIn`; 6.0, 3f3a): şifre ve açık oturumlar. Aynı sayfada iki adımlı
 * doğrulama (two-factor.js) ve geçiş anahtarları (passkeys.js).
 *
 * - Şifre: şu anki şifreyle değiştirilir; bu cihaz dışındaki oturumlar kapanır. Şifresi olmayan hesap (yalnızca
 *   Google gibi bir yöntemle giren) şifreyi "Şifremi unuttum"la belirler.
 * - Oturumlarım: açık oturumlar (cihaz, IP, son etkinlik; bu cihaz işaretli), tek tek ya da hepsi kapatılır.
 */
import { accountApi } from './api.js';
import { fmt } from '../../domain/format.js';
import { toast } from '../../ui/toast.js';
import { confirmAction } from '../../ui/confirm/confirm.js';
import { t } from '../../shell/i18n.js';

const EMPTY = () => ({ current_password: '', password: '', password_confirmation: '' });

export function kmAccountSignIn() {
    return {
        pw: EMPTY(),
        pwErrors: {},
        pwSaving: false,
        showPw: false,
        sessions: [],
        sessionsLoaded: false,
        fmt,

        init() {
            this.loadSessions();
        },

        get me() {
            return this.$store.session.me || {};
        },

        async changePassword() {
            if (this.pwSaving) return;
            this.pwSaving = true;
            this.pwErrors = {};
            try {
                const res = await accountApi.changePassword(this.pw);
                this.pw = EMPTY();
                toast.success(res.ended_sessions ? t('profile.password.changedEnded', { count: res.ended_sessions }) : t('profile.password.changed'));
                this.loadSessions();
                this.$store.session.load().catch(() => {});
            } catch (error) {
                this.pwErrors = error.details?.fields || {};
                toast.error(error);
            } finally {
                this.pwSaving = false;
            }
        },

        /** Şifre gücü: uzunluk + çeşitlilik (yalnızca yol gösterir; kural sunucudadır). */
        get strength() {
            const p = this.pw.password;
            if (!p) return null;
            let score = 0;
            if (p.length >= (this.me.password_min || 10)) score++;
            if (p.length >= 14) score++;
            if (/[a-zçğıöşü]/.test(p) && /[A-ZÇĞİÖŞÜ]/.test(p)) score++;
            if (/\d/.test(p)) score++;
            if (/[^\p{L}\d]/u.test(p)) score++;
            const levels = [[t('profile.password.veryWeak'), 'danger', 15], [t('profile.password.weak'), 'danger', 30], [t('profile.password.fair'), 'warning', 55], [t('profile.password.good'), 'success', 75], [t('profile.password.strong'), 'success', 90], [t('profile.password.veryStrong'), 'success', 100]];
            const [label, tone, width] = levels[score];
            return { label, tone, width };
        },

        async loadSessions() {
            try {
                this.sessions = (await accountApi.sessions()).items;
            } catch (error) {
                toast.error(error);
            } finally {
                this.sessionsLoaded = true;
            }
        },

        async endSession(s) {
            const ok = await confirmAction({ title: t('profile.sessions.endTitle'), message: t('profile.sessions.endMessage', { device: s.device, ip: s.ip }), confirmText: t('profile.sessions.end'), tone: 'danger' });
            if (!ok) return;
            try {
                await accountApi.endSession(s.id);
                toast.success(t('profile.sessions.ended'));
                this.loadSessions();
            } catch (error) {
                toast.error(error);
            }
        },

        async endOthers() {
            const ok = await confirmAction({ title: t('profile.sessions.endOthersTitle'), message: t('profile.sessions.endOthersMessage'), confirmText: t('profile.sessions.endAll'), tone: 'danger' });
            if (!ok) return;
            try {
                const res = await accountApi.endOtherSessions();
                toast.success(t('profile.sessions.endedMany', { count: res.ended }));
                this.loadSessions();
            } catch (error) {
                toast.error(error);
            }
        },
    };
}
