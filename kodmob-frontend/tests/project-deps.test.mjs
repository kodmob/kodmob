/**
 * Projenin kendi paketleri (scripts/project-deps.mjs): çatının bağımlılık dosyasına eklenir, çatı koruması onları
 * çıkarıp çatının dosyasıyla karşılaştırır. Ekle → çıkar, çatının dosyasını bayt bayt geri vermeli.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { addExtras, parseProjectDeps, roleOf, stripExtras } from '../scripts/project-deps.mjs';

const framework = JSON.stringify({ name: 'kodmob-frontend', version: '1.0.0', dependencies: { alpinejs: '^3', leaflet: '^1' }, devDependencies: { vite: '^7' } }, null, 2) + '\n';
const deps = parseProjectDeps(Buffer.from(JSON.stringify({ npm: { dependencies: { 'pdf-lib': '1.17.1', '@pdf-lib/fontkit': '1.1.1' } } })));

test('eklenen paket bölümde ada göre sıralı; çıkarınca çatının dosyası aynen döner', () => {
    const merged = addExtras(framework, 'npm', deps);
    assert.deepEqual(Object.keys(JSON.parse(merged).dependencies), ['@pdf-lib/fontkit', 'alpinejs', 'leaflet', 'pdf-lib']);
    assert.equal(stripExtras(Buffer.from(merged), 'npm', deps).toString(), framework);
});

test('çatının kullandığı paketin sürümü projeden değiştirilemez', () => {
    const clash = parseProjectDeps(Buffer.from(JSON.stringify({ npm: { dependencies: { leaflet: '^2' } } })));
    assert.throws(() => addExtras(framework, 'npm', clash), /çatıda zaten var/);
});

test('composer 4 boşlukla; boş bölüm ve bilinmeyen hedef yok sayılır', () => {
    const composer = JSON.stringify({ require: { php: '^8.2' } }, null, 4) + '\n';
    const d = parseProjectDeps(Buffer.from(JSON.stringify({ composer: { require: { 'vendor/x': '^1' }, 'require-dev': {} }, baska: { a: 1 } })));
    assert.deepEqual(Object.keys(d), ['composer']);
    assert.equal(stripExtras(Buffer.from(addExtras(composer, 'composer', d)), 'composer', d).toString(), composer);
});

test('dosya rolleri', () => {
    assert.deepEqual(roleOf('kodmob-frontend/package-lock.json'), { target: 'npm', kind: 'lock' });
    assert.deepEqual(roleOf('kodmob-core/composer.json'), { target: 'composer', kind: 'manifest' });
    assert.equal(roleOf('kodmob-frontend/src/app.js'), null);
    assert.deepEqual(parseProjectDeps(null), {});
});
