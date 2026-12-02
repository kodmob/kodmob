/**
 * Projelerden çatıya alınan panel parçaları (docs/cekirdek-yol-haritasi-raporu.md): sık görünüm (kullanıcı menüsünden,
 * yeniden yüklemede kalır), Kullanıcılar'da şifre gücü göstergesi ve zayıf şifreye izin, tabloda sağ tıkla satır
 * işlemleri.
 */
import { test, expect } from '@playwright/test';
import { login, stamp } from '../helpers.js';

test('sık görünüm: kullanıcı menüsünden açılır, yeniden yüklemede kalır, geri döner', async ({ page }) => {
    await login(page);
    const html = page.locator('html');
    await expect(html).toHaveAttribute('data-density', 'comfortable');

    const toggle = async () => {
        await page.getByRole('button', { name: 'Kullanıcı menüsü' }).click();
        await page.getByTestId('density-toggle').click();
    };
    await toggle();
    await expect(html).toHaveAttribute('data-density', 'compact');
    await page.reload();
    await expect(html).toHaveAttribute('data-density', 'compact');
    await expect(page.getByTestId('launcher-toggle')).toBeVisible({ timeout: 20000 });

    await toggle();
    await expect(html).toHaveAttribute('data-density', 'comfortable');
    // Projenin varsayılanına dönen seçim saklanmaz.
    expect(await page.evaluate(() => localStorage.getItem('km_density'))).toBeNull();
});

test('yol satırı: sağ köşeden bu sayfada kapanır, yeniden yüklemede kalır, kullanıcı menüsünden geri açılır', async ({ page }) => {
    await login(page);
    await page.goto('/panel/sayfalar');
    const crumbs = page.getByTestId('crumbs');
    await expect(crumbs).toBeVisible({ timeout: 20000 });

    await page.getByTestId('crumbs-close').click();
    await expect(crumbs).toBeHidden();
    await page.reload();
    await expect(page.getByTestId('launcher-toggle')).toBeVisible({ timeout: 20000 });
    await expect(crumbs).toBeHidden();

    // Yalnızca o sayfada: başka sayfada yol satırı durur.
    await page.goto('/panel/medya');
    await expect(crumbs).toBeVisible({ timeout: 20000 });
    await page.goto('/panel/sayfalar');
    await expect(page.getByTestId('launcher-toggle')).toBeVisible({ timeout: 20000 });

    await page.getByRole('button', { name: 'Kullanıcı menüsü' }).click();
    await page.getByTestId('crumbs-show').click();
    await expect(crumbs).toBeVisible();
    expect(await page.evaluate(() => localStorage.getItem('km_crumbs_hidden'))).toBe('[]');
});

test('kullanıcı: güç göstergesi, zayıf şifre izinle kaydolur; satırda sağ tık işlemleri açar', async ({ page }) => {
    await login(page);
    await page.goto('/panel/kullanicilar');
    await page.getByTestId('user-new').click();
    const drawer = page.getByTestId('user-drawer');
    await expect(drawer).toBeVisible();

    const name = `zayif${stamp()}`;
    await drawer.getByLabel('Ad soyad').fill('Zayıf Şifreli');
    await drawer.getByLabel('Kullanıcı adı').fill(name);
    await drawer.getByLabel('E-posta').fill(`${name}@example.com`);
    const pass = drawer.locator('input[autocomplete=new-password]');
    const meter = drawer.getByTestId('password-strength');

    // Üretilen şifre güçlü; kısa ve yaygın şifre zayıf görünür.
    await expect(meter).toHaveAttribute('data-score', /[34]/);
    await pass.fill('kasa1');
    await expect(meter).toHaveAttribute('data-score', /[01]/);

    // Kural açıkken kayıt reddedilir; "Zayıf şifreye izin ver" ile kaydolur.
    await drawer.getByTestId('user-save').click();
    await expect(drawer.locator('.field-error:visible').first()).toBeVisible();
    await drawer.getByTestId('weak-password').locator('input').check();
    await drawer.getByTestId('user-save').click();
    // Kaydedilen kullanıcı çekmecede açık kalır (düzenleme kipi).
    await expect(drawer.getByRole('button', { name: 'Pasife al' })).toBeVisible({ timeout: 10000 });
    await drawer.getByRole('button', { name: 'Kapat' }).click();
    await expect(drawer).toBeHidden();

    // Tabloda sağ tık: satırın bütün işlemleri imlecin yerinde.
    await page.locator('input[type=search]').first().fill(name);
    const row = page.locator('tr[data-grid-row]', { hasText: name });
    await row.click({ button: 'right' });
    const menu = row.locator('.grid-menu');
    await expect(menu).toBeVisible();
    await expect(menu.getByRole('menuitem').first()).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(menu).toBeHidden();
});
