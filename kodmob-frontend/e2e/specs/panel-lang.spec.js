/**
 * Çok dilli panel (kodmob-core Modules\System\PanelLanguage): frontend-lang.json indir, doldur, Sistem Ayarları › Panel
 * dili'nden içe aktar; kullanıcı menüsünde dili seç (K55); panelin metinleri ve sunucu mesajı o dilde. Sonunda Türkçe'ye dönülür.
 */
import { test, expect } from '@playwright/test';
import { apiClient, consoleErrors, login } from '../helpers.js';

test('panel dili: dışa aktar, çevir, içe aktar, seç; ekran ve mesajlar çevrilir', async ({ page, request }) => {
    const errors = consoleErrors(page);
    const api = await apiClient(request);
    await api.put('/me/panel-language', { code: 'tr' });
    await api.del('/system/panel-languages/en');

    // Dosya: arayüzün anahtarlı sözlüğü (her anahtar Türkçesi ve İngilizcesiyle; 6.0, K24) ve kodlu sunucu mesajları,
    // çevirileri boş.
    const file = (await api.get('/system/panel-languages/export?code=en&name=English')).json;
    expect(file.format).toBe('kodmob-panel-lang/2');
    expect(file.strings['panelLang.code']).toEqual({ tr: 'Dil kodu', en: 'Language code', text: '' });
    expect(file.strings).not.toHaveProperty('Kimlik');
    const code = Object.keys(file.messages).find((k) => file.messages[k].tr === 'Bu dil kurulu değil.');
    expect(code).toMatch(/^km_m_[0-9a-f]{8}$/);
    // İçe aktarılan İngilizce çatınınkinin üstüne yazar.
    file.strings['panelLang.title'].text = 'Languages of the panel';
    file.messages[code].text = 'This language is not installed.';

    await login(page);
    await page.goto('/yonetim/sistem-ayarlari/panel-dili');
    await page.locator('[data-testid=panel-lang-import]').setInputFiles({ name: 'frontend-lang.en.json', mimeType: 'application/json', buffer: Buffer.from(JSON.stringify(file)) });
    await expect(page.locator('[data-testid=panel-languages] [data-language=en]')).toContainText('English');

    try {
        // Kullanıcı menüsü: dil seçilir, sayfa yenilenir.
        await page.goto('/yonetim/');
        await page.getByRole('button', { name: 'Kullanıcı menüsü' }).click();
        // Seçim önce sunucuya yazılır, sonra sayfa yenilenir: yenilemenin bitmesi beklenir (yoksa sonraki gezinti
        // isteği yarıda keser, dil Türkçe kalır).
        await Promise.all([page.waitForEvent('load'), page.locator('[data-testid=panel-language-picker] select').selectOption('en')]);
        await page.goto('/yonetim/');
        await expect(page.locator('[data-testid=widgets-edit]')).toContainText('Edit cards');
        await expect(page.locator('html')).toHaveAttribute('lang', 'en');
        // Kabuk anahtarlı sözlükten (6.0, K24): İngilizcesi çatıyla gelir, açılışta doğrudan İngilizce çizilir.
        await expect(page.getByTestId('quick-ops')).toContainText('Quick action');
        await expect(page.getByRole('button', { name: 'User menu' })).toBeVisible();
        await expect(page.locator('header h1')).toHaveText('Overview');
        await page.getByTestId('launcher-toggle').click();
        await expect(page.getByTestId('launcher')).toContainText('Content management');
        // Hesabım app'te (K55); app'in dili adresin dili (K52): İngilizce adreste İngilizce.
        await page.goto('/en/app/account/profile');
        await expect(page.getByTestId('profile-form')).toContainText('My details');
        await page.goto('/en/app/account/sign-in');
        await expect(page.getByTestId('two-factor-state')).toHaveText('Off');
        await expect(page.getByTestId('my-sessions')).toContainText('This device');
        // Sunucunun mesajı arayüzün dilinde (K41): istek dili gönderir, alan hatası İngilizce döner.
        const box = page.locator('[data-testid=two-factor]');
        await box.locator('[data-testid=two-factor-enable]').click();
        await box.locator('[data-testid=two-factor-password]').fill('yanlis-sifre-1234');
        const sent = page.waitForRequest((r) => r.url().includes('/two-factor') && r.method() === 'POST');
        await box.locator('form:visible button[type=submit]').click();
        expect((await sent).headers()['x-kodmob-lang']).toBe('en');
        await expect(box.locator('.field-error:visible')).toHaveText('Your password is wrong.');
        // Sayfalar sırayla anahtarlı (2d, 2e).
        await page.goto('/yonetim/kullanicilar');
        await expect(page.getByText('New user').first()).toBeVisible();
        await page.goto('/yonetim/roller');
        await expect(page.getByTestId('role-new')).toContainText('New role');
        // Hazır rollerin adı ve yetkilerin adları sunucudan, kişinin dilinde (K41).
        await expect(page.getByText('System administrator').first()).toBeVisible();
        await page.goto('/yonetim/guvenlik');
        await expect(page.getByText('Security score')).toBeVisible();
        await page.goto('/yonetim/araclar');
        await expect(page.getByTestId('tools-hint')).toContainText('Features you use on your site');
        await page.goto('/yonetim/gelistiriciler');
        await expect(page.getByTestId('developers-openapi')).toContainText('OpenAPI document');
        await page.goto('/yonetim/yasal-belgeler');
        await expect(page.getByText("Templates aren't legal advice", { exact: false })).toBeVisible();
        await page.goto('/yonetim/seo');
        await expect(page.getByTestId('seo-master')).toContainText('SEO module');
        await page.goto('/yonetim/coklu-dil');
        await expect(page.getByTestId('language-tabs')).toContainText('Addresses');
        await page.goto('/yonetim/sayfalar');
        await expect(page.getByTestId('site-pages-new')).toContainText('New page');
        // Durum adı anahtarlı (2w).
        await expect(page.getByTestId('site-pages-grid')).toContainText('Live');
        // Kayıt düzenleyicisi ve liste app'te (4e, K85); app'in dili adresin dili (K52).
        await page.goto('/en/app/create/posts');
        await expect(page.getByText('Publishing', { exact: true })).toBeVisible();
        await expect(page.locator('.rte-toolbar').first()).toHaveAttribute('aria-label', 'Formatting');
        // Alanın adı sunucudan panelin dilinde (2an).
        await expect(page.locator('.field-label', { hasText: 'Summary' }).first()).toBeVisible();
        await page.goto('/en/app/content/posts');
        await expect(page.getByTestId('content-grid')).toContainText('Author');
        // Çatının türleri anahtarlı (2x).
        await expect(page.getByRole('link', { name: 'New post' }).first()).toBeVisible();
        // Ayarların adı, açıklaması ve grubu sunucudan, kişinin dilinde (K41); sekmenin adresi Türkçe anahtarla kalır.
        await page.goto('/yonetim/proje-ayarlari');
        await expect(page.getByTestId('settings-groups')).toContainText('Identity');
        await expect(page.locator('[data-setting="site.name"] .field-label')).toHaveText('Site name');
        await page.getByTestId('settings-groups').getByRole('tab', { name: 'Contact' }).click();
        await expect(page).toHaveURL(/grup=iletisim/);
        await page.goto('/yonetim/sayfa-duzenleyici?sayfa=home');
        await expect(page.getByTestId('builder-tab-layers')).toHaveText('Sections');
        await page.goto('/yonetim/tum-islemler');
        await expect(page.locator('[data-group=site]')).toContainText('Site and languages');
        // İşlem geçmişinin başlıkları sunucudan kişinin dilinde (K41).
        await page.goto('/yonetim/islem-gecmisi');
        await expect(page.getByText('Panel language imported').first()).toBeVisible();
        await page.goto('/yonetim/sistem-sagligi');
        await expect(page.getByText('Table updates').first()).toBeVisible();
        // Yönetimin Genel bakış'ı sistemin özeti (4e, K87); içerik kartları app'te.
        await page.goto('/yonetim/');
        await expect(page.getByText('Project modules').first()).toBeVisible();
        await page.goto('/en/app/');
        await expect(page.getByText('Recently changed').first()).toBeVisible();
        await page.goto('/yonetim/sistem-ayarlari/panel-dili');
        await expect(page.getByTestId('panel-languages')).toContainText('Language code');
        // İçe aktarılan çeviri oturumla iner, çatının sözlüğünün üstüne yazılır (shell/i18n.js useImportedLanguage).
        await expect(page.getByText('Languages of the panel')).toBeVisible();
        await expect(page.locator('[data-tab=mail]')).toHaveText('Email');
        // Kılavuz ve tur da anahtarlı (2u).
        await page.goto('/yonetim/kilavuz');
        await expect(page.getByTestId('guide-tour')).toContainText('Start the tour');
        // Rehber belgesi panelin dilinde (guides/en); doğrudan adresle açılınca tur başlamaz.
        await page.goto('/yonetim/kilavuz/baslangic');
        await expect(page.locator('[data-testid=guide-article] h2#yayin')).toHaveText('Draft, publishing and scheduling');
        // Sunucu mesajının kodu sözlükte (mesaj çevirisi backend testinde: PanelLanguageTest).
        expect((await api.get('/panel-lang/en')).json.messages[code]).toBe('This language is not installed.');
    } finally {
        await api.put('/me/panel-language', { code: 'tr' });
        await api.del('/system/panel-languages/en');
    }
    expect(errors()).toEqual([]);
});
