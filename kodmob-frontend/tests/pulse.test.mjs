/**
 * Değişiklik nabzı (src/panel/pulse.js): açılışta okunan konular başlangıç noktasıdır, izleyiciyi tetiklemez.
 * Önceden `version()` açılışta 0'dan sunucudaki değere sıçrıyor, onu izleyen her bileşen (bildirim zili, menü
 * rozetleri, oturum) veriyi ikinci kez çekiyordu: her panel açılışında 3-4 gereksiz istek.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createPulseStore, whenChanged } from '../src/panel/pulse.js';

test('whenChanged: Alpine $watch değeri karşılaştırmaz, sarmalayıcı aynı değerde çalışmaz', () => {
    const calls = [];
    const cb = whenChanged((value) => calls.push(value));
    cb(0, 0);
    cb('', '');
    cb('a,b', 'a,b');
    assert.deepEqual(calls, [], 'bağımlılık yeniden atandı ama değer aynı: istek atılmaz');
    cb(5, 0);
    cb('x', '');
    assert.deepEqual(calls, [5, 'x']);
});

test('açılıştaki değerler başlangıç: version() 0 kalır', () => {
    const pulse = createPulseStore();
    pulse.seed({ notification: 1700, role: 1500 });
    assert.equal(pulse.version('notification'), 0);
    assert.equal(pulse.version('role'), 0);
    assert.equal(pulse.version('yok'), 0);
});

test('açılıştan sonraki değişiklik görünür; yeni konu da', () => {
    const pulse = createPulseStore();
    pulse.seed({ notification: 1700 });
    pulse.apply({ notification: 1700, brief: 10 }, false);
    assert.equal(pulse.version('notification'), 0, 'aynı değer değişiklik değil');
    assert.equal(pulse.version('brief'), 10, 'açılışta olmayan konu ilk değişikliğinde görünür');
    pulse.apply({ notification: 1800 }, false);
    assert.equal(pulse.version('notification'), 1800);
    pulse.apply({ notification: 1900 }, false);
    assert.equal(pulse.version('notification'), 1900, 'her değişiklikte farklı değer (izleyici tetiklenir)');
});

test('başlangıç bir kez: sonraki seed değişiklik sayılır', () => {
    const pulse = createPulseStore();
    pulse.seed({ role: 1 });
    pulse.seed({ role: 2 });
    assert.equal(pulse.version('role'), 2);
});
