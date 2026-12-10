/**
 * Mesajlar paketi (6.0 aşama 3g4'ten kişiye): app'te Mesajlar, `?yaz=` ile yeni mesaj (profildeki "Mesaj gönder"in
 * bağlantısı), karşı tarafın cevabı yoklamayla gelir, mesaj şikâyeti yönetimde (Gelenler › Şikâyetler) karara bağlanır,
 * engel konuşmayı kapatır (engel ve şikâyet Engelleme ve şikâyet paketinden). `npm run e2e -- --tools` koşar.
 */
import { test, expect } from '@playwright/test';
import { apiClient, appSignIn, appUser, confirmYes, consoleErrors, login, requires, rowAction } from '../helpers.js';

test('mesajlar: app\'te yaz, cevap gelir, şikâyet yönetimde, engel', async ({ browser, request }) => {
    // Yoklama 15 sn: cevabın kendiliğinden gelmesi beklenir.
    test.setTimeout(180000);
    await requires(request, { modules: ['messages', 'safety'] });
    const api = await apiClient(request);
    const ayse = await appUser(api, 'Ayse');
    const mehmet = await appUser(api, 'Mehmet');
    const ayseCtx = await browser.newContext();
    const mehmetCtx = await browser.newContext();
    const a = await ayseCtx.newPage();
    const m = await mehmetCtx.newPage();
    const errors = consoleErrors(a);
    await appSignIn(a, ayse);
    await appSignIn(m, mehmet);

    // Ayşe Mehmet'e yazar (profildeki "Mesaj gönder" bu adrese götürür); menüde Mesajlar.
    await a.goto(`/app/mesajlar?yaz=${mehmet.username}`);
    await expect(a.locator('aside nav a[data-section="messages"]').first()).toBeAttached();
    const box = a.getByTestId('app-messages');
    await expect(box).toContainText(`@${mehmet.username}`);
    await box.locator('[data-testid=messages-compose] textarea').fill('Merhaba, tarla hâlâ satılık mı?');
    await box.getByTestId('messages-send').click();
    await expect(box.getByTestId('messages-thread')).toContainText('tarla hâlâ satılık mı?');

    // Mehmet: listede okunmamış; açar, cevaplar (Ctrl + Enter).
    await m.goto('/app/mesajlar');
    const mbox = m.getByTestId('app-messages');
    await expect(mbox.locator('[data-conversation]')).toHaveCount(1);
    await expect(mbox.getByTestId('messages-unread')).toHaveText('1');
    await mbox.locator('[data-conversation]').click();
    await expect(mbox.getByTestId('messages-thread')).toContainText('satılık mı?');
    await mbox.locator('[data-testid=messages-compose] textarea').fill('Evet, satılık. Ama kaba bir cevap.');
    await mbox.locator('[data-testid=messages-compose] textarea').press('Control+Enter');
    await expect(mbox.getByTestId('messages-thread')).toContainText('kaba bir cevap');

    // Ayşe'nin açık konuşmasına yoklamayla gelir (15 sn).
    const reply = box.locator('[data-testid=messages-thread] [data-message]').filter({ hasText: 'kaba bir cevap' });
    await expect(reply).toBeVisible({ timeout: 25000 });

    // Şikâyet: yönetimde görünür, içerik kaldırılır; Ayşe'de "kaldırıldı".
    await reply.hover();
    await reply.getByTestId('message-report').click();
    await box.locator('[data-testid=messages-report-form] select').selectOption('abuse');
    await box.locator('[data-testid=messages-report-form] button[type=submit]').click();
    await expect(a.locator('body')).toContainText('Şikâyetiniz iletildi');

    const panel = await browser.newPage();
    await login(panel);
    await panel.goto('/yonetim/sikayetler');
    const row = panel.locator('[data-testid=reports-grid] tr[data-grid-row]').filter({ hasText: 'kaba bir cevap' });
    await expect(row).toContainText('Hakaret ya da taciz');
    await rowAction(row, 'remove');
    await confirmYes(panel);
    await expect(panel.locator('[data-testid=reports-grid] tr[data-grid-row]').filter({ hasText: 'kaba bir cevap' })).toHaveCount(0);
    await panel.close();

    await a.reload();
    await box.locator('[data-conversation]').click();
    await expect(box.getByTestId('messages-thread')).toContainText('Bu mesaj kaldırıldı');

    // Engel: Ayşe engeller, yazma alanı kapanır; Mehmet de yazamaz.
    await box.getByTestId('messages-block').click();
    await expect(box.getByTestId('messages-closed')).toContainText('engellediniz');
    await expect(box.getByTestId('messages-compose')).toBeHidden();
    await m.reload();
    await mbox.locator('[data-conversation]').click();
    await expect(mbox.getByTestId('messages-closed')).toContainText('yazamıyorsunuz');
    expect(errors()).toEqual([]);
    await ayseCtx.close();
    await mehmetCtx.close();
});
