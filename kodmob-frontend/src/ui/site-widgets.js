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

export const components = { kmGrid, kmCalendar, kmChart };

/** Parçadaki `<!--km:grid-->` ve `<!--km:calendar-->` işaretleri bileşenin işaretlemesiyle değişir. */
export const expand = (html) => expandMarkers(html, { grid: gridHtml, calendar: calendarHtml });
