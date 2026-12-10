/**
 * Kurumlar paketi (6.0 aşama 3g2; K63: paketin app sayfası): kişi app'te menüden Kurumlarım'ı açar, kurum açar ve
 * e-postayla davet eder; davet edilen Kurumlarım'da daveti görüp katılır; sahip onu yönetici yapınca kurumun kişileri
 * ona da açılır; yönetimde Gelenler › Kurumlar bütün kurumları görür. `npm run e2e -- --tools` koşar.
 */
import { test, expect } from '@playwright/test';
import { apiClient, appSignIn, appUser, consoleErrors, login, openMenu, requires, stamp } from '../helpers.js';

test('kurumlar: app\'te aç, davet et, katıl, rol; yönetimde kurum', async ({ browser, request }) => {
    test.setTimeout(150000);
    await requires(request, { modules: ['orgs'] });
    const api = await apiClient(request);
    expect((await api.put('/settings', { values: { 'orgs.mode': 'members' } })).status).toBe(200);
    const ayse = await appUser(api, 'Ayse');
    const ali = await appUser(api, 'Ali');

    const ayseCtx = await browser.newContext();
    const aliCtx = await browser.newContext();
    const a = await ayseCtx.newPage();
    const b = await aliCtx.newPage();
    const errors = consoleErrors(a);
    const name = `Merkez Hastanesi ${stamp()}`;

    // Ayşe menüden Kurumlarım'ı açar (paketin app sayfası), kurum açar: sahibi olur, kişileri açılır.
    await appSignIn(a, ayse);
    await openMenu(a);
    await a.locator('aside nav a[data-section="orgs"]').click();
    await expect(a).toHaveURL(/\/app\/kurumlarim$/);
    const create = a.getByTestId('orgs-create');
    await create.getByLabel('Kurumun adı').fill(name);
    await create.getByRole('button', { name: 'Kurum aç' }).click();
    await expect(a.getByTestId('orgs-list')).toContainText(name);
    await expect(a.getByTestId('orgs-list')).toContainText('Sahip');
    await expect(a.getByTestId('orgs-detail')).toBeVisible();
    await expect(a).toHaveURL(/\/app\/kurumlarim\?kurum=\d+$/);

    // Ali'yi davet eder.
    const invite = a.getByTestId('orgs-invite');
    await invite.getByLabel('E-posta ya da telefon').fill(ali.email);
    await invite.getByLabel('Unvan (isteğe bağlı)').fill('Hemşire');
    await invite.getByRole('button', { name: 'Davet gönder' }).click();
    await expect(a.getByTestId('orgs-pending')).toContainText(ali.email);

    // Ali: Kurumlarım'da davet, katılır; üye olduğu için kişileri yok.
    await appSignIn(b, ali);
    // Eski e-postadaki bağlantının biçimiyle (Site üyeliğinin Hesabım'ı, K65): app'in Kurumlarım'ına.
    await b.goto('/hesap/?sayfa=orgs');
    await expect(b).toHaveURL(/\/app\/kurumlarim$/);
    await b.getByTestId('orgs-invites').getByTestId('orgs-accept').click();
    await expect(b.getByTestId('orgs-list')).toContainText(name);
    await expect(b.getByTestId('orgs-list')).toContainText('Üye · Hemşire');
    await expect(b.getByTestId('orgs-people')).toBeHidden();

    // Ayşe (kurum adresi açık kalır) Ali'yi yönetici yapar; Ali'ye kişiler açılır.
    await a.reload();
    const row = a.locator(`[data-testid=orgs-detail] [data-person="${ali.email}"]`);
    await expect(row).toBeVisible();
    await row.getByTestId('orgs-role').selectOption('manager');
    await expect(a.getByText('Kaydedildi.')).toBeVisible();
    await b.reload();
    await expect(b.getByTestId('orgs-people')).toBeVisible();

    // Yönetim: Gelenler › Kurumlar.
    const panel = await browser.newPage();
    await login(panel);
    await panel.goto('/yonetim/kurumlar');
    await panel.getByTestId('orgs-search').fill(name);
    await expect(panel.locator('[data-testid=orgs] [data-org]')).toHaveCount(1);
    await expect(panel.locator('[data-testid=orgs] [data-org]')).toContainText('2 kişi');
    await panel.close();

    expect(errors()).toEqual([]);
    expect((await api.put('/settings', { values: { 'orgs.mode': 'admins' } })).status).toBe(200);
    await ayseCtx.close();
    await aliCtx.close();
});
