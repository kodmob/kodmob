/**
 * dfGrid sütun süzgeçleri (`columnFilters: true`): her sütun türüne göre süzgeç olur, elle yazılan süzgeçlere ek.
 *
 *   tarih (date, dateTime)         → tarih aralığı (`<alan>_from` / `<alan>_to`)
 *   sayı (number, tl, percent)     → en az / en çok (`number-range`; aynı `_from` / `_to` anahtarları)
 *   diğerleri                       → seçim kutusu; seçenekler kaynağın `facets` sayılarından (değer yoksa görünmez)
 *
 * Sütunda `filter: false` o sütunu dışarıda bırakır; `filterKey` süzülen alan (varsayılan `key`), `filterLabel` süzgecin
 * adı (varsayılan sütunun adı; adı boş sütun süzgeç olmaz), `filterFormat` seçeneğin metni ((değer) => metin).
 * Görsel, aç / kapa ve aynı alana elle yazılmış süzgeci olan sütun atlanır.
 *
 * Bellek içi kaynak seçenekleri `localSource(rows, { autoFacets: true })` ile kendiliğinden sayar; sunucu kaynağında
 * seçim kutusu yalnızca sunucunun döndüğü `facets` alanlarında görünür.
 */
// grid-format.js NUMERIC ile aynı; oradan alınmaz: o dosya biçimleyiciyi (tarayıcı) yükler, bu dosya Node'da da sınanır.
const NUMERIC = ['number', 'tl', 'percent'];
const DATES = ['date', 'dateTime'];

/** @returns {Array<{ key: string, type: string, label: string, auto: true, format?: any, options: [] }>} */
export function columnFilters(columns = [], explicit = []) {
    const taken = new Set(explicit.map((f) => f.key));
    const out = [];
    for (const c of columns) {
        const key = c.filterKey || c.key;
        const label = c.filterLabel ?? c.label;
        if (c.filter === false || !key || !label || c.format === 'image' || c.toggle || taken.has(key)) continue;
        taken.add(key);
        if (DATES.includes(c.format)) out.push({ key, type: 'date-range', label, auto: true, options: [] });
        else if (NUMERIC.includes(c.format)) out.push({ key, type: 'number-range', label, format: c.format, auto: true, options: [] });
        else out.push({ key, type: 'select', label, format: c.filterFormat, auto: true, options: [] });
    }
    return out;
}

/** Aralık süzgeci mi (iki anahtar: `_from`, `_to`). */
export const isRange = (f) => f.type === 'date-range' || f.type === 'number-range';
