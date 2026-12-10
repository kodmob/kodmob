/**
 * Sitede panelin bileşenleri (tablo kmGrid, takvim kmCalendar, grafik kmChart): modülün parçası (ör. Hesabım'ın
 * yönetici sayfası) paneldeki işaretlemeyi kullanır. Tembel parça: yalnızca yerleştirilen parçada işaret varsa iner
 * (sdk/site-queue.js `mount`); sitenin her sayfasının paketine girmez. Stil sitenin belirteçleriyle (site-widgets.css):
 * profilin site.css'i boyar.
 *
 *   <div x-data="kmGrid(grid)"><!--km:grid--></div>
 *   <div x-data="kmCalendar(calendar)"><!--km:calendar--></div>
 *   <div x-data="kmChart(config)"></div>
 */
import './site-widgets.css';
import { kmGrid } from './grid/grid.js';
import { kmCalendar } from './calendar/calendar.js';
import { kmChart } from './chart/chart.js';
import gridHtml from './grid/grid.html?raw';
import calendarHtml from './calendar/calendar.html?raw';
import { expandMarkers } from './markers.js';
import { i18nPlugin, loadLanguage } from '../shell/i18n.js';

export const components = { kmGrid, kmCalendar, kmChart };

/**
 * Bileşenlerin metinleri ortak kabuğun sözlüğünden (6.0, K24): sayfa Türkçeyse Türkçe, değilse İngilizce (kabuğun
 * dilleri); sayfanın `<html lang>`'ı değişmez. Hesabım app'e taşınınca (aşama 4) sitede bu yol kalkar.
 */
export async function setup(Alpine) {
    Alpine.plugin(i18nPlugin);
    await loadLanguage(document.documentElement.lang === 'tr' ? 'tr' : 'en', { page: false });
}

/** Parçadaki `<!--km:grid-->` ve `<!--km:calendar-->` işaretleri bileşenin işaretlemesiyle değişir. */
export const expand = (html) => expandMarkers(html, { grid: gridHtml, calendar: calendarHtml });
