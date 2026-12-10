/**
 * Başlangıç profili (kodmob-frontend/src/profiles/starter): `npm run e2e -- --starter` site bu profille derlenince koşar
 * (projenin kendi profiliyle derlemede atlanır). Sade site: ana sayfa, blog, iletişim formu (talebe düşer), yasal sayfalar,
 * İngilizce, 404; panel profilin modülleriyle (blog, talepler), kodmob.com'un türleri ve araçları yok. İletişim formu,
 * Talepler ve Görevler paketle gelir: paket kurulu değilse (açık depo) o adımlar atlanır.
 */
import { test, expect } from '@playwright/test';
import { apiClient, consoleErrors, installedPackages, password, USER, section } from '../helpers.js';
import { PROFILE } from '../../profile.js';

test.skip(PROFILE !== 'starter', 'yalnızca başlangıç profiliyle (npm run e2e -- --starter)');

const BRIEFS = installedPackages().includes('briefs');

test('başlangıç: sayfalar, iletişim formu, yasal metinler, dil', async ({ page, request }) => {
    const errors = consoleErrors(page);
    const api = await apiClient(request);

    await page.goto('/');
    await expect(page).toHaveTitle(/Yeni Site/);
    await expect(page.locator('h1')).toContainText('Yeni siteniz');
    const menu = page.locator('.site-nav .site-nav-link');
    await expect(menu).toHaveText(['Ana Sayfa', 'Blog', 'İletişim']);
    await expect(page.locator('a[href="/projeler/"]')).toHaveCount(0);

    // İletişim formu (Talepler paketi): eksik alanlar; dolu form talep olarak düşer (hizmet seçimi istemez).
    if (BRIEFS) await contactForm(page, api);

    // Yasal metinler (çatının şablonları; eski adres 301 ile /yasal/ altına) ve İngilizce.
    await page.goto('/kvkk/');
    await expect(page).toHaveURL(/\/yasal\/kvkk-aydinlatma-metni\/$/);
    await expect(page.locator('h1')).toHaveText('KVKK aydınlatma metni');
    await expect(page.locator('[data-testid=legal-body] h2').first()).toBeVisible();
    await page.goto('/en/');
    await expect(page.locator('h1')).toContainText('Your new site');
    // 6.0: yönetim sitenin varsayılan dilinde (/yonetim/); 5.x'in /panel/ adresleri 301 ile (sorgu korunur), SDK yerinde.
    const old = await request.get('/panel/diger-islemler?x=1', { maxRedirects: 0 });
    expect([old.status(), old.headers().location]).toEqual([301, '/yonetim/diger-islemler?x=1']);
    expect((await request.get('/panel/', { maxRedirects: 0 })).headers().location).toBe('/yonetim/');
    expect((await request.get('/panel/sdk.js', { maxRedirects: 0 })).status()).toBe(200);
    expect((await request.get('/yonetim/sistem-ayarlari')).status()).toBe(200);
    await page.goto('/yok-boyle-bir-sayfa/');
    await expect(page.locator('h1')).toContainText('Sayfa bulunamadı');
    expect(errors()).toEqual([]);
});

async function contactForm(page, api) {
    await page.click('.site-nav a[href="/iletisim/"]');
    const form = page.locator('[data-testid=contact-form]');
    // Alpine bileşeni bağlanmadan basılırsa form tarayıcının kendi gönderimiyle sayfayı yeniler (yük altında olur).
    await page.waitForFunction(() => !!document.querySelector('[data-testid=contact-form]')?._x_dataStack);
    await form.getByRole('button', { name: 'Gönder' }).click();
    await expect(form.locator('.field-error').first()).toBeVisible();
    await form.locator('#contact-name').fill('Deneme Ziyaretçi');
    await form.locator('#contact-email').fill('ziyaretci@example.com');
    await form.locator('#contact-message').fill('Merhaba, hizmetleriniz hakkında bilgi almak istiyorum.');
    await form.locator('input[type=checkbox]').check();
    await page.waitForTimeout(3200); // spam kuralı: form en az 3 sn açık kalmalı
    await form.getByRole('button', { name: 'Gönder' }).click();
    await expect(form.locator('[data-done-title]')).toBeVisible();
    const briefs = (await api.get('/admin/briefs?source=contact')).json;
    expect(briefs.items.some((b) => b.email === 'ziyaretci@example.com')).toBeTruthy();
}

test('başlangıç: panel profilin modülleriyle', async ({ page, request }) => {
    const errors = consoleErrors(page);
    const api = await apiClient(request);
    // Profilin modülleri (site.config.js: blog, briefs, tasks) açık; profilde olmayan içerik / mağaza modülleri kapalı.
    // Başka senaryonun Araç Pazarı'ndan açtığı araç (ör. bülten) ya da örnek araç paketi sonucu değiştirmez.
    const modules = (await api.get('/me')).json.modules;
    expect(modules).toEqual(expect.arrayContaining(['blog', ...['briefs', 'tasks'].filter((k) => installedPackages().includes(k))]));
    for (const m of ['estimate', 'commerce', 'booking', 'hotels']) expect(modules, m).not.toContain(m);
    await api.get('/admin/content/projects').then((r) => expect(r.status).toBe(404));

    await page.goto('/yonetim/');
    await page.fill('#login-user', USER);
    await page.fill('#login-pass', password());
    await page.click('button[type=submit]');
    await expect(section(page, 'overview')).toBeAttached({ timeout: 20000 });
    for (const href of ['/yonetim/teklif-hesaplayici', '/yonetim/siteler', '/yonetim/blog', '/yonetim/talepler']) {
        await expect(page.locator(`aside a[href="${href}"], [data-testid=section-tabs] a[href="${href}"]`)).toHaveCount(0);
    }
    // Blog ve Talepler app'te (4e, K85); başlangıç profilinin türleri yok.
    await page.goto('/app/icerik/blog');
    await expect(page.getByTestId('content-grid')).toBeVisible({ timeout: 20000 });
    for (const href of ['/app/icerik/projeler', '/app/icerik/hizmetler', '/app/icerik/referanslar']) await expect(page.locator(`a[href="${href}"]`)).toHaveCount(0);
    if (BRIEFS) {
        await page.goto('/app/talepler');
        await expect(page.locator('header h1')).not.toHaveText('Sayfa bulunamadı');
    }
    expect(errors()).toEqual([]);
});
