/** WebMCP (services/webmcp.js): destek yoksa sessiz, varsa kayıt ve kaldırma; hatalı tanım her tarayıcıda hata. */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { registerTool } from '../src/services/webmcp.js';

const tanim = { name: 'urun_ara', description: 'Mağazada ürün arar', execute: async () => ({ ok: true }) };

test('destek yoksa null, hata yok', () => {
    delete globalThis.document;
    assert.equal(registerTool(tanim), null);
});

test('hatalı tanım TypeError', () => {
    assert.throws(() => registerTool({ ...tanim, name: 'Kötü Ad' }), TypeError);
    assert.throws(() => registerTool({ ...tanim, description: ' ' }), TypeError);
    assert.throws(() => registerTool({ ...tanim, execute: null }), TypeError);
});

test('kayıt: varsayılan şema, kaldırma unregister ile', () => {
    const kayitlar = [];
    let kaldirildi = false;
    globalThis.document = { modelContext: { registerTool: (t) => { kayitlar.push(t); return { unregister: () => { kaldirildi = true; } }; } } };
    const kaldir = registerTool(tanim);
    assert.equal(kayitlar[0].name, 'urun_ara');
    assert.deepEqual(kayitlar[0].inputSchema, { type: 'object', properties: {} });
    kaldir();
    assert.equal(kaldirildi, true);
    delete globalThis.document;
});

test('tarayıcının kaydı hata verirse null (sayfa çalışır)', () => {
    globalThis.document = { modelContext: { registerTool: () => { throw new Error('taslak değişti'); } } };
    const uyar = console.warn;
    console.warn = () => {};
    assert.equal(registerTool(tanim), null);
    console.warn = uyar;
    delete globalThis.document;
});
