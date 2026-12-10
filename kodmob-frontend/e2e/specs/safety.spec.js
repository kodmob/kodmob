/**
 * Engelleme ve şikâyet paketi (6.0 aşama 3g3): kişi app'te Hesabım › Engellediklerim'de kullanıcı adıyla engeller ve
 * engeli kaldırır (sayfa Hesabım'ın sekmesi; adresle açılır); bir profili şikâyet eder (SDK'nın istemcisiyle: profil
 * sayfası 3g5'te); yönetimde Gelenler › Şikâyetler'de şikâyet görünür, karar verilir. `npm run e2e -- --tools` koşar.
 */
import { test, expect } from '@playwright/test';
import { apiClient, appSignIn, appUser, confirmYes, consoleErrors, login, requires, rowAction } from '../helpers.js';

test('engelleme ve şikâyet: app\'te engelle, kaldır; şikâyet yönetimde karara bağlanır', async ({ browser, request }) => {
    test.setTimeout(150000);
    await requires(request, { modules: ['safety'] });
    const api = await apiClient(request);
    const ayse = await appUser(api, 'Ayse');
    const ali = await appUser(api, 'Ali');

    const ctx = await browser.newContext();
    const a = await ctx.newPage();
    const errors = consoleErrors(a);
    await appSignIn(a, ayse);

    // Hesabım'ın sekmesi; sayfa adresle de açılır.
    await a.goto('/app/hesabim/engellediklerim');
    await expect(a.locator('a[href="/app/hesabim/engellediklerim"]').first()).toBeAttached();
    const page = a.getByTestId('app-blocked');
    await expect(page).toContainText('Kimseyi engellemediniz.');

    // Kullanıcı adıyla engeller (@ ile); yenileyince de listede.
    await page.getByTestId('blocked-username').fill(`@${ali.username}`);
    await page.getByRole('button', { name: 'Engelle', exact: true }).click();
    const row = page.locator(`[data-testid=blocked-list] [data-person="${ali.username}"]`);
    await expect(row).toContainText('Ali');
    await a.reload();
    await expect(row).toBeVisible();

    // Engeli kaldırır (onayla).
    await row.getByTestId('blocked-unblock').click();
    await confirmYes(a);
    await expect(row).toHaveCount(0);
    await expect(page).toContainText('Kimseyi engellemediniz.');

    // Profili şikâyet eder (paketin SDK'sı app'te).
    const sent = await a.evaluate((username) => window.kodmob.http.post('/reports', { type: 'user', username, reason: 'abuse', note: 'e2e şikâyeti' }), ali.username);
    expect(sent.id).toBeGreaterThan(0);

    // Yönetim: Şikâyetler'de görünür, "Gerek yok" ile kapanır.
    const panel = await browser.newPage();
    await login(panel);
    await panel.goto('/yonetim/sikayetler');
    const report = panel.locator('[data-testid=reports-grid] tr[data-grid-row]').filter({ hasText: `@${ali.username}` });
    await expect(report).toContainText('Hakaret ya da taciz');
    await rowAction(report, 'dismiss');
    await expect(panel.locator('[data-testid=reports-grid] tr[data-grid-row]').filter({ hasText: `@${ali.username}` })).toHaveCount(0);
    await panel.close();

    expect(errors()).toEqual([]);
    await ctx.close();
});
