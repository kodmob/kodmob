/**
 * Kişinin kendi hesabının uçları (6.0, 3f3a; kodmob-core Account\Http\MeController, Auth\Http\*): herkese açık, yalnızca
 * oturumdaki kişiye. Yönetimin uçları (src/panel/api.js) yönetime girebilene.
 */
import { http } from '../../services/http.js';

export const accountApi = {
    // Profil: ad ve e-posta; e-posta yeni adres doğrulanınca geçer (K54).
    save: (body) => http.put('/me', body),
    confirmEmail: (code) => http.post('/me/email/confirm', { code }),
    resendEmail: () => http.post('/me/email/resend', {}),
    cancelEmail: () => http.delete('/me/email'),
    uploadAvatar(file) {
        const body = new FormData();
        body.append('file', file);
        return http.post('/me/avatar', body, { timeout: 60000 });
    },
    removeAvatar: () => http.delete('/me/avatar'),
    // Telefon: SMS varsa yeni numara kodla doğrulanınca geçer, yoksa doğrudan (K57); boş numara kaldırır.
    savePhone: (phone) => http.put('/me/phone', { phone }),
    confirmPhone: (code) => http.post('/me/phone/confirm', { code }),
    resendPhone: () => http.post('/me/phone/resend', {}),
    cancelPhone: () => http.delete('/me/phone/pending'),
    // Hesabı silme (K58): şifre ve onay sözcüğü; yalnızca yönetime giremeyen kişi.
    deleteAccount: (body) => http.delete('/me', { body }),

    // Gizlilik (K59): herkese açık profil, aranabilirlik, alan açıklığı ve değerleri; verimi indir.
    privacy: () => http.get('/me/privacy'),
    savePrivacy: (body) => http.put('/me/privacy', body),
    exportData: () => http.get('/me/export', undefined, { raw: true, timeout: 60000 }),
    // İletişim tercihleri (K60): duyuru iletileri için e-posta ve SMS izni, iletilerin dili.
    contact: () => http.get('/me/contact'),
    saveContact: (body) => http.put('/me/contact', body),

    // Giriş yöntemleri
    changePassword: (body) => http.put('/me/password', body),
    sessions: () => http.get('/me/sessions'),
    endSession: (id) => http.delete(`/me/sessions/${id}`),
    endOtherSessions: () => http.post('/me/sessions/end-others', {}),
    // Bağlı hesaplar (K61): bağlama sağlayıcıya yönlendirmeyle (yanıtın `url`'i), dönüş bu sayfaya.
    identities: () => http.get('/me/identities'),
    linkIdentity: (method, locale) => http.post(`/me/identities/${encodeURIComponent(method)}`, { locale }),
    unlinkIdentity: (method) => http.delete(`/me/identities/${encodeURIComponent(method)}`),
    passkeys: () => http.get('/me/passkeys'),
    passkeyOptions: () => http.post('/me/passkeys/options', {}),
    passkeyAdd: (body) => http.post('/me/passkeys', body),
    passkeyDelete: (id) => http.delete(`/me/passkeys/${id}`),
    twoFactorSetup: (password) => http.post('/me/two-factor/setup', { password }),
    twoFactorConfirm: (code) => http.post('/me/two-factor/confirm', { code }),
    twoFactorDisable: (password) => http.post('/me/two-factor/disable', { password }),
    twoFactorRecovery: (password) => http.post('/me/two-factor/recovery', { password }),
};
