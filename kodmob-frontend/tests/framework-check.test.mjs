/**
 * Çatı dosyası koruması (scripts/framework-check.mjs): desen ve özet kuralları kodmob-core App\Core\Setup\FrameworkFiles
 * ile aynı olmalı; aksi halde kanca kodmob:upgrade'in yazdığı kilidi tutmaz sayar (UpgradeTest ile aynı örnekler).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import crypto from 'node:crypto';
import { hashContent, matches, owns } from '../scripts/framework-check.mjs';

test('istisna deseni (!) yolu listeden çıkarır', () => {
    const project = ['kodmob-frontend/src/profiles/**', '!kodmob-frontend/src/profiles/starter/**'];
    assert.equal(matches('kodmob-frontend/src/profiles/eczane/site.config.js', project), true);
    assert.equal(matches('kodmob-frontend/src/profiles/starter/site.config.js', project), false);
    assert.equal(matches('kodmob-frontend/src/panel/app.js', project), false);
    assert.equal(matches('a/b.php', ['!a/**']), false);
});

test('* bir parça içinde, ** klasörler dahil, nokta harfi harfine', () => {
    assert.equal(matches('kodmob-frontend/public/offline.css', ['kodmob-frontend/public/offline.*']), true);
    assert.equal(matches('kodmob-frontend/public/x/offline.css', ['kodmob-frontend/public/offline.*']), false);
    assert.equal(matches('kodmob-core/app/Core/A/B.php', ['kodmob-core/app/Core/**']), true);
    assert.equal(matches('build.mjs', ['build.mjs']), true);
    assert.equal(matches('buildXmjs', ['build.mjs']), false);
    assert.equal(matches('kodmob-core/database/migrations/2026_11_23_create_hal_tables.php', ['kodmob-core/database/migrations/*_hal_*']), true);
});

test('çatıya ait: çatı deseninde, proje / hariç / birleştirilen / üretilen değil', () => {
    const manifest = {
        framework: ['kodmob-core/**', '.gitignore'],
        project: ['kodmob-core/app/Project/**'],
        exclude: ['**/.env'],
        merge: ['.gitignore'],
        generated: ['kodmob-core/resources/messages.json'],
    };
    assert.equal(owns('kodmob-core/app/Core/Module.php', manifest), true);
    assert.equal(owns('kodmob-core/app/Project/X.php', manifest), false);
    assert.equal(owns('kodmob-core/.env', manifest), false);
    assert.equal(owns('.gitignore', manifest), false);
    assert.equal(owns('kodmob-core/resources/messages.json', manifest), false);
});

test('özet satır sonundan bağımsız (metin), ikili dosyada bayt bayt', () => {
    const sha = (s) => crypto.createHash('sha256').update(s).digest('hex');
    assert.equal(hashContent(Buffer.from('a\r\nb\r\n')), sha('a\nb\n'));
    assert.equal(hashContent(Buffer.from('ç\r\n')), sha(Buffer.from('ç\n')));
    const binary = Buffer.from([0x00, 0x0d, 0x0a, 0x41]);
    assert.equal(hashContent(binary), sha(binary));
});
