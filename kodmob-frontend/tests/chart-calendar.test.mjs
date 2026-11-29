/**
 * Grafik (ui/chart/chart.js) ve ay takvimi (ui/calendar/calendar.js): saf hesaplar. Çizim tarayıcıda (e2e tasks.spec).
 * Çalıştırma: npm test (node --test).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { arcPath, formatValue, niceScale, prepareItems } from '../src/ui/chart/chart.js';
import { isoDay, monthGrid } from '../src/ui/calendar/calendar.js';

test('grafik: renk durumdan ya da sabit sıradan; 8\'den fazlası "Diğer"', () => {
    const items = prepareItems([{ label: 'Yayında', value: 5, tone: 'success' }, { label: 'A', value: '3' }, { label: 'B', value: -2 }]);
    assert.deepEqual(items.map((i) => [i.color, i.value]), [['km-tone-success', 5], ['km-slot-2', 3], ['km-slot-3', 0]]);
    const many = prepareItems(Array.from({ length: 11 }, (_, i) => ({ label: `S${i}`, value: 1 })));
    assert.equal(many.length, 8);
    assert.deepEqual([many.at(-1).label, many.at(-1).value, many.at(-1).color], ['Diğer', 4, 'km-tone-muted']);
});

test('grafik: eksen adımları 0\'dan, üst sınır değeri kapsar', () => {
    assert.deepEqual(niceScale(0), { max: 1, step: 1, ticks: [0, 1] });
    const s = niceScale(37);
    assert.ok(s.max >= 37 && s.ticks[0] === 0 && s.ticks.at(-1) === s.max);
    assert.deepEqual(niceScale(100).ticks, [0, 25, 50, 75, 100]);
    assert.equal(formatValue(1234.5, 'görev'), '1.234,5 görev');
});

test('grafik: halka dilimi yolu kapalı ve yarıdan büyükte büyük yay', () => {
    const half = arcPath(50, 50, 50, 30, 0, Math.PI / 2);
    assert.match(half, /^M50 0A50 50 0 0 1 /);
    assert.match(half, /Z$/);
    assert.match(arcPath(50, 50, 50, 30, 0, Math.PI * 1.5), /A50 50 0 1 1 /);
});

test('takvim: ay ızgarası Pazartesi başlar, tam haftalar, ayın günleri işaretli', () => {
    const grid = monthGrid(2026, 10, 1); // Kasım 2026: 1'i Pazar
    assert.equal(grid.length % 7, 0);
    assert.equal(grid[0].date, '2026-10-26');
    assert.equal(grid.filter((d) => d.inMonth).length, 30);
    assert.equal(grid.at(-1).date, '2026-12-06');
    assert.equal(isoDay(new Date(2026, 0, 5)), '2026-01-05');
    assert.ok(grid.find((d) => d.date === '2026-11-01').weekend);
});
