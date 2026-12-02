/**
 * Üyeler arası mesajlar (araç `messages`; kodmob-core Modules\Messages): profilde "Mesaj gönder", Hesabım › Mesajlar (üye panelinin sayfası),
 * karşı tarafın cevabı yoklamayla gelir, mesaj şikâyeti panelde (Gelenler › Şikâyetler) karara bağlanır, engel
 * konuşmayı kapatır. `npm run e2e -- --tools` (başlangıç profili + üyelik ve mesajlar açık) koşar.
 */
import { test, expect } from '@playwright/test';
import { confirmYes, consoleErrors, login, memberIn, requires, rowAction } from '../helpers.js';

test('mesajlar: profilden yaz, cevap gelir, şikâyet panelde, engel', async ({ browser, request }) => {
    // Yoklama 15 sn: cevabın kendiliğinden gelmesi beklenir.
    test.setTimeout(180000);
    await requires(request, { modules: ['members', 'messages'] });
    const ayseCtx = await browser.newContext();
    const mehmetCtx = await browser.newContext();
    await memberIn(ayseCtx, 'Ayse');
    const mehmet = await memberIn(mehmetCtx, 'Mehmet');
    const a = await ayseCtx.newPage();
    const m = await mehmetCtx.newPage();
    const errors = consoleErrors(a);

    // Ayşe Mehmet'in profilinden yazar.
    await a.goto(`/uye/${mehmet.username}/`);
    await a.locator('[data-testid=member-message]').click();
    const box = a.locator('[data-testid=account-messages]');
    await expect(box).toContainText(`@${mehmet.username}`);
    await box.locator('[data-testid=messages-compose] textarea').fill('Merhaba, tarla hâlâ satılık mı?');
    await box.locator('[data-testid=messages-send]').click();
    await expect(box.locator('[data-testid=messages-thread]')).toContainText('tarla hâlâ satılık mı?');

    // Mehmet: listede okunmamış; açar, cevaplar.
    await m.goto('/hesap/?sayfa=messages');
    const mbox = m.locator('[data-testid=account-messages]');
    await expect(mbox.locator('[data-conversation]')).toHaveCount(1);
    await expect(mbox.locator('.badge').first()).toHaveText('1');
    await mbox.locator('[data-conversation]').click();
    await expect(mbox.locator('[data-testid=messages-thread]')).toContainText('satılık mı?');
    await mbox.locator('[data-testid=messages-compose] textarea').fill('Evet, satılık. Ama kaba bir cevap.');
    await mbox.locator('[data-testid=messages-compose] textarea').press('Control+Enter');

    // Ayşe'nin açık konuşmasına yoklamayla gelir (15 sn).
    const reply = box.locator('[data-testid=messages-thread] [data-message]').filter({ hasText: 'kaba bir cevap' });
    await expect(reply).toBeVisible({ timeout: 25000 });

    // Şikâyet: panelde görünür, içerik kaldırılır; Ayşe'de "kaldırıldı".
    await reply.hover();
    await reply.locator('[data-testid=message-report]').click();
    await box.locator('[data-testid=messages-report-form] select').selectOption('abuse');
    await box.locator('[data-testid=messages-report-form] button[type=submit]').click();
    await expect(box).toContainText('Şikâyetiniz iletildi');

    const panel = await browser.newPage();
    await login(panel);
    await panel.goto('/panel/sikayetler');
    const row = panel.locator('[data-testid=moderation-grid] tr[data-grid-row]').filter({ hasText: 'kaba bir cevap' });
    await expect(row).toContainText('Hakaret ya da taciz');
    await rowAction(row, 'remove');
    await confirmYes(panel);
    await expect(panel.locator('[data-testid=moderation-grid] tr[data-grid-row]').filter({ hasText: 'kaba bir cevap' })).toHaveCount(0);
    await panel.close();

    await a.reload();
    await box.locator('[data-conversation]').click();
    await expect(box.locator('[data-testid=messages-thread]')).toContainText('Bu mesaj kaldırıldı');

    // Engel: Ayşe engeller, yazma alanı kapanır; Mehmet de yazamaz.
    await box.locator('[data-testid=messages-block]').click();
    await expect(box.locator('[data-testid=messages-closed]')).toContainText('engellediniz');
    await expect(box.locator('[data-testid=messages-compose]')).toBeHidden();
    await m.reload();
    await mbox.locator('[data-conversation]').click();
    await expect(mbox.locator('[data-testid=messages-closed]')).toContainText('yazamıyorsunuz');
    expect(errors()).toEqual([]);
    await ayseCtx.close();
    await mehmetCtx.close();
});
