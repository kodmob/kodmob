/**
 * dfGrid (ui/grid): satır işlemlerinin satırdaki düğmeleri (grid-actions.js; saf).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { inlineActions } from '../src/ui/grid/grid-actions.js';

const keys = (list) => list.map((a) => a.key);

test('satırda ilk işlem de `inline` ise iki kez girmez (yinelenen anahtar düğmeleri çizdirmez)', () => {
    const actions = [
        { key: 'remove', tone: 'danger', inline: true },
        { key: 'dismiss', inline: true },
        { key: 'disable', tone: 'danger' },
        { key: 'profile' },
    ];
    assert.deepEqual(keys(inlineActions(actions, 'km-hide')), ['remove', 'dismiss']);
});

test('ikiye kadar işlem satırda; tehlikeli ve genel Sil menüde', () => {
    assert.deepEqual(keys(inlineActions([{ key: 'edit' }, { key: 'delete', tone: 'danger' }, { key: 'km-hide' }], 'km-hide')), ['edit']);
    assert.deepEqual(keys(inlineActions([{ key: 'a' }, { key: 'b' }], 'km-hide')), ['a', 'b']);
    assert.deepEqual(keys(inlineActions([{ key: 'a' }, { key: 'b', menu: true }], 'km-hide')), ['a']);
});

test('fazlasında birincil ve ilk vurgulu', () => {
    const actions = [{ key: 'a' }, { key: 'open', primary: true }, { key: 'b' }, { key: 'go', tone: 'primary' }];
    assert.deepEqual(keys(inlineActions(actions, 'km-hide')), ['open', 'go']);
});

// ------------------------------------------------------------ sütun süzgeçleri ve bellek içi kaynak
import { columnFilters } from '../src/ui/grid/grid-filters.js';
import { localSource } from '../src/ui/grid/local-source.js';

test('columnFilters: tarih aralık, sayı en az / en çok, metin seçim; elle yazılan ve dışarıda bırakılan atlanır', () => {
    const cols = [
        { key: 'tarih', label: 'Tarih', format: 'date' },
        { key: 'musteri', label: 'Müşteri' },
        { key: 'cins', label: 'Mal', filterLabel: 'Cins' },
        { key: 'tutar', label: 'Tutar', format: 'tl' },
        { key: 'odeme', label: 'Ödeme' },
        { key: 'aciklama', label: 'Açıklama', filter: false },
        { key: 'resim', label: 'Görsel', format: 'image' },
        { key: 'aktif', label: '' },
    ];
    const auto = columnFilters(cols, [{ key: 'odeme', type: 'select' }]);
    assert.deepEqual(auto.map((f) => `${f.key}:${f.type}:${f.label}`), ['tarih:date-range:Tarih', 'musteri:select:Müşteri', 'cins:select:Cins', 'tutar:number-range:Tutar']);
});

test('localSource: sayı aralığı sayı gibi karşılaştırılır; autoFacets metin alanlarını sayar', async () => {
    const rows = [
        { id: 1, musteri: 'Ali', tutar: 950, tarih: '2026-11-01', aktif: true },
        { id: 2, musteri: 'Veli', tutar: 10000, tarih: '2026-11-20', aktif: true },
        { id: 3, musteri: 'Ali', tutar: 2500, tarih: '2026-10-05', aktif: false },
    ];
    const src = localSource(rows, { autoFacets: true, facets: ['aktif'] });
    // Metin karşılaştırmasında "950" > "2000" olurdu.
    const r = await src({ tutar_from: '2000', per_page: 10 });
    assert.deepEqual(r.items.map((x) => x.id).sort(), [2, 3]);
    assert.deepEqual((await src({ tutar_to: '1000' })).items.map((x) => x.id), [1]);
    assert.deepEqual((await src({ tarih_from: '2026-11-01', musteri: 'Ali' })).items.map((x) => x.id), [1]);
    // Seçenek sayıları: süzülen alanın kendi süzgeci hariç (Ali seçiliyken Veli de görünür).
    const f = (await src({ musteri: 'Ali' })).facets;
    assert.deepEqual(f.musteri, { Ali: 2, Veli: 1 });
    assert.equal(f.tarih['2026-11-01'], 1);
    assert.deepEqual(f.aktif, { true: 1, false: 1 });
    assert.equal(f.tutar, undefined, 'sayı alanı sayılmaz');
});

// Sıralama koşulu (`reorder.when`) ek koşuldur: arama, süzgeç ve sıralama denetimlerinin yerine geçmez (6.0, 3c'nin
// "herkesin içeriği" koşulu aramadayken de sürüklemeyi açık bırakıyordu; süzülmüş alt kümenin sırası kaydedilirdi).
test('reorder.when: ek koşul; arama ya da süzgeç varken sıralama kapalı, ipucu görünür', async () => {
    const { reorderFeature } = await import('../src/ui/grid/grid-reorder.js');
    // Tablodaki gibi özellik tanımlarıyla birleşir (getter'lar korunur).
    const grid = (state, when) => {
        const feature = reorderFeature({ reorder: { sortKey: 'order', save: async () => {}, ...(when ? { when } : {}) } });
        const base = { allowed: () => true, showHidden: false, selectMode: false, grouping: null, rows: [{}, {}, {}], total: 3, q: '', values: {}, sort: 'order', order: 'asc', ...state };
        return Object.defineProperties(base, Object.getOwnPropertyDescriptors(feature));
    };
    assert.equal(grid({}).reorderable, true);
    assert.equal(grid({}, () => true).reorderable, true);
    assert.equal(grid({}, () => false).reorderable, false, 'koşul tutmazsa kapalı');
    assert.equal(grid({ q: 'E2E' }, () => false).reorderHint, '', 'koşul tutmazsa ipucu da yok (aramayı temizlemek açmaz)');
    const searching = grid({ q: 'E2E' }, () => true);
    assert.equal(searching.reorderable, false, 'aramada kapalı');
    assert.ok(searching.reorderHint, 'aramada ipucu');
    assert.equal(grid({ values: { status: 'draft' } }, () => true).reorderable, false, 'süzgeçte kapalı');
    assert.equal(grid({ sort: 'title' }, () => true).reorderable, false, 'başka sıralamada kapalı');
});
