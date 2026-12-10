/**
 * App'in kendi sayfaları (6.0; K5, K52): adres tablosu src/app/routes.js'in, sitenin kullanıcı menüsü
 * (ui/site/user-menu.js) ve menünün derlemesi (vite/site-nav.js) de buradan okur: dosya hiçbir şey içe aktarmaz.
 * Sunucudaki karşılığı kodmob-core Modules\Account\AppUrl (biri değişirse öbürü de).
 */

/**
 * Sayfalar: `segments` dile göre adresin kökten sonrası (Genel bakış kökün kendisi); `aliases` eski / kısa yazım.
 * Paketlerin sayfaları açılışta eklenir (`addPages`; runtime-pages.js, K63).
 */
export const PAGES = [
    { name: 'overview', view: 'overview', segments: { tr: '', en: '' } },
    { name: 'accountProfile', view: 'accountProfile', segments: { tr: 'hesabim/profil', en: 'account/profile' }, aliases: ['hesabim', 'account'] },
    { name: 'accountSignIn', view: 'accountSignIn', segments: { tr: 'hesabim/giris-yontemleri', en: 'account/sign-in' } },
    { name: 'accountPrivacy', view: 'accountPrivacy', segments: { tr: 'hesabim/gizlilik', en: 'account/privacy' } },
    { name: 'accountContact', view: 'accountContact', segments: { tr: 'hesabim/iletisim', en: 'account/communication' } },
    { name: 'notifications', view: 'notifications', segments: { tr: 'bildirimler', en: 'notifications' } },
    // Duyurular (6.0, K39): yönetimde yazılan, herkese açılır pencereyle çıkan duyuruların listesi.
    { name: 'announcements', view: 'announcements', segments: { tr: 'duyurular', en: 'announcements' } },
    // Medya (4c, K78): yönetimle aynı görünüm (panel/content-views.js); kişinin görselleri.
    { name: 'media', view: 'media', segments: { tr: 'medya', en: 'media' } },
    // İşlemlerim (4f1, K19, K89): app'te yapılanlar; yönetimle aynı görünüm (panel/history.js). İşlemi yazılana (personel).
    { name: 'history', view: 'history', segments: { tr: 'hesabim/islemlerim', en: 'account/activity' } },
    // Kılavuz (4f2, K20, K90): app'in rehberleri; `kilavuz/<anahtar>` rehberi açar.
    { name: 'guide', view: 'guide', segments: { tr: 'kilavuz', en: 'guide' }, param: 'guide' },
    // Jarvis (4f3, K21, K92): yönetimle aynı görünüm; `jarvis/<kimlik>` sohbeti açar. Araçlar kişinin çalışma alanıyla.
    { name: 'jarvis', view: 'jarvis', segments: { tr: 'jarvis', en: 'jarvis' }, param: 'id' },
];

/**
 * Site üyeliğinin (5.x) Hesabım sayfa anahtarları → app'in sayfası. Eski bağlantı (`/hesap/?sayfa=orgs&davet=…`, e-postalar)
 * sunucuda app'in köküne 301 alır, sorgu korunur (kodmob-core Router; K65); kök `?sayfa=`'yı burada sayfanın adresine
 * çevirir. Listede olmayan anahtar paketin sayfasının anahtarıdır (`messages`, `orgs`).
 */
export const LEGACY_PAGES = { overview: 'overview', profile: 'accountProfile', security: 'accountSignIn', privacy: 'accountPrivacy', notifications: 'notifications' };

