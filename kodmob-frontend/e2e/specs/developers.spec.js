/**
 * Geliştiriciler (/yonetim/gelistiriciler): API adresleri OpenAPI belgesinden aranabilir tablo, JSON indirme.
 * Medya: kullanılan görsel de silinir (onayla); adresi "resim yok" görseline düşer, ayar varsayılana döner.
 */
import fs from 'node:fs';
import path from 'node:path';
import { test, expect } from '@playwright/test';
import { TV } from '../env.js';
import { apiClient, confirmYes, consoleErrors, login, stamp } from '../helpers.js';

test('Geliştiriciler: adresler aranır, OpenAPI belgesi iner', async ({ page }) => {
    const errors = consoleErrors(page);
    await login(page);
    await page.goto('/yonetim/gelistiriciler');
    const grid = page.locator('[data-testid=developers-endpoints]');
    await expect(page.locator('[data-testid=developers-openapi]')).toContainText('adresin');
    await grid.locator('input[type=search]').fill('/admin/media/{id}/usage');
    await expect(grid.locator('tr[data-grid-row]')).toHaveCount(1);
    await expect(grid.locator('tr[data-grid-row]')).toContainText('km_manage_media');

    const download = page.waitForEvent('download');
    await page.locator('[data-testid=developers-openapi] [data-testid=openapi]').click();
    const file = await (await download).path();
    const doc = JSON.parse(fs.readFileSync(file, 'utf-8'));
    expect(doc.openapi).toBe('3.1.0');
    expect(Object.keys(doc.paths).length).toBeGreaterThan(100);
    expect(errors()).toEqual([]);
});

test('Medya: kullanılan görsel onayla silinir, yerinde "resim yok" görünür', async ({ page, request }) => {
    const errors = consoleErrors(page);
    const api = await apiClient(request);
    const s = stamp();
    const image = path.join(TV, 'e2e', 'fixtures', 'gorsel.jpg');
    const media = await api.upload('/admin/media', { file: { name: `e2e-sil-${s}.jpg`, mimeType: 'image/jpeg', buffer: fs.readFileSync(image) }, 'alts[tr]': `Silinecek ${s}` });
    expect(media.status).toBe(201);
    expect((await api.put('/settings', { values: { 'seo.default_image': media.json.id } })).status).toBe(200);

    await login(page);
    await page.goto('/yonetim/medya');
    await page.locator(`[data-media="${media.json.id}"]`).click();
    const detail = page.locator('[data-testid=media-detail]');
    await expect(detail).toContainText('SEO ayarı');
    await detail.locator('[data-testid=media-delete]').click();
    await expect(page.locator('[role=alertdialog]').filter({ hasText: '1 yerde kullanılıyor' })).toBeVisible();
    await confirmYes(page);
    await expect(page.locator(`[data-media="${media.json.id}"]`)).toHaveCount(0);

    // Dosyası gitti: adresi "resim yok" görseline düşer (metne gömülü görsel kırık görünmez); ayar varsayılanda.
    const res = await request.get(media.json.src);
    expect(res.status()).toBe(200);
    expect(res.headers()['content-type']).toContain('image/svg+xml');
    const setting = (await api.get('/settings')).json.items.find((i) => i.key === 'seo.default_image');
    expect(Number(setting.value)).toBe(0);
    expect(errors()).toEqual([]);
});
