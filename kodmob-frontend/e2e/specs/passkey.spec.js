/**
 * Giriş kurtarma ve geçiş anahtarı (docs/done-giris-kurtarma-raporu.md):
 *   - Şifremi unuttum (sitenin sayfası, 6.0): yanıt kişiden bağımsız, yeni şifre formu, girişe dönüş.
 *   - Yönetim oturumsuzken sitenin giriş sayfasına gider; e-postadaki eski bağlantı (`?sifirla=`) yenileme sayfasına.
 *   - Geçiş anahtarı: Chrome'un sanal doğrulayıcısıyla (WebAuthn CDP) app'in Hesabım › Giriş yöntemleri'nden ekle,
 *     çık, şifresiz gir, sil.
 *     WebAuthn IP adresinde çalışmaz: bu senaryo http://localhost:<port> ile açılır.
 */
import { test, expect } from '@playwright/test';
import { PORT } from '../env.js';
import { USER, consoleErrors, password } from '../helpers.js';

test('şifremi unuttum: kayıtlı olmayan kullanıcıda da aynı yanıt, yeni şifre formu, girişe dönüş', async ({ page }) => {
    const errors = consoleErrors(page);
    await page.goto('/yonetim/sayfalar');
    await expect(page.locator('#login-user')).toBeVisible();
    await expect(page).toHaveURL(/\/giris\/\?next=%2Fyonetim%2Fsayfalar$/);
    await page.screenshot({ path: '../.e2e/shots/giris.png' });
    await page.getByTestId('login-forgot').click();
    await expect(page).toHaveURL(/\/sifremi-unuttum\//);
    await expect(page.getByTestId('forgot-form')).toBeVisible();
    await page.fill('#forgot-login', 'boyle-biri-yok');
    await page.getByTestId('forgot-submit').click();
    await expect(page.getByTestId('reset-form')).toBeVisible();
    await expect(page.getByTestId('forgot-sent')).toContainText('Hesap kayıtlıysa');
    await page.screenshot({ path: '../.e2e/shots/giris-yeni-sifre.png' });
    // doğrulayıcı yolu: kod hatalı (kişi yok ya da iki adımlı doğrulaması kapalı) → ileti
    await page.getByTestId('reset-authenticator').check();
    await page.fill('#reset-code', '123456');
    await page.fill('#reset-pass', 'yeni-guclu-sifre-42');
    await page.fill('#reset-pass2', 'yeni-guclu-sifre-42');
    await page.getByTestId('reset-submit').click();
    await expect(page.getByTestId('reset-form').locator('.auth-alert')).toContainText('Kod hatalı');
    await page.getByRole('link', { name: /Girişe dön/ }).click();
    await expect(page.locator('#login-user')).toBeVisible();
    // Girişe dönüşte istenen sayfa korunur.
    await expect(page).toHaveURL(/\/giris\/\?next=%2Fyonetim%2Fsayfalar$/);

    // E-postadaki eski bağlantı (6.0 öncesi): yönetim yenileme sayfasına, anahtarla gönderir.
    await page.goto('/yonetim/?sifirla=eski-anahtar');
    await expect(page.getByTestId('reset-form')).toBeVisible();
    await expect(page).toHaveURL(/\/sifre-yenile\/$/);
    expect(errors()).toEqual([]);
});

test('geçiş anahtarı: Giriş yöntemleri\'nden ekle, çıkışta şifresiz gir, sil', async ({ page }) => {
    const errors = consoleErrors(page);
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('WebAuthn.enable');
    await cdp.send('WebAuthn.addVirtualAuthenticator', {
        options: { protocol: 'ctap2', transport: 'internal', hasResidentKey: true, hasUserVerification: true, isUserVerified: true, automaticPresenceSimulation: true },
    });
    const base = `http://localhost:${PORT}`;
    await page.goto(`${base}/yonetim/`);
    await page.fill('#login-user', USER);
    await page.fill('#login-pass', password());
    await page.click('button[type=submit]');
    await expect(page.getByTestId('launcher-toggle')).toBeVisible({ timeout: 20000 });

    await page.goto(`${base}/app/hesabim/giris-yontemleri`);
    const box = page.getByTestId('passkeys');
    await expect(box).toBeVisible();
    await expect(page.getByTestId('passkeys-unsupported')).toBeHidden();
    await page.getByTestId('passkey-name').fill('Sanal doğrulayıcı');
    await page.getByTestId('passkey-add').click();
    await expect(page.getByTestId('passkeys-list')).toContainText('Sanal doğrulayıcı');
    await expect(page.getByTestId('passkeys-count')).toHaveText('1 anahtar');

    // çıkış: kullanıcı menüsünden
    await page.getByRole('button', { name: 'Kullanıcı menüsü' }).click();
    await page.getByRole('menuitem', { name: 'Çıkış yap' }).click();
    await expect(page.locator('#login-user')).toBeVisible();

    // şifresiz giriş (çıkıştan hemen sonra giriş ekranı henüz bağlanmamış olabilir: tık boşa giderse yeniden)
    await expect(async () => {
        if (await page.getByTestId('login-passkey').isVisible()) await page.getByTestId('login-passkey').click();
        await expect(page.getByTestId('launcher-toggle')).toBeVisible({ timeout: 5000 });
    }).toPass({ timeout: 30000 });

    // sil
    await page.goto(`${base}/app/hesabim/giris-yontemleri`);
    await page.getByTestId('passkeys-list').getByRole('button', { name: /Sil/ }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Sil', exact: true }).click();
    await expect(page.getByTestId('passkeys-count')).toHaveText('Yok');
    expect(errors()).toEqual([]);
});

test('geçiş anahtarı IP adresinde: neden yazılır', async ({ page }) => {
    await page.goto('/yonetim/');
    await expect(page.getByTestId('login-passkey')).toBeVisible();
    await expect(page.locator('.auth-card').first()).toContainText('IP adresinde çalışmaz');
});
