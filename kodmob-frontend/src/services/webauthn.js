/**
 * Geçiş anahtarı (WebAuthn) yardımcıları: sunucunun JSON seçeneklerini (base64url) tarayıcının beklediği ArrayBuffer'lara,
 * tarayıcının sonucunu sunucuya giden JSON'a çevirir (kodmob-core Auth\Services\Passkeys, WebAuthn). Kütüphanesiz:
 * genel anahtar `getPublicKey()` (SPKI), doğrulayıcı verisi `getAuthenticatorData()` ile alınır.
 *
 * Tarayıcı geçiş anahtarını yalnızca güvenli bağlamda ve alan adında verir: HTTPS ya da http://localhost; IP adresi
 * (http://127.0.0.1) olmaz.
 */

export function toBase64Url(buffer) {
    const bytes = buffer instanceof ArrayBuffer ? new Uint8Array(buffer) : new Uint8Array(buffer.buffer, buffer.byteOffset, buffer.byteLength);
    let text = '';
    for (const b of bytes) text += String.fromCharCode(b);
    return btoa(text).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

export function fromBase64Url(value) {
    const base64 = String(value).replace(/-/g, '+').replace(/_/g, '/');
    const text = atob(base64 + '='.repeat((4 - (base64.length % 4)) % 4));
    const bytes = new Uint8Array(text.length);
    for (let i = 0; i < text.length; i++) bytes[i] = text.charCodeAt(i);
    return bytes.buffer;
}

/** Bu tarayıcıda ve bu adreste geçiş anahtarı kullanılabilir mi; değilse nedeni. */
export function passkeySupport(win = typeof window !== 'undefined' ? window : undefined) {
    if (!win?.PublicKeyCredential || !win.navigator?.credentials) return { ok: false, reason: 'Bu tarayıcı geçiş anahtarını desteklemiyor.' };
    if (!win.isSecureContext) return { ok: false, reason: 'Geçiş anahtarı yalnızca güvenli bağlantıda (HTTPS) çalışır.' };
    const host = win.location?.hostname || '';
    if (/^\d{1,3}(\.\d{1,3}){3}$|^\[?[0-9a-f:]+\]?$/i.test(host)) {
        const port = win.location.port ? `:${win.location.port}` : '';
        // Bilgisayarın kendi adresinde (127.0.0.1, ::1) aynı sayfanın localhost'u tıklanabilir; ağdaki IP'de değil (telefonda
        // localhost başka cihaz).
        const local = /^127\.|^\[?::1\]?$/.test(host) ? `http://localhost${port}${win.location.pathname}${win.location.search || ''}` : undefined;
        return { ok: false, reason: `Geçiş anahtarı IP adresinde çalışmaz: adresi localhost ile açın (ör. http://localhost:${win.location.port || '80'}${win.location.pathname}).`, ...(local ? { local } : {}) };
    }
    return { ok: true, reason: '' };
}

/** Kayıt seçenekleri (sunucu JSON'u) → navigator.credentials.create({ publicKey }). */
export function creationOptions(json) {
    return {
        ...json,
        challenge: fromBase64Url(json.challenge),
        user: { ...json.user, id: fromBase64Url(json.user.id) },
        excludeCredentials: (json.excludeCredentials || []).map((c) => ({ ...c, id: fromBase64Url(c.id) })),
    };
}

/** Giriş seçenekleri → navigator.credentials.get({ publicKey }). */
export function requestOptions(json) {
    return {
        ...json,
        challenge: fromBase64Url(json.challenge),
        allowCredentials: (json.allowCredentials || []).map((c) => ({ ...c, id: fromBase64Url(c.id) })),
    };
}

/** Kayıt sonucu → sunucu (POST /me/passkeys). Genel anahtar SPKI ve algoritması tarayıcıdan. */
export function registrationJSON(credential, name = '') {
    const r = credential.response;
    const publicKey = r.getPublicKey?.();
    if (!publicKey) throw new Error('Tarayıcınız geçiş anahtarının genel anahtarını vermiyor; tarayıcınızı güncelleyin.');
    return {
        id: toBase64Url(credential.rawId),
        clientDataJSON: toBase64Url(r.clientDataJSON),
        authenticatorData: toBase64Url(r.getAuthenticatorData()),
        publicKey: toBase64Url(publicKey),
        alg: r.getPublicKeyAlgorithm(),
        transports: r.getTransports?.() || [],
        ...(name ? { name } : {}),
    };
}

/** Giriş sonucu → sunucu (POST /auth/passkey). */
export function assertionJSON(credential) {
    const r = credential.response;
    return {
        id: toBase64Url(credential.rawId),
        clientDataJSON: toBase64Url(r.clientDataJSON),
        authenticatorData: toBase64Url(r.authenticatorData),
        signature: toBase64Url(r.signature),
        ...(r.userHandle && r.userHandle.byteLength ? { userHandle: toBase64Url(r.userHandle) } : {}),
    };
}

/** Kişinin vazgeçmesi ya da zaman aşımı: sessiz; diğer hatalar iletiyle. */
export function passkeyError(error) {
    if (error?.name === 'NotAllowedError' || error?.name === 'AbortError') return '';
    if (error?.name === 'InvalidStateError') return 'Bu cihazdaki geçiş anahtarı zaten kayıtlı.';
    if (error?.name === 'SecurityError') return 'Bu adreste geçiş anahtarı kullanılamıyor (HTTPS ya da localhost gerekir).';
    return error?.message || 'Geçiş anahtarı kullanılamadı.';
}
