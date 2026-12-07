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
import { activeLocaleCodes, localeLabels, relative } from '@/panel/meta.js';
import { deleteRecord } from '@/ui/records/records.js';
import { defineStatus, status, statusOptions } from '@/domain/status.js';
import { createPulseStore, whenChanged } from '@/panel/pulse.js';
import { createMediaStore } from '@/panel/media.js';
import { kmNotifications } from '@/panel/notifications.js';
import { kmLogin } from '@/panel/login.js';
import { kmSearch } from '@/panel/search.js';
import { isRuntimeView, runtimeTemplate, takeFlash } from '@/panel/runtime-pages.js';
import { http } from '@/services/http.js';
import { formMemory } from '@/services/form-memory.js';
import { copyText } from '@/ui/clipboard.js';
import { fieldErrors } from '@/domain/errors.js';
import { toast } from '@/ui/toast.js';
import { confirmAction } from '@/ui/confirm/confirm.js';
import { fmt } from '@/domain/format.js';
import { fromMinor, toMinor } from '@/domain/money.js';
import { pt } from '@/panel/i18n.js';
import { localSource } from '@/ui/grid/local-source.js';
import { kmChart, formatValue } from '@/ui/chart/chart.js';
import { kmCalendar } from '@/ui/calendar/calendar.js';
import { kmAttachments } from '@/ui/attachments/attachments.js';
import { kmMap } from '@/ui/map/map.js';
import { kmDensity } from '@/ui/theme/density.js';
import { geo } from '@/domain/geo.js';

Alpine.plugin(collapse);
// Panel adresleri şablonlarda: :href="$href('editor', { type: 'projects', id: 12 })" (routes.js).
Alpine.magic('href', () => href);
// Modülün panel sayfası (index.njk; runtime-pages.js): şablon yalnızca sayfa değişince çizilir. `x-html` rota nesnesi her
// değiştiğinde (sekme, sorgu) şablonu baştan yazar, bileşeni (sekme, açık pencere, yazılan form) sıfırlardı.
Alpine.magic('runtimeView', () => isRuntimeView);
Alpine.directive('km-runtime', (el, { expression }, { effect, evaluateLater }) => {
    const view = evaluateLater(expression);
    let shown = null;
    effect(() => view((key) => {
        if (key === shown) return;
        shown = key;
        Alpine.mutateDom(() => {
            [...el.children].forEach((child) => Alpine.destroyTree(child));
            el.innerHTML = runtimeTemplate(key);
            el._x_ignoreSelf = true;
            Alpine.initTree(el);
            delete el._x_ignoreSelf;
        });
    }));
});
Alpine.store('toast', createToastStore());
Alpine.store('session', createSessionStore());
Alpine.store('panel', createPanelStore());
Alpine.store('pulse', createPulseStore());
Alpine.store('media', createMediaStore());
registerUi(Alpine);
// Grafik, takvim, dosya ekleri ve harita her sayfada (modüllerin sayfaları dahil): `x-data="kmChart(cfg)"` vb.
// Harita kütüphanesi (Leaflet) ve dönüşüm (proj4) ilk kullanımda yüklenir.
Object.entries({ kmPanel, kmNotifications, kmLogin, kmSearch, kmChart, kmCalendar, kmAttachments, kmMap, kmDensity }).forEach(([name, factory]) => Alpine.data(name, factory));

// Modüllerin panel SDK'sı (/panel/sdk.js bunları dışa açar; docs/arac-paketi.md). Sürüm sözleşmedir: araç eklenebilir,
// kaldırma ya da imza değişikliği VERSION'u artırır.
window.kodmob = Object.freeze({
    VERSION: 1, http, toast, confirmAction, href, hasRoute, navigate, replaceUrl, fmt, pt, localSource,
    activeLocales: activeLocaleCodes, localeLabels, status, statusOptions, defineStatus, relative, deleteRecord, formatValue, geo, formMemory,
    copyText, fieldErrors, whenChanged, fromMinor, toMinor,
});
window.Alpine = Alpine;
Alpine.start();
// Araç Pazarı'ndan modül değişince panel yeniden açıldı: işlemin bildirimi.
const flash = takeFlash();
if (flash) toast.success(flash);
