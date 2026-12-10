/**
 * Giriş sayfalarının bileşenleri (6.0, Üyelik; Template Method: akış burada sabit, görünüm auth/cards/<rota>.njk).
 * Kartın alanları bu bileşenlerin durum adlarına bağlanır (x-model); projenin kartı aynı adları kullanır.
 *
 *   kmAuthLogin     şifre, iki adımlı doğrulama (bilet: POST /auth/two-factor), geçiş anahtarı, dış hesaplar (Google,
 *                   Apple… paketlerden; dönüş `?ext=` anahtarıyla POST /auth/external, hata `?ext_error=`), kodla giriş
 *                   (SMS ile giriş paketi: numara → kod → giriş; numaranın hesabı yoksa ad ve onayla hesap)
 *   kmAuthRegister  kayıt (ayar kapalıysa açıklama; onaylıda "onay bekliyor")
 *   kmAuthForgot    şifremi unuttum: bağlantı e-postayla; SMS kodu ya da doğrulayıcı koduyla burada yeni şifre
 *   kmAuthReset     e-postadaki bağlantı (?token=; adresten hemen silinir): yeni şifre
 *   kmAuthVerify    e-posta doğrulama: kod, yeniden gönder, şimdilik geç; bağlantıdan dönüş (?done=1|0)
 *
 * Girişten sonra nereye: flow.js destination(). Metinler sitenin sözlüğünde (`client.auth.*`), sunucunun iletileri
 * isteğin dilinde gelir.
 */
import { auth, AuthError } from '../services/auth.js';
import { assertionJSON, passkeyErrorCode, passkeySupport, requestOptions } from '../services/webauthn.js';
import { lang, t } from '../i18n/client.js';
import { destination, pageUrl, safeNext } from './flow.js';

const go = (url) => window.location.assign(url);

/** Girişte yazılan ad (şifre yenilendikten sonra giriş kutusu dolu gelsin); yalnızca bu sekmede. */
const REMEMBER = 'km_auth_login';
const remembered = () => {
    try {
        return sessionStorage.getItem(REMEMBER) || '';
    } catch {
        return '';
    }
};
const remember = (value) => {
    try {
        if (value) sessionStorage.setItem(REMEMBER, value);
    } catch {
        /* depolama kapalı */
    }
};

/** Adresten bir sorgu değerini okur ve siler (geçmişte, yönlendirenlerde kalmasın). */
function takeParam(name) {
    const params = new URLSearchParams(window.location.search);
    const value = params.get(name);
    if (value === null) return null;
    params.delete(name);
    const query = params.toString();
    window.history.replaceState(null, '', window.location.pathname + (query ? `?${query}` : '') + window.location.hash);
    return value;
}

/** Ortak durum: meşgul, hata, bilgi, alan hataları, şifreyi göster. */
const base = () => ({
    busy: false,
    error: '',
    info: '',
    fields: {},
    show: false,

    fail(error) {
        this.error = error?.message || t('auth.failed');
        this.fields = error?.fields || {};
    },

    reset() {
        this.error = '';
        this.info = '';
        this.fields = {};
    },
});

/**
 * Dış hesabın (yönlendirmeli yöntem) adresi: dönüş bu dilin giriş sayfasına, istenen sayfayla. Yöntemin adresi sitenin
 * kökünden (`/api/v1/auth/google`).
 */
export function externalUrl(method, next = safeNext(), locale = lang()) {
    const query = new URLSearchParams(Object.entries({ locale, next }).filter(([, value]) => value)).toString();
    return method.url + (query ? (method.url.includes('?') ? '&' : '?') + query : '');
}

/** Dış hesabın dönüşündeki hata (`?ext_error=`) → sözlükteki metin. */
const EXT_ERRORS = ['failed', 'off', 'closed', 'email'];
const externalError = (reason) => t(`auth.ext.${EXT_ERRORS.includes(reason) ? reason : 'failed'}`);

/** Oturum zaten açıksa giriş sayfası beklemez: kişinin sonraki adımına. true: yönlendirildi. */
async function alreadySignedIn() {
    if (!auth.hasSession()) return false;
    const me = await auth.me().catch(() => null);
    if (!me) return false;
    go(destination(me));
    return true;
}

export function kmAuthLogin() {
    return {
        ...base(),
        username: remembered(),
        password: '',
        code: '',
        ticket: '',
        needCode: false,
        passkeyOn: true,
        redirects: [],
        // Kodla giriş (kind: code): `codeMethod` seçiliyken form numara ve kod ister; `signup`: numaranın hesabı yok.
        codeMethods: [],
        codeMethod: null,
        phone: '',
        smsCode: '',
        codeSent: false,
        signup: false,
        name: '',
        consent: false,
        registration: false,
        passkey: { ok: false, local: '', reason: '' },

        async init() {
            const support = passkeySupport();
            this.passkey = { ok: support.ok, local: support.local || '', reason: support.ok ? '' : t(`auth.pk.${support.code}`) };
            if (takeParam('reset') === '1') this.info = t('auth.resetDone');
            // Dış hesabın dönüşü: anahtar tek kullanımlık (adresten hemen silinir); zincir şifreyle girişteki gibi.
            const ext = takeParam('ext');
            const extError = takeParam('ext_error');
            if (ext) {
                await this.finishExternal(ext);
                if (!this.error && !this.needCode) return;
            } else if (extError) {
                this.error = externalError(extError);
            }
            // Yönetim bu hesabı geri çevirdi (Üye yönetimi açtı): açık oturum kendiliğinden yönlendirilmez, kişi başka
            // hesapla girebilir (yoksa yönetim ↔ giriş arasında döngü olurdu).
            const denied = takeParam('denied') === '1';
            if (denied) this.error = t('auth.noManage');
            if (!denied && (await alreadySignedIn())) return;
            const info = await auth.methods();
            this.passkeyOn = (info.methods || []).some((method) => method.key === 'passkey');
            this.redirects = (info.methods || []).filter((method) => method.kind === 'redirect' && method.url);
            this.codeMethods = (info.methods || []).filter((method) => method.kind === 'code');
            this.registration = !!info.registration && info.registration !== 'closed';
        },

        externalUrl(method) {
            return externalUrl(method);
        },

        useCode(method) {
            this.reset();
            this.codeMethod = method;
            this.codeSent = false;
            this.signup = false;
            this.smsCode = '';
            this.$nextTick(() => document.getElementById('login-phone')?.focus());
        },

        usePassword() {
            this.reset();
            this.codeMethod = null;
            this.$nextTick(() => document.getElementById('login-user')?.focus());
        },

        async sendCode() {
            if (this.busy) return;
            this.reset();
            if (!this.phone.trim()) {
                this.fields = { phone: t('auth.needPhone') };
                return;
            }
            this.busy = true;
            try {
                const data = await auth.codeStart(this.codeMethod.key, { phone: this.phone.trim(), locale: lang() });
                this.codeSent = true;
                this.info = data.message || '';
                this.$nextTick(() => document.getElementById('login-sms-code')?.focus());
            } catch (error) {
                this.fields = error.fields || {};
                this.fail(error);
            } finally {
                this.busy = false;
            }
        },

        async enterCode() {
            if (this.busy) return;
            this.reset();
            if (!this.smsCode.trim()) {
                this.fields = { code: t('auth.needSms') };
                return;
            }
            this.busy = true;
            try {
                const body = { phone: this.phone.trim(), code: this.smsCode.trim(), locale: lang() };
                if (this.signup) Object.assign(body, { name: this.name.trim(), consent: this.consent });
                go(destination(await auth.codeEnter(this.codeMethod.key, body)));
            } catch (error) {
                if (error.code === 'otp_required') {
                    this.ticket = error.ticket;
                    this.needCode = true;
                    this.codeMethod = null;
                    this.$nextTick(() => document.getElementById('login-code')?.focus());
                } else {
                    // Numaranın hesabı yok, kayıt açık: ad ve onay istenir (kod harcanmadı).
                    if (error.code === 'km_sms_signup') this.signup = true;
                    this.fields = error.fields || {};
                    this.fail(error);
                }
            } finally {
                this.busy = false;
            }
        },

        async finishExternal(token) {
            this.busy = true;
            try {
                go(destination(await auth.external(token)));
            } catch (error) {
                if (error.code === 'otp_required') {
                    this.ticket = error.ticket;
                    this.needCode = true;
                    this.$nextTick(() => document.getElementById('login-code')?.focus());
                } else {
                    this.fail(error);
                }
            } finally {
                this.busy = false;
            }
        },

        registerUrl() {
            return pageUrl('authRegister', { next: safeNext() });
        },

        forgotUrl() {
            remember(this.username.trim());
            return pageUrl('authForgot', { next: safeNext() });
        },

        async submit() {
            if (this.busy) return;
            this.reset();
            if (this.needCode ? !this.code.trim() : !this.username.trim() || !this.password) {
                this.error = this.needCode ? t('auth.needCode') : t('auth.need');
                return;
            }
            this.busy = true;
            try {
                const data = this.needCode && this.ticket
                    ? await auth.twoFactor(this.ticket, this.code.trim())
                    : await auth.login(this.username.trim(), this.password, this.needCode ? this.code.trim() : '');
                this.password = '';
                this.code = '';
                go(destination(data));
            } catch (error) {
                if (error.code === 'otp_required') {
                    this.ticket = error.ticket;
                    this.needCode = true;
                    this.$nextTick(() => document.getElementById('login-code')?.focus());
                } else {
                    // Bilet doldu ya da tükendi: kullanıcı adı ve şifreye dönülür.
                    if (error.code === 'km_login_ticket_invalid') this.back();
                    this.code = '';
                    this.fail(error);
                }
            } finally {
                this.busy = false;
            }
        },

        back() {
            this.needCode = false;
            this.ticket = '';
            this.code = '';
            this.error = '';
        },

        /** Geçiş anahtarı: cihaz bu sitenin anahtarlarını listeler, PIN / parmak izi / yüz ister. */
        async passkeyLogin() {
            if (this.busy) return;
            this.reset();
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
                if (data) go(destination(data));
            } catch (error) {
                if (error instanceof AuthError) this.fail(error);
                else {
                    const code = passkeyErrorCode(error);
                    this.error = code ? t(`auth.pk.${code}`) : '';
                }
            } finally {
                this.busy = false;
            }
        },
    };
}

export function kmAuthRegister() {
    return {
        ...base(),
        state: 'loading',
        name: '',
        email: '',
        password: '',
        consent: false,
        website: '',
        message: '',
        passwordMin: 10,
        started: 0,
        redirects: [],

        async init() {
            this.started = performance.now();
            if (await alreadySignedIn()) return;
            const info = await auth.methods();
            this.passwordMin = info.password_min || this.passwordMin;
            // Dış hesapla kayıt da aynı yoldan (kayıt açıksa yeni Üye; onay metni kartın altında).
            this.redirects = (info.methods || []).filter((method) => method.kind === 'redirect' && method.url);
            this.state = info.registration && info.registration !== 'closed' ? 'form' : 'closed';
        },

        loginUrl() {
            return pageUrl('authLogin', { next: safeNext() });
        },

        externalUrl(method) {
            return externalUrl(method);
        },

        async submit() {
            if (this.busy) return;
            this.reset();
            const missing = {};
            if (!this.name.trim()) missing.name = t('auth.needName');
            if (!this.email.trim()) missing.email = t('auth.needEmail');
            if (!this.password) missing.password = t('auth.needPassword');
            if (!this.consent) missing.consent = t('auth.needConsent');
            if (Object.keys(missing).length) {
                this.fields = missing;
                return;
            }
            this.busy = true;
            try {
                const data = await auth.register({
                    name: this.name.trim(),
                    email: this.email.trim(),
                    password: this.password,
                    consent: true,
                    locale: lang(),
                    website: this.website,
                    fill_ms: Math.round(performance.now() - this.started),
                });
                this.password = '';
                if (data.next === 'approval') {
                    this.state = 'done';
                    this.message = data.message || '';
                    return;
                }
                go(destination(data, { sent: true }));
            } catch (error) {
                this.fail(error);
            } finally {
                this.busy = false;
            }
        },
    };
}

export function kmAuthForgot() {
    return {
        ...base(),
        mode: 'ask',
        login: remembered(),
        channels: { sms: false },
        method: 'authenticator',
        code: '',
        newPassword: '',
        newPassword2: '',

        loginUrl() {
            return pageUrl('authLogin', { next: safeNext() });
        },

        async ask() {
            if (this.busy) return;
            this.reset();
            if (!this.login.trim()) {
                this.error = t('auth.needUser');
                return;
            }
            this.busy = true;
            try {
                const data = await auth.forgot(this.login.trim());
                this.channels = { sms: !!data.sms };
                this.method = data.sms ? 'sms' : 'authenticator';
                this.info = data.message || '';
                this.mode = 'sent';
            } catch (error) {
                this.fail(error);
            } finally {
                this.busy = false;
            }
        },

        async resetWithCode() {
            if (this.busy) return;
            this.reset();
            if (!this.code.trim()) {
                this.error = this.method === 'sms' ? t('auth.needSms') : t('auth.needApp');
                return;
            }
            if (!checkPasswords(this)) return;
            this.busy = true;
            try {
                const data = await auth.resetPassword({ method: this.method, login: this.login.trim(), code: this.code.trim(), password: this.newPassword });
                remember(data.username || this.login.trim());
                go(pageUrl('authLogin', { reset: 1, next: safeNext() }));
            } catch (error) {
                this.fail(error);
            } finally {
                this.busy = false;
            }
        },
    };
}

/** Yeni şifre iki kez: boş ya da farklıysa hata yazar. */
function checkPasswords(state) {
    if (!state.newPassword) {
        state.error = t('auth.needNew');
        return false;
    }
    if (state.newPassword !== state.newPassword2) {
        state.error = t('auth.mismatch');
        return false;
    }
    return true;
}

export function kmAuthReset() {
    return {
        ...base(),
        token: '',
        newPassword: '',
        newPassword2: '',

        init() {
            this.token = takeParam('token') || '';
            if (!this.token) this.error = t('auth.linkInvalid');
        },

        forgotUrl() {
            return pageUrl('authForgot');
        },

        async submit() {
            if (this.busy || !this.token) return;
            this.reset();
            if (!checkPasswords(this)) return;
            this.busy = true;
            try {
                const data = await auth.resetPassword({ method: 'link', token: this.token, password: this.newPassword });
                remember(data.username || '');
                go(pageUrl('authLogin', { reset: 1 }));
            } catch (error) {
                this.fail(error);
            } finally {
                this.busy = false;
            }
        },
    };
}

export function kmAuthVerify() {
    return {
        ...base(),
        state: 'loading',
        email: '',
        code: '',
        sent: false,
        me: null,

        async init() {
            const done = takeParam('done');
            if (done !== null) {
                this.state = done === '1' ? 'done' : 'failed';
                return;
            }
            this.sent = takeParam('sent') === '1';
            const me = await auth.me();
            if (!me) {
                go(pageUrl('authLogin', { next: window.location.pathname + window.location.search }));
                return;
            }
            this.me = me;
            if (me.email_verified) {
                this.proceed();
                return;
            }
            this.email = me.email || '';
            this.state = 'form';
        },

        /** Doğrulamadan sonraki adım (iki adımlı doğrulama zorunluysa yönetim kendisi ister). */
        after(next = '') {
            const me = this.me || {};
            return destination({ can_manage: !!me.can_manage, next: next && next !== 'verify' ? next : (me.can_manage ? 'manage' : 'app') });
        },

        async submit() {
            if (this.busy) return;
            this.reset();
            if (!this.code.trim()) {
                this.error = t('auth.needCode');
                return;
            }
            this.busy = true;
            try {
                const data = await auth.verifyEmail(this.code.trim());
                go(this.after(data.next));
            } catch (error) {
                this.code = '';
                this.fail(error);
            } finally {
                this.busy = false;
            }
        },

        async resend() {
            if (this.busy) return;
            this.reset();
            this.busy = true;
            try {
                const data = await auth.resendVerification();
                if (data.ok) {
                    this.sent = true;
                    this.info = data.message || '';
                } else this.error = data.message || t('auth.failed');
            } catch (error) {
                this.fail(error);
            } finally {
                this.busy = false;
            }
        },

        /** Şimdilik geç (K49: kişi girer; doğrulamayı sonra Hesabım'dan yapar). */
        skip() {
            go(this.after());
        },

        /** Bağlantıdan dönüş: oturum varsa kişinin adımına, yoksa girişe. */
        async proceed() {
            const me = this.me || (await auth.me());
            if (!me) {
                go(pageUrl('authLogin'));
                return;
            }
            this.me = me;
            go(this.after(me.next));
        },
    };
}

export const AUTH_COMPONENTS = { kmAuthLogin, kmAuthRegister, kmAuthForgot, kmAuthReset, kmAuthVerify };
