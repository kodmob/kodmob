/**
 * App'in bildirimleri (6.0, K56): kişiye gönderilen kişisel bildirimler (`surface=app`; görev atandı, talebiniz
 * onaylandı…). Zil, Bildirimler sayfası (/app/bildirimler) ve anlık bildirim kartı ortak mantıkla
 * (shell/notifications.js). Nabız yönetimin (sitenin bütün konuları): app açık sekmede dakikada bir ve sekmeye dönünce
 * yeniler; anında haber anlık bildirimle.
 */
import { href, navigate, replaceUrl } from './routes.js';
import { notificationBell, notificationsApi, notificationsPage, pushCard, whileVisible } from '../shell/notifications.js';

const api = notificationsApi('app');

export const kmNotifications = () => notificationBell({ api, navigate, refresh: whileVisible });

export const kmNotificationsPage = (route = {}) => notificationsPage(route, { api, pageUrl: (query) => href('notifications', query), navigate, replaceUrl, refresh: whileVisible });

export const kmPush = () => pushCard(api);
