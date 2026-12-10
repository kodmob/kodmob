/**
 * Yönetimin bildirimleri (6.0, K56): yetkiye gönderilen sistem bildirimleri (`surface=manage`). Zil, Bildirimler
 * sayfası (/yonetim/bildirimler) ve anlık bildirim kartı ortak mantıkla (shell/notifications.js); yenileme nabzın
 * `notification` konusundan. App'in kişisel bildirimleri app/notifications.js.
 */
import { href, navigate, replaceUrl } from './routes.js';
import { whenChanged } from './pulse.js';
import { notificationBell, notificationsApi, notificationsPage, pushCard } from '../shell/notifications.js';

const api = notificationsApi('manage');
const refresh = (component, fn) => component.$watch(() => component.$store.pulse.version('notification'), whenChanged(() => fn()));

export const kmNotifications = () => notificationBell({ api, navigate, refresh });

export const kmNotificationsPage = (route = {}) => notificationsPage(route, { api, pageUrl: (query) => href('notifications', {}, query), navigate, replaceUrl, refresh });

export const kmPush = () => pushCard(api);
