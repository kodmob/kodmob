/**
 * Modül sayfalarının ikonları (src/panel/runtime-pages.js withIcons): derlemede ikon seti ayrı dosya; çalışma anında
 * gelen şablondaki `#i-…` başvuruları (Alpine ifadesindekiler dahil) o dosyaya çevrilir, geliştirmede dokunulmaz.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { withIcons } from '../src/panel/runtime-pages.js';

test('modül şablonundaki ikon başvuruları ikon dosyasına çevrilir', () => {
    const html = `<use href="#i-x"/><use :href="'#i-' + t.icon"/><a href="#ayar">x</a>`;
    assert.equal(withIcons(html, '/assets/img/icons-ab12cd34.svg'),
        `<use href="/assets/img/icons-ab12cd34.svg#i-x"/><use :href="'/assets/img/icons-ab12cd34.svg#i-' + t.icon"/><a href="#ayar">x</a>`);
    assert.equal(withIcons(html, ''), html);
});
