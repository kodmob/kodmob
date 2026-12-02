/**
 * Yerel PHP sunucusunda opcache (scripts/php-pool.mjs `opcacheArgs`): MAMP gibi kurulumlarda eklenti yüklü değil, her
 * istek bütün dosyaları yeniden derler (~500 ms; açıkken ~90 ms). Yüklü değilse ama eklenti varsa açılır; zaten
 * yüklüyse ya da KM_OPCACHE=0 ise dokunulmaz. Geliştirmede değişen dosya hemen görünür (her istekte zaman damgası).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { opcacheArgs } from '../scripts/php-pool.mjs';

test('eklenti var ama yüklü değil: açılır, değişiklik hemen görünür', () => {
    const args = opcacheArgs('php', { probe: (flags) => (flags.length ? 'yuklenebilir' : 'yok'), env: {} });
    assert.ok(args.includes('zend_extension=opcache'));
    assert.ok(args.includes('opcache.enable=1'));
    assert.ok(args.includes('opcache.validate_timestamps=1'));
    assert.ok(args.includes('opcache.revalidate_freq=0'), 'kaydedilen dosya bir sonraki istekte');
    assert.equal(args.filter((a) => a === '-d').length, args.length / 2, 'her ayar -d ile');
});

test('zaten yüklü: yalnızca açılır (zend_extension yeniden yüklenmez, uyarı çıkmaz)', () => {
    const args = opcacheArgs('php', { probe: () => 'yuklu', env: {} });
    assert.ok(!args.includes('zend_extension=opcache'));
    assert.ok(args.includes('opcache.enable=1'));
});

test('eklenti yok ya da KM_OPCACHE=0: hiçbir şey eklenmez', () => {
    assert.deepEqual(opcacheArgs('php', { probe: () => 'yok', env: {} }), []);
    assert.deepEqual(opcacheArgs('php', { probe: () => 'yuklu', env: { KM_OPCACHE: '0' } }), []);
});
