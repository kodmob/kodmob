/**
 * Panelin kabuğu (giriş, menü, arama, bildirimler, medya penceresi): pages/panel/main.js derlemesiz paketlerin sayfalarını
 * okuduktan sonra yükler. Burada yalnızca kabuk var; görünümler ilk açıldıklarında indirilir (views.js).
 */
import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';

import { createToastStore } from '@/stores/toast.js';
import { createSessionStore } from '@/stores/session.js';
import { registerUi } from '@/ui/index.js';
// Projenin panel uzantısı (profilin panel.js'i) ve modüllerin sayfaları adres tablosuna ilk iş verilir.
import '@/panel/project.js';
import { createPanelStore, kmPanel } from '@/panel/app.js';
import { hasRoute, href, navigate, replaceUrl } from '@/panel/routes.js';
import { useNav } from '@/shell/nav.js';
import { createPulseStore } from '@/panel/pulse.js';
import { createMediaStore } from '@/panel/media.js';
import { kmNotifications } from '@/panel/notifications.js';

import { kmSearch } from '@/panel/search.js';
import { isRuntimeView, runtimeTemplate, takeFlash } from '@/panel/runtime-pages.js';
import { registerRuntimeView } from '@/shell/runtime-view.js';
import { toast } from '@/ui/toast.js';
import { kmChart } from '@/ui/chart/chart.js';
import { kmCalendar } from '@/ui/calendar/calendar.js';
import { kmAttachments } from '@/ui/attachments/attachments.js';
import { kmMap } from '@/ui/map/map.js';
import { kmAddress } from '@/ui/address/address.js';
import { kmDensity } from '@/ui/theme/density.js';
import { kmPanelLanguagePicker } from '@/panel/panel-languages.js';
import { createSdk } from '@/shell/sdk.js';
import { i18nPlugin } from '@/shell/i18n.js';
import { registerWorkUi } from '@/ui/work-ui.js';

Alpine.plugin(collapse);
// Arayüz sözlüğü (K24): x-t="anahtar", x-t:aria-label="anahtar", $t('anahtar', { … }) (shell/i18n.js).
Alpine.plugin(i18nPlugin);
// Panel adresleri şablonlarda: :href="$href('editor', { type: 'projects', id: 12 })" (routes.js).
Alpine.magic('href', () => href);
// App'le ortak görünümler (liste, kayıt düzenleyicisi; K72) adresi yüzeyden alır.
useNav({ href, navigate, replaceUrl, hasRoute });
// Yüzey (K89): istekler `X-Kodmob-Surface` ile gider, işlem kaydı nerede yapıldığını tutar (services/language.js).
document.documentElement.dataset.kmSurface = 'manage';
// Modülün panel sayfası (index.njk; runtime-pages.js): şablon yalnızca sayfa değişince çizilir. `x-html` rota nesnesi her
// değiştiğinde (sekme, sorgu) şablonu baştan yazar, bileşeni (sekme, açık pencere, yazılan form) sıfırlardı.
Alpine.magic('runtimeView', () => isRuntimeView);
registerRuntimeView(Alpine, runtimeTemplate);
Alpine.store('toast', createToastStore());
Alpine.store('session', createSessionStore());
Alpine.store('panel', createPanelStore());
Alpine.store('pulse', createPulseStore());
Alpine.store('media', createMediaStore());
registerUi(Alpine);
// Grafik, takvim, dosya ekleri ve harita her sayfada (modüllerin sayfaları dahil): `x-data="kmChart(cfg)"` vb.
// Harita kütüphanesi (Leaflet) ve dönüşüm (proj4) ilk kullanımda yüklenir.
Object.entries({ kmPanel, kmNotifications, kmSearch, kmChart, kmCalendar, kmAttachments, kmMap, kmAddress, kmDensity, kmPanelLanguagePicker }).forEach(([name, factory]) => Alpine.data(name, factory));
// İş bileşenleri (tema motoru: sekmeler, ısı haritası, sıralanabilir liste, satır tekrarlayıcı, günlük, renk).
registerWorkUi(Alpine);

// Modüllerin panel SDK'sı (/panel/sdk.js bunları dışa açar; docs/arac-paketi.md). Sürüm sözleşmedir: araç eklenebilir,
// kaldırma ya da imza değişikliği VERSION'u artırır. `pt` (6.0 öncesinin metin çevirisi) uyumluluk için kalır: panelin
// metinleri anahtarlı (shell/i18n.js), metni olduğu gibi döndürür.
window.kodmob = createSdk({ surface: 'manage', href, hasRoute, navigate, replaceUrl });
window.Alpine = Alpine;
Alpine.start();
// Araç Pazarı'ndan modül değişince panel yeniden açıldı: işlemin bildirimi.
const flash = takeFlash();
if (flash) toast.success(flash);
