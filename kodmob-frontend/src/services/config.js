/**
 * Ortam ayarları ve sabit adresler. `import.meta.env` yalnızca burada okunur.
 */
const env = import.meta.env;

export const APP_NAME = env.VITE_APP_NAME || 'Kodmob';
export const DEBUG = env.VITE_DEBUG_MODE === 'true';

export const API = {
    base: (env.VITE_BASE_URL || '/api').replace(/\/$/, ''),
    app: env.VITE_API_BASE_PATH || '/v1',
    auth: env.VITE_AUTH_BASE_PATH || '/v1/auth',
};

export const ROUTES = {
    HOME: '/',
    /**
     * Yedek giriş adresi: giriş sayfası sayfanın rota tablosundan gelir (km-i18n `authLogin`; auth/flow.js `loginUrl`).
     * Tablosu olmayan sayfada yönetim: sunucu /panel/'i yönetimin köküne 301 ile, yönetim oturumsuzken giriş sayfasına
     * yönlendirir.
     */
    LOGIN: '/panel/',
};

/** localStorage anahtarları. */
export const STORAGE_KEYS = {
    /** "Oturum var" işareti (hassas değil; yenileme jetonu HttpOnly çerezdedir, services/auth.js). */
    SIGNED_IN: 'km_signed_in',
    SESSION: 'km_session',
    // Eski sürümün jeton anahtarları: yalnızca geçişte silinmek ve bir kez okunmak için.
    TOKEN: 'km_jwt_token',
    REFRESH_TOKEN: 'km_refresh_token',
    TOKEN_EXPIRY: 'km_token_expiry',
};
