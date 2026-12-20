/**
 * Tema motoru ve iş bileşenleri (docs/tema-motoru-raporu.md): kabuğun teması (ui/theme/shell-theme.js), kuş bakışı
 * (ui/heatmap), günlük (ui/log), renk (ui/color), kural listesi (ui/sort-list), satır tekrarlayıcı (ui/repeater).
 * Saf hesaplar; çizim tarayıcıda (/_ui/app/). Çalıştırma: npm test (node --test).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { DEFAULT_THEME, resolveTheme, themeError } from '../src/ui/theme/shell-theme.js';
import { buildWeeks, levelOf, valueMap } from '../src/ui/heatmap/heatmap.js';
import { normalizeLine } from '../src/ui/log/log.js';
import { normalizeColor } from '../src/ui/color/color.js';
import { kmSortList } from '../src/ui/sort-list/sort-list.js';
import { kmRepeater } from '../src/ui/repeater/repeater.js';

test('kabuğun teması: bilinmeyen düzen, zemin ve renk reddedilir; eksik alan varsayılandan', () => {
    assert.equal(themeError({ layout: 'sidebar', nav: 'navy', accent: 'orange' }), null);
    assert.equal(themeError({ accent: '#0f766e' }), null);
    assert.match(themeError({ layout: 'top' }), /layout/);
    assert.match(themeError({ nav: 'dark' }), /nav/);
    assert.match(themeError({ accent: 'gold' }), /accent/);
    assert.equal(themeError({ style: 'clean' }), null);
    assert.match(themeError({ style: 'flat' }), /style/);
    assert.deepEqual(resolveTheme(undefined), DEFAULT_THEME);
    assert.deepEqual(resolveTheme({ layout: 'sidebar', nav: undefined }), { ...DEFAULT_THEME, layout: 'sidebar' });
});

test('kuş bakışı: aynı günün değerleri toplanır, düzey en büyüğe oranla ya da eşiklerle', () => {
    const map = valueMap([{ date: '2026-03-02', value: 2 }, { date: '2026-03-02T09:00', value: 1, color: '#EA580C' }], { '2026-03-04': 8 });
    assert.deepEqual([map.get('2026-03-02').value, map.get('2026-03-02').color, map.get('2026-03-04').value], [3, '#EA580C', 8]);
    assert.deepEqual([0, 1, 2, 6, 8].map((v) => levelOf(v, { max: 8 })), [0, 1, 1, 3, 4]);
    assert.deepEqual([1, 5, 20].map((v) => levelOf(v, { thresholds: [1, 5, 10] })), [1, 2, 3]);
    assert.equal(levelOf(3, { max: 8, levels: 1 }), 1);
});

test('kuş bakışı: haftalar haftanın ilk gününden, aralık dışı gün boş; ay etiketi ayın ilk haftasında', () => {
    const map = valueMap([{ date: '2026-03-02', value: 3, color: '#EA580C' }, { date: '2026-02-27', value: 9 }]);
    const { weeks, max } = buildWeeks({ from: '2026-03-01', to: '2026-03-31', map, today: '2026-03-10' });
    assert.equal(max, 3, 'aralık dışındaki değer en büyüğe girmez');
    assert.equal(weeks[0].days[0].date, '2026-02-23', '1 Mart pazar: hafta pazartesiden başlar');
    assert.deepEqual([weeks[0].days[4].inRange, weeks[0].days[4].value, weeks[0].days[6].inRange], [false, 0, true]);
    const day = weeks[1].days[0];
    assert.deepEqual([day.date, day.level, day.color], ['2026-03-02', 4, '#EA580C']);
    assert.ok(weeks[0].label.includes('2026'), 'ilk haftanın etiketi yılı da taşır');
    assert.equal(weeks.flatMap((w) => w.days).filter((d) => d.today).length, 1);
    assert.equal(buildWeeks({ from: '2026-03-01', to: '2026-03-31', weekStart: 0 }).weeks[0].days[0].date, '2026-03-01');
});

test('günlük satırı ve renk düzgünleşir', () => {
    assert.deepEqual(normalizeLine('Başladı'), { text: 'Başladı', level: 'info', time: '' });
    assert.deepEqual(normalizeLine({ text: 'Uyarı', level: 'warn', time: '10:00' }), { text: 'Uyarı', level: 'warn', time: '10:00' });
    assert.equal(normalizeLine({ text: 'x', level: 'yok' }).level, 'info');
    assert.deepEqual(['#ea580c', ' #2563eb ', 'red', '#12345', ''].map(normalizeColor), ['#EA580C', '#2563EB', '', '', '']);
});

test('kural listesi sayfanın dizisini yerinde değiştirir; tekrarlayıcı sınırları korur', () => {
    const rules = [{ key: 'A', on: true }, { key: 'B', on: false }, { key: 'C', on: true }];
    const list = kmSortList({ items: rules });
    list.$dispatch = () => {};
    list.move(2, 0);
    assert.deepEqual(rules.map((r) => r.key), ['C', 'A', 'B']);
    list.toggle(rules[2], true);
    assert.deepEqual(list.enabledKeys, ['C', 'A', 'B']);

    const rows = [{ a: '1' }];
    const rep = kmRepeater({ rows, blank: () => ({ a: '' }), min: 1, max: 2 });
    rep.$dispatch = () => {};
    rep.$nextTick = () => {};
    rep.remove(0);
    assert.equal(rows.length, 1, 'en az bir satır kalır');
    rep.add();
    rep.add();
    assert.deepEqual([rows.length, rep.canAdd], [2, false]);
});
