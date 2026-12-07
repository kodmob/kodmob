/**
 * Yasal belgeler (gizlilik, KVKK, çerez, kullanım koşulları; modüllerinkiler: iletişim, bülten, mesafeli satış, ön
 * bilgilendirme, teslimat, iade, müşteri aydınlatma, rezervasyon koşulları). Bloklar gibi tanımlanır:
 *
 *   kodmob-frontend/src/legal/<ad>/doc.json     { group, order, module, updated, paths: { tr: 'gizlilik-politikasi', … } }
 *   kodmob-frontend/src/legal/<ad>/<dil>.html   şablon (blok şablon dili: {{controller.name}}, {{{parts.recipients}}})
 *
 * Profil aynı adlı klasörle çatınınkini değiştirir (doc.json alanları üstüne yazar, şablon dil başına), yeni belge de
 * ekleyebilir. Her belge bir rotadır (adı `<ad>`, adresi `/yasal/<slug>/`): rotanın `module`'ü kapalıyken sayfa 404,
 * site haritası dışı; adres değişirse adres geçmişi 301 verir. Başlık, açıklama ve giriş sözlükte (`legal.<ad>.title`).
 * Derleme km-legal.json yazar; belgenin gövdesini sunucu doldurur (kodmob-core Site\Legal: açık modüller, Proje
 * Ayarları › Yasal, panelde özelleştirildiyse o metin).
 *
 * Genel belgeler modül bilmez: paketin paragrafı belgenin yerine (`{{{parts.<yer>}}}`) gelir; parçaları paketin
 * `legal/<belge>/<yer>.<dil>.html`'inde (sıra `legal/legal.json` `order`), paketin kendi belgesi de orada
 * (`legal/<ad>/doc.json`, başlığı ve grubunun etiketi dil başına tanımda), sunucu çalışma anında katar (kodmob-core
 * Site\Legal\LegalDocs).
 */
import fs from 'node:fs';
import path from 'node:path';
import { parse } from '../src/blocks/template.js';

/**
 * Çatının belge grubu (sözlükte `legal.groups.<grup>`). Paketin belgeleri kendi gruplarında; grubun etiketi paketin
 * `legal/legal.json` `groups`'unda (sunucu katar). Profilin belgesi paketin grubunda olabilir (sırada sona).
 */
export const LEGAL_GROUPS = ['general'];

/** Yasal sayfaların kökü (dil başına; listede olmayan dil İngilizcesini alır). */
export const LEGAL_BASE = { tr: '/yasal/', en: '/legal/', de: '/rechtliches/' };

const NAME = /^[a-z][a-zA-Z0-9]{1,40}$/;
const PART_FILE = /^([a-z][a-zA-Z0-9]{0,40})\.([a-z]{2}(?:-[A-Z]{2})?)\.html$/;
const SLUG = /^[a-z0-9]+(-[a-z0-9]+)*$/;
const DATE = /^\d{4}-\d{2}-\d{2}$/;

/**
 * Kaynaklardaki belgeler (sonraki öncekinin üstüne): ad → { group, order, module, updated, paths, templates }.
 * Hatalı tanım derlemeyi durdurur.
 */
export function readLegal(sources) {
    const docs = {};
    for (const { dir, source } of sources) {
        if (!dir || !fs.existsSync(dir)) continue;
        for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
            if (!entry.isDirectory() || entry.name.startsWith('_')) continue;
            const folder = path.join(dir, entry.name);
            // Boş klasör belge değildir: git boş klasörü izlemez; eski sürümün kaldırılan belgesinden kalmıştır.
            if (fs.readdirSync(folder).length === 0) continue;
            const where = `${source}: legal/${entry.name}`;
            if (!NAME.test(entry.name)) throw new Error(`[yasal] ${where}: ad küçük harfle başlamalı, harf ve rakam (ör. shopTerms)`);
            const jsonFile = path.join(folder, 'doc.json');
            let own = {};
            if (fs.existsSync(jsonFile)) {
                try {
                    own = JSON.parse(fs.readFileSync(jsonFile, 'utf-8'));
                } catch (error) {
                    throw new Error(`[yasal] ${where}: doc.json okunamadı (${error.message})`);
                }
            }
            const before = docs[entry.name] || { templates: {} };
            const doc = { ...before, ...own, paths: { ...before.paths, ...own.paths }, templates: { ...before.templates }, source };
            for (const file of fs.readdirSync(folder)) {
                const m = file.match(/^([a-z]{2}(?:-[A-Z]{2})?)\.html$/);
                if (!m) continue;
                doc.templates[m[1]] = checkedTemplate(fs.readFileSync(path.join(folder, file), 'utf-8').trim(), `${where}/${file}`);
            }
            const problems = legalProblems(doc);
            if (problems.length) throw new Error(`[yasal] ${where}:\n  ${problems.join('\n  ')}`);
            docs[entry.name] = doc;
        }
    }
    return docs;
}

/** Şablon ya da parça: blok şablon dilinde, satır içi stil ve betik yok (CSP). */
function checkedTemplate(html, where) {
    try {
        parse(html);
    } catch (error) {
        throw new Error(`[yasal] ${where}: ${error.message}`);
    }
    if (/\sstyle\s*=|<script\b/i.test(html)) throw new Error(`[yasal] ${where}: satır içi stil ya da betik olamaz (CSP)`);
    return html;
}

/**
 * Paketin parça klasörü (`legal/`): { order, docs }. Paketin kendi belgesinin
 * klasörü (`doc.json`'lu) atlanır; onu sunucu okur (kodmob-core Site\Legal\LegalDocs::read).
 */
export function readPartsFolder(folder, where) {
    const out = { order: 50, docs: {} };
    const settings = path.join(folder, 'legal.json');
    if (fs.existsSync(settings)) {
        const { order } = JSON.parse(fs.readFileSync(settings, 'utf-8'));
        if (!Number.isInteger(order)) throw new Error(`[yasal] ${where}/legal.json: order bir tam sayı olmalı`);
        out.order = order;
    }
    for (const doc of fs.readdirSync(folder, { withFileTypes: true })) {
        if (!doc.isDirectory() || fs.existsSync(path.join(folder, doc.name, 'doc.json'))) continue;
        if (!NAME.test(doc.name)) throw new Error(`[yasal] ${where}/${doc.name}: belge adı küçük harfle başlamalı, harf ve rakam`);
        for (const file of fs.readdirSync(path.join(folder, doc.name))) {
            const m = file.match(PART_FILE);
            if (!m) throw new Error(`[yasal] ${where}/${doc.name}/${file}: parça <yer>.<dil>.html olmalı (ör. recipients.tr.html)`);
            const html = fs.readFileSync(path.join(folder, doc.name, file), 'utf-8').trimEnd();
            ((out.docs[doc.name] ||= {})[m[1]] ||= {})[m[2]] = checkedTemplate(html, `${where}/${doc.name}/${file}`);
        }
    }
    return out;
}

/** Belge tanımı denetimi. */
export function legalProblems(doc) {
    const problems = [];
    if (!/^[a-z][a-zA-Z0-9]*$/.test(doc.group || '')) problems.push(`group yazılmalı (ör. general): ${doc.group}`);
    if (!Number.isFinite(doc.order)) problems.push('order bir sayı olmalı');
    if (!DATE.test(doc.updated || '')) problems.push('updated YYYY-AA-GG olmalı');
    if (doc.module != null && !/^[a-z][a-z0-9-]*$/.test(doc.module)) problems.push(`module geçersiz: ${doc.module}`);
    const paths = Object.entries(doc.paths || {});
    if (!paths.length) problems.push('paths (dil → adres parçası) yok');
    for (const [code, slug] of paths) if (!SLUG.test(slug)) problems.push(`paths.${code} küçük harf, rakam ve tire olmalı: ${slug}`);
    if (!Object.keys(doc.templates).length) problems.push('şablon yok (<dil>.html)');
    return problems;
}

const groupRank = (group) => (LEGAL_GROUPS.includes(group) ? LEGAL_GROUPS.indexOf(group) : LEGAL_GROUPS.length);
const ordered = (docs) => Object.entries(docs).sort(([, a], [, b]) => groupRank(a.group) - groupRank(b.group) || a.order - b.order);
const hubPath = (code) => LEGAL_BASE[code] || LEGAL_BASE.en;
const page = { template: 'pages/legal/index.njk', script: '/pages/legal/main.js' };

/**
 * Paketin belgesinin kabuğu (sunucu çalışma anında katar; kodmob-core Site\Legal\LegalRoutes): her dilde belge sayfası,
 * başlığı ve girişi boş işaretli (`<!--km:legal-title-->`). Adresi yok (`shellOnly`), manifest `legalShells`.
 */
export const legalShellRoute = (codes) => ({
    name: 'legalShell', shellOnly: true, sitemap: false, titleKey: 'legal.title',
    paths: Object.fromEntries(codes.map((code) => [code, '/_legal/'])),
    ...page,
    data: () => ({ doc: '*' }),
});

/**
 * Rotalar: özet sayfası (`legal`, `/yasal/`) ve her belge (`privacy` → `/yasal/gizlilik-politikasi/`). Profilin
 * rotalarında aynı adla yazılmış olan alınmaz (profil kendi sayfasını kullanır).
 */
export function legalRoutes(codes, docs, existing = []) {
    const names = new Set(existing.map((r) => r.name));
    const hub = { name: 'legal', paths: Object.fromEntries(codes.map((code) => [code, hubPath(code)])), ...page, titleKey: 'legal.title', descriptionKey: 'legal.description', data: () => ({ doc: '' }) };
    const routes = ordered(docs).map(([name, doc]) => ({
        name,
        paths: Object.fromEntries(codes.map((code) => [code, `${hubPath(code)}${doc.paths[code] || doc.paths.en || Object.values(doc.paths)[0]}/`])),
        ...page,
        legal: name,
        ...(doc.module ? { module: doc.module } : {}),
        titleKey: `legal.${name}.title`,
        descriptionKey: `legal.${name}.description`,
        data: () => ({ doc: name }),
    }));
    return [hub, ...routes, legalShellRoute(codes)].filter((r) => !names.has(r.name));
}

/** km-legal.json: sunucunun belge listesi (başlıklar sitenin dillerinde), şablonlar, grup adları ve modüllerin parçaları. */
export function legalManifest(docs, codes, translator, parts = {}) {
    const inSite = (byLocale) => Object.fromEntries(Object.entries(byLocale).filter(([code]) => codes.includes(code) || code === 'en'));
    return {
        version: 2,
        groups: Object.fromEntries(LEGAL_GROUPS.map((group) => [group, Object.fromEntries(codes.map((code) => [code, translator(code)(`legal.groups.${group}`)]))])),
        docs: Object.fromEntries(ordered(docs).map(([name, doc]) => [name, {
            group: doc.group,
            order: doc.order,
            module: doc.module || null,
            updated: doc.updated,
            titles: Object.fromEntries(codes.map((code) => [code, translator(code)(`legal.${name}.title`)])),
            descriptions: Object.fromEntries(codes.map((code) => [code, translator(code)(`legal.${name}.description`)])),
            leads: Object.fromEntries(codes.map((code) => [code, translator(code)(`legal.${name}.lead`)])),
            templates: inSite(doc.templates),
        }])),
        parts: Object.fromEntries(Object.entries(parts).sort(([a], [b]) => a.localeCompare(b)).map(([key, { order, docs: byDoc }]) => [key, {
            order,
            docs: Object.fromEntries(Object.entries(byDoc).map(([doc, slots]) => [doc, Object.fromEntries(Object.entries(slots).map(([slot, byLocale]) => [slot, inSite(byLocale)]))])),
        }])),
    };
}
