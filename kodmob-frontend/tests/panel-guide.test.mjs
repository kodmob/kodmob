/**
 * Kullanım Kılavuzu (src/panel/guide.js): tur adımları ve rehberler.
 * Çalıştırma: npm test (node --test).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { GUIDES, NAV_TEXT, SECTION_TEXT, tourSteps } from '../src/panel/guide.js';
import { PACKAGE_PAGES, PAGES, SECTIONS, buildSections } from '../src/panel/meta.js';
import { ROUTES, TAB_SLUGS, TYPE_SLUGS } from '../src/panel/routes.js';
import { PAGES as APP_PAGES } from '../src/app/pages.js';

const GUIDE_DIR = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../src/panel/guides');

test('menüde olabilecek her sayfanın tur metni var (içerik türü genel metinle)', () => {
    for (const p of PAGES.filter((x) => !x.hidden && x.view !== 'list')) assert.ok(NAV_TEXT[p.key], `tur metni yok: ${p.key}`);
    for (const key of Object.keys(NAV_TEXT)) assert.ok(PAGES.some((p) => p.key === key), `bilinmeyen sayfa: ${key}`);
});

test('tur: karşılama, üst bar, yan menünün bölümleri sırasıyla, kapanış', () => {
    const all = () => true;
    const steps = tourSteps(buildSections(all), all);
    assert.equal(steps[0].id, 'welcome');
    assert.equal(steps.at(-1).id, 'done');
    assert.equal(new Set(steps.map((s) => s.id)).size, steps.length, 'aynı adım iki kez');
    const nav = steps.filter((s) => s.area === 'nav' && s.id !== 'project');
    assert.equal(steps.find((s) => s.area === 'nav').id, 'project', 'menü adımları proje seçiciyle başlar');
    // Sayfası olmayan bölüm (ör. paketleri kurulu değilken İş) menüde ve turda yok.
    assert.deepEqual(nav.map((s) => s.id), buildSections(all).map((s) => s.key));
    for (const key of SECTIONS.map((s) => s.key)) assert.ok(SECTION_TEXT[key], `bölüm metni yok: ${key}`);
    for (const s of nav) {
        assert.equal(s.target, `nav-${s.id}`);
        assert.ok(s.text, `metin yok: ${s.id}`);
    }
});

test('tur yetkiye göre: Jarvis düğmesi ve yetkisiz sayfalar yok', () => {
    const can = (cap) => !cap || String(cap).split('|').some((c) => ['km_manage_pages', 'km_manage_media'].includes(c));
    const ids = tourSteps(buildSections(can), can).map((s) => s.id);
    assert.ok(!ids.includes('top-jarvis'), 'Jarvis yetkisi yok');
    assert.ok(ids.includes('content') && ids.includes('top-all'), 'Tüm İşlemler üst barda');
    assert.ok(!ids.includes('settings') && !ids.includes('growth'), 'yetkisi olmayan bölüm turda yok');
});

test('rehberler: her dilde dosya var, bölümler benzersiz ve dillerde aynı, bağlantılar yüzeyin adres tablosunda', () => {
    // Yüzeye göre (K90): yönetiminki panel rotaları, app'inki app'in sayfaları ve içerik görünümleri.
    const tables = {
        manage: new Set([...ROUTES.map((r) => r.name), ...PACKAGE_PAGES]),
        app: new Set([...APP_PAGES.map((p) => p.name), 'list', 'editor', ...PACKAGE_PAGES]),
    };
    assert.ok(GUIDES.some((g) => g.surface === 'app'), "app'in Kılavuz'unda rehber var");
    const LANGS = ['tr', 'en'];
    assert.equal(new Set(GUIDES.map((g) => g.key)).size, GUIDES.length);
    for (const g of GUIDES) {
        assert.deepEqual(Object.keys(g.load), LANGS, `${g.key}: her dilin yükleyicisi`);
        // İki yüzeydeki rehberin bağlantısı ikisinde de olmalı.
        const routes = g.surface === 'both' ? new Set([...tables.manage].filter((name) => tables.app.has(name))) : tables[g.surface || 'manage'];
        assert.ok(routes, `${g.key}: bilinmeyen yüzey ${g.surface}`);
        const found = {};
        for (const lang of LANGS) {
            const name = `${lang}/${g.key}.html`;
            const file = path.join(GUIDE_DIR, lang, `${g.key}.html`);
            assert.ok(fs.existsSync(file), `dosya yok: ${name}`);
            assert.match(g.load[lang].toString(), new RegExp(`guides/${lang}/${g.key}\\.html\\?raw`), `${name}: yükleyici başka dosyayı açıyor`);
            const html = fs.readFileSync(file, 'utf-8');
            const sections = [...html.matchAll(/<h2 id="([^"]+)"/g)].map((m) => m[1]);
            const ids = [...html.matchAll(/<h[23] id="([^"]+)"/g)].map((m) => m[1]);
            assert.ok(sections.length >= 3, `${name}: en az 3 bölüm`);
            assert.equal(new Set(ids).size, ids.length, `${name}: aynı bölüm kimliği`);
            const links = [];
            for (const [tag] of html.matchAll(/<a [^>]*data-route="[^"]*"[^>]*>/g)) {
                const attr = (n) => tag.match(new RegExp(`data-${n}="([^"]*)"`))?.[1];
                assert.ok(routes.has(attr('route')), `${name}: bilinmeyen rota ${attr('route')}`);
                if (attr('tab')) assert.ok(TAB_SLUGS[attr('route')]?.[attr('tab')], `${name}: bilinmeyen sekme ${attr('route')}/${attr('tab')}`);
                if (attr('type')) assert.ok(TYPE_SLUGS[attr('type')], `${name}: bilinmeyen tür ${attr('type')}`);
                assert.ok(!/\shref=/.test(tag), `${name}: rotalı bağlantıya adres yazılmaz`);
                links.push(tag);
            }
            found[lang] = { ids, links };
        }
        // Paylaşılan bağlantı (#bölüm) ve paneldeki bağlantılar dil değişince de aynı yere gider.
        assert.deepEqual(found.en.ids, found.tr.ids, `${g.key}: bölüm kimlikleri dillerde farklı`);
        assert.deepEqual(found.en.links, found.tr.links, `${g.key}: panel bağlantıları dillerde farklı`);
    }
});
