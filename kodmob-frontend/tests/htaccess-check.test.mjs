// public/.htaccess yönetimi açıyor mu (paketleyici eski kopyada durur; sunucuda DeployCheck::routesPanel).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { routesPanel } from '../scripts/htaccess-check.mjs';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

test('çatının .htaccess kopyası yönetimin iki klasörünü de açar', () => {
    const htaccess = fs.readFileSync(path.join(ROOT, 'public', '.htaccess'), 'utf-8');
    assert.equal(routesPanel(htaccess, 'yonetim'), true);
    assert.equal(routesPanel(htaccess, 'manage'), true);
});

test("6.0'dan önceki kopya (yalnızca ^panel/) yönetimi açmaz", () => {
    const eski = 'RewriteRule ^(panel|_ui)(/|$) - [E=KM_NOINDEX:1]\n    RewriteRule ^panel/[^.]+$ /panel/index.html [L]\n';
    assert.equal(routesPanel(eski, 'yonetim'), false);
    assert.equal(routesPanel(eski, 'panel'), true);
    // Arama motoru kuralı yönlendirme değildir.
    assert.equal(routesPanel('RewriteRule ^(panel|yonetim|manage|_ui)(/|$) - [E=KM_NOINDEX:1]\n', 'yonetim'), false);
});
