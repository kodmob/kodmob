/**
 * Sözlüklerin anahtar denetimi (i18n-pages.js; derlemede ve geliştirme sunucusunda): dillerin anahtarları aynı mı.
 */

function leafKeys(obj, prefix = '') {
    return Object.entries(obj).flatMap(([key, value]) => {
        const full = prefix ? `${prefix}.${key}` : key;
        return value && typeof value === 'object' && !Array.isArray(value) ? leafKeys(value, full) : [full];
    });
}

/** Varsayılan dildeki her anahtar diğer dillerde de olmalı (ve tersi). */
export function translationProblems(dicts, codes, defaultLocale) {
    const base = new Set(leafKeys(dicts[defaultLocale]));
    return codes.filter((c) => c !== defaultLocale).flatMap((code) => {
        const keys = new Set(leafKeys(dicts[code]));
        return [
            ...[...base].filter((k) => !keys.has(k)).map((k) => `${code}.json: eksik "${k}"`),
            ...[...keys].filter((k) => !base.has(k)).map((k) => `${code}.json: fazla "${k}" (${defaultLocale}.json'da yok)`),
        ];
    });
}
