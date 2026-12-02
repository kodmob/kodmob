/**
 * Kurumlar ve üye paneli (Site üyeliği; kodmob-core Kodmob\Members\Organizations, AccountPages): üye Hesabım'dan kurum
 * açar, e-postayla davet eder; davet edilen Kurumlarım'dan katılır; kurumun yönetim sayfası yalnızca yöneticide; panelde
 * Gelenler › Kurumlar bütün kurumları görür. `npm run e2e -- --tools` (başlangıç profili + üyelik açık) koşar.
 */
import { test, expect } from '@playwright/test';
import { apiClient, consoleErrors, login, memberIn, requires, stamp } from '../helpers.js';

test('kurumlar: aç, davet et, katıl, rol menüyü belirler, panelde kurum', async ({ browser, request }) => {
    test.setTimeout(150000);
    await requires(request, { modules: ['members'] });
    const api = await apiClient(request);
    expect((await api.put('/settings', { values: { 'members.orgs': 'members' } })).status).toBe(200);

    const ayseCtx = await browser.newContext();
    const aliCtx = await browser.newContext();
    await memberIn(ayseCtx, 'Ayse');
    const ali = await memberIn(aliCtx, 'Ali');
    const a = await ayseCtx.newPage();
    const b = await aliCtx.newPage();
    const errors = consoleErrors(a);
    const name = `Merkez Hastanesi ${stamp()}`;

    // Ayşe kurum açar: sahibi olur, menüde kurumun yönetim sayfası.
    await a.goto('/hesap/?sayfa=orgs');
    const create = a.locator('[data-testid=account-org-create]');
    await create.getByLabel('Kurumun adı').fill(name);
    await create.getByRole('button', { name: 'Kurum aç' }).click();
    await expect(a.locator('[data-testid=account-org-list]')).toContainText(name);
    await expect(a.locator('[data-testid=account-org-list]')).toContainText('Sahip');
    const manage = a.locator('[data-testid=account-menu] [data-page=org-members]');
    await expect(manage).toBeVisible();

    // Ali'yi davet eder.
    await manage.click();
    const invite = a.locator('[data-testid=account-org-invite]');
    await invite.getByLabel('E-posta').fill(ali.email);
    await invite.getByLabel('Unvan (isteğe bağlı)').fill('Hemşire');
    await invite.getByRole('button', { name: 'Davet gönder' }).click();
    await expect(a.locator('[data-testid=account-org-pending]')).toContainText(ali.email);

    // Ali: Genel bakış'ta davet, Kurumlarım'dan katılır; yönetim sayfası yok.
    await b.goto('/hesap/');
    await expect(b.locator('[data-testid=account-invites-hint]')).toBeVisible();
    await b.locator('[data-testid=account-invites-hint] button').click();
    await b.locator('[data-testid=account-org-invites] [data-testid=account-org-accept]').click();
    await expect(b.locator('[data-testid=account-org-list]')).toContainText(name);
    await expect(b.locator('[data-testid=account-org-list]')).toContainText('Üye · Hemşire');
    await expect(b.locator('[data-testid=account-menu] [data-page=org-members]')).toHaveCount(0);
    // Adresi bilse de sayfa gelmez.
    await b.goto('/hesap/?sayfa=org-members');
    await expect(b.locator('[data-testid=account-org-members-page]')).toHaveCount(0);

    // Ayşe Ali'yi yönetici yapar; Ali'nin menüsüne yönetim sayfası gelir.
    await a.reload();
    const row = a.locator(`[data-testid=account-org-people] [data-member="${ali.email}"]`);
    await expect(row).toBeVisible();
    await row.locator('select').selectOption('manager');
    await expect(a.locator('[data-testid=account-org-members-page] [role=status]')).toContainText('kaydedildi');
    await b.goto('/hesap/');
    await expect(b.locator('[data-testid=account-menu] [data-page=org-members]')).toBeVisible();

    // Panel: Gelenler › Kurumlar.
    const panel = await browser.newPage();
    await login(panel);
    await panel.goto('/panel/kurumlar');
    await panel.locator('[data-testid=member-orgs-search]').fill(name);
    await expect(panel.locator('[data-testid=member-orgs] [data-org]')).toHaveCount(1);
    await expect(panel.locator('[data-testid=member-orgs] [data-org]')).toContainText('2 kişi');
    await panel.close();

    expect(errors()).toEqual([]);
    expect((await api.put('/settings', { values: { 'members.orgs': 'off' } })).status).toBe(200);
    await ayseCtx.close();
    await aliCtx.close();
});
