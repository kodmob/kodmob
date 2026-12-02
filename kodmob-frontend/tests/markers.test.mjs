/**
 * Çalışma anında gelen şablondaki bileşen işaretleri (src/ui/markers.js): panelde modülün sayfası, sitede modülün parçası
 * (Hesabım; site SDK'sının mount'u) aynı kuralla açılır. Sitede tablo / takvim / grafik kodu yalnızca işaret varsa iner.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { expandMarkers, widgetLoader, SITE_WIDGETS } from '../src/ui/markers.js';

test('işaretler bileşenin işaretlemesiyle değişir, Nunjucks yorumu silinir, verilmeyen işaret kalır', () => {
    const html = '<div x-data="kmGrid(g)"><!--km:grid--></div><div x-data="kmCalendar(c)"><!--km:calendar--></div><!--km:attachments-->';
    const out = expandMarkers(html, { grid: '{# örnek: <b>x</b> #}<table></table>', calendar: '<div class="km-cal"></div>' });
    assert.equal(out, '<div x-data="kmGrid(g)"><table></table></div><div x-data="kmCalendar(c)"><div class="km-cal"></div></div><!--km:attachments-->');
});

test('sitede tembel parçayı gerektiren işaretler', () => {
    for (const html of ['<!--km:grid-->', '<!--km:calendar-->', '<div x-data="kmChart(cfg)">', '<div x-data="kmGrid({ id: 1 })">', 'x-data="kmCalendar ({})"']) {
        assert.ok(SITE_WIDGETS.test(html), html);
    }
    for (const html of ['<div x-data="accountOrders">', '<!--km:attachments-->', '<p>kmChart anlatımı</p>']) {
        assert.ok(!SITE_WIDGETS.test(html), html);
    }
});

test('yükleyici: işaret yoksa hiçbir şey inmez; varsa bir kez iner, bileşenler kaydolur, işaret açılır', async () => {
    let loads = 0;
    const registered = [];
    const Alpine = { data: (name) => registered.push(name) };
    const withWidgets = widgetLoader(async () => {
        loads += 1;
        return { components: { kmGrid() {}, kmCalendar() {}, kmChart() {} }, expand: (html) => html.replace('<!--km:grid-->', '<table></table>') };
    });

    assert.equal(await withWidgets(Alpine, '<p>düz parça</p>'), '<p>düz parça</p>');
    assert.equal(loads, 0, 'işaretsiz parçada indirme yok');

    assert.equal(await withWidgets(Alpine, '<div x-data="kmGrid(g)"><!--km:grid--></div>'), '<div x-data="kmGrid(g)"><table></table></div>');
    await withWidgets(Alpine, '<div x-data="kmChart(c)"></div>');
    assert.equal(loads, 1, 'tek indirme');
    assert.deepEqual(registered, ['kmGrid', 'kmCalendar', 'kmChart'], 'bileşenler bir kez kaydolur');
});

test('yükleyici: indirme düşerse sonraki parça yeniden dener', async () => {
    let loads = 0;
    const withWidgets = widgetLoader(async () => {
        loads += 1;
        if (loads === 1) throw new Error('ağ');
        return { components: {}, expand: (html) => html };
    });
    await assert.rejects(withWidgets({ data() {} }, '<!--km:grid-->'), /ağ/);
    assert.equal(await withWidgets({ data() {} }, '<!--km:grid-->'), '<!--km:grid-->');
    assert.equal(loads, 2);
});
