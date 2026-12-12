/**
 * Sunucu kaynağı: sayfa, arama, süzgeç ve sıralama sunucuda (`paged` uç, kodmob-core ListResult:
 * `{ items, total, totals, facets, page, per_page, pages }`). Büyüyebilen her liste bunu kullanır; bellek içi
 * `localSource` yalnızca sınırlı kümeler (`bounded` uçlar) ve vitrin içindir.
 *
 *     source: serverSource('/admin/content/projects', { map: (row) => ({ ...row, x: 1 }) })
 *
 * - `path`: uç (ya da `() => uç`; tür değişen sayfalarda).
 * - `params`: her isteğe eklenen sabit sorgu (ya da `() => sorgu`; ör. kapsam).
 * - `map`: satır dönüşümü (gösterim alanları; sayılar aynı kalır).
 */
import { http } from '../../services/http.js';

export function serverSource(path, { params = {}, map = null } = {}) {
    return async (query) => {
        const extra = typeof params === 'function' ? params() : params;
        const result = await http.get(typeof path === 'function' ? path() : path, { ...extra, ...query });
        return map ? { ...result, items: (result?.items || []).map(map) } : result;
    };
}
