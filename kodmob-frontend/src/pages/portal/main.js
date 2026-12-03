/**
 * 3. Arayüz — Üye & Uygulama Portalı (`/app/`) giriş noktası.
 *
 * Public site sayfalarından (`src/app.js`) ve Yönetim panelinden (`src/pages/panel/main.js`) tamamen bağımsızdır:
 * Alpine + Site SDK (`installSiteSdk`) + Toast/Confirm/Theme + `kmPortal` bileşenini yükler.
 */
import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import { applyStoredTheme, kmTheme } from '@/ui/theme/theme.js';
import { createToastStore } from '@/stores/toast.js';
import { createConfirmStore } from '@/ui/confirm/confirm.js';
import { installSiteSdk } from '@/sdk/site-queue.js';
import { fmt } from '@/domain/format.js';
import { kmPortal } from '@/portal/app.js';
import '@/styles/portal.css';

applyStoredTheme();

Alpine.plugin(collapse);
Alpine.store('toast', createToastStore());
Alpine.store('confirm', createConfirmStore());
Alpine.magic('fmt', () => fmt);
Alpine.data('kmTheme', kmTheme);
Alpine.data('kmPortal', kmPortal);

Object.entries(installSiteSdk(Alpine)).forEach(([name, factory]) => Alpine.data(name, factory));

window.Alpine = Alpine;
Alpine.start();
