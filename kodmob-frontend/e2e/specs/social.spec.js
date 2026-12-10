/**
 * Sosyal paketi (6.0 aşama 3g4b'den kişiye): app'e giren kişi sitenin Akış'ında paylaşır, beğenir, yorum yapar
 * (oturum sitede de geçerli); ziyaretçi okur, giriş bağlantısı görür; yönetimde İçerik › Gönderiler'den kaldırılır.
 * Profildeki "Gönderileri" herkese açık profille (3g5). `npm run e2e -- --tools` koşar.
 */
import { test, expect } from '@playwright/test';
import { apiClient, appSignIn, appUser, consoleErrors, login, requires, rowAction } from '../helpers.js';

test('sosyal: paylaş, beğen, yorum, ziyaretçi okur, yönetimde kaldır', async ({ browser, request }) => {
    // İki kişi, ziyaretçi ve yönetim: dört tarayıcı bağlamı.
    test.setTimeout(180000);
    await requires(request, { modules: ['social'] });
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
    const text = `İlk hasat ${Date.now()}`;

    // Ayşe paylaşır.
    await a.goto('/akis/');
    const compose = a.locator('[data-testid=social-compose]');
    await compose.locator('textarea').fill(text);
    await compose.locator('[data-testid=social-post]').click();
    const own = a.locator('[data-post]').filter({ hasText: text });
    await expect(own).toBeVisible();

    // Mehmet beğenir ve yorum yapar.
    await m.goto('/akis/');
    const post = m.locator('[data-post]').filter({ hasText: text });
    await post.locator('[data-testid=social-like]').click();
    await expect(post.locator('[data-testid=social-like]')).toHaveAttribute('aria-pressed', 'true');
    await expect(post.locator('[data-testid=social-like]')).toContainText('1');
    await post.locator('[data-testid=social-comments]').click();
    await post.locator('[data-testid=social-comment-list] input').fill('Hayırlı olsun');
    await post.locator('[data-testid=social-comment-send]').click();
    await expect(post.locator('[data-testid=social-comment-list]')).toContainText('Hayırlı olsun');
    await expect(post.locator('[data-testid=social-comments]')).toContainText('1');

    // Ziyaretçi okur; paylaşmak için giriş bağlantısı (girişten sonra Akış'a döner).
    const visitor = await browser.newPage();
    await visitor.goto('/akis/');
    await expect(visitor.locator('[data-post]').filter({ hasText: text })).toBeVisible();
    await expect(visitor.locator('[data-testid=social-compose]')).toBeHidden();
    await visitor.getByTestId('social-login').click();
    await expect(visitor).toHaveURL(/next=%2Fakis%2F/);
    await visitor.close();

    // Panel: kaldır; akıştan düşer.
    const panel = await browser.newPage();
    await login(panel);
    await panel.goto('/yonetim/gonderiler');
    const row = panel.locator('[data-testid=social-grid] tr[data-grid-row]').filter({ hasText: text });
    await expect(row).toContainText(`@${ayse.username}`);
    await rowAction(row, 'remove');
    await expect(row).toContainText('Kaldırıldı');
    await panel.close();
    await a.reload();
    await expect(a.locator('[data-post]').filter({ hasText: text })).toHaveCount(0);
    expect(errors()).toEqual([]);
    await ayseCtx.close();
    await mehmetCtx.close();
});
