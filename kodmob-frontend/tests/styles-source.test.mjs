/**
 * Tailwind'in taradığı yerler (`@source`): desen dosyayla eşleşir, klasörle değil. `extensions/*\/panel` "panel" adlı
 * dosya arar ve hiçbir şey bulmaz (modül ve profil şablonlarının sınıfları üretilmez); desenli yol `/**` ya da dosya
 * deseniyle biter. Desensiz yol (`../../ui`) klasörün tamamıdır.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';

const FILES = ['../src/styles/app.css', '../src/styles/panel/index.css'];

test('desenli @source yolları dosyayla eşleşir (son parça desen)', () => {
    for (const file of FILES) {
        const css = fs.readFileSync(new URL(file, import.meta.url), 'utf8');
        for (const [, path] of css.matchAll(/@source\s+"([^"]+)"/g)) {
            if (!path.includes('*')) continue;
            const last = path.split('/').pop();
            assert.ok(last.includes('*'), `${file}: "${path}" klasörle bitiyor; "${path}/**" yazın`);
        }
    }
});

test('panel paketlerin ve profillerin panel şablonlarını tarar', () => {
    const css = fs.readFileSync(new URL('../src/styles/panel/index.css', import.meta.url), 'utf8');
    assert.match(css, /@source "\.\.\/\.\.\/\.\.\/\.\.\/kodmob-core\/extensions\/\*\/panel\/\*\*"/);
    assert.match(css, /@source "\.\.\/\.\.\/profiles\/\*\/panel\/\*\*"/);
});
