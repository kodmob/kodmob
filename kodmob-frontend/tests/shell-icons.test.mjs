/**
 * Ortak kabuğun ikonları (shell/icons.html): yönetimin, app'in ve kabuğun şablonlarındaki sabit `#i-…` başvurusu sette
 * olmalı; olmayan ad boş kutu çizer (3f2'de app'in "Yönetime git"i `settings` yazmıştı, setteki ad `cog`).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const SRC = path.join(path.dirname(fileURLToPath(import.meta.url)), '../src');
const DIRS = ['shell', 'pages/panel', 'pages/app'];

const names = new Set([...fs.readFileSync(path.join(SRC, 'shell/icons.html'), 'utf-8').matchAll(/id="i-([\w-]+)"/g)].map((m) => m[1]));

function templates(dir) {
    return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
        const full = path.join(dir, entry.name);
        if (entry.isDirectory()) return templates(full);
        return /\.(njk|html)$/.test(entry.name) ? [full] : [];
    });
}

test('kabuğun şablonlarındaki ikon adları sette var', () => {
    assert.ok(names.size > 50, 'ikon seti okunamadı');
    const missing = [];
    for (const file of DIRS.flatMap((d) => templates(path.join(SRC, d)))) {
        const source = fs.readFileSync(file, 'utf-8');
        for (const m of source.matchAll(/href="#i-([\w-]+)"/g)) {
            if (!names.has(m[1])) missing.push(`${path.relative(SRC, file).replace(/\\/g, '/')}: #i-${m[1]}`);
        }
    }
    assert.deepEqual(missing, []);
});
