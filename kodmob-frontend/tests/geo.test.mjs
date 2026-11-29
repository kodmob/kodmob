/**
 * Konum ve ölçüm yardımcıları (src/domain/geo.js): ölçüm dosyası okuma, alan / uzunluk, koordinat dönüşümü (proj4).
 * KML / GPX tarayıcıda (DOMParser) sınanır. Çalıştırma: npm test (node --test).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { area, distance, exportPoints, formatArea, geodesicArea, geodesicDistance, parse, parsePoints, perimeter, tmZone, toLatLng, transform } from '../src/domain/geo.js';

test('NCN / TXT: ad Y X Z; boşluk, sekme, ondalık virgül; yer değişmiş Y-X düzelir', () => {
    const ncn = '1 512330.450 4425120.112 1032.15\nP2\t512341,020\t4425133,900\t1031,80\n# yorum\n3 4425140.000 512350.000\n';
    assert.deepEqual(parsePoints(ncn), [
        { name: '1', e: 512330.45, n: 4425120.112, z: 1032.15 },
        { name: 'P2', e: 512341.02, n: 4425133.9, z: 1031.8 },
        { name: '3', e: 512350, n: 4425140, z: null },
    ]);
});

test('CSV: başlıktan sütunlar (x yukarı, y sağa), noktalı virgül ve virgül', () => {
    assert.deepEqual(parsePoints('Nokta;X;Y;Kot\nA;4425120,1;512330,4;10\n'), [{ name: 'A', e: 512330.4, n: 4425120.1, z: 10 }]);
    assert.deepEqual(parsePoints('ad,y,x\nB,512330.4,4425120.1\n'), [{ name: 'B', e: 512330.4, n: 4425120.1, z: null }]);
    const geo = parse('name,lat,lon\nAnıtkabir,39.925,32.837\n', 'noktalar.csv');
    assert.equal(geo.kind, 'geo');
    assert.deepEqual(geo.features.features[0].geometry.coordinates, [32.837, 39.925]);
    assert.equal(parse('1 512330 4425120', 'a.ncn').kind, 'points');
    assert.equal(parse('{"type":"Point","coordinates":[32,39]}', 'a.geojson').features.features[0].geometry.type, 'Point');
});

test('alan, çevre, uzunluk: 100 × 50 dikdörtgen', () => {
    const rect = [{ e: 0, n: 0 }, { e: 100, n: 0 }, { e: 100, n: 50 }, { e: 0, n: 50 }];
    assert.equal(area(rect), 5000);
    assert.equal(area([...rect].reverse()), 5000);
    assert.equal(perimeter(rect), 300);
    assert.equal(distance({ e: 0, n: 0 }, { e: 3, n: 4 }), 5);
    assert.equal(formatArea(5000), '5.000,00 m² · 5,000 dönüm · 0,5000 ha');
    // Coğrafi: ekvatorda 1° boylam ≈ 111,2 km; küçük karenin küresel alanı düzlemle uyumlu.
    assert.ok(Math.abs(geodesicDistance({ lat: 0, lng: 0 }, { lat: 0, lng: 1 }) - 111195) < 5);
    const d = 0.001;
    const sq = geodesicArea([{ lat: 0, lng: 0 }, { lat: 0, lng: d }, { lat: d, lng: d }, { lat: d, lng: 0 }]);
    assert.ok(Math.abs(sq - 111195 * d * 111195 * d) < 1, `küre alanı ${sq}`);
});

test('dönüşüm: TM orta meridyende doğu 500.000, gidiş-dönüş milimetrede; dilim seçimi', async () => {
    const [p] = await transform([{ name: 'A', e: 33, n: 39 }], 'wgs84', 'tm33');
    assert.ok(Math.abs(p.e - 500000) < 0.001, `doğu ${p.e}`);
    assert.ok(p.n > 4310000 && p.n < 4330000, `kuzey ${p.n}`);
    const [back] = await toLatLng([p], 'tm33');
    assert.ok(Math.abs(back.lat - 39) < 1e-9 && Math.abs(back.lng - 33) < 1e-9);
    // TUREF TM ile WGS84 UTM aynı noktada farklı ölçek (k=1 / k=0,9996).
    const [u] = await transform([{ e: 33, n: 39 }], 'wgs84', 'utm36');
    assert.ok(Math.abs(u.n - p.n * 0.9996) < 1);
    assert.equal(tmZone(32.8), 'tm33');
    assert.equal(tmZone(26), 'tm27');
    assert.equal(tmZone(44.6), 'tm45');
    await assert.rejects(() => transform([], 'yok', 'wgs84'));
});

test('dışa verme: NCN ve CSV', () => {
    const pts = [{ name: '1', e: 512330.45, n: 4425120.112, z: null }];
    assert.equal(exportPoints(pts), '1 512330.450 4425120.112');
    assert.equal(exportPoints(pts, 'csv'), 'ad;y;x;z\r\n1;512330.450;4425120.112;');
});
