import { test } from 'node:test';
import assert from 'node:assert/strict';
import { cleanPoints } from '../src/sdk/site-map.js';

test('site haritası: geçersiz koordinat düşer, bağlantı ve renk doğrulanır', () => {
    const points = cleanPoints([
        { lat: 37.87, lng: 32.48, title: 'A', url: 'tel:03321234567', link: 'Ara', icon: 'hospital', color: '#E34948' },
        { lat: '37.9', lng: '32.5', title: 'B', url: 'javascript:alert(1)', color: 'red' },
        { lat: null, lng: 32.5, title: 'konumsuz' },
        { lat: 95, lng: 10 },
        { lat: 'x', lng: 1 },
    ]);
    assert.equal(points.length, 2);
    assert.deepEqual(points[0], { lat: 37.87, lng: 32.48, title: 'A', text: '', url: 'tel:03321234567', link: 'Ara', icon: 'hospital', color: '#E34948' });
    assert.equal(points[1].lat, 37.9);
    assert.equal(points[1].url, '', 'javascript: bağlantısı düşer');
    assert.equal(points[1].link, '');
    assert.equal(points[1].color, '#2a78d6', 'geçersiz renk varsayılana döner');
    assert.deepEqual(cleanPoints(null), []);
});
