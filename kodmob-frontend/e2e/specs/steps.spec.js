/**
 * Genel bakış › Sıradaki adımlar (kodmob-core Core\Setup\Onboarding): sırayla adımlar, sıradakinin düğmesi o ekranı
 * açar, yapılan adım kendiliğinden işaretlenir; kart gizlenip yeniden gösterilir.
 */
import { test, expect } from '@playwright/test';
import { apiClient, consoleErrors, login, openMenu, tabLink } from '../helpers.js';

test('sıradaki adımlar: sırayla, ilgili ekrana götürür, yapılınca işaretlenir', async ({ page, request }) => {
    const errors = consoleErrors(page);
    const api = await apiClient(request);
    await login(page);
    const card = page.locator('[data-testid=next-steps]');
    await expect(card).toBeVisible();
    await expect(card.locator('[data-step]')).toHaveCount((await api.get('/admin/overview')).json.steps.length);

    // E-posta adımı Sistem Ayarları › E-posta'yı açar.
    await card.locator('[data-step=mail] a').click();
    await expect(page).toHaveURL(/\/yonetim\/sistem-ayarlari\/e-posta$/);

    // Otomatik yedek açılınca adım işaretlenir.
    const before = (await api.get('/admin/overview')).json.steps.find((s) => s.key === 'backup').done;
    await api.put('/admin/backups/auto', { enabled: true });
    try {
        await page.goto('/yonetim/');
        await expect(card.locator('[data-step=backup]')).toHaveClass(/is-done/);
    } finally {
        if (!before) await api.put('/admin/backups/auto', { enabled: false });
    }

    // Gizle / göster (bu tarayıcıda hatırlanır).
    await card.locator('[data-testid=next-steps-hide]').click();
    await expect(card).toHaveCount(0);
    await page.reload();
    await expect(page.locator('[data-testid=next-steps-show]')).toBeVisible();
    await page.locator('[data-testid=next-steps-show]').click();
    await expect(card).toBeVisible();
    expect(errors()).toEqual([]);
});

test('Proje Ayarları: her grup bir sekme; adım ve ayar bağlantısı doğru sekmeyi açar', async ({ page }) => {
    const errors = consoleErrors(page);
    await login(page);
    await page.goto('/yonetim/proje-ayarlari');
    const tabs = page.locator('[data-testid=settings-groups]');
    await expect(tabs.locator('[data-group=kimlik][aria-selected=true]')).toBeVisible();
    await expect(page.locator('[data-setting="site.email"]')).toBeHidden();

    // Sekme: yalnızca o grubun alanları; adres ?grup= ile.
    await tabs.locator('[data-group=iletisim]').click();
    await expect(page).toHaveURL(/\?grup=iletisim$/);
    await expect(page.locator('[data-setting="site.email"]')).toBeVisible();
    await expect(page.locator('[data-setting="site.name"]')).toBeHidden();
    // Doğrudan bağlantı da aynı sekmeyi açar.
    await page.goto('/yonetim/proje-ayarlari?grup=iletisim');
    await expect(tabs.locator('[data-group=iletisim][aria-selected=true]')).toBeVisible();
    await expect(page).toHaveURL(/\?grup=iletisim$/);

    // Değişiklik sekmede işaretlenir, başka sekmeye geçince kaybolmaz.
    await page.fill('#set-site\\.phone', '0212 000 00 00');
    await tabs.locator('[data-group=kimlik]').click();
    await expect(tabs.locator('[data-group=iletisim]')).toContainText('●');
    await page.getByRole('button', { name: 'Vazgeç' }).click();

    // Sıradaki adım "İletişim ve yasal bilgiler" alanın kendisine götürür.
    await page.goto('/yonetim/');
    await page.locator('[data-testid=next-steps] [data-step=contact] a').click();
    await expect(page).toHaveURL(/\/yonetim\/proje-ayarlari\?grup=iletisim/);
    await expect(page.locator('[data-setting="site.email"]')).toHaveClass(/pn-spotlight/, { timeout: 12000 });
    expect(errors()).toEqual([]);
});

test('Proje Ayarları: ayarlar geç gelirken başka sayfaya geçilirse adres geri dönmez', async ({ page }) => {
    await login(page);
    let release;
    const held = new Promise((resolve) => (release = resolve));
    await page.route(/\/api\/v1\/settings(\?|$)/, async (route) => {
        await held;
        await route.continue();
    });
    await page.goto('/yonetim/proje-ayarlari');
    await openMenu(page);
    await tabLink(page, '/yonetim/kullanicilar').first().click();
    await expect(page).toHaveURL(/\/yonetim\/kullanicilar$/);
    const answered = page.waitForResponse(/\/api\/v1\/settings(\?|$)/);
    release();
    await answered;
    await page.waitForTimeout(500);
    await expect(page).toHaveURL(/\/yonetim\/kullanicilar$/);
});
