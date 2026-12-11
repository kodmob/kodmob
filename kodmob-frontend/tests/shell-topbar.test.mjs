/**
 * Ortak kabuğun üst çubuğu (shell/layout.njk): araması olmayan yüzeyde (app) masaüstünde de sağdaki düğmeler (zil,
 * kullanıcı) sağa yaslanır. Aramalı yüzeyde (yönetim) genişliği arama kutusu doldurur; arama bloğunun varsayılanı
 * yalnızca geniş ekranda görünen bir boşluktur (6.0.1 sonrası: app'te başlığın sağı ortada kalıyordu).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (file) => fs.readFileSync(new URL(`../src/${file}`, import.meta.url), 'utf8');

test('arama bloğunun varsayılanı geniş ekranda boşluk; yönetim kendi aramasını koyar', () => {
    const layout = read('shell/layout.njk');
    const block = layout.match(/{% block topbarSearch %}([\s\S]*?){% endblock %}/);
    assert.ok(block, 'shell/layout.njk: topbarSearch bloğu yok');
    assert.match(block[1], /class="[^"]*\bflex-1\b[^"]*\blg:block\b/, 'varsayılan: geniş ekranda flex-1 boşluk');

    assert.match(read('pages/panel/index.njk'), /{% block topbarSearch %}{% include "pages\/panel\/_search.njk" %}{% endblock %}/);
    assert.match(read('pages/panel/_search.njk'), /class="[^"]*\bflex-1\b[^"]*\blg:block\b/, 'yönetimin araması geniş ekranda genişliği doldurur');
    assert.doesNotMatch(read('pages/app/index.njk'), /{% block topbarSearch %}/, 'app arama koymuyorsa varsayılan boşluk kalır');
});
