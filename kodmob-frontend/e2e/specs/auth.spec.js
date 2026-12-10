/**
 * Sitenin giriş sayfaları ve yönetim (6.0 aşama 3e): herkes aynı sayfadan girer, girişten sonra rolüne göre gider.
 *   - Üye girer: e-postası doğrulanmamışsa önce doğrulama sayfası ("Şimdilik geç"), sonra app (3f); yönetime gönderilmez.
 *   - Oturumu açık Üye yönetimi açarsa giriş sayfası açıklamayla açılır (oturumu sitede sürer); orada yönetici
 *     hesabıyla girilir, istenen yönetim sayfasına dönülür.
 */
import { test, expect } from '@playwright/test';
import { USER, apiClient, consoleErrors, password, stamp } from '../helpers.js';

test('üye: doğrulama adımı, app; yönetimi açınca açıklama, yönetici hesabıyla geçiş', async ({ page, request }) => {
    // Üyenin yönetimdeki isteği reddedilir (403): beklenen.
    const errors = consoleErrors(page, /status of (401|403|404)/);
    const api = await apiClient(request);
    const s = stamp();
    const username = `uye${s}`.slice(0, 30);
    const pass = `Uye-${s}-Sifre9`;
    const user = await api.post('/users', { username, email: `${username}@example.com`, display_name: 'Deneme Üye', role: 'member', password: pass });
    expect(user.status, JSON.stringify(user.json)).toBe(201);

    // Üye girer: yönetimin açtığı hesabın e-postası doğrulanmamış → doğrulama sayfası, istenen sayfa taşınır.
    await page.goto('/giris/?next=/yonetim/');
    await page.fill('#login-user', username);
    await page.fill('#login-pass', pass);
    await page.click('button[type=submit]');
    await expect(page.getByTestId('verify-skip')).toBeVisible({ timeout: 20000 });
    await expect(page).toHaveURL(/\/e-posta-dogrula\//);
    await page.getByTestId('verify-skip').click();
    // Üye yönetime gönderilmez: app (6.0 aşama 3f).
    await expect(page).toHaveURL(/\/app\/$/);
    await expect(page.getByTestId('app-overview')).toBeVisible();

    // Oturumu açıkken yönetimi açar: giriş sayfası açıklamayla, kendiliğinden yönlendirmeden.
    await page.goto('/yonetim/sayfalar');
    await expect(page.locator('.auth-card .auth-alert')).toContainText('yönetime girilemez', { timeout: 20000 });
    await expect(page).toHaveURL(/\/giris\/\?next=%2Fyonetim%2Fsayfalar$/);

    // Yönetici hesabıyla girer: istenen yönetim sayfası.
    await page.fill('#login-user', USER);
    await page.fill('#login-pass', password());
    await page.click('button[type=submit]');
    await expect(page.getByTestId('launcher-toggle')).toBeVisible({ timeout: 20000 });
    await expect(page).toHaveURL(/\/yonetim\/sayfalar$/);
    expect(errors()).toEqual([]);
});

test('sayfanın betiği gelmeden yazılan (ya da tarayıcının doldurduğu) değerler silinmez', async ({ page }) => {
    // Betikler gecikir: alanlar Alpine başlamadan doldurulur (yavaş bağlantı, şifre yöneticisi).
    await page.route(/\/assets\/js\/.*\.js/, async (route) => {
        await new Promise((resolve) => setTimeout(resolve, 1500));
        await route.continue();
    });
    await page.goto('/giris/', { waitUntil: 'commit' });
    await page.fill('#login-user', 'erken-yazan');
    await page.fill('#login-pass', 'erken-sifre');
    await expect.poll(() => page.evaluate(() => !!document.querySelector('.auth-card[x-data]')?._x_dataStack), { timeout: 20000 }).toBe(true);
    await expect(page.locator('#login-user')).toHaveValue('erken-yazan');
    await expect(page.locator('#login-pass')).toHaveValue('erken-sifre');
});
