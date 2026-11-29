/**
 * Resmî modüllerin panel sayfalarının saf işlevleri (kodmob-core/modules/<anahtar>/panel/src): görev konumu
 * (tasks), görev katmanı ve ölçüm dosyası (maps). Sayfalar `kodmob` SDK'sını içe aktarır: testte en küçük hâli.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import * as geo from '../src/domain/geo.js';

globalThis.kodmob = { VERSION: 1, http: {}, toast: {}, geo, href: (name, params) => `/panel/${name}/${params?.id ?? ''}`, hasRoute: () => true };

const { parsePoint, formatPoint } = await import('../../kodmob-core/modules/tasks/panel/src/tasks.js');
const { tasksToGeoJSON, measurementGeoJSON, TASK_COLORS } = await import('../../kodmob-core/modules/maps/panel/src/maps.js');

test('görev konumu: "enlem, boylam" okunur, sınır dışı reddedilir, yazım sunucuyla aynı', () => {
    assert.deepEqual(parsePoint('37.8714, 32.4846'), { lat: 37.8714, lng: 32.4846 });
    assert.deepEqual(parsePoint(' 37.8714;32.4846 '), { lat: 37.8714, lng: 32.4846 });
    assert.deepEqual(parsePoint('-12.5 -77'), { lat: -12.5, lng: -77 });
    assert.equal(parsePoint('137.5, 32'), null);
    assert.equal(parsePoint('37,87 32,48'), null);
    assert.equal(parsePoint(''), null);
    assert.equal(formatPoint(37.871400049, 32.48460001), '37.8714,32.4846');
});

test('görev katmanı: durum rengi, gecikmiş kırmızı, panel içi bağlantı', () => {
    const fc = tasksToGeoJSON([
        { id: 4, title: 'Aplikasyon', status: 'doing', lat: 37.8, lng: 32.4, overdue: false, label: 'Aplikasyon', due_at: '2026-11-20T17:00', assignee: 'Ali' },
        { id: 5, title: 'İfraz', status: 'todo', lat: 37.9, lng: 32.5, overdue: true },
    ], (id) => `/panel/gorevler/${id}`);
    assert.deepEqual(fc.features[0].geometry.coordinates, [32.4, 37.8]);
    assert.equal(fc.features[0].properties._color, TASK_COLORS.doing);
    assert.equal(fc.features[0].properties.Teslim, '2026-11-20');
    assert.equal(fc.features[0].properties._url, '/panel/gorevler/4');
    assert.equal(fc.features[1].properties._color, TASK_COLORS.overdue);
    assert.match(fc.features[1].properties.Durum, /gecikti/);
});

test('ölçüm dosyası: alan kapalı çokgen, uzunluk çizgi; geo okuyucusu geri açar', () => {
    const points = [{ lat: 37, lng: 32 }, { lat: 37.001, lng: 32 }, { lat: 37.001, lng: 32.001 }];
    const area = JSON.parse(measurementGeoJSON({ kind: 'area', value: 9876.543, points }, new Date('2026-11-17T10:00:00Z')));
    const ring = area.features[0].geometry.coordinates[0];
    assert.equal(area.features[0].geometry.type, 'Polygon');
    assert.deepEqual(ring[0], ring[ring.length - 1]);
    assert.equal(area.features[0].properties.alan_m2, 9876.54);
    const line = JSON.parse(measurementGeoJSON({ kind: 'line', value: 120.5, points: points.slice(0, 2) }));
    assert.equal(line.features[0].geometry.type, 'LineString');
    assert.equal(line.features[0].properties.uzunluk_m, 120.5);
    assert.equal(geo.parse(JSON.stringify(area), 'olcum.geojson').kind, 'geo');
});
