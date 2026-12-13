/**
 * App (6.0 aşama 3f; K5, K23, K51, K52): oturumu olan herkesin çalışma alanı, yönetimle aynı kabuk.
 *   - Üye girer: doğrulama adımından sonra app'in Genel bakışı; Hesabım › Profil'de adı değiştirir, fotoğraf yükler ve
 *     kaldırır, yeni e-posta adresi kod beklerken eskisi geçerli kalır (K54); Giriş yöntemleri'nde oturumları. Adres
 *     dili arayüzün dili (`/en/app/account` İngilizce); öbür dilin sayfa adı bu dilinkine, bölümün kökü ilk sekmesine
 *     çevrilir. Kabuk önbelleksiz, dizinlenmez.
 *   - Çıkışta ve oturumsuz açılışta sitenin giriş sayfası, app'e dönmek üzere.
 *   - Telefon (K57): SMS'siz sitede numara doğrulanmadan kaydedilir, kaldırılır. Hesabı silme (K58): Üye şifre ve onay
 *     sözcüğüyle siler, sitenin ana sayfasına döner, bir daha giremez; yöneticiye silme yerine açıklama görünür.
 *   - Gizlilik (K59): profil bilgisi ve açıklığı kaydedilir, veri JSON olarak iner. İletişim tercihleri (K60): e-posta
 *     izni kapanır, iletilerin dili seçilir.
 *   - Yönetime girebilen kişi app'te "Yönetime git"i görür.
 *   - Bildirimler gönderilişine göre (K56): kişiye gönderilen app'in zilinde ve /app/bildirimler'de, yetkiye gönderilen
 *     yönetiminkinde; birinde okundu saymak öbürüne dokunmaz.
 *   - İçerik (4b, K72): yönetimle aynı liste ve kayıt düzenleyicisi app'in adresleriyle (/app/icerik/blog, yeni kayıt
 *     /app/olustur/blog, kaydedince /app/icerik/blog/<kimlik>); menüde İçerik bölümü.
 *   - Kayıtlarım (4b2, K69): türün yetkisi olmayan üye, üye girişli türde (deneme türü İlanlar) aynı adreste kısa formla
 *     girer: görsel yükler, onaya gönderir; yönetici onaylayınca kayıt yayında, karar app'in Bildirimler'inde; siler.
 */
import { test, expect } from '@playwright/test';
import zlib from 'node:zlib';
import { USER, apiClient, appSignIn, appUser, confirmYes, consoleErrors, installedPackages, login, notify, requires, saveEditor, stamp } from '../helpers.js';

/** 2×2 PNG (fotoğraf yüklemesi için; dosya yazmadan). */
function png() {
    const crc = (buf) => {
        let c = ~0;
        for (const byte of buf) {
            c ^= byte;
            for (let k = 0; k < 8; k++) c = (c >>> 1) ^ (0xedb88320 & -(c & 1));
        }
        return ~c >>> 0;
    };
    const chunk = (type, data) => {
        const body = Buffer.concat([Buffer.from(type), data]);
        const out = Buffer.alloc(body.length + 8);
        out.writeUInt32BE(data.length, 0);
        body.copy(out, 4);
        out.writeUInt32BE(crc(body), body.length + 4);
        return out;
    };
    const header = Buffer.alloc(13);
    header.writeUInt32BE(2, 0);
    header.writeUInt32BE(2, 4);
    header[8] = 8;
    header[9] = 2;
    const rows = Buffer.from([0, 30, 90, 200, 30, 90, 200, 0, 30, 90, 200, 30, 90, 200]);
    return Buffer.concat([Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]), chunk('IHDR', header), chunk('IDAT', zlib.deflateSync(rows)), chunk('IEND', Buffer.alloc(0))]);
}

test('app: üye girer, Genel bakış ve Hesabım; İngilizcesi; çıkış', async ({ page, request }) => {
    // 422: e-posta değişikliğinde bilerek yanlış girilen kod (formun alan hatası).
    const errors = consoleErrors(page, /status of (401|403|422)/);
    const api = await apiClient(request);
    const s = stamp();
    const username = `app${s}`.slice(0, 30);
    const pass = `App-${s}-Sifre9`;
    const user = await api.post('/users', { username, email: `${username}@example.com`, display_name: 'App Üyesi', role: 'member', password: pass });
    expect(user.status, JSON.stringify(user.json)).toBe(201);

    // Oturumsuz app: giriş sayfası, app'e dönmek üzere (bölümün kökü ilk sekmesine çevrilmiş).
    await page.goto('/app/hesabim');
    await expect(page).toHaveURL(/\/giris\/\?next=%2Fapp%2Fhesabim%2Fprofil$/, { timeout: 20000 });
    await page.fill('#login-user', username);
    await page.fill('#login-pass', pass);
    await page.click('button[type=submit]');
    await page.getByTestId('verify-skip').click({ timeout: 20000 });
    await expect(page).toHaveURL(/\/app\/hesabim\/profil$/);
    await expect(page.getByTestId('account-name')).toHaveText('App Üyesi');
    await expect(page.getByTestId('account-email')).toHaveValue(`${username}@example.com`);
    await expect(page.getByTestId('account-capabilities')).toHaveCount(0);

    // Ad değişir, üst çubuktaki kişi de.
    const form = page.getByTestId('profile-form');
    await form.getByLabel('Ad soyad').fill('App Üyesi Yeni');
    await form.getByRole('button', { name: 'Kaydet' }).click();
    await expect(page.getByTestId('account-name')).toHaveText('App Üyesi Yeni');
    await expect(page.getByRole('button', { name: 'Kullanıcı menüsü' })).toContainText('App Üyesi Yeni');

    // Fotoğraf: yüklenir (üst çubukta da), kaldırılır.
    await page.getByTestId('account-photo-input').setInputFiles({ name: 'ben.png', mimeType: 'image/png', buffer: png() });
    await expect(page.getByTestId('account-avatar')).toBeVisible({ timeout: 20000 });
    await expect(page.getByTestId('user-avatar')).toBeVisible();
    await page.getByTestId('account-photo').getByRole('button', { name: 'Kaldır' }).click();
    // Onay penceresinin düğmesi (metni açılınca yazılır; sayfadaki aynı adlı düğmeyle karışmasın).
    await page.getByRole('alertdialog').getByRole('button', { name: 'Kaldır', exact: true }).click();
    await expect(page.getByTestId('account-avatar')).toHaveCount(0);

    // Yeni e-posta: kod yeni adrese gider, o girilene dek eski adres geçerli; vazgeçilir.
    await page.getByTestId('account-email').fill(`${username}-yeni@example.com`);
    await form.getByRole('button', { name: 'Kaydet' }).click();
    await expect(page.getByTestId('email-pending')).toContainText(`${username}-yeni@example.com`);
    await expect(page.getByTestId('account-email')).toHaveValue(`${username}@example.com`);
    await page.getByTestId('email-code').fill('000000');
    await page.getByTestId('email-confirm').click();
    await expect(page.getByTestId('email-pending').locator('.field-error')).toContainText('Kod hatalı');
    await page.getByTestId('email-cancel').click();
    await expect(page.getByTestId('email-pending')).toHaveCount(0);

    // Giriş yöntemleri: sekmeden; bu cihazın oturumu.
    await page.getByTestId('section-tabs').getByRole('link', { name: 'Giriş yöntemleri' }).click();
    await expect(page).toHaveURL(/\/app\/hesabim\/giris-yontemleri$/);
    await expect(page.getByTestId('my-sessions')).toContainText('Bu cihaz');
    await expect(page.getByTestId('two-factor-state')).toHaveText('Kapalı');

    // Genel bakış: selamlama, doğrulanmamış e-posta uyarısı; yönetim yok.
    await page.getByTestId('brand').click();
    await expect(page).toHaveURL(/\/app\/$/);
    await expect(page.getByTestId('app-overview')).toContainText('App Üyesi Yeni');
    await expect(page.getByTestId('app-unverified')).toBeVisible();
    await expect(page.getByTestId('app-card-manage')).toHaveCount(0);

    // Kabuk: önbelleksiz, dizinlenmez; sondaki `/`, öbür dilin sayfa adı ve bölümün kökü bu dilin adresine.
    const res = await page.goto('/app/account/');
    expect(res.headers()['cache-control']).toContain('no-store');
    expect(res.headers()['x-robots-tag']).toContain('noindex');
    await expect(page).toHaveURL(/\/app\/hesabim\/profil$/);
    await page.goto('/app/account/sign-in');
    await expect(page).toHaveURL(/\/app\/hesabim\/giris-yontemleri$/);
    // Site üyeliğinin eski Hesabım bağlantısı (K65): sunucu app'in köküne 301, app eski sayfa anahtarını çevirir.
    await page.goto('/hesap/?sayfa=security');
    await expect(page).toHaveURL(/\/app\/hesabim\/giris-yontemleri$/);

    // İngilizce adres: arayüz İngilizce.
    await page.goto('/en/app/account');
    await expect(page).toHaveURL(/\/en\/app\/account\/profile$/);
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    await expect(page.locator('header h1')).toHaveText('My account');
    await expect(page.getByTestId('section-tabs')).toContainText('Sign-in methods');

    // Çıkış: giriş sayfası.
    await page.getByRole('button', { name: 'User menu' }).click();
    await page.getByRole('menuitem', { name: 'Sign out' }).click();
    await expect(page).toHaveURL(/\/login\/\?next=/, { timeout: 20000 });
    expect(errors()).toEqual([]);
});

test('app: telefon (SMS yok), gizlilik, iletişim tercihleri ve hesabı silme (K57–K60)', async ({ page, request }) => {
    // 422: bilerek yanlış yazılan onay sözcüğü; 401: silinen hesabın düşen oturumu.
    const errors = consoleErrors(page, /status of (401|403|422)/);
    const api = await apiClient(request);
    const s = stamp();
    const username = `sil${s}`.slice(0, 30);
    const pass = `Sil-${s}-Sifre9`;
    const user = await api.post('/users', { username, email: `${username}@example.com`, display_name: 'Silinecek Üye', role: 'member', password: pass });
    expect(user.status, JSON.stringify(user.json)).toBe(201);

    await page.goto('/app/hesabim');
    await page.fill('#login-user', username);
    await page.fill('#login-pass', pass);
    await page.click('button[type=submit]');
    await page.getByTestId('verify-skip').click({ timeout: 20000 });
    await expect(page).toHaveURL(/\/app\/hesabim\/profil$/);

    // Telefon: SMS'siz sitede doğrulanmadan kaydedilir; kaldırılır.
    const phone = page.getByTestId('account-phone');
    await expect(phone).toContainText('SMS ile doğrulama yok');
    await page.getByTestId('phone-input').fill('0532 111 22 33');
    await page.getByTestId('phone-save').click();
    await expect(page.getByTestId('phone-badge')).toHaveText('Doğrulanmadı');
    await expect(page.getByTestId('phone-input')).toHaveValue('+905321112233');
    await page.getByTestId('phone-remove').click();
    await expect(page.getByTestId('phone-badge')).toHaveCount(0);
    await expect(page.getByTestId('phone-input')).toHaveValue('');

    // Gizlilik: Hakkında ve açıklığı, aranabilirlik; yeniden açınca kayıtlı. Verimi indir: JSON dosyası.
    const tabs = page.getByTestId('section-tabs');
    await tabs.getByRole('link', { name: 'Gizlilik' }).click();
    await expect(page).toHaveURL(/\/app\/hesabim\/gizlilik$/);
    await page.getByTestId('privacy-value-about').fill('Merhaba, ben bir üyeyim.');
    await page.getByTestId('privacy-searchable').setChecked(false, { force: true });
    await page.getByTestId('privacy-save').click();
    await expect(page.getByTestId('privacy-save')).toBeDisabled();
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByTestId('privacy-export').click()]);
    expect(download.suggestedFilename()).toMatch(/\.json$/);
    await page.reload();
    await expect(page.getByTestId('privacy-value-about')).toHaveValue('Merhaba, ben bir üyeyim.', { timeout: 20000 });
    await expect(page.getByTestId('privacy-searchable')).not.toBeChecked();

    // İletişim tercihleri: e-posta izni kapanır, dil İngilizce.
    await tabs.getByRole('link', { name: 'İletişim tercihleri' }).click();
    await expect(page).toHaveURL(/\/app\/hesabim\/iletisim$/);
    await page.getByTestId('contact-email').setChecked(false, { force: true });
    await page.getByTestId('contact-locale').selectOption('en');
    await page.getByTestId('contact-save').click();
    await expect(page.getByTestId('contact-save')).toBeDisabled();
    await page.reload();
    await expect(page.getByTestId('contact-locale')).toHaveValue('en', { timeout: 20000 });
    await expect(page.getByTestId('contact-email')).not.toBeChecked();
    await tabs.getByRole('link', { name: 'Profil' }).click();

    // Hesabı sil: yanlış onay sözcüğü alan hatası; doğrusu hesabı siler, ana sayfa.
    await page.getByTestId('delete-open').click();
    await page.getByTestId('delete-password').fill(pass);
    await page.getByTestId('delete-confirm').fill('evet');
    await page.getByTestId('delete-submit').click();
    await expect(page.getByTestId('account-delete').locator('.field-error').last()).toContainText('SİL');
    await page.getByTestId('delete-confirm').fill('SİL');
    await page.getByTestId('delete-submit').click();
    await expect(page).toHaveURL(/\/$/, { timeout: 20000 });

    // Bir daha giremez.
    await page.goto('/giris/');
    await page.fill('#login-user', username);
    await page.fill('#login-pass', pass);
    await page.click('button[type=submit]');
    await expect(page.locator('.auth-alert')).toBeVisible({ timeout: 20000 });
    expect(errors()).toEqual([]);
});

test('app: yönetime giremeyen personel (6.0 aşama 4e3, K88): girişte app, içerik kartı ve blog; Yönetime git yok', async ({ page, request }) => {
    await requires(request, { modules: ['blog'] });
    const errors = consoleErrors(page);
    const api = await apiClient(request);
    const role = await api.post('/roles', { label: `App personeli ${stamp()}`, caps: ['km_manage_posts', 'km_view_overview'] });
    expect(role.status, JSON.stringify(role.json)).toBe(201);
    try {
        await appSignIn(page, await appUser(api, 'App Personeli', role.json.slug));
        await expect(page.locator('[data-testid=app-widgets] [data-widget=content]')).toBeVisible({ timeout: 20000 });
        await expect(page.getByTestId('app-to-manage')).toBeHidden();
        await page.goto('/app/icerik/blog');
        await expect(page.getByTestId('content-grid')).toBeVisible({ timeout: 20000 });
        expect(errors()).toEqual([]);
    } finally {
        await api.del(`/roles/${role.json.slug}`);
    }
});

test('app: yönetebilen kişi "Yönetime git"i görür', async ({ page }) => {
    await login(page);
    await page.goto('/app/');
    await expect(page.getByTestId('app-card-manage')).toBeVisible({ timeout: 20000 });
    await page.getByTestId('app-card-manage').click();
    await expect(page.getByTestId('launcher-toggle')).toBeVisible({ timeout: 20000 });
    await expect(page).toHaveURL(/\/yonetim\/$/);

    // Yönetime girebilen kişi hesabını app'ten silemez (K58): açıklama, düğme yok.
    await page.goto('/app/hesabim/profil');
    await expect(page.getByTestId('account-delete')).toContainText('site yöneticisine', { timeout: 20000 });
    await expect(page.getByTestId('delete-open')).toHaveCount(0);
});

test('app: Kılavuz app\'in rehberleriyle, tur yok; rehber adresi yol (4f2, K20, K90)', async ({ page }) => {
    const errors = consoleErrors(page);
    await login(page);
    await page.goto('/app/');
    await page.getByRole('button', { name: 'Kullanıcı menüsü' }).click();
    await page.getByTestId('app-guide').click();
    await expect(page).toHaveURL(/\/app\/kilavuz$/);
    await expect(page.locator('[data-guide=app]')).toBeVisible({ timeout: 20000 });
    await expect(page.locator('[data-guide=baslangic]')).toHaveCount(0);
    await expect(page.getByTestId('guide-tour')).toHaveCount(0);

    // Rehber yolla açılır; bağlantıları app'in adresleri.
    await page.locator('[data-guide=app]').getByRole('button').click();
    await expect(page).toHaveURL(/\/app\/kilavuz\/app$/);
    await expect(page.locator('article.guide h2#hesabim')).toBeVisible({ timeout: 20000 });
    await expect(page.locator('article.guide a[href="/app/bildirimler"]')).toBeVisible();
    await page.getByTestId('guide-back').click();
    await expect(page).toHaveURL(/\/app\/kilavuz$/);
    // Paketin rehberi tanımından (4f2b, K91): Talepler rehberi app'te, bağlantısı app'in Talepler sayfası.
    if (installedPackages().includes('briefs')) {
        await page.locator('[data-guide=talepler]').getByRole('button').click();
        await expect(page).toHaveURL(/\/app\/kilavuz\/talepler$/);
        await expect(page.locator('article.guide a[href="/app/talepler"]')).toBeVisible({ timeout: 20000 });
    }
    await page.goto('/en/app/guide/app');
    await expect(page.locator('article.guide a[href="/en/app/account/activity"]')).toBeVisible({ timeout: 20000 });
    expect(errors()).toEqual([]);
});

test('app: kişisel bildirim app\'in zilinde, sistem bildirimi yönetiminkinde (K56)', async ({ page, request }) => {
    const errors = consoleErrors(page);
    const api = await apiClient(request);
    await api.post('/notifications/read', { all: true });
    const s = stamp();
    const personal = `E2E kişisel ${s}`;
    const system = `E2E sistem ${s}`;
    notify(USER, { surface: 'app', title: personal, type: 'task.assigned' });
    notify(USER, { surface: 'manage', title: system, type: 'brief.received' });
    const bell = page.locator('[data-tour=notifications]');

    // Yönetimin zili: sistem bildirimi, kişisel değil.
    await login(page);
    await expect(bell.locator('.num')).toHaveText('1');
    await bell.locator('> button').click();
    await expect(bell.getByRole('dialog')).toContainText(system);
    await expect(bell.getByRole('dialog')).not.toContainText(personal);

    // App'in zili: kişisel; "Tümünü gör" app'in Bildirimler sayfası, anlık bildirim kartıyla.
    await page.goto('/app/');
    await expect(bell.locator('.num')).toHaveText('1', { timeout: 20000 });
    await bell.locator('> button').click();
    await expect(bell.getByRole('dialog')).toContainText(personal);
    await expect(bell.getByRole('dialog')).not.toContainText(system);
    await page.getByTestId('notifications-all').click();
    await expect(page).toHaveURL(/\/app\/bildirimler$/);
    await expect(page.locator('header h1')).toHaveText('Bildirimler');
    await expect(page.getByTestId('push-card')).toBeVisible();
    const item = page.locator('[data-notification]', { hasText: personal });
    await expect(item).toHaveAttribute('data-read', '0');
    await expect(page.locator('[data-notification]', { hasText: system })).toHaveCount(0);

    // Okundu say: zil de düşer; Okunmamış süzgeci adreste.
    await item.getByRole('button', { name: 'Okundu say' }).click();
    await expect(item).toHaveAttribute('data-read', '1');
    await expect(bell.locator('.num')).toBeHidden();
    await page.getByTestId('notifications-status').locator('[data-status=unread]').click();
    await expect(page).toHaveURL(/\/app\/bildirimler\?durum=okunmamis$/);
    await expect(page.getByTestId('notifications-empty')).toBeVisible();

    // İngilizce adres.
    await page.goto('/en/app/notifications');
    await expect(page.locator('header h1')).toHaveText('Notifications');

    // Yönetimin sistem bildirimi hâlâ okunmamış.
    await page.goto('/yonetim/bildirimler');
    await expect(page.locator('[data-notification]', { hasText: system })).toHaveAttribute('data-read', '0', { timeout: 20000 });
    await expect(page.locator('[data-notification]', { hasText: personal })).toHaveCount(0);
    await api.post('/notifications/read', { all: true });
    expect(errors()).toEqual([]);
});

test('app: içerik listesi ve kayıt düzenleyicisi yönetimle aynı görünümler (4b, K72)', async ({ page, request }) => {
    await requires(request, { modules: ['blog'] });
    const errors = consoleErrors(page);
    const s = stamp();
    await login(page);
    await page.goto('/app/icerik/blog');
    await expect(page.locator('[data-testid=content-grid]')).toBeVisible({ timeout: 20000 });
    await expect(page.locator('[data-section=content]')).toBeAttached();
    await expect(page.getByTestId('page-title')).toHaveText('Blog');

    // Yeni kayıt app'in adresinde; kaydedince kimliği adrese yazılır (görünüm yeniden kurulmaz).
    await page.locator('.pn-page a.btn-primary[href="/app/olustur/blog"]').click();
    await expect(page).toHaveURL(/\/app\/olustur\/blog$/);
    await page.fill('#f-s-title', `E2E app yazısı ${s}`);
    await saveEditor(page);
    await expect(page).toHaveURL(/\/app\/icerik\/blog\/\d+$/);
    await expect(page.locator('[data-section=content]')).toHaveClass(/is-active/);

    // Listeye dönüş app'te kalır; kayıt listede.
    await page.locator('.pn-page a[href="/app/icerik/blog"]').first().click();
    await expect(page).toHaveURL(/\/app\/icerik\/blog$/);
    await expect(page.locator('[data-testid=content-grid]')).toContainText(`E2E app yazısı ${s}`, { timeout: 20000 });

    // İşlemlerim (4f1, K19, K89): app'te yapılan app'in İşlemlerim'inde (Hesabım'ın sekmesi), yönetiminkinde değil.
    await page.goto('/app/hesabim/profil');
    await page.locator('a[href="/app/hesabim/islemlerim"]').first().click();
    await expect(page).toHaveURL(/\/app\/hesabim\/islemlerim$/);
    await expect(page.locator('.pn-page')).toContainText(`E2E app yazısı ${s}`, { timeout: 20000 });
    await expect(page.getByTestId('history-all')).toBeHidden();
    const manageMine = page.waitForResponse((r) => /\/history\?/.test(r.url()) && r.url().includes('surface=manage') && r.ok());
    await page.goto('/yonetim/islem-gecmisi');
    await manageMine;
    await expect(page.getByTestId('history-mine')).toBeVisible({ timeout: 20000 });
    await expect(page.locator('.pn-page')).not.toContainText(`E2E app yazısı ${s}`);

    // Öbür dilin kökü bu dile çevrilir; İngilizcede türün adı (yönetimin kuralı).
    await page.goto('/app/content/blog');
    await expect(page).toHaveURL(/\/app\/icerik\/blog$/);
    await page.goto('/en/app/content/blog');
    await expect(page).toHaveURL(/\/en\/app\/content\/posts$/);
    await expect(page.locator('[data-testid=content-grid]')).toBeVisible({ timeout: 20000 });
    expect(errors()).toEqual([]);
});

test('app: Kayıtlarım — üye girişli türde kısa form, onay ve bildirim (4b2, K69)', async ({ page, request }) => {
    await requires(request, { types: ['ads'] });
    const errors = consoleErrors(page);
    const api = await apiClient(request);
    const member = await appUser(api, 'İlan Üyesi');
    const s = stamp();
    const title = `E2E ilan ${s}`;
    await appSignIn(page, member);

    // Menüde İçerik; adres yönetimin tablosunu değil kısa formun listesini açar.
    await expect(page.locator('[data-section=content]')).toBeAttached({ timeout: 20000 });
    await page.goto('/app/icerik/ilanlar');
    await expect(page.getByTestId('app-entries')).toBeVisible({ timeout: 20000 });
    await expect(page.locator('[data-testid=content-grid]')).toHaveCount(0);
    await expect(page.getByTestId('entries-empty')).toBeVisible();
    await expect(page.getByTestId('entries-quota')).toContainText('0 / 2');

    // Yeni kayıt: kapalı alanlar formda yok; görsel yüklenir, onaya gider.
    await page.getByTestId('entries-new').click();
    await expect(page).toHaveURL(/\/app\/olustur\/ilanlar$/);
    await expect(page.locator('[data-field=featured]')).toHaveCount(0);
    await page.locator('[data-field=title] input').fill(title);
    await page.locator('[data-field=price] input').fill('150,50');
    await page.locator('[data-field=cover] input[type=file]').setInputFiles({ name: 'ilan.png', mimeType: 'image/png', buffer: png() });
    await expect(page.locator('[data-field=cover] img')).toBeVisible({ timeout: 20000 });
    await page.getByTestId('entries-submit').click();
    await expect(page).toHaveURL(/\/app\/icerik\/ilanlar$/);
    const item = page.getByTestId('entries-item').filter({ hasText: title });
    await expect(item).toHaveAttribute('data-status', 'pending', { timeout: 20000 });
    await expect(page.getByTestId('entries-quota')).toContainText('1 / 2');

    // Yönetici onaylar: kayıt yayında, karar app'in Bildirimler'inde.
    const record = (await api.get('/content/ads')).json.items.find((i) => i.title === title);
    expect(record, 'yönetimin listesinde').toBeTruthy();
    expect((await api.post(`/content/ads/${record.id}/review`, { decision: 'approve' })).status).toBe(200);
    await page.reload();
    await expect(item).toHaveAttribute('data-status', 'publish', { timeout: 20000 });
    await page.goto('/app/bildirimler');
    await expect(page.locator('main')).toContainText(`Kaydınız yayında: ${title}`, { timeout: 20000 });

    // Medya (4c, K78–K80): kişinin görseli; kullanıldığı yerin bağlantısı app'teki kaydı açar; kullanılan görsel
    // silinmez (önce kayıttan kaldırılır).
    await page.goto('/app/medya');
    await expect(page.getByTestId('media-library')).toBeVisible({ timeout: 20000 });
    await expect(page.locator('[data-media]')).toHaveCount(1);
    await page.locator('[data-media]').first().click();
    await expect(page.getByTestId('media-places').getByRole('link', { name: title })).toHaveAttribute('href', new RegExp(`/app/icerik/ilanlar/${record.id}$`));
    await expect(page.getByTestId('media-detail')).toContainText('önce kaydınızdan kaldırın');

    // Düzenleme kaydın adresinde; silinince liste boşalır.
    await page.goto('/app/icerik/ilanlar');
    await item.getByRole('link', { name: 'Düzenle' }).click();
    await expect(page).toHaveURL(new RegExp(`/app/icerik/ilanlar/${record.id}$`));
    await expect(page.locator('[data-field=title] input')).toHaveValue(title);
    await page.getByRole('link', { name: 'Vazgeç' }).click();
    await item.getByTestId('entries-delete').click();
    await confirmYes(page);
    await expect(page.getByTestId('entries-empty')).toBeVisible({ timeout: 20000 });
    expect(errors()).toEqual([]);
});
