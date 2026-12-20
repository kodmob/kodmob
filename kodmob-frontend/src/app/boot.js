/**
 * App'in kabuğu (6.0; K5, K51): pages/app/main.js sözlüğü indirdikten sonra yükler. Ortak kabuk (shell/layout.njk,
 * shell/surface.js), app'in adresleri (app/routes.js), menüsü (app/meta.js) ve oturumu (app/session.js).
 */
import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';

import { createToastStore } from '@/stores/toast.js';
import { registerUi } from '@/ui/index.js';
import { kmDensity } from '@/ui/theme/density.js';
import { i18nPlugin } from '@/shell/i18n.js';
import { storage } from '@/services/storage.js';
import { STORAGE_KEYS } from '@/services/config.js';
import { addPages, hasRoute, href, navigate, replaceUrl, useApp, useTypes } from '@/app/routes.js';
import { useNav } from '@/shell/nav.js';
import { TYPES } from '@/panel/content-types.js';
import { createMediaStore } from '@/panel/media.js';
import { createPulseStore } from '@/panel/pulse.js';
import { kmAnnouncementPopup, kmAnnouncementsPage } from './announcements.js';
import { appPages, appTemplate, isAppRuntime, managePage } from '@/app/runtime-pages.js';
import { registerRuntimeView } from '@/shell/runtime-view.js';
import { createAccountSession } from '@/app/session.js';
import { kmApp } from '@/app/app.js';
import { kmAccountProfile } from '@/app/account/profile.js';
import { kmAccountSignIn } from '@/app/account/sign-in.js';
import { kmAccountPrivacy } from '@/app/account/privacy.js';
import { kmAccountContact } from '@/app/account/contact.js';
import { kmTwoFactor } from '@/app/account/two-factor.js';
import { kmPasskeys } from '@/app/account/passkeys.js';
import { kmIdentities } from '@/app/account/identities.js';
import { kmNotifications, kmNotificationsPage, kmPush } from '@/app/notifications.js';
import { kmEntries } from '@/app/entries.js';
import { kmOverview } from '@/panel/overview.js';
import { createSdk } from '@/shell/sdk.js';
import { kmChart } from '@/ui/chart/chart.js';
import { kmCalendar } from '@/ui/calendar/calendar.js';
import { kmAttachments } from '@/ui/attachments/attachments.js';
import { kmMap } from '@/ui/map/map.js';
import { kmAddress } from '@/ui/address/address.js';
import { registerWorkUi } from '@/ui/work-ui.js';

// Kök ve dil sayfanın rotasından (/app/ ya da /en/app/); içerik türleri ve paketlerin sayfaları adres tablosuna
// (main.js indirdi).
useApp();
useTypes(TYPES);
addPages(appPages());

// Sayfa düzenleyici yönetimde kalır (K31, K74): app'teki kayıt düzenleyicisinin bağlantısı yönetimin adresine. Sistem
// Ayarları da (Jarvis'in yapay zekâ ayarı bağlantısı; 4f3): sekmesi adreste.
const MANAGE_PAGES = {
    builder: { tr: 'sayfa-duzenleyici', en: 'builder' },
    settings: { tr: 'sistem-ayarlari', en: 'system-settings', tabs: { ai: { tr: 'yapay-zeka', en: 'ai' } } },
};
// Paketlerin yalnızca yönetimde olan sayfaları da (Harita araçları gibi; runtime-pages.js `managePage`): app'teki iş
// sayfası oraya bağlanır, kabuk öbür yüzeyin adresini sayfa yenileyerek açar.
function navHref(name, params = {}, query = {}) {
    const page = MANAGE_PAGES[name] || (hasRoute(name) ? null : managePage(name));
    if (!page) return href(name, params, query);
    const base = (document.body.dataset.manage || '/').replace(/\/+$/, '');
    const lang = /\/yonetim$/.test(base) ? 'tr' : 'en';
    // Sekme (çatının sayfası) ya da yol parametresi (`gorevler/:id?`) adreste; öbür parametreler sorguda.
    const { [page.param]: value, ...rest } = page.tabs ? {} : params || {};
    const tab = page.tabs?.[params?.tab]?.[lang];
    const tail = tab || (value !== undefined && value !== null && value !== '' ? encodeURIComponent(value) : '');
    const search = new URLSearchParams(Object.entries({ ...rest, ...query }).filter(([, v]) => v !== undefined && v !== null && v !== '').map(([k, v]) => [k, String(v)])).toString();
    return `${base}/${page[lang]}${tail ? `/${tail}` : ''}${search ? `?${search}` : ''}`;
}
const navHasRoute = (name) => hasRoute(name) || !!MANAGE_PAGES[name] || !!managePage(name);

Alpine.plugin(collapse);
Alpine.plugin(i18nPlugin);
// App adresleri şablonlarda: :href="$href('accountProfile')", :href="$href('list', { type })" (app/routes.js).
Alpine.magic('href', () => href);
// Yönetimle ortak görünümler (liste, kayıt düzenleyicisi; K72) adresi yüzeyden alır.
useNav({ href: navHref, navigate, replaceUrl, hasRoute: navHasRoute });
// Yüzey (K89): istekler `X-Kodmob-Surface` ile gider, işlem kaydı nerede yapıldığını tutar (services/language.js).
document.documentElement.dataset.kmSurface = 'app';
// Paketin app sayfası (index.njk; runtime-pages.js): şablon yalnızca sayfa değişince çizilir.
Alpine.magic('runtimeView', () => isAppRuntime);
registerRuntimeView(Alpine, appTemplate);
Alpine.store('toast', createToastStore());
Alpine.store('session', createAccountSession());
// Kabuğun paylaştığı durum (yönetimde `$store.panel`): kaydedilmemiş değişiklik, menü rozetleri, üst bardaki kişi,
// okunmamış bildirim sayısı (zil ve Bildirimler sayfası).
// `refreshBadges`: yönetimin menü sayılarını tazeleyen çağrı; app'in menüsünde sayı yok (paketin iş sayfası çağırır).
Alpine.store('panel', { dirty: false, badges: {}, user: storage.getJSON(STORAGE_KEYS.SESSION, null), unreadNotifications: 0, refreshBadges: async () => {} });
// Görsel seçme penceresi (kayıt düzenleyicisinin görsel alanları; pages/panel/_media.njk).
Alpine.store('media', createMediaStore());
// Değişiklik nabzı (yönetimdeki gibi; 4e, K86): yalnızca yönetime girebilene başlar (app.js `start`; `/live` yönetim
// yetkisi ister). Listelerin canlı şeridi ve Birlikte çalışma'nın uyandırması bundan.
Alpine.store('pulse', createPulseStore());
registerUi(Alpine);
// Grafik, takvim, dosya ekleri ve harita paketlerin iş sayfalarında da (yönetimdeki gibi; 4d, K82).
Object.entries({ kmApp, kmAnnouncementPopup, kmAnnouncementsPage, kmDensity, kmAccountProfile, kmAccountSignIn, kmAccountPrivacy, kmAccountContact, kmTwoFactor, kmPasskeys, kmIdentities, kmNotifications, kmNotificationsPage, kmPush, kmEntries, kmOverview, kmChart, kmCalendar, kmAttachments, kmMap, kmAddress }).forEach(([name, factory]) => Alpine.data(name, factory));
// İş bileşenleri (tema motoru: sekmeler, ısı haritası, sıralanabilir liste, satır tekrarlayıcı, günlük, renk).
registerWorkUi(Alpine);

// Paketlerin SDK'sı (/panel/sdk.js bunları dışa açar): yönetimdekiyle aynı araçlar (4d, K82), adresler app'in
// (`href('orgs')`).
window.kodmob = createSdk({ surface: 'app', href: navHref, hasRoute: navHasRoute, navigate, replaceUrl });
window.Alpine = Alpine;
Alpine.start();
