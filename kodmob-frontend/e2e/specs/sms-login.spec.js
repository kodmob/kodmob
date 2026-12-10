/**
 * Telefonla giriş (6.0 aşama 3g1, K61; paket `sms-login`, araç `sms`): giriş sayfasında "Telefonla gir" → numara → kod.
 * Numaranın hesabı yoksa ve kayıt açıksa aynı kodla ad ve onay istenir, hesap açılır (e-postasız Üye), app'e gidilir;
 * çıkıp aynı numarayla kodla yeniden girilir. Deneme SMS yöntemi metni kaydetmez: kod sunucunun önbelleğine bilinen
 * değerle yazılır (SmsLogin'in özeti; anahtar testte görünmez).
 */
import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { API, PHP, phpEnv } from '../env.js';
import { apiClient, consoleErrors, requires } from '../helpers.js';

const CODE = '246810';

/** Numaraya bilinen giriş kodu (SmsLogin: numaraya bağlı özet, 10 dakika). */
function plantCode(phone) {
    const code = `require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        $phone = getenv('E2E_PHONE'); $code = getenv('E2E_CODE');
        Illuminate\\Support\\Facades\\Cache::put('km-sms-login:'.hash('sha256', $phone), App\\Core\\Security\\OneTimeCode::bound($code, 'sms-login', $phone), now()->addMinutes(10));
        Illuminate\\Support\\Facades\\RateLimiter::clear('km-sms-login|tries:'.hash('sha256', $phone));`;
    execFileSync(PHP, ['-r', code], { cwd: API, env: { ...phpEnv(), E2E_PHONE: phone, E2E_CODE: CODE } });
}

test('telefonla giriş: kod, yeni numarada ad ve onayla hesap, app; çıkıp kodla yeniden giriş', async ({ page, request }) => {
    test.setTimeout(120000);
    await requires(request, { packages: ['sms-login'] });
    const api = await apiClient(request);
    const sms = ((await api.get('/system/tools')).json.items || []).find((item) => item.key === 'sms');
    const addedSms = !sms?.installed;
    expect((await api.put('/system/tools/sms/install', { installed: true })).status).toBe(200);
    expect((await api.put('/system/tools/sms-login', { enabled: true })).status).toBe(200);
    expect((await api.put('/system/sms', { provider: 'log' })).status).toBe(200);
    expect((await api.put('/settings', { values: { 'account.registration': 'open' } })).status).toBe(200);
    // 422: yeni numarada ad ve onay istenir (beklenen).
    const errors = consoleErrors(page, /status of (401|404|422)/);
    const digits = String(Date.now()).slice(-7);
    const phone = `+90532${digits}`;

    try {
        await page.goto('/giris/');
        await page.getByTestId('login-sms').click();
        await page.getByTestId('login-phone').fill(`0532 ${digits}`);
        await page.click('button[type=submit]');
        await expect(page.getByTestId('login-info')).toContainText('Kod gönderildi');

        // Yeni numara: kod doğru, ad ve onay istenir (aynı kodla); hesap açılır, app.
        plantCode(phone);
        await page.getByTestId('login-sms-code').fill(CODE);
        await page.click('button[type=submit]');
        await expect(page.getByTestId('login-name')).toBeVisible();
        await page.getByTestId('login-name').fill('Telefon Üye');
        await page.getByTestId('login-consent').check();
        await page.click('button[type=submit]');
        await expect(page).toHaveURL(/\/app\/$/, { timeout: 20000 });
        await expect(page.getByTestId('app-overview')).toBeVisible();

        // Oturum kapanmış gibi (çerez ve tarayıcının kayıtları silinir); aynı numarayla kodla yeniden giriş (hesap var:
        // ad sorulmaz).
        await page.context().clearCookies();
        await page.evaluate(() => {
            localStorage.clear();
            sessionStorage.clear();
        });
        await page.goto('/giris/');
        await page.getByTestId('login-sms').click();
        await page.getByTestId('login-phone').fill(phone);
        await page.click('button[type=submit]');
        await expect(page.getByTestId('login-sms-code')).toBeVisible();
        plantCode(phone);
        await page.getByTestId('login-sms-code').fill(CODE);
        await page.click('button[type=submit]');
        await expect(page).toHaveURL(/\/app\/$/, { timeout: 20000 });

        expect(errors()).toEqual([]);
    } finally {
        await api.put('/settings', { values: { 'account.registration': 'closed' } });
        await api.put('/system/tools/sms-login', { enabled: false });
        await api.put('/system/sms', { provider: 'off' });
        if (addedSms) await api.put('/system/tools/sms/install', { installed: false });
    }
});
