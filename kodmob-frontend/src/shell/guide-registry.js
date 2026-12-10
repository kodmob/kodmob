/**
 * Paketlerin Kılavuz rehberleri (6.0, K20, K91): paket tanımının `guides`'ı (kodmob-core ToolManifest), `GET
 * /api/v1/extensions` ile gelir. Yüzeyin açılışı (panel/runtime-pages.js, app/runtime-pages.js) buraya yazar;
 * shell/guides.js kendi yüzeyininkileri listeye katar. Bu dosya sözlüğe dokunmaz: açılışta, sözlükten önce yüklenir.
 */
let PACKAGE_GUIDES = [];

/** Sunucunun verdiği rehberler: `{ tool, key, surface, title, summary, audience, icon, tone, minutes, can, file: { tr, en } }`. */
export function addGuides(list = []) {
    PACKAGE_GUIDES = (Array.isArray(list) ? list : []).filter((g) => g && typeof g.key === 'string' && g.file?.tr);
}

export const packageGuides = () => PACKAGE_GUIDES;
