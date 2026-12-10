/**
 * İçerik görünümlerinin yardımcıları (6.0, K72): sitenin dil kaydı, içerik durumları, göreli zaman. Yönetimde ve app'te
 * aynı (liste, kayıt düzenleyicisi, görsel seçici); yönetimin menüsünü ve adres tablosunu taşımaz. meta.js yeniden
 * dışa açar.
 */
import { t, uiLanguage } from '../shell/i18n.js';

/** Oturum yüklenmeden (giriş ekranı) kullanılan yedek; asıl liste sunucudaki dil kaydıdır. */
const FALLBACK_LANGUAGES = [
    { code: 'tr', name: 'Türkçe', default: true },
    { code: 'en', name: 'İngilizce' },
    { code: 'de', name: 'Almanca' },
];

/** Dil kaydı (kodmob-core `languages`; /me `languages`): içerik dilleri, sıralı, pasifler dahil. */
export function languages() {
    const list = window.Alpine?.store('session')?.me?.languages;
    return list?.length ? list : FALLBACK_LANGUAGES;
}

/** Kod → paneldeki adı (Türkçe, İngilizce…). */
export const localeLabels = () => Object.fromEntries(languages().map((l) => [l.code, l.name]));
export const localeCodes = () => languages().map((l) => l.code);
/** Sitede açık diller (eksik çeviri bunlara göre sayılır; tek dilli modda yalnızca varsayılan dil). */
export const activeLocaleCodes = () => languages().filter((l) => (l.live ?? l.active) !== false).map((l) => l.code);
export const defaultLocale = () => (languages().find((l) => l.default) || languages()[0]).code;

export const STATUS = {
    publish: { label: t('status.content.publish'), badge: 'badge-success' },
    future: { label: t('status.content.future'), badge: 'badge-primary' },
    draft: { label: t('status.content.draft'), badge: 'badge-neutral' },
    // Üyenin girdiği türler (kodmob-core ContentType::memberEntry)
    pending: { label: t('status.content.pending'), badge: 'badge-warning' },
    rejected: { label: t('status.content.rejected'), badge: 'badge-danger' },
    expired: { label: t('status.content.expired'), badge: 'badge-neutral' },
};

/** "3 dk önce", "dün", "12 Eyl" */
export function relative(iso) {
    if (!iso) return '';
    const date = new Date(iso);
    const diff = (Date.now() - date.getTime()) / 1000;
    if (diff < 60) return t('time.now');
    if (diff < 3600) return t('time.minutes', { count: Math.floor(diff / 60) });
    if (diff < 86400) return t('time.hours', { count: Math.floor(diff / 3600) });
    if (diff < 172800) return t('time.yesterday');
    return new Intl.DateTimeFormat(uiLanguage(), { day: 'numeric', month: 'short', year: date.getFullYear() === new Date().getFullYear() ? undefined : 'numeric' }).format(date);
}
