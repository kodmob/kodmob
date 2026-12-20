/**
 * Modül derleyici (scripts/module-build.mjs): panel/src → sunucunun verdiği panel/<ad>.js + .html; SDK dışarıda kalır,
 * çatının iç dosyası içe aktarılamaz, --check eskiyen çıktıyı yakalar.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { build, SDK_URL, SITE_SDK_URL } from '../scripts/module-build.mjs';

function module() {
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'km-module-'));
    const write = (file, text) => {
        fs.mkdirSync(path.dirname(path.join(dir, file)), { recursive: true });
        fs.writeFileSync(path.join(dir, file), text);
    };
    write('kodmob-tool.json', JSON.stringify({
        key: 'stok',
        panel: [
            { key: 'stok', path: 'stok', label: 'Stok', can: 'km_use_stok', script: 'panel/stok.js', template: 'panel/stok.html' },
            { key: 'stok-elle', path: 'stok-elle', label: 'Elle', can: 'km_use_stok', script: 'panel/elle.js', template: 'panel/elle.html' },
        ],
    }));
    write('panel/src/stok.js', "import { http, toast } from 'kodmob';\nimport { total } from './lib/total.js';\nexport function kmStok() { return { async init() { this.n = total(await http.get('/tools/stok')); toast.success('ok'); } }; }\n");
    write('panel/src/lib/total.js', 'export const total = (rows) => rows.reduce((s, r) => s + r.count, 0);\n');
    write('panel/src/stok.njk', '{% include "_head.njk" %}\n<p x-text="n"></p>\n');
    write('panel/src/_head.njk', '<h2>{{ "Stok" | upper }}</h2>');
    write('panel/elle.js', 'export function kmElle() { return {}; }\n');
    return dir;
}

test('panel/src derlenir: SDK içe aktarması sabit adrese, modülün dosyaları içine; şablon Nunjucks\'tan', async () => {
    const dir = module();
    const written = (await build(dir)).map((f) => path.relative(dir, f).replaceAll('\\', '/')).sort();
    assert.deepEqual(written, ['panel/stok.html', 'panel/stok.js'], 'kaynağı olmayan sayfaya dokunulmaz');
    const js = fs.readFileSync(path.join(dir, 'panel/stok.js'), 'utf8');
    assert.match(js, new RegExp(`from"${SDK_URL.replaceAll('/', '\\/')}"`));
    assert.match(js, /reduce/, 'modülün kendi dosyası içine alınır');
    assert.match(js, /export\{.*kmStok/);
    assert.equal(fs.readFileSync(path.join(dir, 'panel/stok.html'), 'utf8'), '<h2>STOK</h2><p x-text="n"></p>\n');
    assert.equal(fs.readFileSync(path.join(dir, 'panel/elle.js'), 'utf8'), 'export function kmElle() { return {}; }\n');

    assert.deepEqual(await build(dir, { check: true }), [], 'güncel');
    fs.appendFileSync(path.join(dir, 'panel/src/lib/total.js'), 'export const x = 1;\n');
    fs.writeFileSync(path.join(dir, 'panel/src/stok.js'), fs.readFileSync(path.join(dir, 'panel/src/stok.js'), 'utf8').replace("'ok'", "'tamam'"));
    assert.equal((await build(dir, { check: true })).length, 1, 'kaynak değişti, çıktı eski');
    fs.rmSync(dir, { recursive: true, force: true });
});

test('yalnızca satır sonu farklı çıktı güncel sayılır (Windows checkout\'u: core.autocrlf CRLF yazar)', async () => {
    const dir = module();
    const written = await build(dir);
    for (const file of written) fs.writeFileSync(file, fs.readFileSync(file, 'utf8').replace(/\r?\n/g, '\r\n'));
    assert.deepEqual(await build(dir, { check: true }), [], 'CRLF ile çıkan dosya eskimiş sayılmaz');
    fs.rmSync(dir, { recursive: true, force: true });
});

test('bağlantı üzerinden derlenen modül kendi dosyalarını içe aktarır (çatının deposunda kurulu paket kaynağa bağlantıdır)', async () => {
    const dir = module();
    const link = `${dir}-bag`;
    fs.symlinkSync(dir, link, 'junction');
    try {
        assert.equal((await build(link)).length, 2, 'panel/src/lib/total.js modülün içinde sayılır');
        assert.deepEqual(await build(link, { check: true }), [], 'güncel');
    } finally {
        fs.rmSync(link, { force: true });
        fs.rmSync(dir, { recursive: true, force: true });
    }
});

test('çatının iç dosyası içe aktarılamaz (yalnızca SDK)', async () => {
    const dir = module();
    fs.writeFileSync(path.join(dir, 'panel/src/stok.js'), "import { http } from '../../../kodmob-frontend/src/services/http.js';\nexport const kmStok = () => http;\n");
    await assert.rejects(build(dir), (error) => /Modülün dışından içe aktarma/.test(error.errors?.[0]?.text || error.message));
    fs.rmSync(dir, { recursive: true, force: true });
});

test('site sayfası: dil başına HTML parçası (sözlük, adres, bölge), betik site SDK\'sına, stil küçültülür', async () => {
    const dir = module();
    const write = (file, text) => {
        fs.mkdirSync(path.dirname(path.join(dir, file)), { recursive: true });
        fs.writeFileSync(path.join(dir, file), text);
    };
    const manifest = JSON.parse(fs.readFileSync(path.join(dir, 'kodmob-tool.json'), 'utf8'));
    manifest.site = { routes: [{ name: 'stock', page: 'stok', paths: { tr: '/stok/', en: '/stock/' }, title: { tr: 'Stok', en: 'Stock' } }] };
    fs.writeFileSync(path.join(dir, 'kodmob-tool.json'), JSON.stringify(manifest));
    write('i18n/tr.json', JSON.stringify({ stok: { title: 'Stok durumu', count: '{n} ürün' } }));
    write('i18n/en.json', JSON.stringify({ stok: { title: 'Stock' } }));
    write('site/src/stok.njk', `<h1>{{ t('stok.title') }}</h1><p>{{ t('stok.count', { n: 3 }) }}</p><a href="{{ url('home') }}">x</a><a href="{{ url('project', 'bir proje') }}">y</a>{{ zone('stock.main') }}<i>{{ locale }}</i>`);
    write('site/src/stok.js', "import { component, http } from 'kodmob';\ncomponent('stokPage', () => ({ load: () => http.get('/stok') }));\n");
    write('site/src/stok.css', '.stok {\n  color: red;\n}\n');
    await build(dir);
    const links = '<a href="km://route/home">x</a><a href="km://route/project/bir%20proje">y</a><!--km:zone stock.main--><!--/km:zone-->';
    assert.equal(fs.readFileSync(path.join(dir, 'site/stok.tr.html'), 'utf8'), `<h1>Stok durumu</h1><p>3 ürün</p>${links}<i>tr</i>\n`);
    // Dilde olmayan anahtar ilk dilden.
    assert.equal(fs.readFileSync(path.join(dir, 'site/stok.en.html'), 'utf8'), `<h1>Stock</h1><p>3 ürün</p>${links}<i>en</i>\n`);
    assert.ok(fs.readFileSync(path.join(dir, 'site/stok.js'), 'utf8').includes(`from"${SITE_SDK_URL}"`));
    assert.equal(fs.readFileSync(path.join(dir, 'site/stok.css'), 'utf8').trim(), '.stok{color:red}');

    write('site/src/stok.njk', "{{ t('yok.boyle') }}");
    await assert.rejects(build(dir), /sözlükte yok: yok.boyle/);
    fs.rmSync(dir, { recursive: true, force: true });
});

test('site betiğinin t() anahtarı sözlüğün client dalında her dilde olmalı (tarayıcı #km-i18n\'den okur)', async () => {
    const dir = module();
    const write = (file, text) => {
        fs.mkdirSync(path.dirname(path.join(dir, file)), { recursive: true });
        fs.writeFileSync(path.join(dir, file), text);
    };
    const manifest = JSON.parse(fs.readFileSync(path.join(dir, 'kodmob-tool.json'), 'utf8'));
    manifest.site = { routes: [{ name: 'stock', page: 'stok', paths: { tr: '/stok/', en: '/stock/' }, title: { tr: 'Stok', en: 'Stock' } }] };
    fs.writeFileSync(path.join(dir, 'kodmob-tool.json'), JSON.stringify(manifest));
    write('site/src/stok.njk', '<p></p>');
    write('site/src/yardim.js', "import { t } from 'kodmob';\nexport const bos = () => t('stok.empty');\n");
    write('site/src/stok.js', "import { component, t } from 'kodmob';\nimport { bos } from './yardim.js';\ncomponent('stokPage', () => ({ text: t('stok.sent'), bos }));\n");
    // Şablonun dalında (stok.sent) olması yetmez; betik client.stok.sent'i okur.
    write('i18n/tr.json', JSON.stringify({ stok: { sent: 'Gönderildi', empty: 'Boş' }, client: { stok: { sent: 'Gönderildi' } } }));
    write('i18n/en.json', JSON.stringify({ client: { stok: { sent: 'Sent', empty: 'Empty' } } }));
    await assert.rejects(build(dir), /istemci sözlüğünde yok: client\.stok\.empty \(tr; site\/src\/yardim\.js/);
    write('i18n/tr.json', JSON.stringify({ client: { stok: { sent: 'Gönderildi', empty: 'Boş' } } }));
    write('i18n/en.json', JSON.stringify({ client: { stok: { sent: 'Sent' } } }));
    await assert.rejects(build(dir), /istemci sözlüğünde yok: client\.stok\.empty \(en;/);
    write('i18n/en.json', JSON.stringify({ client: { stok: { sent: 'Sent', empty: 'Empty' } } }));
    await build(dir);
    fs.rmSync(dir, { recursive: true, force: true });
});

test('app sayfası: betik panel SDK\'sına (paylaşılan betik bir kez), şablon dil başına; kaynağı olmayana dokunulmaz', async () => {
    const dir = module();
    const write = (file, text) => {
        fs.mkdirSync(path.dirname(path.join(dir, file)), { recursive: true });
        fs.writeFileSync(path.join(dir, file), text);
    };
    const manifest = JSON.parse(fs.readFileSync(path.join(dir, 'kodmob-tool.json'), 'utf8'));
    manifest.app = [
        { key: 'stok-liste', path: 'stok', label: 'Stok', script: 'app/stok.js', template: 'app/liste.{lang}.html' },
        { key: 'stok-sayim', path: 'sayim', label: 'Sayım', script: 'app/stok.js', template: 'app/sayim.html' },
        { key: 'stok-eski', path: 'eski', label: 'Eski', script: 'app/eski.js', template: 'app/eski.{lang}.html' },
    ];
    fs.writeFileSync(path.join(dir, 'kodmob-tool.json'), JSON.stringify(manifest));
    write('i18n/tr.json', JSON.stringify({ app: { title: 'Stok', count: '{n} ürün' } }));
    write('i18n/en.json', JSON.stringify({ app: { title: 'Stock' } }));
    write('app/src/stok.js', "import { http } from 'kodmob';\nexport function stokListe() { return { load: () => http.get('/stok') }; }\n");
    write('app/src/liste.njk', "<h1>{{ t('app.title') }}</h1><p>{{ t('app.count', { n: 2 }) }}</p><!--km:grid--><i>{{ locale }}</i>");
    write('app/src/sayim.njk', "<h2>{{ t('app.title') }}</h2>");
    write('app/eski.js', 'export const x = 1;\n');
    const written = (await build(dir)).map((f) => path.relative(dir, f).replaceAll('\\', '/')).filter((f) => f.startsWith('app/')).sort();
    assert.deepEqual(written, ['app/liste.en.html', 'app/liste.tr.html', 'app/sayim.html', 'app/stok.js']);
    assert.ok(fs.readFileSync(path.join(dir, 'app/stok.js'), 'utf8').includes(`from"${SDK_URL}"`));
    assert.equal(fs.readFileSync(path.join(dir, 'app/liste.tr.html'), 'utf8'), '<h1>Stok</h1><p>2 ürün</p><!--km:grid--><i>tr</i>\n');
    assert.equal(fs.readFileSync(path.join(dir, 'app/liste.en.html'), 'utf8'), '<h1>Stock</h1><p>2 ürün</p><!--km:grid--><i>en</i>\n', 'dilde olmayan anahtar Türkçesinden');
    assert.equal(fs.readFileSync(path.join(dir, 'app/sayim.html'), 'utf8'), '<h2>Stok</h2>\n');
    assert.deepEqual(await build(dir, { check: true }), [], 'güncel');
    write('app/src/sayim.njk', "{{ t('yok.boyle') }}");
    await assert.rejects(build(dir), /sözlükte yok: yok.boyle/);
    fs.rmSync(dir, { recursive: true, force: true });
});

test('app betiğinin metinleri: client dalı şablona dilinde gömülür; t\'yi kodmob\'dan alan betiğin anahtarı her dilde olmalı', async () => {
    const dir = module();
    const write = (file, text) => {
        fs.mkdirSync(path.dirname(path.join(dir, file)), { recursive: true });
        fs.writeFileSync(path.join(dir, file), text);
    };
    const manifest = JSON.parse(fs.readFileSync(path.join(dir, 'kodmob-tool.json'), 'utf8'));
    manifest.app = [{ key: 'stok-liste', path: 'stok', label: 'Stok', script: 'app/stok.js', template: 'app/liste.{lang}.html' }];
    fs.writeFileSync(path.join(dir, 'kodmob-tool.json'), JSON.stringify(manifest));
    write('app/src/liste.njk', '<h1>{{ t(\'app.title\') }}</h1>');
    write('app/src/stok.js', "import { http, t } from 'kodmob';\nimport { bos } from './lib/bos.js';\nexport function stokListe() { return { load: () => http.get('/stok'), baslik: () => t('stok.sutun'), bos }; }\n");
    // Kendi t'si olan dosya (SDK'nınkini almıyor) denetlenmez.
    write('app/src/lib/bos.js', "import { t } from 'kodmob';\nconst kendi = { t: (x) => x };\nexport const bos = () => [t('stok.bos'), kendi.t('yok.boyle')];\n");
    write('app/src/lib/kendi.js', "const t = (x) => x;\nexport const y = () => t('hic.yok');\n");
    write('i18n/tr.json', JSON.stringify({ app: { title: 'Stok' }, client: { stok: { sutun: 'Ürün', bos: 'Ürün yok' } } }));
    write('i18n/en.json', JSON.stringify({ app: { title: 'Stock' }, client: { stok: { sutun: 'Product' } } }));
    await assert.rejects(build(dir), /istemci sözlüğünde yok: client\.stok\.bos \(en; app\/src\/lib\/bos\.js/);
    write('i18n/en.json', JSON.stringify({ app: { title: 'Stock' }, client: { stok: { sutun: 'Product', bos: 'No <b>products</b>' } } }));
    await build(dir);
    const en = fs.readFileSync(path.join(dir, 'app/liste.en.html'), 'utf8');
    assert.equal(en, '<h1>Stock</h1>\n<script type="application/json" data-km-strings="stok">{"stok":{"sutun":"Product","bos":"No \\u003cb>products\\u003c/b>"}}</script>\n');
    // Dilde olmayan anahtar Türkçesinden (derleme her dilde ister; şablona yine de Türkçesi yedek).
    write('i18n/en.json', JSON.stringify({ app: { title: 'Stock' }, client: { stok: { sutun: 'Product', bos: 'No products' }, sade: 'x' } }));
    write('i18n/tr.json', JSON.stringify({ app: { title: 'Stok' }, client: { stok: { sutun: 'Ürün', bos: 'Ürün yok', ek: 'Ek' } } }));
    await build(dir);
    const block = JSON.parse(fs.readFileSync(path.join(dir, 'app/liste.en.html'), 'utf8').match(/data-km-strings="stok">(.*)<\/script>/)[1]);
    assert.deepEqual(block, { stok: { sutun: 'Product', bos: 'No products', ek: 'Ek' }, sade: 'x' });
    // client dalı olmayan pakette şablon değişmez.
    write('i18n/tr.json', JSON.stringify({ app: { title: 'Stok' } }));
    write('i18n/en.json', JSON.stringify({ app: { title: 'Stock' } }));
    write('app/src/stok.js', "import { http } from 'kodmob';\nexport function stokListe() { return { load: () => http.get('/stok') }; }\n");
    fs.rmSync(path.join(dir, 'app/src/lib'), { recursive: true });
    await build(dir);
    assert.equal(fs.readFileSync(path.join(dir, 'app/liste.tr.html'), 'utf8'), '<h1>Stok</h1>\n');
    fs.rmSync(dir, { recursive: true, force: true });
});

test('kurulu paketlerin derlenmiş dosyaları kaynakla güncel (kodmob-core/extensions; npm run module:build)', async () => {
    const root = fileURLToPath(new URL('../../kodmob-core/extensions', import.meta.url));
    for (const name of fs.existsSync(root) ? fs.readdirSync(root) : []) {
        const dir = path.join(root, name);
        if (!fs.existsSync(path.join(dir, 'kodmob-tool.json'))) continue;
        assert.deepEqual(await build(dir, { check: true }), [], `${name}: npm run module:build -- ../kodmob-core/extensions/${name}`);
    }
});
