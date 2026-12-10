/**
 * Herkese açık profil (6.0 aşama 3g5a, K65; çatının rotası `profile`, `/uye/<kullanıcı-adı>/`): kişinin Gizlilik'te
 * yazdığı "Hakkında" sunucuda; e-posta yok. Düğmeler paketlerden
 * (`profile.actions`): ziyaretçi "Engelle"ye basınca giriş sayfası; giren kişi şikâyet eder, engeller, "Mesaj gönder"
 * app'e götürür. Sosyal'in "Gönderileri" bölümü profilde. `npm run e2e -- --tools` koşar.
 */
import { test, expect } from '@playwright/test';
import { apiClient, appSignIn, appUser, consoleErrors, login, requires } from '../helpers.js';

test('herkese açık profil: gizlilik, gönderileri, engelle, şikâyet, mesaj gönder', async ({ browser, request }) => {
    test.setTimeout(150000);
    await requires(request, { modules: ['messages', 'safety', 'social'] });
    const api = await apiClient(request);
    const ayse = await appUser(api, 'Ayse');
    const mehmet = await appUser(api, 'Mehmet');

    // Ayşe "Hakkında"yı yazar (Hesabım › Gizlilik'in ucu).
    const { token } = await (await request.post('/api/v1/auth/token', { data: { username: ayse.username, password: ayse.pass } })).json();
    const asAyse = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
    expect((await request.put('/api/v1/me/privacy', { headers: asAyse, data: { values: { about: 'Konya, organik incir.' } } })).ok()).toBeTruthy();

    // Ziyaretçi: ad ve "Hakkında" sunucuda, e-posta yok (dizinlenme kuralı PublicProfileTest'te: deneme sitesi bütünüyle
    // arama motorlarına kapalı).
    let html = await (await request.get(`/uye/${ayse.username}/`)).text();
    expect(html).toContain('Konya, organik incir.');
    expect(html).not.toContain(ayse.email);
    const visitor = await browser.newPage();
    const visitorErrors = consoleErrors(visitor);
    await visitor.goto(`/uye/${ayse.username}/`);
    const profile = visitor.getByTestId('public-profile');
    await expect(profile.locator('h1')).toHaveText('Ayse');
    await expect(profile.getByTestId('profile-message')).toHaveAttribute('href', new RegExp(`/app/mesajlar\\?yaz=${ayse.username}$`));
    // Engellemek için giriş; girişten sonra profile döner.
    await profile.getByTestId('profile-block').click();
    await expect(visitor).toHaveURL(new RegExp(`next=${encodeURIComponent(`/uye/${ayse.username}/`)}`));
    expect(visitorErrors()).toEqual([]);
    await visitor.close();

    // Ayşe paylaşır: profilde "Gönderileri".
    expect((await request.post('/api/v1/social/posts', { headers: asAyse, data: { body: 'İlk hasat', images: [] } })).ok()).toBeTruthy();
    html = await (await request.get(`/uye/${ayse.username}/`)).text();
    expect(html).toContain('Gönderileri');
    expect(html).toContain('İlk hasat');

    // Mehmet (sitede oturumu açık) şikâyet eder ve engeller.
    const ctx = await browser.newContext();
    const m = await ctx.newPage();
    const errors = consoleErrors(m);
    await appSignIn(m, mehmet);
    await m.goto(`/uye/${ayse.username}/`);
    const actions = m.getByTestId('public-profile');
    await actions.getByTestId('profile-report').click();
    const form = actions.getByTestId('profile-report-form');
    await form.locator('select').selectOption('abuse');
    await form.locator('textarea').fill('e2e profil şikâyeti');
    await form.getByRole('button', { name: 'Şikâyet gönder' }).click();
    await expect(form).toHaveCount(0);
    await actions.getByTestId('profile-block').click();
    await expect(actions.getByTestId('profile-block')).toHaveAttribute('aria-pressed', 'true');
    await expect(actions.getByTestId('profile-block')).toContainText('Engeli kaldır');
    expect(errors()).toEqual([]);
    await ctx.close();

    // Yönetim: şikâyet Gelenler › Şikâyetler'de, konusu profil.
    const panel = await browser.newPage();
    await login(panel);
    await panel.goto('/yonetim/sikayetler');
    await expect(panel.locator('[data-testid=reports-grid] tr[data-grid-row]').filter({ hasText: `@${ayse.username}` })).toContainText('Hakaret ya da taciz');
    await panel.close();
});
