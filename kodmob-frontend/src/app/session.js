/**
 * App'teki oturum: `$store.session` (6.0). Yönetiminki (stores/session.js) `GET /me`'den yetkileri ve menüyü alır ve
 * yalnızca yönetime girebilene açıktır; app oturumu olan herkesin: `GET /auth/me` (hesap: ad, kullanıcı adı, e-posta ve
 * doğrulaması, fotoğraf, rol ve yetkileri, iki adımlı doğrulama, `can_manage`). Kabuk ikisini de aynı adla kullanır
 * (`me`, `role`, `can`).
 *
 * `can()` yönetiminkiyle aynı: `can('km_a')`, `can('km_a|km_b')` ya da `can(['km_a', 'km_b'])` (herhangi biri); boş koşul
 * herkese. Yetkiler `/auth/me`'nin `capabilities`'i. Asıl denetim sunucuda; burada yalnızca arayüz süzülür.
 */
import { http } from '../services/http.js';

export function createAccountSession() {
    return {
        me: null,
        loaded: false,

        get role() {
            return this.me?.role || { slug: '', label: '' };
        },

        can(cap) {
            if (!cap || (Array.isArray(cap) && !cap.length)) return true;
            if (Array.isArray(cap)) return cap.some((c) => this.can(c));
            const caps = Array.isArray(this.me?.capabilities) ? this.me.capabilities : [];
            return String(cap).split('|').some((c) => caps.includes(c.trim()));
        },

        async load() {
            return this.set(await http.get('/auth/me'));
        },

        /** Hesabın uçları güncel hesabı döndürür (Account\AccountView, `/auth/me` ile aynı biçim). */
        set(res) {
            this.me = { ...res, display_name: res.name };
            this.loaded = true;
            return this.me;
        },

        clear() {
            this.me = null;
            this.loaded = false;
        },
    };
}
