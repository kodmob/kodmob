/**
 * Yasal belgeler (kodmob-frontend/src/legal; kodmob-core Site\Legal): eski adresler 301 ile /yasal/ altına, özet sayfası açık
 * belgeleri listeler, modülü kapalı belge 404; panelden bir dilde özelleştirme ve şablona dönüş; Mağaza paketi Araç
 * Pazarı'ndan açılınca satış belgeleri ve gizlilik politikasındaki alışveriş bölümü gelir, kapatılınca gider.
 */
import path from 'node:path';
import { pathToFileURL } from 'node:url';
import { test, expect } from '@playwright/test';
import { PROFILE_DIR } from '../../profile.js';
import { confirmYes, consoleErrors, gridRow, installedPackages, login, stamp, statusOf } from '../helpers.js';

test('Yasal belgeler: adresler, modüle göre belgeler, panelden özelleştirme', async ({ page, request }) => {
    test.setTimeout(120000);
    const errors = consoleErrors(page);
    const tag = stamp();

    // Eski adresler kalıcı yönlendirmeyle yeni yerine (profil o adreste kendi sayfasını açmadıysa).
    const { ROUTES } = await import(pathToFileURL(path.join(PROFILE_DIR, 'routes.config.js')).href);
    const own = (locale, p) => ROUTES.some((r) => r.paths?.[locale] === p);
    if (!own('tr', '/gizlilik/')) expect(await statusOf(request, '/gizlilik/')).toEqual({ status: 301, location: '/yasal/gizlilik-politikasi/' });
    if (!own('tr', '/kvkk/')) expect((await statusOf(request, '/kvkk/')).location).toBe('/yasal/kvkk-aydinlatma-metni/');
    if (!own('en', '/privacy/')) expect((await statusOf(request, '/en/privacy/')).location).toBe('/en/legal/privacy-policy/');

    // Özet sayfası: genel belgeler ve (Talepler kuruluysa) paketin iletişim metni; Mağaza kapalı.
    const briefs = installedPackages().includes('briefs');
    await page.goto('/yasal/');
    const index = page.locator('[data-testid=legal-index]');
    for (const name of ['privacy', 'kvkk', 'cookies', 'terms', ...(briefs ? ['contactNotice'] : [])]) await expect(index.locator(`[data-legal=${name}]`)).toBeVisible();
    if (briefs) {
        // Paketin belgesi derlemesiz (Talepler'in legal/): derlemenin yasal kabuğunda, başlığı sunucudan.
        await index.locator('[data-legal=contactNotice]').click();
        await expect(page).toHaveURL(/\/yasal\/iletisim-aydinlatma-metni\/$/);
        await expect(page.locator('h1')).toHaveText('İletişim ve talep formu aydınlatma metni');
        await expect(page.locator('[data-testid=legal-body] h2').first()).toBeVisible();
        // Paketin paragrafı genel belgenin yerinde: KVKK'nın veri tablosunda formların satırı.
        await page.goto('/yasal/kvkk-aydinlatma-metni/');
        await expect(page.locator('[data-testid=legal-body] td', { hasText: 'İletişim ve talep formları' })).toBeVisible();
        await page.goto('/yasal/');
    }
    await expect(index.locator('[data-legal=shopTerms]')).toHaveCount(0);
    expect((await request.get('/yasal/mesafeli-satis-sozlesmesi/')).status()).toBe(404);

    // Belge: içindekiler, numaralı bölümler, yan menüde açık olan; eksik firma bilgisi köşeli parantezle.
    await index.locator('[data-legal=privacy]').click();
    await expect(page).toHaveURL(/\/yasal\/gizlilik-politikasi\/$/);
    const body = page.locator('[data-testid=legal-body]');
    await expect(body.locator('h2#veri-sorumlusu')).toBeVisible();
    await expect(body).toContainText('[Unvan: Proje Ayarları › Yasal]');
    await expect(body).not.toContainText('Alışveriş yaptığınızda');
    await expect(page.locator('.legal-nav a[aria-current=page]')).toHaveText('Gizlilik politikası');
    // Talepler paketinin gizlilik bölümü (açık depoda paket yok).
    if (briefs) await expect(page.locator('.legal-toc a[href="#bize-yazdiginizda"]')).toBeVisible();
    // İletişim formunun (Talepler paketi) onay bağlantısı iletişim aydınlatma metnine.
    if (briefs) {
        await page.goto('/iletisim/');
        expect(await page.locator('a[href="/yasal/iletisim-aydinlatma-metni/"]').count()).toBeGreaterThan(0);
    }

    // Panel: Türkçe gizlilik politikasını özelleştir, sitede gör, şablona dön.
    await login(page);
    await page.goto('/yonetim/yasal-belgeler');
    await expect(page.locator('[data-testid=legal-missing]')).toBeVisible();
    const privacy = page.locator('[data-testid=legal-doc][data-legal=privacy]');
    await privacy.locator('[data-locale=tr] [data-testid=legal-edit]').click();
    const form = page.locator('[data-testid=legal-form]');
    await form.locator('.ProseMirror').click();
    await page.keyboard.press('Control+End');
    await page.keyboard.press('Enter');
    await page.keyboard.type(`Özel paragraf ${tag}`);
    await form.locator('[data-testid=legal-save]').click();
    await expect(form).toHaveCount(0);
    await expect(privacy.locator('[data-locale=tr] [data-testid=legal-state]')).toHaveText('Özelleştirildi');
    await expect(privacy.locator('[data-locale=en] [data-testid=legal-state]')).toHaveText('Şablon');
    await page.goto('/yasal/gizlilik-politikasi/');
    await expect(page.locator('[data-testid=legal-body]')).toContainText(`Özel paragraf ${tag}`);
    await page.goto('/yonetim/yasal-belgeler');
    await privacy.locator('[data-locale=tr] [data-testid=legal-edit]').click();
    await form.locator('[data-testid=legal-reset]').click();
    await confirmYes(page);
    await expect(privacy.locator('[data-locale=tr] [data-testid=legal-state]')).toHaveText('Şablon');
    await page.goto('/yasal/gizlilik-politikasi/');
    await expect(page.locator('[data-testid=legal-body]')).not.toContainText(`Özel paragraf ${tag}`);

    // Mağaza paketi açılınca: satış belgeleri (paketin legal/'ı) ve alışveriş bölümü; kapatılınca gider. Paket kurulu
    // değilse (açık depo) bu bölüm atlanır.
    if (installedPackages().includes('commerce')) {
        await page.goto('/yonetim/araclar');
        await (await gridRow(page, '[data-testid=tools-installed]', 'commerce', 'Mağaza')).locator('label.grid-switch').click();
        // Paketin panel sayfaları gelince panel yeniden yüklenir; bildirim ondan sonra.
        await expect(page.getByText('Mağaza açıldı.').first()).toBeVisible();
        // Siparişler app'te (4d2, K85).
        await page.goto('/app/siparisler');
        await expect(page.locator('a[href="/app/siparisler"]').first()).toBeAttached();
        await page.goto('/yasal/');
        for (const name of ['shopTerms', 'preInformation', 'delivery', 'returns', 'orderNotice']) await expect(index.locator(`[data-legal=${name}]`)).toBeVisible();
        await page.goto('/yasal/gizlilik-politikasi/');
        await expect(page.locator('[data-testid=legal-body]')).toContainText('Alışveriş yaptığınızda');
        expect((await request.get('/yasal/mesafeli-satis-sozlesmesi/')).status()).toBe(200);

        await page.goto('/yonetim/araclar');
        await (await gridRow(page, '[data-testid=tools-installed]', 'commerce', 'Mağaza')).locator('label.grid-switch').click();
        await confirmYes(page);
        await expect(page.getByText('Mağaza kapatıldı.').first()).toBeVisible();
        expect((await request.get('/yasal/mesafeli-satis-sozlesmesi/')).status()).toBe(404);
    }
    expect(errors()).toEqual([]);
});
