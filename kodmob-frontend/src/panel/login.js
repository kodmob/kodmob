/**
 * Giriş ekranı: kodmob-core oturumu (/v1/auth) ile kullanıcı adı + şifre. Başarıda kök bileşen
 * (`@signed-in` olayıyla) paneli açar. Hatalar sunucunun mesajıyla gösterilir (kilit,
 * hatalı şifre). İki adımlı doğrulama açık hesapta şifreden sonra kod adımı açılır
 * (uygulamadaki kod ya da yedek kod); "Geri" kullanıcı adı ve şifreye döner.
 *
 * Şifremi unuttum (docs/done-giris-kurtarma-raporu.md): `mode`
 *   login   kullanıcı adı + şifre; geçiş anahtarıyla giriş
 *   forgot  kullanıcı adı ya da e-posta → bağlantı / SMS kodu gönderilir (yanıt kişiden bağımsız)
 *   sent    e-postadaki bağlantı ya da burada SMS kodu / doğrulayıcı kodu / yedek kodla yeni şifre
 *   link    e-postadaki bağlantıyla açıldı (?sifirla=…; adresten hemen silinir): yeni şifre
 */
import { auth } from '../services/auth.js';
import { assertionJSON, passkeyError, passkeySupport, requestOptions } from '../services/webauthn.js';

export function kmLogin() {
    return {
        mode: 'login',
        username: '',
        password: '',
        code: '',
        needCode: false,
        show: false,
        busy: false,
        error: '',
        info: '',
        // şifremi unuttum
        forgotLogin: '',
        channels: { sms: false },
        resetMethod: 'sms',
        resetCode: '',
        resetToken: '',
        newPassword: '',
        newPassword2: '',
        passkey: passkeySupport(),

        init() {
            // E-postadaki bağlantı: anahtar adresten silinir (geçmişte ve yönlendirenlerde kalmasın).
            const params = new URLSearchParams(window.location.search);
            const token = params.get('sifirla');
            if (token) {
                this.resetToken = token;
                this.mode = 'link';
                params.delete('sifirla');
                const query = params.toString();
                window.history.replaceState(null, '', window.location.pathname + (query ? `?${query}` : '') + window.location.hash);
            }
        },

        async submit() {
            if (this.busy) return;
            this.error = '';
            this.info = '';
            if (!this.username.trim() || !this.password) {
                this.error = 'Kullanıcı adı ve şifre gerekli.';
                return;
            }
            if (this.needCode && !this.code.trim()) {
                this.error = 'Doğrulama kodunu girin.';
                return;
            }
            this.busy = true;
            try {
                const data = await auth.login(this.username.trim(), this.password, this.needCode ? this.code.trim() : '');
                this.password = '';
                this.code = '';
                this.needCode = false;
                this.$dispatch('signed-in', data);
            } catch (error) {
                if (error.code === 'otp_required') {
                    this.needCode = true;
                    this.$nextTick(() => document.getElementById('login-code')?.focus());
                } else {
                    if (error.code === 'jwt_auth_otp_invalid') this.code = '';
                    this.error = error.message;
                }
            } finally {
                this.busy = false;
            }
        },

        back() {
            this.needCode = false;
            this.code = '';
            this.error = '';
        },

        /** Geçiş anahtarıyla giriş: cihaz bu sitenin anahtarlarını listeler, PIN / parmak izi / yüz ister. */
        async passkeyLogin() {
            if (this.busy) return;
            this.error = '';
            this.info = '';
            if (!this.passkey.ok) {
                this.error = this.passkey.reason;
                return;
            }
            this.busy = true;
            try {
                const data = await auth.passkey(async (options) => {
                    const credential = await navigator.credentials.get({ publicKey: requestOptions(options) });
                    return credential ? assertionJSON(credential) : null;
                });
                if (data) this.$dispatch('signed-in', data);
            } catch (error) {
                this.error = passkeyError(error);
            } finally {
                this.busy = false;
            }
        },

        // ---------------------------------------------------------- şifremi unuttum
        forgotOpen() {
            this.mode = 'forgot';
            this.forgotLogin = this.username.trim();
            this.error = '';
            this.info = '';
            this.$nextTick(() => document.getElementById('forgot-login')?.focus());
        },

        toLogin(info = '') {
            this.mode = 'login';
            this.error = '';
            this.info = info;
            this.resetCode = '';
            this.newPassword = '';
            this.newPassword2 = '';
        },

        async forgotSubmit() {
            if (this.busy) return;
            this.error = '';
            if (!this.forgotLogin.trim()) {
                this.error = 'Kullanıcı adınızı ya da e-postanızı yazın.';
                return;
            }
            this.busy = true;
            try {
                const data = await auth.forgot(this.forgotLogin.trim());
                this.channels = { sms: !!data.sms };
                this.resetMethod = data.sms ? 'sms' : 'authenticator';
                this.info = data.message || '';
                this.mode = 'sent';
            } catch (error) {
                this.error = error.message;
            } finally {
                this.busy = false;
            }
        },

        async resetSubmit() {
            if (this.busy) return;
            this.error = '';
            if (this.mode === 'sent' && !this.resetCode.trim()) {
                this.error = this.resetMethod === 'sms' ? 'SMS ile gelen kodu yazın.' : 'Doğrulayıcı uygulamanızdaki kodu ya da bir yedek kodu yazın.';
                return;
            }
            if (!this.newPassword) {
                this.error = 'Yeni şifrenizi yazın.';
                return;
            }
            if (this.newPassword !== this.newPassword2) {
                this.error = 'İki şifre aynı değil.';
                return;
            }
            this.busy = true;
            try {
                const body = this.mode === 'link'
                    ? { method: 'link', token: this.resetToken, password: this.newPassword }
                    : { method: this.resetMethod, login: this.forgotLogin.trim(), code: this.resetCode.trim(), password: this.newPassword };
                const data = await auth.resetPassword(body);
                this.username = data.username || this.forgotLogin.trim() || this.username;
                this.resetToken = '';
                this.toLogin(data.message || 'Şifreniz yenilendi. Yeni şifrenizle giriş yapın.');
                this.$nextTick(() => document.getElementById('login-pass')?.focus());
            } catch (error) {
                this.error = error.message;
            } finally {
                this.busy = false;
            }
        },
    };
}
