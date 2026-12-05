/**
 * Araç Pazarı (/panel/araclar): kurulu araç bu projede kapatılır, menüden ve işlemlerden kalkar, yeniden açılır;
 * Proje modüllerindeki "Araç ekle" Keşfet sekmesini açar. Listeler dfGrid (arama, sayfalama).
 */
import { test, expect } from '@playwright/test';
import { confirmYes, consoleErrors, gridRow, login, openFromMenu, requires, rowAction, tabLink } from '../helpers.js';

test('Araç Pazarı: kurulu aracı kapat / aç, Keşfet', async ({ page, request }) => {
    await requires(request, { modules: ['domains'] });
    const errors = consoleErrors(page);
    await login(page);
    // Domain arama Gelenler'in sayfası; Araç Pazarı Ayarlar'ın (başlatıcı menüde döşeme).
    await openFromMenu(page, 'inbox', '/panel/jarvis/domain-arama');
    const domains = tabLink(page, '/panel/jarvis/domain-arama');
    await openFromMenu(page, 'settings', '/panel/araclar');
    await expect(page.locator('[data-testid=tools]')).toBeVisible();

    // Domain arama kapatılır: menüden kalkar; yeniden açılınca geri gelir.
    const row = await gridRow(page, '[data-testid=tools-installed]', 'domains', 'Domain');
    await expect(row).toContainText('Açık');
    await row.locator('label.grid-switch').click();
    await confirmYes(page);
    await expect(row).toContainText('Kapalı');
    await expect(page.locator('aside a[href="/panel/jarvis/domain-arama"]')).toHaveCount(0);

    await row.locator('label.grid-switch').click();
    await expect(row).toContainText('Açık');
    await openFromMenu(page, 'inbox', '/panel/jarvis/domain-arama');
    await expect(domains.first()).toBeAttached();
    expect(errors()).toEqual([]);
});

test('Araç Pazarı: çatının aracı derlemesiz eklenir (takıldıklarıyla), sitedeki sayfası açılır; çıkarılınca 404', async ({ page, request }) => {
    const errors = consoleErrors(page);
    await login(page);
    expect((await request.get('/oteller/')).status()).toBe(404);

    // Keşfet: Oteller → Mağaza ve Rezervasyon da birlikte eklenir.
    await page.goto('/panel/araclar/kesfet');
    const offer = await gridRow(page, '[data-testid=tools-discover]', 'core-hotels', 'Oteller');
    await expect(offer).toContainText('Mağaza, Rezervasyon aracına takılır; birlikte eklenir');
    await expect(offer).toContainText('Sitede 2 sayfası açılır');
    await expect(offer).toContainText('Resmi');
    await rowAction(offer, 'install');
    await confirmYes(page);
    await openFromMenu(page, 'content', '/panel/oteller');
    await expect(tabLink(page, '/panel/urunler').first()).toBeAttached();
    expect((await request.get('/oteller/')).status()).toBe(200);

    // Kurulu sekmesi: önce takılı olan (Oteller), sonra Rezervasyon ve Mağaza çıkarılır. Adıyla aranır: tablo ada göre
    // sıralı ve sayfalı (10 satır); araç paketi çok olan projede satır ikinci sayfada kalır.
    await page.goto('/panel/araclar');
    for (const [key, label] of [['hotels', 'Oteller'], ['booking', 'Rezervasyon'], ['commerce', 'Mağaza']]) {
        await rowAction(await gridRow(page, '[data-testid=tools-installed]', key, label), 'uninstall');
        await confirmYes(page);
        await expect(page.locator(`[data-testid=tools-installed] tr[data-key="${key}"]`)).toHaveCount(0);
    }
    await openFromMenu(page, 'settings', '/panel/proje-ayarlari');
    await expect(tabLink(page, '/panel/oteller')).toHaveCount(0);
    expect((await request.get('/oteller/')).status()).toBe(404);
    expect(errors()).toEqual([]);
});

test('Araç Pazarı: Zip\'ten yükle; kurulu pakette sürümler sorulur, onayla güncellenir', async ({ page }) => {
    // Sunucu taklit edilir: e2e ortamı kodmob-core'u bağlantıyla kullanır, gerçek yükleme paketi çatıya yazardı
    // (sunucu tarafı PackageInstallTest'te).
    const errors = consoleErrors(page, /status of (401|404|409|410|422|429)/);
    let calls = 0;
    await page.route('**/api/v1/system/tools/upload', async (route) => {
        calls += 1;
        const update = (route.request().postData() || '').includes('name="update"\r\n\r\n1');
        if (!update) {
            return route.fulfill({ status: 409, contentType: 'application/json', body: JSON.stringify({ code: 'km_package_installed', message: 'Stripe zaten kurulu (v1.0.0).', details: { package: { key: 'stripe', label: 'Stripe', version: '1.1.0', installed: '1.0.0' } } }) });
        }
        const tools = await (await route.fetch({ url: route.request().url().replace('/upload', ''), method: 'GET' })).json();
        return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ ...tools, installed: { key: 'stripe', version: '1.1.0', updated: true, failed: [] } }) });
    });
    await login(page);
    await page.goto('/panel/araclar/kesfet');
    const upload = page.locator('[data-testid=package-upload] input[type=file]');
    await upload.setInputFiles({ name: 'stripe-1.1.0.zip', mimeType: 'application/zip', buffer: Buffer.from('PK') });
    await expect(page.locator('[role=alertdialog]').filter({ hasText: 'güvendiğiniz kaynaktan' })).toBeVisible();
    await confirmYes(page);
    await expect(page.locator('[role=alertdialog]').filter({ hasText: 'Kurulu sürüm v1.0.0, yüklenen v1.1.0' })).toBeVisible();
    await confirmYes(page);
    await expect(page.locator('.toast, [role=status]').filter({ hasText: 'v1.1.0 sürümüne güncellendi' }).first()).toBeVisible();
    expect(calls).toBe(2);
    expect(errors()).toEqual([]);
});
