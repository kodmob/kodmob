/**
 * Panelin yoğunluğu (ui/theme/density.js): projenin varsayılanı <html data-density>'den, kişinin seçimi `km_density`.
 * Tarayıcı yok: `document.documentElement` ve `localStorage` taklit edilir.
 */
import { test, beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { applyStoredDensity, kmDensity } from '../src/ui/theme/density.js';

let store;
beforeEach(() => {
    store = new Map();
    globalThis.localStorage = {
        getItem: (k) => (store.has(k) ? store.get(k) : null),
        setItem: (k, v) => store.set(k, String(v)),
        removeItem: (k) => store.delete(k),
    };
});

const page = (density) => {
    const el = { dataset: density === undefined ? {} : { density } };
    globalThis.document = { documentElement: el };
    return el;
};

test('seçim yoksa projenin varsayılanı kalır; bilinmeyen değer rahat sayılır', () => {
    const el = page('compact');
    applyStoredDensity();
    assert.equal(el.dataset.density, 'compact');

    const other = page('dev');
    applyStoredDensity();
    assert.equal(other.dataset.density, 'comfortable');
});

test('kişinin seçimi varsayılanı ezer ve saklanır', () => {
    const el = page('compact');
    const ui = kmDensity();
    assert.equal(ui.label, 'Görünüm: sık');
    ui.toggle();
    assert.equal(el.dataset.density, 'comfortable');
    assert.equal(store.get('km_density'), 'comfortable');
    assert.equal(ui.label, 'Görünüm: rahat');

    // Sonraki açılış: derleme yine `compact` yazar, kişinin seçimi geçerli.
    const next = page('compact');
    applyStoredDensity();
    assert.equal(next.dataset.density, 'comfortable');
});

test('varsayılana dönen seçim saklanmaz (proje varsayılanı değişirse kişiye de geçer)', () => {
    page('compact');
    const ui = kmDensity();
    ui.toggle();
    ui.toggle();
    assert.equal(store.has('km_density'), false);
});

test('depolama kapalıyken de çalışır', () => {
    globalThis.localStorage = { getItem() { throw new Error('kapalı'); }, setItem() { throw new Error('kapalı'); }, removeItem() { throw new Error('kapalı'); } };
    const el = page('compact');
    applyStoredDensity();
    assert.equal(el.dataset.density, 'compact');
    kmDensity().toggle();
    assert.equal(el.dataset.density, 'comfortable');
});
