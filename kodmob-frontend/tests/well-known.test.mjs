/**
 * Mobil uygulamanın sitedeki doğrulama dosyaları (vite/well-known.js + mobile/scripts/well-known.js): profilin
 * mobile/app.config.json'undan dist/.well-known/assetlinks.json ve apple-app-site-association; eksik bilgide dosya yok.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { wellKnown } from '../vite/well-known.js';

const REPO = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
const FP = 'AB:'.repeat(31) + 'CD';

function profile(config, own = {}) {
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'km-wk-'));
    if (config) {
        fs.mkdirSync(path.join(dir, 'mobile'), { recursive: true });
        fs.writeFileSync(path.join(dir, 'mobile', 'app.config.json'), JSON.stringify(config));
    }
    for (const [name, body] of Object.entries(own)) {
        fs.mkdirSync(path.join(dir, 'mobile', 'well-known'), { recursive: true });
        fs.writeFileSync(path.join(dir, 'mobile', 'well-known', name), body);
    }
    return dir;
}

/** Eklentinin derleme adımı: yayımlanan dosyalar ve uyarılar. */
function build(profileDir, siteUrl = 'https://ornek.com') {
    const files = {};
    const warnings = [];
    const log = console.log;
    console.log = () => {};
    try {
        wellKnown({ profileDir, repoRoot: REPO, siteUrl }).generateBundle.call({
            emitFile: ({ fileName, source }) => (files[fileName] = String(source)),
            warn: (m) => warnings.push(m),
        });
    } finally {
        console.log = log;
    }
    return { files, warnings };
}

const BASE = { appId: 'com.kodmob.magazam', navigation: { allowedDomains: ['ornek.com', 'www.ornek.com'] } };

test('mobil ayarı olmayan profilde dosya yok', () => {
    assert.deepEqual(build(profile(null)).files, {});
});

test('parmak izi ve ekip kimliğiyle iki dosya', () => {
    const { files, warnings } = build(profile({ ...BASE, android: { certFingerprints: [FP.toLowerCase(), FP] }, ios: { teamId: 'ABCDE12345' } }));
    assert.deepEqual(Object.keys(files).sort(), ['.well-known/apple-app-site-association', '.well-known/assetlinks.json']);
    const links = JSON.parse(files['.well-known/assetlinks.json']);
    assert.equal(links[0].target.package_name, 'com.kodmob.magazam');
    assert.deepEqual(links[0].target.sha256_cert_fingerprints, [FP], 'büyük harfe çevrilir, tekrar atılır');
    const aasa = JSON.parse(files['.well-known/apple-app-site-association']);
    assert.deepEqual(aasa.applinks.details[0].appIDs, ['ABCDE12345.com.kodmob.magazam']);
    const components = aasa.applinks.details[0].components;
    assert.ok(components.some((c) => c['/'] === '/panel/*' && c.exclude), 'panel tarayıcıda açılır');
    assert.deepEqual(components.at(-1), { '/': '*' });
    assert.deepEqual(warnings, []);
});

test('eksik bilgide o dosya yok, geçersiz parmak izi uyarılır', () => {
    const { files, warnings } = build(profile({ ...BASE, android: { certFingerprints: ['12:34'] }, ios: { teamId: '' } }));
    assert.deepEqual(files, {});
    assert.match(warnings.join('\n'), /geçersiz parmak izi.*12:34/);
});

test('sitenin adresi uygulamanın alan adlarında değilse uyarı', () => {
    const { warnings } = build(profile({ ...BASE, ios: { teamId: 'ABCDE12345' } }), 'https://baska.com');
    assert.match(warnings.join('\n'), /baska\.com/);
    assert.deepEqual(build(profile(BASE), 'http://localhost:5173').warnings, [], 'yerel derlemede uyarı yok');
});

test('profilin kendi dosyası üretileni ezer', () => {
    const own = '[{"relation":["x"]}]';
    const { files } = build(profile({ ...BASE, android: { certFingerprints: [FP] } }, { 'assetlinks.json': own }));
    assert.equal(files['.well-known/assetlinks.json'], own);
});
