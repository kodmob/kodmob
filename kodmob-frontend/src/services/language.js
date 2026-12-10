/**
 * İsteğin arayüz dili (6.0, K41): sunucu mesajlarını (hatalar, alan hataları) bu dilde döndürür (kodmob-core
 * Core\Http\UiLanguage). Değer `<html lang>`: panelde arayüzün, sitede sayfanın dili. Tarayıcının `Accept-Language`'ı
 * (işletim sisteminin dili) sunucuda okunmaz.
 */
export function languageHeader() {
    const lang = globalThis.document?.documentElement?.lang;
    return lang ? { 'X-Kodmob-Lang': lang } : {};
}

/**
 * İsteğin yüzeyi (6.0, K19, K89): yönetim ve app açılışta `<html data-km-surface>`'a yazar (panel/boot.js,
 * app/boot.js). İşlem kaydı işlemin nerede yapıldığını bununla tutar (kodmob-core Core\Http\UiSurface); sitede yok.
 */
export const currentSurface = () => globalThis.document?.documentElement?.dataset?.kmSurface || '';

export function surfaceHeader() {
    const surface = currentSurface();
    return surface ? { 'X-Kodmob-Surface': surface } : {};
}
