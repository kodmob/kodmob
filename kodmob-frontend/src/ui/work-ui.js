/**
 * İş bileşenleri (tema motoru; docs/tema-motoru-raporu.md): yönetimde ve app'te aynı kayıt (panel/boot.js, app/boot.js),
 * paketlerin sayfaları da kullanır. Canlı örnekleri /_ui/app/'te.
 *
 * | Bileşen     | Davranış                    | İşaretleme                                   |
 * |-------------|-----------------------------|----------------------------------------------|
 * | kmTabs      | ui/tabs/tabs.js             | sayfanın (pn-tabs / pn-tabs-boxed, ui/tabs)  |
 * | kmHeatmap   | ui/heatmap/heatmap.js       | ui/heatmap/heatmap.html  (<!--km:heatmap-->) |
 * | kmSortList  | ui/sort-list/sort-list.js   | ui/sort-list/sort-list.html (<!--km:sortlist-->) |
 * | kmRepeater  | ui/repeater/repeater.js     | sayfanın (km-rep, km-rep-row, km-rep-add)     |
 * | kmLog       | ui/log/log.js               | ui/log/log.html          (<!--km:log-->)     |
 * | kmColor     | ui/color/color.js           | ui/color/color.html      (<!--km:color-->)   |
 *
 * Takvim (kmCalendar), tablo (kmGrid), grafik (kmChart) ve harita (kmMap) kendi kayıtlarında; yıl-ay takvimi
 * kmCalendar'ın görünümüdür.
 */
import { kmTabs } from './tabs/tabs.js';
import { kmHeatmap } from './heatmap/heatmap.js';
import { kmSortList } from './sort-list/sort-list.js';
import { kmRepeater } from './repeater/repeater.js';
import { kmLog } from './log/log.js';
import { kmColor } from './color/color.js';

export const WORK_UI = { kmTabs, kmHeatmap, kmSortList, kmRepeater, kmLog, kmColor };

/** Alpine'a kaydeder (yüzeyin boot.js'i, vitrin). */
export function registerWorkUi(Alpine) {
    Object.entries(WORK_UI).forEach(([name, factory]) => Alpine.data(name, factory));
}

/** Paket şablonundaki işaretlerin işaretlemesi (panel/runtime-pages.js; ui/markers.js `expandMarkers`). */
export async function workMarkup() {
    const [heatmap, sortlist, log, color] = await Promise.all([
        import('./heatmap/heatmap.html?raw'),
        import('./sort-list/sort-list.html?raw'),
        import('./log/log.html?raw'),
        import('./color/color.html?raw'),
    ]);
    return { heatmap: heatmap.default, sortlist: sortlist.default, log: log.default, color: color.default };
}
