/**
 * Telefonla üyelik ve giriş (araç `members` + `sms`; ayar members.phone_signup, varsayılan açık): SMS ayarlıyken Hesabım
 * telefon formuyla açılır; numara → SMS kodu → numara üye değilse aynı kodla ad ve onay (e-postasız üye) → hesabım; çıkıp
 * aynı numarayla kodla yeniden giriş. SMS gönderilemezse e-posta ve şifre formuna geçilir.
 * Deneme SMS yöntemi metni kaydetmez: kod e2e veritabanına bilinen değerle yazılır (Laravel uygulamanın anahtarıyla
 * özetler; anahtar testte görünmez). `npm run e2e -- --tools` koşar.
 */
import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { API, PHP, phpEnv } from '../env.js';
import { apiClient, consoleErrors, requires } from '../helpers.js';

const CODE = '246810';

/** Numaraya bilinen giriş kodu (MemberPhone `enter`: üye kimliği 0, numaraya bağlı özet). */
function plantCode(phone) {
    const code = `require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        $phone = getenv('E2E_PHONE'); $code = getenv('E2E_CODE');
        Illuminate\\Support\\Facades\\DB::table('member_tokens')->insert(['member_id' => 0, 'purpose' => 'enter',
            'token_hash' => App\\Core\\Security\\OneTimeCode::bound($code, 0, $phone, 'enter'),
            'created_at' => App\\Core\\Support\\Clock::now(), 'expires_at' => App\\Core\\Support\\Clock::later('+10 minutes')]);`;
    execFileSync(PHP, ['-r', code], { cwd: API, env: { ...phpEnv(), E2E_PHONE: phone, E2E_CODE: CODE } });
}

test('telefonla üyelik: birincil form, kod, yeni numarada ad ve onay, e-postasız hesabım, kodla yeniden giriş', async ({ page, request }) => {
    await requires(request, { modules: ['members', 'sms'] });
    const api = await apiClient(request);
    expect((await api.put('/system/sms', { provider: 'log' })).status).toBe(200);
    // 409: SMS kapatılınca telefonla giriş kapalı yanıtı (senaryonun sonu; form şifreye geçer).
    const errors = consoleErrors(page, /status of (401|404|409|410|422|429)/);
    const digits = String(Date.now()).slice(-7);
    const phone = `+90532${digits}`;

    try {
        // SMS ayarlıyken giriş telefonla başlar; e-posta ve şifre ikinci seçenek.
        await page.goto('/hesap/');
        const form = page.getByTestId('account-phone');
        await expect(form).toBeVisible();
        await form.getByTestId('account-to-password').click();
        await expect(page.getByTestId('account-login')).toBeVisible();
        await page.getByTestId('account-to-phone').click();
        await form.getByTestId('account-phone-number').fill(`0532 ${digits}`);
        await form.getByTestId('account-phone-submit').click();
        await expect(page.getByTestId('account-message')).toContainText('Kod gönderildi');
        // Kodu yeniden istemek (sunucu yedek sağlayıcıdan başlar; burada yedek yok, deneme yöntemi gönderir).
        await form.getByTestId('account-phone-resend').click();
        await expect(page.getByTestId('account-message')).toContainText('Yeni kod gönderildi');

        // Yeni numara: kod doğru, ad ve onay istenir (aynı kodla).
        plantCode(phone);
        await form.getByTestId('account-phone-code').fill(CODE);
        await form.getByTestId('account-phone-submit').click();
        await expect(form.getByTestId('account-phone-signup')).toBeVisible();
        await expect(page.getByTestId('account-message')).toContainText('Bu numarayla üyelik yok');
        await form.getByTestId('account-phone-name').fill('Telefon Üye');
        await form.getByTestId('account-phone-consent').check();
        await form.getByTestId('account-phone-submit').click();

        const dashboard = page.getByTestId('account-dashboard');
        await expect(dashboard).toBeVisible();
        await expect(page.getByTestId('account-nav')).toContainText(phone);
        // E-postasız üyeye "e-postanızı doğrulayın" uyarısı çıkmaz.
        await expect(page.getByTestId('account-unverified')).toBeHidden();

        // Çıkış; aynı numarayla kodla doğrudan giriş (ad sorulmaz).
        await page.getByTestId('account-logout').click();
        await expect(form).toBeVisible();
        await form.getByTestId('account-phone-number').fill(phone);
        await form.getByTestId('account-phone-submit').click();
        await expect(page.getByTestId('account-message')).toContainText('Kod gönderildi');
        plantCode(phone);
        await form.getByTestId('account-phone-code').fill(CODE);
        await form.getByTestId('account-phone-submit').click();
        await expect(dashboard).toBeVisible();
        await expect(page.getByTestId('account-nav')).toContainText('Telefon Üye');

        // SMS gönderilemiyor (burada kapatıldı): kod istenince e-posta ve şifre formuna geçilir, nedeni yazılır.
        await page.getByTestId('account-logout').click();
        await form.getByTestId('account-phone-number').fill(phone);
        expect((await api.put('/system/sms', { provider: 'off' })).status).toBe(200);
        await form.getByTestId('account-phone-submit').click();
        await expect(page.getByTestId('account-login')).toBeVisible();
        await expect(page.getByTestId('account-message')).toContainText('SMS gönderilemedi');
        expect(errors()).toEqual([]);
    } finally {
        await api.put('/system/sms', { provider: 'off' });
    }
});
