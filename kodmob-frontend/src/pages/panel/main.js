/**
 * Yönetim paneli (/panel/). Site sayfalarından ayrı bir giriştir: içerik
 * verisi yüklemez (startPage kullanmaz), kendi Alpine bileşenleriyle ve kendi
 * stil paketiyle (panel tasarım dili, styles/panel/) çalışır.
 *
 * Önce derlemesiz paketlerin panel sayfaları okunur (panel/runtime-pages.js; adres tablosu ve menü onları da
 * bilsin), sonra kabuk açılır (panel/boot.js). Görünümler ilk açıldıklarında indirilir (src/panel/views.js).
 */
import { applyStoredTheme } from '@/ui/theme/theme.js';
import { applyStoredDensity } from '@/ui/theme/density.js';
import { fetchRuntimePages } from '@/panel/runtime-pages.js';
import '@/styles/panel/index.css';

applyStoredTheme();
applyStoredDensity();

fetchRuntimePages().finally(() => import('@/panel/boot.js'));
