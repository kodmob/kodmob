/**
 * Liste süzmesi (ui/list-filter): adresteki süzmeden form, formdan adres; kategori hapı süzmeyi korur, sayfa 1'e döner.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { kmListFilter } from '../src/ui/list-filter/list-filter.js';

const LIST = {
    root: '/ilanlar/', base: '/ilanlar/meyve/', term: { id: 3, slug: 'meyve', title: 'Meyve' },
    query: { q: 'elma', city: 'konya,izmir', price: '100-', sort: '-price' },
    terms: [{ id: 3, slug: 'meyve', title: 'Meyve', parent: 0, count: 4 }, { id: 4, slug: 'sebze', title: 'Sebze', parent: 0, count: 2 }],
    facets: {
        city: { kind: 'choice', label: 'İl', values: { konya: 3, ankara: 1 }, options: { konya: 'Konya', izmir: 'İzmir', ankara: 'Ankara' } },
        price: { kind: 'range', label: 'Fiyat', money: true, min: 15050, max: 990000, values: {} },
    },
};

function component(list = LIST) {
    const c = kmListFilter();
    c.$store = { km: { list } };
    c.$root = { dataset: { total: '{total} sonuç' } };
    c.init();
    return c;
}

test('adresteki süzme forma gelir', () => {
    const c = component();
    assert.equal(c.q, 'elma');
    assert.equal(c.sort, '-price');
    assert.deepEqual(c.choice.city, ['konya', 'izmir']);
    assert.deepEqual(c.range.price, { min: '100', max: '' });
    // Seçili değer sayısı sıfır da olsa listede; etiket alanın seçeneklerinden.
    assert.deepEqual(c.choices()[0].values.map((v) => [v.value, v.label, v.count]), [['konya', 'Konya', 3], ['izmir', 'İzmir', 0], ['ankara', 'Ankara', 1]]);
    // Para aralığının ipucu kuruştan liraya.
    assert.deepEqual(c.ranges(), [{ name: 'price', label: 'Fiyat', min: 150, max: 9900 }]);
    assert.equal(c.activeTerm(), 3);
});

test('formdan adres: boşlar yazılmaz, kategori hapı süzmeyi korur', () => {
    const c = component();
    assert.equal(c.queryString(), '?q=elma&city=konya%2Cizmir&price=100-&sort=-price');
    assert.equal(c.termUrl(LIST.terms[1]), '/ilanlar/sebze/?q=elma&city=konya%2Cizmir&price=100-&sort=-price');
    c.q = '  ';
    c.choice.city = [];
    c.range.price = { min: 'abc', max: '' };
    c.sort = '';
    assert.equal(c.queryString(), '');
    assert.equal(c.termUrl(null), '/ilanlar/');
    assert.equal(c.word('total'), '{total} sonuç');
});
