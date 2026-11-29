/**
 * Site üyeliği (araç `members`; kodmob-core Modules\Members): sitenin Hesabım sayfasında üye ol, hesabım, çıkış, giriş,
 * hesabı sil; panelde Gelenler › Üyeler. Hesabım üye panelidir: menü ve sayfalar sunucudan (Genel bakış, Profil, Güvenlik…). `npm run e2e -- --tools` (başlangıç profili + üyelik açık) koşar.
 */
import { test, expect } from '@playwright/test';
import { apiClient, consoleErrors, login, requires, stamp } from '../helpers.js';

test('üyelik: kayıt, hesabım, çıkış, giriş, panelde üye, hesabı sil', async ({ page, request, browser }) => {
    await requires(request, { modules: ['members'] });
    const errors = consoleErrors(page);
    const email = `uye-${stamp()}@example.com`;
    const password = `Uye-sifre-${stamp()}9`;

    await page.goto('/hesap/?kip=kayit');
    const form = page.locator('[data-testid=account-register]');
    await expect(form).toBeVisible();
    // Bot süresi (3 sn) dolsun.
    await page.waitForTimeout(3200);
    await form.getByLabel('Ad soyad').fill('Deneme Üye');
    await form.getByLabel('E-posta').fill(email);
    await form.getByLabel('Şifre').fill(password);
    await form.locator('input[type=checkbox]').first().check();
    await form.getByRole('button', { name: 'Üye ol' }).click();
    const dashboard = page.locator('[data-testid=account-dashboard]');
    await expect(dashboard).toBeVisible();
    await expect(page.locator('[data-testid=account-nav]')).toContainText(email);
    // Menü yalnızca üyenin sayfaları: kurumlar kapalı, Mağaza yok.
    await expect(page.locator('[data-testid=account-menu] [data-page=org-members]')).toHaveCount(0);
    await expect(page.locator('[data-testid=account-unverified]')).toBeVisible();

    // Çıkış, yeniden giriş (oturum çerezde: sayfa yenilenince sürer).
    await page.locator('[data-testid=account-logout]').click();
    const loginForm = page.locator('[data-testid=account-login]');
    await loginForm.getByLabel('E-posta').fill(email);
    await loginForm.getByLabel('Şifre').fill('yanlis-sifre');
    await loginForm.getByRole('button', { name: 'Giriş yap' }).click();
    await expect(loginForm.locator('.field-error').filter({ hasText: 'hatalı' })).toBeVisible();
    await loginForm.getByLabel('Şifre').fill(password);
    await loginForm.getByRole('button', { name: 'Giriş yap' }).click();
    await expect(dashboard).toBeVisible();
    await page.reload();
    await expect(dashboard).toBeVisible();

    // Profil: kullanıcı adı ve "hakkında"; herkese açık profil sayfası sunucuda, e-posta yok.
    await page.locator('[data-testid=account-menu] [data-page=profile]').click();
    await expect(page).toHaveURL(/\?sayfa=profile$/);
    await expect(page.locator('[data-testid=account-email]')).toHaveText(email);
    const username = `deneme-${stamp()}`;
    await page.locator('[data-testid=account-username]').fill(username);
    await page.locator('[data-testid=account-profile] textarea').first().fill('Konya, organik incir.');
    await page.getByRole('button', { name: 'Kaydet' }).first().click();
    await expect(page.locator('[data-testid=account-profile] a', { hasText: 'Profilimi gör' })).toHaveAttribute('href', `/uye/${username}/`);
    const html = await (await request.get(`/uye/${username}/`)).text();
    expect(html).toContain('Deneme Üye');
    expect(html).toContain('Konya, organik incir.');
    expect(html).toContain('noindex');
    expect(html).not.toContain(email);

    // Panel: Gelenler › Üyeler'de görünür.
    const panel = await browser.newPage();
    await login(panel);
    await panel.goto('/panel/uyeler');
    await panel.locator('[data-testid=members-search]').fill(email);
    await expect(panel.locator('[data-testid=members] [data-member]')).toHaveCount(1);
    await panel.close();

    // Sayfa adresi yenilemede kalır; Hesabı sil (KVKK) Güvenlik'te.
    await page.reload();
    await expect(page.locator('[data-testid=account-username]')).toHaveValue(username);
    await page.locator('[data-testid=account-menu] [data-page=security]').click();
    const del = page.locator('[data-testid=account-delete]');
    await del.getByLabel('Şu anki şifre').fill(password);
    await del.getByLabel('Onaylamak için SİL yazın').fill('SİL');
    await del.getByRole('button', { name: 'Hesabımı sil' }).click();
    await expect(page.locator('[data-testid=account-login]')).toBeVisible();
    await expect(page.locator('[data-testid=account-message]')).toContainText('silindi');
    const api = await apiClient(request);
    expect((await api.get(`/admin/members?search=${encodeURIComponent(email)}`)).json.total).toBe(0);
    expect(errors()).toEqual([]);
});
