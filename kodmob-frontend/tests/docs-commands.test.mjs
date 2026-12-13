/**
 * Belgeler eskimesin (docs/kullanilabilirlik-raporu.md §3): belgelerde geçen her `npm run <ad>` bir package.json'da,
 * her `kodmob:<ad>` Artisan komutu çatıda, her `--recipe=<anahtar>` tariflerde olmalı. Komut adı değişince (4.0'daki
 * İngilizceleştirme gibi) eski adı taşıyan belge burada düşer.
 *
 * Taranan: çatıda kök README.md, README.tr.md ve CLAUDE.md, docs/ (raporlar ve geçmiş hariç: done-, old-, *-raporu.md, CHANGELOG),
 * mobile/docs; projede (kodmob.lock.json var) yalnızca çatının belgeleri (docs/gelistirici, docs/rehber, mobile/docs:
 * güncellemeyle gelirler). Komut kaynakları: kodmob-frontend, mobile, desktop, docs package.json'ları; Artisan komutları
 * kodmob-core'da `Artisan::command('kodmob:…` ve `signature = 'kodmob:…`.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
const read = (f) => fs.readFileSync(f, 'utf-8');

function walk(dir, out = []) {
    if (!fs.existsSync(dir)) return out;
    for (const e of fs.readdirSync(dir, { withFileTypes: true })) {
        if (['node_modules', '.vitepress', 'contracts', 'public'].includes(e.name)) continue;
        const full = path.join(dir, e.name);
        if (e.isDirectory()) walk(full, out);
        else if (e.name.endsWith('.md') && !/^(done|old)-/.test(e.name) && !e.name.endsWith('-raporu.md')) out.push(full);
    }
    return out;
}

// Projede (kodmob.lock.json var) yalnızca çatının belgeleri: başvuru, rehberler, mobil kabuk. Projenin kendi notları
// (dikkat.md, raporlar, CLAUDE.md) geçmişi anlatabilir; onlar projenindir, burada denetlenmez.
const PROJECT = fs.existsSync(path.join(ROOT, 'kodmob.lock.json'));
const docs = (PROJECT
    ? [...walk(path.join(ROOT, 'docs', 'gelistirici')), ...walk(path.join(ROOT, 'docs', 'rehber')), path.join(ROOT, 'docs', 'sablonlar', 'rehber.md'), ...walk(path.join(ROOT, 'mobile', 'docs'))]
    : [path.join(ROOT, 'README.md'), path.join(ROOT, 'README.tr.md'), path.join(ROOT, 'CLAUDE.md'), ...walk(path.join(ROOT, 'docs')), ...walk(path.join(ROOT, 'mobile', 'docs'))]
).filter((f) => fs.existsSync(f));

const scripts = new Set(['kodmob-frontend', 'mobile', 'desktop', 'docs']
    .map((d) => path.join(ROOT, d, 'package.json'))
    .filter((f) => fs.existsSync(f))
    .flatMap((f) => Object.keys(JSON.parse(read(f)).scripts || {})));

const artisan = new Set();
(function collect(dir) {
    for (const e of fs.readdirSync(dir, { withFileTypes: true })) {
        if (['vendor', 'node_modules', 'storage', 'tests'].includes(e.name)) continue;
        const full = path.join(dir, e.name);
        if (e.isDirectory()) collect(full);
        else if (e.name.endsWith('.php')) for (const m of read(full).matchAll(/(?:Artisan::command\(|signature\s*=\s*)'(kodmob:[a-z][a-z-]*)/g)) artisan.add(m[1]);
    }
})(path.join(ROOT, 'kodmob-core'));

const recipes = new Set(fs.readdirSync(path.join(ROOT, 'kodmob-core', 'resources', 'recipes')).filter((f) => f.endsWith('.json')).map((f) => f.slice(0, -5)));

/** @returns {Array<{file: string, line: number, text: string}>} */
function find(pattern, ok) {
    const bad = [];
    for (const file of docs) {
        read(file).split('\n').forEach((line, i) => {
            for (const m of line.matchAll(pattern)) if (!ok(m[1])) bad.push(`${path.relative(ROOT, file)}:${i + 1}  ${m[0]}`);
        });
    }
    return bad;
}

test('belgeler taranıyor ve komut kaynakları bulunuyor', () => {
    assert.ok(docs.length > (PROJECT ? 10 : 20), `belge sayısı ${docs.length}`);
    assert.ok(scripts.has('new') && scripts.has('mobile'));
    assert.ok(artisan.has('kodmob:upgrade') && artisan.has('kodmob:target'));
    assert.ok(recipes.has('corporate'));
});

test('belgedeki npm run komutları var', () => {
    assert.deepEqual(find(/npm run ([a-z][\w:.-]*[\w])/g, (s) => scripts.has(s)), []);
});

test('tabloda "npm run"suz yazılan komut adları da var (`mobile:android` gibi)', () => {
    assert.deepEqual(find(/`((?:mobil|masaustu|mobile|desktop|deploy|serve|build|test|e2e|module)(?::[a-z]+)+)`/g, (s) => scripts.has(s)), []);
});

test('belgedeki kodmob: Artisan komutları var', () => {
    assert.deepEqual(find(/artisan (kodmob:[a-z][a-z-]*)/g, (s) => artisan.has(s)), []);
});

test('belgedeki tarif anahtarları var', () => {
    assert.deepEqual(find(/--recipe=([a-z]+)/g, (s) => recipes.has(s)), []);
});

test('belgelerde 4.0 öncesi bayrak ve dosya adları yok', () => {
    const old = /(?<![\w-])(--tarif|--hedef|--mobil|--yazdir|--yonetici|--zayif|--profil|--hazirla|yeni\.cmd|kodmob-yeni)(?![\w-])/g;
    assert.deepEqual(find(old, () => false), []);
});
