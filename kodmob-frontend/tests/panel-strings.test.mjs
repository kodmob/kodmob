// Çok dilli panelin kataloğu (vite/panel-strings.js): anahtarlı sözlüğün her yaprağı, Türkçesi ve İngilizcesiyle.
import test from 'node:test';
import assert from 'node:assert/strict';
import { collectPanelStrings, FORMAT } from '../vite/panel-strings.js';

const LANG_DIR = new URL('../src/shell/lang', import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1');

test('panelin kataloğu: anahtar → { tr, en }, sıralı', () => {
    const strings = collectPanelStrings(LANG_DIR);
    const keys = Object.keys(strings);
    assert.equal(FORMAT, 2);
    assert.ok(keys.length > 1000);
    assert.deepEqual(keys, [...keys].sort());
    assert.deepEqual(strings['ui.save'], { tr: 'Kaydet', en: 'Save' });
    assert.deepEqual(strings['panelLang.code'], { tr: 'Dil kodu', en: 'Language code' });
    // Çoğul biçim nesne olarak (Intl.PluralRules adları).
    const plural = Object.values(strings).find((entry) => typeof entry.tr === 'object');
    assert.ok(plural && typeof plural.tr.other === 'string' && typeof plural.en.other === 'string');
});
