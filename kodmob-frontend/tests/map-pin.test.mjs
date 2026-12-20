/**
 * Haritanın pin işaretçisi (src/ui/map/pin.js): nesnenin `_icon`'u ya da katmanın `icon`'u pin yapar; ad ve renk
 * doğrulanır (geçersiz ad noktaya, geçersiz renk katmanın rengine döner).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { pinSpec } from '../src/ui/map/pin.js';

const katman = { color: '#2a78d6' };

test('pinSpec: _icon ve _color; katmanın ikonu ve rengi yedek', () => {
    assert.deepEqual(pinSpec({ _icon: 'hospital', _color: '#E34948' }, katman), { icon: 'hospital', color: '#E34948' });
    assert.deepEqual(pinSpec({ _icon: 'pill' }, katman), { icon: 'pill', color: '#2a78d6' });
    assert.deepEqual(pinSpec({ name: 'A' }, { icon: 'map-pin', color: '#111' }), { icon: 'map-pin', color: '#111' });
    assert.deepEqual(pinSpec({ _icon: 'flag' }, { icon: 'map-pin', color: '#111' }), { icon: 'flag', color: '#111' });
});

test('pinSpec: ikon yoksa ya da geçersizse nokta; geçersiz renk katmanınkine döner', () => {
    assert.equal(pinSpec({ name: 'A' }, katman), null);
    assert.equal(pinSpec(null, katman), null);
    assert.equal(pinSpec({ _icon: 'x" onload="alert(1)' }, katman), null);
    assert.equal(pinSpec({ _icon: '../sprite#i-home' }, katman), null);
    assert.equal(pinSpec({ _icon: 12 }, katman), null);
    assert.deepEqual(pinSpec({ _icon: 'home', _color: 'red;background:url(x)' }, katman), { icon: 'home', color: '#2a78d6' });
});
