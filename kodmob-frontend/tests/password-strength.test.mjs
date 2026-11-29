/**
 * Şifre gücü göstergesi (domain/password-strength.js): sıralama doğru, yaygın / kullanıcı adlı / ardışık şifre düşük.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { passwordStrength } from '../src/domain/password-strength.js';

const score = (p, u) => passwordStrength(p, { username: u }).score;

test('boş şifre: gösterge yok', () => {
    assert.deepEqual(passwordStrength(''), { score: 0, label: '', tone: '', bits: 0 });
});

test('yaygın, sayısal, ardışık ve kullanıcı adlı şifre zayıf', () => {
    assert.equal(score('admin1234'), 0);
    assert.equal(score('123456789'), 0);
    assert.equal(score('aaaaaaaaaa'), 0);
    assert.equal(score('ayse2026', 'ayse'), 0);
    assert.ok(score('hal1') <= 1);
    // Kelime + yıl en çok tahmin edilen kalıp.
    assert.ok(score('Portakal2026') <= 1);
    assert.ok(score('mehmet1975') <= 1);
});

test('uzunluk ve çeşit gücü artırır', () => {
    assert.ok(score('Kavun-Karpuz') >= 2);
    assert.ok(score('Narenciye.Halde.2026!') >= 3);
    assert.equal(score('xT7#qL9!vR2@mK5$'), 4);
    assert.ok(score('kısaşifre') < score('Kısa-Şifre-71'));
});

test('etiket ve ton puanla birlikte', () => {
    assert.deepEqual(['label', 'tone'].map((k) => passwordStrength('admin1234')[k]), ['Çok zayıf', 'danger']);
    assert.equal(passwordStrength('xT7#qL9!vR2@mK5$').tone, 'success');
});
