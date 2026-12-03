import assert from 'node:assert/strict';
import test from 'node:test';
import { judge } from '../scripts/third-party.mjs';

test('tek lisans: izinli, zayıf copyleft, dışarıda', () => {
    assert.deepEqual(judge('MIT'), { status: 2, label: 'MIT' });
    assert.deepEqual(judge('LGPL-3.0-or-later'), { status: 1, label: 'LGPL-3.0-or-later' });
    assert.deepEqual(judge('GPL-3.0-only'), { status: 0, label: 'GPL-3.0-only' });
});

test('OR en uygun seçeneği, AND en kısıtlayıcısını alır', () => {
    assert.deepEqual(judge('(MIT OR GPL-3.0-or-later)'), { status: 2, label: 'MIT' });
    assert.deepEqual(judge('(GPL-2.0-only OR MPL-2.0)'), { status: 1, label: 'MPL-2.0' });
    assert.deepEqual(judge('(MIT AND Zlib)'), { status: 2, label: 'MIT AND Zlib' });
    assert.deepEqual(judge('MIT AND GPL-3.0-only'), { status: 0, label: 'MIT AND GPL-3.0-only' });
    assert.deepEqual(judge('MIT AND LGPL-2.1'), { status: 1, label: 'MIT AND LGPL-2.1' });
});

test('parantez önceliği: (A OR B) AND C, C olmadan geçmez', () => {
    assert.equal(judge('(MIT OR Apache-2.0) AND GPL-3.0-only').status, 0);
    assert.deepEqual(judge('(MIT OR GPL-3.0-only) AND ISC'), { status: 2, label: 'MIT AND ISC' });
});

test('SPDX olmayan metin izinli sayılmaz, olduğu gibi döner', () => {
    for (const text of ['SEE LICENSE IN README.md AND LICENSE', 'BELİRTİLMEMİŞ OR', '(MIT', 'MIT)', 'GPL-2.0 WITH Classpath-exception-2.0']) {
        assert.equal(judge(text).status, 0, text);
    }
    assert.equal(judge('SEE LICENSE IN LICENSE').label, 'SEE LICENSE IN LICENSE');
});
