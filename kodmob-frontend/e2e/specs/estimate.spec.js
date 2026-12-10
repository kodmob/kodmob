/**
 * Teklif hesaplayıcı (paket estimate): panelde fiyat değişir ve bir tür gizlenir; sitedeki hesaplayıcı (paketin sayfası,
 * bloğu derlemesiz) yeni fiyatla hesaplar, gizli tür görünmez; "Bu tahminle teklif iste" seçimleri iletişim formunun
 * mesajına taşır (Talepler paketi). Paket kapalı başlar (profilde yok): senaryo açar, sonunda fiyatları başlangıç
 * değerlerine döndürüp kapatır. Paket kurulu değilse atlanır.
 */
import { test, expect } from '@playwright/test';
import { apiClient, consoleErrors, login, requires } from '../helpers.js';

test('Teklif hesaplayıcı: panelde fiyat, sitede hesap, iletişim formuna taşıma', async ({ page, request }) => {
    await requires(request, { packages: ['estimate', 'briefs'] });
    const api = await apiClient(request);
    expect((await api.put('/system/tools/estimate', { enabled: true })).status).toBe(200);
    const errors = consoleErrors(page);
    await login(page);

    // Panel: Kurumsal sitenin TRY taban fiyatı ve "Yapay zekâ çözümü" sitede kapalı.
    await page.goto('/yonetim/teklif-hesaplayici');
    const panel = page.locator('[data-testid=estimate]');
    await panel.getByLabel('Kurumsal web sitesi TRY en az').fill('70000');
    await panel.locator('label.pn-switch:has(input[aria-label="Yapay zekâ çözümü sitede görünsün"])').click();
    await panel.getByRole('button', { name: 'Kaydet' }).click();
    await expect(page.getByText('Hesaplayıcı fiyatları kaydedildi')).toBeVisible();

    try {
        // Site: başta Kurumsal + özel tasarım + İçerik yönetimi + SEO → 70000 + 25000 – 120000 + 25000 × 1,25 (yuvarlanır).
        await page.goto('/teklif-hesapla/');
        const block = page.locator('[data-km-block=estimate]');
        await expect(block).toHaveAttribute('data-km-ready', '');
        const range = block.locator('[data-estimate-range]');
        await expect(range).toHaveText(/95\.000.*150\.000/);
        await expect(block.locator('[data-option=ai]')).toBeHidden();
        await expect(block.locator('[data-estimate-weeks]')).toHaveText('4–7 hafta');

        await block.locator('[data-option=landing]').click();
        await expect(range).toHaveText(/50\.000.*75\.000/);

        // Talep formuna taşı: iletişim sayfası ?estimate=1 ile açılır, özet mesajda.
        await block.locator('button[type=submit]').click();
        await expect(page).toHaveURL(/\/iletisim\/\?estimate=1/);
        await expect(page.locator('#contact-message')).toHaveValue(/Tanıtım sayfası.*\n.*50\.000/);
        expect(errors()).toEqual([]);
    } finally {
        // Başlangıç değerleri (boş değer varsayılana döner).
        expect((await api.put('/admin/estimate', { value: {} })).status).toBe(200);
        expect((await api.put('/system/tools/estimate', { enabled: false })).status).toBe(200);
    }
});
