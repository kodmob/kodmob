/**
 * Formdaki para metni → kuruş (src/domain/money.js). Türkçede nokta binlik ayıracıdır: "30.000" otuz bin, virgül
 * ondalık. Virgül yoksa noktadan sonra tam üçer haneli gruplar binlik sayılır; "1.5", "30.00" ondalık kalır.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { toMinor, fromMinor } from '../src/domain/money.js';

test('Türkçe biçim: nokta binlik, virgül ondalık', () => {
    assert.equal(toMinor('30.000'), 3000000);
    assert.equal(toMinor('1.250.000'), 125000000);
    assert.equal(toMinor('1.613,00'), 161300);
    assert.equal(toMinor('120.000,50 TL'), 12000050);
    assert.equal(toMinor('149,9'), 14990);
});

test('virgülsüz noktalı ondalık (yazılımdan, kopyalanan sayı) korunur', () => {
    assert.equal(toMinor('1.5'), 150);
    assert.equal(toMinor('30.00'), 3000);
    assert.equal(toMinor('1234.56'), 123456);
    assert.equal(toMinor('0.001'), 0);
});

test('boş, geçersiz ve eksi sıfır; gidiş dönüş', () => {
    for (const v of ['', null, undefined, 'abc', '-5', '0']) assert.equal(toMinor(v), 0, String(v));
    assert.equal(toMinor(1613), 161300);
    for (const k of [161300, 3000000, 14990, 5]) assert.equal(toMinor(fromMinor(k)), k);
});
