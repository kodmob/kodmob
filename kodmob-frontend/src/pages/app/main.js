/**
 * App (/app/, dil önekiyle /en/app/; 6.0). Yönetimle aynı kabuk ve stil paketi (styles/panel/); arayüz dili adresin
 * dili, kabuğun sözlüğünde yoksa İngilizce (K52). Sözlük ve paketlerin sayfa listesi Alpine başlamadan iner: ekran
 * baştan o dilde, paketlerin sayfalarıyla çizilir.
 */
import { applyStoredTheme } from '@/ui/theme/theme.js';
import { applyStoredDensity } from '@/ui/theme/density.js';
import { applyShellTheme } from '@/ui/theme/shell-theme.js';
import { builtInLanguages, loadLanguage } from '@/shell/i18n.js';
import { pageInfo } from '@/i18n/client.js';
import { fetchAppPages } from '@/app/runtime-pages.js';
import '@/styles/panel/index.css';

applyStoredTheme();
applyStoredDensity();
applyShellTheme();

const locale = pageInfo().locale || 'tr';
// Paketlerin app sayfaları da (adres tablosu Alpine'dan önce kurulur; okunamazsa app onlarsız açılır).
Promise.allSettled([loadLanguage(builtInLanguages().includes(locale) ? locale : 'en'), fetchAppPages()]).finally(() => import('@/app/boot.js'));
