/**
 * Paket sayfasının istemci metinleri (SDK `t`, src/shell/module-strings.js): şablona gömülü `data-km-strings`
 * bloklarından okur, sayfa değişince yenisini, yoksa çatının metnine (o da yoksa anahtara) düşer.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { t } from '../src/shell/module-strings.js';

function page(...blocks) {
    const nodes = blocks.map((text) => ({ textContent: text }));
    globalThis.document = { querySelectorAll: () => nodes };
    return nodes;
}

test('t: sayfadaki paket metni, yer tutucu ve çoğul; yoksa anahtar', () => {
    page(JSON.stringify({ stok: { kaydedildi: '{ad} kaydedildi', adet: { one: '{count} ürün', other: '{count} ürünler' } } }));
    assert.equal(t('stok.kaydedildi', { ad: 'Kalem' }), 'Kalem kaydedildi');
    assert.equal(t('stok.adet', { count: 1 }), '1 ürün');
    assert.equal(t('stok.adet', { count: 3 }), '3 ürünler');
    assert.equal(t('stok.yok'), 'stok.yok');
    delete globalThis.document;
});

test('t: sayfa değişince yeni bloklar okunur; bozuk blok yok sayılır, öbürü okunur', () => {
    page(JSON.stringify({ a: { b: 'Bir' } }));
    assert.equal(t('a.b'), 'Bir');
    page('{bozuk', JSON.stringify({ a: { b: 'İki' } }));
    assert.equal(t('a.b'), 'İki');
    page();
    assert.equal(t('a.b'), 'a.b');
    delete globalThis.document;
});
