/**
 * Çalışma anında gelen şablondaki bileşen işaretleri (panelde modülün sayfası: panel/runtime-pages.js; sitede modülün
 * parçası, ör. Hesabım: sdk/site-queue.js `mount`). `<!--km:grid-->` tablonun, `<!--km:calendar-->` ay takviminin,
 * `<!--km:attachments-->` dosya eklerinin işaretlemesiyle değişir; iki yerde aynı kural.
 */

/** Sitede tembel parçayı (ui/site-widgets.js) gerektiren işaret: tablo, takvim ya da grafik. */
export const SITE_WIDGETS = /<!--km:(?:grid|calendar)-->|\bkm(?:Grid|Calendar|Chart)\s*\(/;

/** Bileşenin işaretlemesi Nunjucks yorumuyla başlar (derlemede silinir; içindeki örnek öğe burada çalışmasın). */
export const stripComments = (markup) => markup.replace(/\{#[\s\S]*?#\}/g, '');

/**
 * Sitede tembel bileşen yükleyicisi (sdk/site-queue.js `mount`): parçada işaret varsa `load()` bir kez çalışır (modül
 * `{ components, expand }`), bileşenler Alpine'a kaydolur, işaretler açılır; yoksa hiçbir şey inmez. İndirme düşerse
 * sonraki parça yeniden dener.
 */
export function widgetLoader(load) {
    let pending = null;
    return async (Alpine, html) => {
        if (!SITE_WIDGETS.test(html)) return html;
        pending ||= load().then(async (m) => {
            await m.setup?.(Alpine);
            Object.entries(m.components).forEach(([name, factory]) => Alpine.data(name, factory));
            return m;
        }).catch((error) => {
            pending = null;
            throw error;
        });
        return (await pending).expand(html);
    };
}

/** `parts`: işaret adı → işaretleme (`{ grid, calendar, attachments }`); verilmeyen işaret olduğu gibi kalır. */
export function expandMarkers(html, parts = {}) {
    let out = html;
    for (const [name, markup] of Object.entries(parts)) {
        if (typeof markup === 'string') out = out.replaceAll(`<!--km:${name}-->`, stripComments(markup));
    }
    return out;
}
