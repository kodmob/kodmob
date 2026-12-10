/**
 * Ortak kabuğun anahtarlı sözlüğü (6.0, K24; src/shell/i18n.js, vite/ui-dictionary.js): çatıyla gelen Türkçe ve
 * İngilizce tam, kullanılan her anahtar sözlükte; çeviri, parametre ve çoğul biçim.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { dictionaryProblems, leaves, readDictionaries, sourceFiles, usedKeys } from '../vite/ui-dictionary.js';
import { isPlural, mergeDictionary, t, useDictionary, useImportedLanguage } from '../src/shell/i18n.js';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const src = path.join(root, 'src');
const dictionaries = readDictionaries(path.join(src, 'shell/lang'));

test('çatının sözlüğü tam: Türkçe ve İngilizce aynı anahtarlar, kullanılan her anahtar ikisinde de', () => {
    assert.deepEqual(Object.keys(dictionaries), ['en', 'tr']);
    const dirs = ['pages/panel', 'panel', 'shell', 'ui'].map((d) => path.join(src, d));
    const problems = dictionaryProblems({ dictionaries, files: sourceFiles(dirs), root });
    assert.deepEqual(problems, []);
    // Kabuk anahtara geçti: şablon anahtarları kullanıyor.
    const used = usedKeys(sourceFiles([path.join(src, 'pages/panel'), path.join(src, 'shell')]), Object.keys(dictionaries.tr));
    for (const key of ['shell.user.profile', 'shell.notifications.unread', 'shell.theme.dark', 'pages.health']) assert.ok(used.has(key), key);
});

test('denetim eksik, boş, fazla anahtarı, farklı yer tutucuyu ve sözlükte olmayan anahtarı bulur', () => {
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'km-ui-'));
    const page = path.join(dir, '_x.njk');
    const script = path.join(dir, 'x.js');
    // Sitenin kendi sözlüğü (`{{ t('a.site') }}`, `$` olmadan) denetlenmez.
    fs.writeFileSync(page, '<b x-t="a.ok"></b><i x-t:title="a.yok"></i><p x-text="$t({ x: \'a.ok\', y: \'a.ikinci\' }[k])"></p>{{ t(\'a.site\') }}');
    fs.writeFileSync(script, "import { t } from '../shell/i18n.js';\nt('a.betik');\n");
    fs.writeFileSync(path.join(dir, 'y.js'), "const x = 'a.yok2'; // shell sözlüğünü içe aktarmıyor: taranmaz\n");
    const problems = dictionaryProblems({
        dictionaries: {
            tr: { a: { ok: 'Tamam', bos: ' ', p: '{ad} geldi', n: { one: '{count} kayıt', other: '{count} kayıt' } } },
            en: { a: { ok: 'OK', fazla: 'Extra', bos: 'Empty', p: '{name} came', n: { one: 'One record', other: '{count} records' } } },
        },
        files: [page, script, path.join(dir, 'y.js')],
        root: dir,
    });
    assert.deepEqual(problems, [
        'tr.json: "a.bos" boş ya da geçersiz',
        'tr.json: eksik "a.fazla"',
        '"a.p": yer tutucular dillerde farklı (tr: {ad}, en: {name})',
        '_x.njk: sözlükte olmayan anahtar "a.yok"',
        '_x.njk: sözlükte olmayan anahtar "a.ikinci"',
        'x.js: sözlükte olmayan anahtar "a.betik"',
    ]);
    fs.rmSync(dir, { recursive: true, force: true });
});

test('çoğul biçim yaprak sayılır; parametre ve çoğul seçimi', () => {
    assert.ok(isPlural({ one: 'a', other: 'b' }));
    assert.ok(!isPlural({ one: 'a' }));
    assert.deepEqual([...leaves({ x: { n: { one: 'a', other: 'b' }, y: 'c' } }).keys()], ['x.n', 'x.y']);

    useDictionary('en', dictionaries.en);
    assert.equal(t('shell.notifications.unread', { count: 1 }), '1 unread notification');
    assert.equal(t('shell.notifications.unread', { count: 3 }), '3 unread notifications');
    assert.equal(t('shell.forbidden.text', { role: 'Editor' }), "Your role (Editor) doesn't allow this page. Ask an administrator for access if you need it.");
    assert.equal(t('shell.yok'), 'shell.yok', 'bilinmeyen anahtarın yerine kendisi');
    useDictionary('tr', dictionaries.tr);
    assert.equal(t('shell.user.profile'), 'Hesabım');
    assert.equal(t('shell.notifications.unread', { count: 2 }), '2 okunmamış bildirim');
});

test('içe aktarılan dil çatının sözlüğünün üstüne: yalnızca var olan metinler, çoğul biçim tek metin', () => {
    const base = { ui: { save: 'Save', cancel: 'Cancel' }, n: { one: '{count} item', other: '{count} items' }, x: 'X' };
    const merged = mergeDictionary(base, { ui: { save: 'Speichern', yok: 'Nein' }, n: { one: '{count} Eintrag', other: '{count} Einträge' }, x: { a: 'dal' } });
    assert.deepEqual(merged, { ui: { save: 'Speichern', cancel: 'Cancel' }, n: { one: '{count} Eintrag', other: '{count} Einträge' }, x: 'X' });
    assert.equal(base.ui.save, 'Save', 'çatının sözlüğü değişmez');
    assert.equal(mergeDictionary(base, null), base);
});

test('içe aktarılan dilin çevirileri bu tarayıcıda saklanır; değişmediyse bir şey yapılmaz', async () => {
    const store = new Map();
    const previous = Object.getOwnPropertyDescriptor(globalThis, 'localStorage');
    Object.defineProperty(globalThis, 'localStorage', {
        configurable: true,
        value: { getItem: (k) => store.get(k) ?? null, setItem: (k, v) => store.set(k, String(v)), removeItem: (k) => store.delete(k) },
    });
    try {
        assert.equal(await useImportedLanguage('tr', async () => ({ a: 'b' })), false, 'Türkçe kaynak, içe aktarılmaz');
        const strings = { ui: { save: 'Speichern' } };
        assert.equal(await useImportedLanguage('de', async () => strings), true);
        assert.deepEqual(JSON.parse(store.get('km_ui_lang_strings')), { code: 'de', strings });
        assert.equal(await useImportedLanguage('de', async () => strings), false, 'değişmedi');
        assert.equal(await useImportedLanguage('de', async () => { throw new Error('bağlantı'); }), false, 'inmedi');
        assert.ok(store.has('km_ui_lang_strings'), 'saklanan kopya kalır');
        assert.equal(await useImportedLanguage('de', async () => ({})), true, 'çevirisi kalmadı');
        assert.ok(!store.has('km_ui_lang_strings'));
    } finally {
        if (previous) Object.defineProperty(globalThis, 'localStorage', previous);
        else delete globalThis.localStorage;
    }
});
