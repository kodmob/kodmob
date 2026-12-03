/**
 * Araç paketi (docs/arac-paketi.md): e2e ortamı kodmob-core/tests/fixtures/extensions'daki `merhaba` paketini
 * yükler (`kodmob:tool new` çıktısı; e2e/run.mjs). Paketin sayfası menüde ve kendi adresinde açılır, ucu
 * projenin ayarını okur, Araç Pazarı'nda "Topluluk" olarak görünür ve kapatılınca menüden kalkar.
 */
import { test, expect } from '@playwright/test';
import { confirmYes, consoleErrors, gridRow, login, openFromMenu, rowAction } from '../helpers.js';

test.skip(['starter', 'shop', 'tools'].includes(process.env.E2E_MODE), 'örnek paket yalnızca tam derlemede (--starter / --shop / --tools paketsiz)');

test('araç paketi: sayfası, ayarı, Araç Pazarı\'nda aç / kapat', async ({ page }) => {
    const errors = consoleErrors(page);
    await login(page);
    await openFromMenu(page, 'content', '/panel/merhaba');
    await expect(page.locator('[data-testid=tool-merhaba-message]')).toHaveText('Merhaba!');

    // Paketin ayarı Proje Ayarları'nda; değişince sayfası yeni metni okur.
    // Paketin grubu Proje Ayarları'nda kendi sekmesinde; ayar bağlantısı o sekmeyi açar.
    await page.goto('/panel/proje-ayarlari#ayar=merhaba.greeting');
    await page.fill('#set-merhaba\\.greeting', 'Selam, e2e!');
    await page.getByRole('button', { name: 'Kaydet' }).click();
    await expect(page.locator('[data-setting="merhaba.greeting"] input')).toHaveValue('Selam, e2e!');
    await page.goto('/panel/merhaba');
    await expect(page.locator('[data-testid=tool-merhaba-message]')).toHaveText('Selam, e2e!');

    // Araç Pazarı: paket "Topluluk" rozeti ve sürümüyle; kapatılınca menüden kalkar, açılınca döner.
    await page.goto('/panel/araclar');
    const card = await gridRow(page, '[data-testid=tools-installed]', 'merhaba', 'Merhaba');
    await expect(card).toContainText('Topluluk');
    await expect(card).toContainText('v0.1.0 · Kodmob · MIT');
    await card.locator('label.grid-switch').click();
    await confirmYes(page);
    await expect(card).toContainText('Kapalı');
    await expect(page.locator('aside a[href="/panel/merhaba"], [data-testid=section-tabs] a[href="/panel/merhaba"]')).toHaveCount(0);
    await card.locator('label.grid-switch').click();
    await expect(card).toContainText('Açık');
    await openFromMenu(page, 'content', '/panel/merhaba');
    await expect(page.locator('[data-testid=tool-problem]')).toHaveCount(0);
    expect(errors()).toEqual([]);
});

test('modülün site sayfası ve bloğu derlemesiz: kabukta açılır, betiği site SDK\'sıyla çalışır, dil seçici doğru', async ({ page }) => {
    const errors = consoleErrors(page);
    await page.goto('/merhaba/');
    await expect(page.locator('[data-testid=tool-merhaba-page] h1')).toHaveText('Merhaba');
    // Modülün betiği (site/merhaba.js) bileşenini SDK'ya bıraktı, Alpine onunla başladı.
    await expect(page.locator('[data-testid=tool-merhaba-site-message]')).toHaveText('Merhaba! Modülün sayfası derlemesiz çalışıyor.');
    // Bölgenin ilk bloğu modülün bloğu; metni modülün sözlüğünden.
    await expect(page.locator('[data-testid=tool-merhaba-block] h2')).toHaveText('Merhaba kartı');
    await expect(page).toHaveTitle(/^Merhaba · /);
    await expect(page.locator('link[rel=canonical]')).toHaveAttribute('href', /\/merhaba\/$/);
    // Dil seçici bu sayfanın İngilizcesine gider.
    // (başlangıç kabuğundaki seçici; profil kendi başlığını yazdıysa sayfanın dil eşi <link rel=alternate>)
    const picker = page.locator('.lang-panel a[hreflang=en]');
    if (await picker.count()) await expect(picker.first()).toHaveAttribute('href', '/en/merhaba/');
    else await expect(page.locator('link[rel=alternate][hreflang=en]')).toHaveAttribute('href', /\/en\/merhaba\/$/);

    await page.goto('/en/merhaba/');
    await expect(page.locator('[data-testid=tool-merhaba-site-message]')).toHaveText('Hello! The module page runs without a build.');
    await expect(page.locator('[data-testid=tool-merhaba-block] h2')).toHaveText('Merhaba card');
    expect(errors()).toEqual([]);
});
