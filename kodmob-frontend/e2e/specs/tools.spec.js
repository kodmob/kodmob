/**
 * Araç Pazarı (/yonetim/araclar): kurulu araç bu projede kapatılır, menüden ve işlemlerden kalkar, yeniden açılır;
 * Proje modüllerindeki "Araç ekle" Keşfet sekmesini açar. Listeler dfGrid (arama, sayfalama).
 */
import { test, expect } from '@playwright/test';
import { confirmYes, consoleErrors, gridRow, login, openFromMenu, requires, tabLink } from '../helpers.js';

test('Araç Pazarı: kurulu aracı kapat / aç, Keşfet', async ({ page, request }) => {
    await requires(request, { modules: ['domains'] });
    const errors = consoleErrors(page);
    await login(page);
    // Domain arama Gelenler'in sayfası; Araç Pazarı Ayarlar'ın (başlatıcı menüde döşeme).
    await openFromMenu(page, 'inbox', '/yonetim/domain-arama');
    const domains = tabLink(page, '/yonetim/domain-arama');
    await openFromMenu(page, 'settings', '/yonetim/araclar');
    await expect(page.locator('[data-testid=tools]')).toBeVisible();

    // Domain arama kapatılır: menüden kalkar; yeniden açılınca geri gelir.
    const row = await gridRow(page, '[data-testid=tools-installed]', 'domains', 'Domain');
    await expect(row).toContainText('Açık');
    await row.locator('label.grid-switch').click();
    await confirmYes(page);
    await expect(row).toContainText('Kapalı');
    await expect(page.locator('aside a[href="/yonetim/domain-arama"]')).toHaveCount(0);

    await row.locator('label.grid-switch').click();
    await expect(row).toContainText('Açık');
    await openFromMenu(page, 'inbox', '/yonetim/domain-arama');
    await expect(domains.first()).toBeAttached();
    expect(errors()).toEqual([]);
});

test('Araç Pazarı: paketin türü ve sitedeki sayfaları derlemesiz açılır (takıldığı paket önce), kapanınca 404', async ({ page, request }) => {
    await requires(request, { packages: ['commerce', 'booking', 'hotels'] });
    const errors = consoleErrors(page);
    await login(page);
    expect((await request.get('/oteller/')).status()).toBe(404);

    // Kurulu sekmesi: Oteller Rezervasyon'a, Rezervasyon Mağaza'ya takılı; önce takıldıkları açılır. Adıyla aranır:
    // tablo ada göre sıralı ve sayfalı (10 satır); paketi çok olan projede satır ikinci sayfada kalır. Paketin panel
    // sayfaları ya da türleri değişince panel yeniden yüklenir, bildirim ondan sonra: her adımda beklenir.
    await page.goto('/yonetim/araclar');
    for (const [key, label] of [['commerce', 'Mağaza'], ['booking', 'Rezervasyon'], ['hotels', 'Oteller']]) {
        await (await gridRow(page, '[data-testid=tools-installed]', key, label)).locator('label.grid-switch').click();
        await expect(page.getByText(`${label} açıldı.`).first()).toBeVisible();
        await expect(await gridRow(page, '[data-testid=tools-installed]', key, label)).toContainText('Açık');
    }
    // Paketin içerik türleri panelde (tanımın `types`'ı), sayfaları sitede.
    // Türlerin listesi app'te (4e, K85): menüsünde.
    await page.goto('/app/icerik/oteller');
    await expect(page.getByTestId('content-grid')).toBeVisible();
    await expect(page.locator('a[href="/app/icerik/urunler"]').first()).toBeAttached();
    expect((await request.get('/oteller/')).status()).toBe(200);

    // Kapatılır: önce takılı olan.
    await page.goto('/yonetim/araclar');
    for (const [key, label] of [['hotels', 'Oteller'], ['booking', 'Rezervasyon'], ['commerce', 'Mağaza']]) {
        await (await gridRow(page, '[data-testid=tools-installed]', key, label)).locator('label.grid-switch').click();
        await confirmYes(page);
        await expect(page.getByText(`${label} kapatıldı.`).first()).toBeVisible();
        await expect(await gridRow(page, '[data-testid=tools-installed]', key, label)).toContainText('Kapalı');
    }
    await page.goto('/app/icerik/oteller');
    await expect(page.locator('header h1')).toHaveText('Sayfa bulunamadı');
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
    await page.goto('/yonetim/araclar/kesfet');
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
