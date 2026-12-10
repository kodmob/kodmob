/**
 * Yan menü (src/panel/meta.js SECTIONS, buildSections): menüde yalnızca bölümler, sayfalar bölümün sekmeleri.
 * Çalıştırma: npm test (node --test).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { PAGES, SECTIONS, buildSections } from '../src/panel/meta.js';
import { match } from '../src/panel/routes.js';
import { appTarget } from '../src/panel/account-link.js';

const all = () => true;

test('menüde altı bölüm; menüye girebilen her sayfa bir bölümde', () => {
    assert.deepEqual(SECTIONS.map((s) => s.key), ['overview', 'content', 'work', 'inbox', 'growth', 'settings']);
    const keys = new Set(SECTIONS.map((s) => s.key));
    for (const p of PAGES.filter((x) => !x.hidden && !x.alias && x.key !== 'other' && x.key !== 'jarvis')) {
        assert.ok(keys.has(p.section), `bölümü yok: ${p.key}`);
    }
});

test('bölüm adresi ilk (tam ekran olmayan) sekmesi; Sayfalar İçerik\'in başında, Proje Ayarlar\'ın başında', () => {
    const sections = Object.fromEntries(buildSections(all).map((s) => [s.key, s]));
    assert.equal(sections.content.pages[0].key, 'site-pages');
    // 4e (K85): içerik türleri ve Medya app'te; yönetimin menüsünde ve rol menüsü kataloğunda yok.
    assert.ok(!sections.content.pages.some((p) => p.key === 'posts' || p.key === 'media'));
    assert.equal(sections.content.href, '/yonetim/sayfalar', 'İçerik Sayfalar listesiyle açılır (tam ekran düzenleyiciyle değil)');
    assert.ok(!sections.content.pages.some((p) => p.key === 'builder'), 'Sayfa düzenleyici menüde değil: Sayfalar\'dan açılır');
    assert.equal(sections.settings.pages[0].key, 'project-settings');
    assert.equal(sections.growth.pages.find((p) => p.key === 'languages').tab, 'Diller');
    assert.ok(!sections.settings.pages.some((p) => p.key === 'roles'), 'seyrek sayfa sekmede değil (Tüm İşlemler)');
});

test('yetkiye göre: sayfası olmayan bölüm menüde yok', () => {
    const can = (cap) => !cap || String(cap).split('|').includes('km_manage_seo');
    assert.deepEqual(buildSections(can).map((s) => s.key), ['growth']);
    // Yalnızca içerik yetkisi olanın yönetimde menüsü yok (işi app'te; 4e, K85).
    assert.deepEqual(buildSections((cap) => !cap || String(cap).split('|').includes('km_manage_posts')).map((s) => s.key), []);
});

test('yönetimden kalkan sayfaların eski adresi app\'e (4e, K85): liste, kayıt, yeni kayıt, Medya, iş sayfası; blok sayfaları kalır', () => {
    assert.equal(appTarget(match('/yonetim/blog')), '/app/icerik/blog');
    assert.equal(appTarget(match('/yonetim/blog/12')), '/app/icerik/blog/12');
    assert.equal(appTarget(match('/yonetim/blog/yeni', 'baslik=Merhaba')), '/app/olustur/blog?baslik=Merhaba');
    assert.equal(appTarget(match('/yonetim/medya')), '/app/medya');
    const work = [{ key: 'briefs', path: 'talepler/:id?', en: 'briefs/:id?', surface: 'app' }, { key: 'coupons', path: 'kuponlar' }];
    assert.equal(appTarget({ view: 'briefs', id: 12, query: { durum: 'yeni' } }, work), '/app/talepler/12?durum=yeni');
    assert.equal(appTarget({ view: 'briefs', query: {} }, work), '/app/talepler');
    assert.equal(appTarget({ view: 'coupons', query: {} }, work), null, 'yönetimde kalan paket sayfası');
    assert.equal(appTarget(match('/yonetim/blok-sayfalari/3')), null, 'blok sayfası Sayfalar\'ın işi');
    assert.equal(appTarget(match('/yonetim/seo')), null);
    assert.ok(!PAGES.some((p) => p.app && !p.hidden), 'taşınan sayfa yönetimin menüsüne girmez');
});

test('projenin menüsü (profilin panel.js MENU): gizlenen sayfa menüde ve sekmede değil, katalogda kalır', async () => {
    const { MENU } = await import('../src/panel/project.js');
    const { defaultMenu } = await import('../src/panel/meta.js');
    assert.ok(MENU.hide.has('developers'));
    assert.equal(MENU.tabs, false, 'tabs yazılmazsa bölüm sekmeleri yok (sayfalar başlatıcı menüde; proje tabs: true ile açar)');
    const developers = PAGES.find((p) => p.key === 'developers');
    assert.equal(developers?.menu, false, 'sayfa silinmez: Tüm İşlemler ve aramada');
    assert.ok(!buildSections(all).flatMap((s) => s.pages).some((p) => p.key === 'developers'));
    assert.ok(!defaultMenu().flatMap((g) => g.items).includes('developers'));
    assert.ok(buildSections(all).find((s) => s.key === 'settings').pages.some((p) => p.key === 'health'), 'gizlenmeyen kalır');
});
