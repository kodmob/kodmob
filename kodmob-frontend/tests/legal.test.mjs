/**
 * Yasal belgeler (vite/legal.js, src/legal/<ad>/): her belgenin dört dilde şablonu, sözlükte başlığı ve adresi var;
 * şablonlardaki bağlantılar var olan belgelere, veri yolları sunucunun verdiği anahtarlara (kodmob-core
 * Site\Legal\LegalData ve modüllerin legal() kancası) gider; rotalar benzersiz. Paketlerin parçaları (paketin
 * `legal/`'ında) var olan belgenin var olan yerine gider; paketin belgesinin grubu `general` ya da bir paketin
 * `legal/legal.json` `groups`'unda, etiketi dört dilde.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { readLegal, readPartsFolder, legalRoutes, legalProblems, LEGAL_GROUPS } from '../vite/legal.js';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const SRC = path.resolve(HERE, '../src');
const LOCALES = ['tr', 'en', 'de', 'ar'];
/** Kendi adres parçası olan diller; öteki diller (ar) İngilizcesini alır (legalRoutes, LEGAL_BASE). */
const SLUGGED = ['tr', 'en', 'de'];
const docs = readLegal([{ dir: path.join(SRC, 'legal'), source: 'framework' }]);
const dict = Object.fromEntries(LOCALES.map((code) => [code, JSON.parse(fs.readFileSync(path.join(SRC, 'i18n', `${code}.json`), 'utf-8'))]));

/** Sunucunun şablona verdiği üst anahtarlar (LegalData + modüllerin legal()). */
const DATA = ['site', 'controller', 'controllerCard', 'modules', 'links', 'retention', 'commerce', 'parts'];
const ROOT = path.resolve(SRC, '../..');
/** Kodmob'un paketlerinin kaynakları: yalnızca çatının iç deposunda (açık depoda ve projelerde yok). */
const SOURCES = path.join(ROOT, 'paketler');
/** Paketlerin parçaları ve belgeleri: kurulu paketler (kodmob-core/extensions) ve Kodmob'un paket kaynakları (varsa). */
const packageDirs = [path.join(ROOT, 'kodmob-core', 'extensions'), SOURCES]
    .filter((dir) => fs.existsSync(dir))
    .flatMap((dir) => fs.readdirSync(dir).filter((name) => fs.existsSync(path.join(dir, name, 'legal'))).map((name) => path.join(dir, name, 'legal')));
/** Paketlerin kendi belgeleri (`legal/<ad>/doc.json` + `<dil>.html`) ve grupları (`legal/legal.json` `groups`). */
const packageDocs = {};
const packageGroups = {};
for (const dir of packageDirs) {
    const settings = path.join(dir, 'legal.json');
    if (fs.existsSync(settings)) Object.assign(packageGroups, JSON.parse(fs.readFileSync(settings, 'utf-8')).groups || {});
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
        const folder = path.join(dir, entry.name);
        if (!entry.isDirectory() || !fs.existsSync(path.join(folder, 'doc.json'))) continue;
        const templates = Object.fromEntries(fs.readdirSync(folder).filter((f) => /^[a-z]{2}\.html$/.test(f)).map((f) => [f.slice(0, 2), fs.readFileSync(path.join(folder, f), 'utf-8')]));
        packageDocs[entry.name] = { ...JSON.parse(fs.readFileSync(path.join(folder, 'doc.json'), 'utf-8')), templates, where: path.relative(ROOT, folder) };
    }
}
const tagsOf = (html) => [...html.replace(/\{\{!.*?\}\}/gs, '').matchAll(/\{\{\{?[#^/]?\s*([a-zA-Z.@]+)\s*\}?\}\}/g)].map((m) => m[1]);

test('boş klasör belge sayılmaz (eski sürümden kalan); dosyası eksik belge derlemeyi durdurur', () => {
    const tmp = fs.mkdtempSync(path.join(HERE, '.tmp-legal-'));
    try {
        // Git boş klasörü izlemez: yükseltmenin sildiği belgenin klasörü kalmışsa (4.12 → 4.13: contactNotice) atlanır.
        fs.mkdirSync(path.join(tmp, 'contactNotice'));
        assert.deepEqual(readLegal([{ dir: tmp, source: 'framework' }]), {});
        fs.writeFileSync(path.join(tmp, 'contactNotice', 'tr.html'), '<p>x</p>');
        assert.throws(() => readLegal([{ dir: tmp, source: 'framework' }]), /legal\/contactNotice/);
    } finally {
        fs.rmSync(tmp, { recursive: true, force: true });
    }
});

test('her belge her dilde: şablon, başlık, açıklama, adres', () => {
    // Çatının belgeleri genel olanlar; modüllerinkiler (iletişim, bülten, mağaza, rezervasyon) paketlerde.
    assert.deepEqual(Object.keys(docs).sort(), ['cookies', 'kvkk', 'privacy', 'terms']);
    for (const [name, doc] of Object.entries(docs)) {
        assert.deepEqual(legalProblems(doc), [], name);
        for (const code of LOCALES) {
            assert.ok(doc.templates[code], `${name}: ${code}.html yok`);
            if (SLUGGED.includes(code)) assert.ok(doc.paths[code], `${name}: paths.${code} yok`);
            assert.equal(typeof dict[code].legal[name]?.title, 'string', `${name}: legal.${name}.title (${code})`);
            assert.equal(typeof dict[code].legal[name]?.description, 'string', `${name}: description (${code})`);
        }
    }
    for (const code of LOCALES) for (const group of LEGAL_GROUPS) assert.ok(dict[code].legal.groups[group], `legal.groups.${group} (${code})`);
});

test('şablonlar: bağlantılar var olan belgelere, veri bilinen anahtarlardan', () => {
    for (const [name, doc] of Object.entries(docs)) {
        for (const [code, html] of Object.entries(doc.templates)) {
            for (const tag of tagsOf(html)) {
                const [head, key] = tag.split('.');
                assert.ok(DATA.includes(head), `${name}/${code}: bilinmeyen veri ${tag}`);
                if (head === 'links') assert.ok(docs[key], `${name}/${code}: links.${key} belge değil`);
            }
            assert.match(html, /\{\{\{controllerCard\}\}\}|controller\.email/, `${name}/${code}: veri sorumlusu ya da iletişim yok`);
        }
    }
});

test('rotalar: özet sayfası ve belge başına bir rota, adresler benzersiz, modül rotada', () => {
    const routes = legalRoutes(SLUGGED, docs);
    assert.equal(routes[0].name, 'legal');
    assert.deepEqual(routes[0].paths, { tr: '/yasal/', en: '/legal/', de: '/rechtliches/' });
    // Adres parçası olmayan dil İngilizcesini alır (Arapça: /ar/legal/privacy-policy/; dil öneki ayrı).
    assert.equal(legalRoutes(['ar'], docs).find((r) => r.name === 'privacy').paths.ar, '/legal/privacy-policy/');
    // Kabuk (paketin belgesi için; adresi yok, her dilde `/_legal/`) benzersizlik dışında.
    assert.equal(routes.at(-1).name, 'legalShell');
    const paths = routes.filter((r) => !r.shellOnly).flatMap((r) => Object.values(r.paths));
    assert.equal(new Set(paths).size, paths.length);
    const privacy = routes.find((r) => r.name === 'privacy');
    assert.deepEqual([privacy.module, privacy.legal, privacy.paths.tr], [undefined, 'privacy', '/yasal/gizlilik-politikasi/']);
    // Profilin bir modüle bağlı belgesi: rotada modülü (kapalıyken 404).
    const own = legalRoutes(SLUGGED, { ...docs, giftTerms: { ...docs.terms, module: 'gifts', paths: { tr: 'hediye-kosullari' } } }).find((r) => r.name === 'giftTerms');
    assert.deepEqual([own.module, own.paths.tr, own.paths.en], ['gifts', '/yasal/hediye-kosullari/', '/legal/hediye-kosullari/']);
    // Profil aynı adla kendi sayfasını yazdıysa çatınınki alınmaz.
    assert.equal(legalRoutes(LOCALES, docs, [{ name: 'privacy' }]).some((r) => r.name === 'privacy'), false);
});

test('paketlerin belgeleri ve parçaları: her dilde, bilinen veriyle, var olan belgeye bağlantı; grubun etiketi dört dilde', () => {
    const known = { ...docs, ...packageDocs };
    for (const [name, doc] of Object.entries(packageDocs)) {
        assert.ok(doc.group === 'general' || packageGroups[doc.group], `${doc.where}: ${doc.group} grubunu tanımlayan paket yok (legal.json groups)`);
        for (const code of LOCALES) assert.ok(doc.templates[code] && doc.title?.[code], `${doc.where}: ${code} şablonu ya da başlığı yok`);
        for (const [code, html] of Object.entries(doc.templates)) {
            for (const tag of tagsOf(html)) {
                assert.ok(DATA.includes(tag.split('.')[0]), `${name}/${code}: bilinmeyen veri ${tag}`);
                if (tag.startsWith('links.')) assert.ok(known[tag.split('.')[1]], `${name}/${code}: ${tag} belge değil`);
            }
            assert.match(html, /\{\{\{controllerCard\}\}\}|controller\.email/, `${name}/${code}: veri sorumlusu ya da iletişim yok`);
        }
    }
    for (const [group, labels] of Object.entries(packageGroups)) assert.deepEqual(Object.keys(labels).sort(), [...LOCALES].sort(), `legal.json groups.${group}: dört dil`);
    for (const dir of packageDirs) {
        for (const [doc, slots] of Object.entries(readPartsFolder(dir, path.relative(ROOT, dir)).docs)) {
            for (const [slot, byLocale] of Object.entries(slots)) {
                assert.deepEqual(Object.keys(byLocale).sort(), [...LOCALES].sort(), `${dir}/${doc}/${slot}: dört dil`);
                for (const tag of Object.values(byLocale).flatMap(tagsOf)) {
                    assert.ok(DATA.includes(tag.split('.')[0]), `${dir}/${doc}/${slot}: bilinmeyen veri ${tag}`);
                    if (tag.startsWith('links.')) assert.ok(known[tag.split('.')[1]], `${dir}/${doc}/${slot}: ${tag} belge değil`);
                }
            }
        }
    }
});

test('paketlerin parçaları çatının belgesindeki var olan yere gider; çatının her yerini bir modül doldurur', () => {
    const sources = {};
    for (const dir of packageDirs) sources[path.basename(path.dirname(dir))] = readPartsFolder(dir, path.relative(ROOT, dir));
    // Belgenin yerleri: şablonundakiler ve o belgeye giden parçaların içindekiler (Mağaza'nın paragrafındaki ödeme yeri).
    const places = (doc) => new Set([...Object.values(docs[doc].templates), ...Object.values(sources).flatMap((s) => Object.values(s.docs[doc] || {}).flatMap(Object.values))]
        .flatMap((html) => tagsOf(html).filter((t) => t.startsWith('parts.')).map((t) => t.slice(6))));
    const filled = new Set();
    for (const [key, { docs: byDoc }] of Object.entries(sources)) {
        for (const [doc, slots] of Object.entries(byDoc)) {
            // Çatıda olmayan belgeye (başka paketin ya da profilin belgesi) giden parça burada denetlenmez.
            if (!docs[doc]) continue;
            for (const slot of Object.keys(slots)) {
                assert.ok(places(doc).has(slot), `${key}: ${doc} belgesinde ${slot} yeri yok ({{{parts.${slot}}}})`);
                filled.add(`${doc}.${slot}`);
            }
        }
    }
    // Kodmob'un bütün paketlerinin kaynakları yanında (çatının iç deposu) boş kalan yer, şablondaki yazım hatasıdır.
    // Açık depoda ve projede yeri dolduran paket kurulu olmayabilir (ör. ödeme kuruluşu paragrafı Stripe / PayTR'den).
    if (fs.existsSync(SOURCES)) {
        for (const doc of Object.keys(docs)) for (const slot of places(doc)) assert.ok(filled.has(`${doc}.${slot}`), `${doc}: ${slot} yerini dolduran modül yok`);
    }
});
