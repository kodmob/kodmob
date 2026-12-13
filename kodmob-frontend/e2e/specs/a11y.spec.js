/**
 * Erişilebilirlik ölçümü (axe-core; WCAG 2.1 A ve AA kuralları): sitenin ana sayfası, giriş sayfası, yönetimin ve
 * app'in Genel bakış'ı. Bütün bulgular .e2e/a11y.json'a yazılır (ölçüm); `critical` ve `serious` bulgu testi düşürür
 * (6.4'te dördü de temiz: kontrast, görünen adın erişilebilir adda olması, adlı ilerleme çubuğu). axe sayfaya
 * `page.evaluate` ile girer: sitenin CSP'si satır içi betiği kapatır, değerlendirme ona takılmaz.
 */
import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';
import { test, expect } from '@playwright/test';
import { ROOT } from '../env.js';
import { login } from '../helpers.js';

const AXE = fs.readFileSync(createRequire(import.meta.url).resolve('axe-core/axe.min.js'), 'utf-8');
const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];
const REPORT = path.join(ROOT, 'a11y.json');

/** Sayfanın bulguları: kural, etkisi, açıklaması ve (en çok 5) öğesi. */
async function audit(page) {
    await page.evaluate(AXE);
    const result = await page.evaluate((tags) => window.axe.run(document, { runOnly: { type: 'tag', values: tags }, resultTypes: ['violations'] }), TAGS);
    // Kontrastta renkler ve oran da (hangi renk değişmeli).
    const detail = (n) => (n.any?.[0]?.data?.contrastRatio ? ` [${n.any[0].data.fgColor} / ${n.any[0].data.bgColor} = ${n.any[0].data.contrastRatio}, gereken ${n.any[0].data.expectedContrastRatio}]` : '');
    return result.violations.map((v) => ({ id: v.id, impact: v.impact, help: v.help, nodes: v.nodes.slice(0, 5).map((n) => n.target.join(' ') + detail(n)), count: v.nodes.length }));
}

function record(name, violations) {
    const report = fs.existsSync(REPORT) ? JSON.parse(fs.readFileSync(REPORT, 'utf-8')) : {};
    report[name] = violations;
    fs.writeFileSync(REPORT, JSON.stringify(report, null, 2));
}

async function check(page, name) {
    // Görünüm yerleşsin (Alpine, yazı tipleri, giriş animasyonları).
    await page.waitForLoadState('networkidle');
    const violations = await audit(page);
    record(name, violations);
    const blocking = violations.filter((v) => v.impact === 'critical' || v.impact === 'serious');
    expect(blocking, `${name}: ${blocking.map((v) => `${v.id} (${v.nodes.join(', ')})`).join('; ')}`).toEqual([]);
}

test.describe.configure({ mode: 'serial' });

test('erişilebilirlik: sitenin ana sayfası', async ({ page }) => {
    await page.goto('/');
    await check(page, 'site');
});

test('erişilebilirlik: giriş sayfası', async ({ page }) => {
    await page.goto('/yonetim/');
    await expect(page.locator('#login-user')).toBeVisible();
    await check(page, 'giris');
});

test('erişilebilirlik: yönetimin Genel bakış\'ı', async ({ page }) => {
    await login(page);
    await check(page, 'yonetim');
});

test('erişilebilirlik: app\'in Genel bakış\'ı', async ({ page }) => {
    await login(page);
    await page.goto('/app/');
    await expect(page.locator('#login-user')).toHaveCount(0);
    await expect(page.locator('main')).toBeVisible({ timeout: 20000 });
    await check(page, 'app');
});
