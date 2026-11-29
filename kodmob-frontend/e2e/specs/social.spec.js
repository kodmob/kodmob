/**
 * Sosyal (araç `social`; kodmob-core Modules\Social): Akış'ta paylaş, beğen, yorum yap; profilde "Gönderileri";
 * panelde İçerik › Gönderiler'den kaldır. `npm run e2e -- --tools` (başlangıç profili + üyelik ve sosyal açık) koşar.
 */
import { test, expect } from '@playwright/test';
import { consoleErrors, login, memberIn, requires, rowAction } from '../helpers.js';

test('sosyal: paylaş, beğen, yorum, profilde gönderiler, panelde kaldır', async ({ browser, request }) => {
    // İki üye, ziyaretçi ve panel: dört tarayıcı bağlamı.
    test.setTimeout(180000);
    await requires(request, { modules: ['members', 'social'] });
    const ayseCtx = await browser.newContext();
    const mehmetCtx = await browser.newContext();
    const ayse = await memberIn(ayseCtx, 'Ayse');
    await memberIn(mehmetCtx, 'Mehmet');
    const a = await ayseCtx.newPage();
    const m = await mehmetCtx.newPage();
    const errors = consoleErrors(a);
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

    // Ziyaretçi okur; profilde "Gönderileri".
    const visitor = await browser.newPage();
    await visitor.goto('/akis/');
    await expect(visitor.locator('[data-post]').filter({ hasText: text })).toBeVisible();
    const profile = await (await request.get(`/uye/${ayse.username}/`)).text();
    expect(profile).toContain('Gönderileri');
    expect(profile).toContain(text.slice(0, 20));
    await visitor.close();

    // Panel: kaldır; akıştan düşer.
    const panel = await browser.newPage();
    await login(panel);
    await panel.goto('/panel/gonderiler');
    const row = panel.locator('[data-testid=social-grid] tr[data-grid-row]').filter({ hasText: text });
    await rowAction(row, 'remove');
    await expect(row).toContainText('Kaldırıldı');
    await panel.close();
    await a.reload();
    await expect(a.locator('[data-post]').filter({ hasText: text })).toHaveCount(0);
    expect(errors()).toEqual([]);
    await ayseCtx.close();
    await mehmetCtx.close();
});
