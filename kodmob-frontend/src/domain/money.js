/**
 * Para: sunucuda en küçük birimde (kuruş) tam sayı, formda ondalıklı metin ("149,90"). kodmob-core
 * Core\Content\Fields `money` alanı aynı kuralla anlar.
 */

/**
 * "1.234,56" / "30.000" / "1234.56" / "149,9" → kuruş; geçersiz ya da negatifse 0. Türkçede nokta binlik ayıracıdır:
 * virgül yoksa noktadan sonra tam üçer haneli gruplar ("30.000", "1.250.000") binlik sayılır, "1.5" / "30.00" ondalık.
 */
export function toMinor(value) {
    const raw = String(value ?? '').trim();
    if (raw.startsWith('-')) return 0;
    const text = raw.replace(/[^\d.,]/g, '');
    if (!text) return 0;
    const thousands = /^[1-9]\d{0,2}(\.\d{3})+$/.test(text);
    const normal = text.includes(',') || thousands ? text.replace(/\./g, '').replace(',', '.') : text;
    const number = Number(normal);
    return Number.isFinite(number) && number > 0 ? Math.round(number * 100) : 0;
}

/** Kuruş → formdaki metin ("149,90"); 0 boş. */
export function fromMinor(minor) {
    const n = Number(minor) || 0;
    return n ? (n / 100).toFixed(2).replace('.', ',') : '';
}
