/**
 * Adresin tek satırı (address.js ve testler; sunucuda Addresses::format). Türkiye'de adres Türkçe yazılır.
 */

export const clean = (text) => String(text ?? '').replace(/\s+/g, ' ').trim();

/** Tek satır (sunucunun Addresses::format'ı gibi): "Maden Mah. Çınar Sokağı No: 12, Adalar / İstanbul". */
export function formatAddress({ neighborhood, street, number } = {}, { districtName = '', provinceName = '' } = {}) {
    const n = clean(neighborhood);
    const line = [
        n && (/\bmah(\.|alle(si)?)?$/i.test(n) ? n : `${n} Mah.`),
        clean(street),
        clean(number) && `No: ${clean(number)}`,
    ].filter(Boolean).join(' ');
    return [line, [districtName, provinceName].filter(Boolean).join(' / ')].filter(Boolean).join(', ');
}
