/**
 * Tanıtım görüntüleri (belgeler sitesinin ana sayfası, docs/public/ekran/): temiz örnek veriyle panel (site görüntüsü
 * yok),
 * açık / koyu tema, telefon. Olağan koşuda atlanır; sürüm çıkarken yenilenir:
 *
 *   E2E_TANITIM=1 npm run e2e -- tanitim
 *
 * Ortam her koşuda sıfırdan kurulduğu için yalnızca bu senaryo koşunca panelde yalnızca buradaki örnekler görünür.
 * Adlar ve kurumlar uydurmadır.
 */
import fs from 'node:fs';
import { test, expect } from '@playwright/test';
import { apiClient, login, openMenu } from '../helpers.js';

test.skip(!process.env.E2E_TANITIM, 'yalnızca tanıtım görüntüleri için (E2E_TANITIM=1 npm run e2e -- tanitim)');
test.skip(process.env.KM_PROFILE === 'starter', 'kodmob.com derlemesiyle');

const KLASOR = '../docs/public/ekran';
const gun = (fark) => {
    const d = new Date();
    d.setDate(d.getDate() + fark);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

test('tanıtım görüntüleri: genel bakış, başlatıcı menü, görev panosu, takvim, açık / koyu, telefon', async ({ page, request }) => {
    test.setTimeout(240000);
    fs.mkdirSync(KLASOR, { recursive: true });
    const cek = async (ad, secenek = {}) => {
        // panel sürekli istek yapar (bildirim, saat): ağın boşalması beklenmez; yazı tipi ve grafikler otursun
        await page.waitForLoadState('load');
        await page.waitForTimeout(1200);
        await page.screenshot({ path: `${KLASOR}/${ad}.jpg`, type: 'jpeg', quality: 86, ...secenek });
    };
    const api = await apiClient(request);

    // örnek veri: profil adı, görevler, yazılar, talepler (uydurma)
    const ben = (await api.get('/me')).json;
    const eposta = ben?.user?.email ?? ben?.email;
    await api.put('/me', { display_name: 'Deniz Aydın', ...(eposta ? { email: eposta } : {}) });
    const gorevler = [
        ['Ana sayfa görsellerini yenile', 0, { label: 'Tasarım', priority: 'high' }, null],
        ['Kurumsal tanıtım yazısını hazırla', 1, { label: 'İçerik' }, 'doing'],
        ['Hizmetler sayfası revizyonu', 3, { label: 'Tasarım', approval: true }, 'done'],
        ['Bülten şablonunu güncelle', 5, { label: 'Pazarlama' }, null],
        ['SEO raporunu incele', 6, { label: 'SEO' }, 'doing'],
        ['Yedekleme planını gözden geçir', 9, { label: 'Altyapı' }, 'done'],
    ];
    for (const [title, fark, ek, durum] of gorevler) {
        const g = await api.post('/admin/tasks', { title, due_at: gun(fark), ...ek });
        expect(g.status, title).toBe(201);
        if (durum) await api.post(`/admin/tasks/${g.json.id}/status`, { status: durum });
    }
    for (const title of ['Yeni sürümde neler var?', 'Paylaşımlı hostingte hızlı kurulum', 'Çok dilli sitede SEO rehberi']) {
        expect((await api.post('/admin/content/posts', { status: 'publish', title, locale: 'tr' })).status, title).toBe(201);
    }
    for (const [name, message] of [
        ['Elif Kaya', 'Kurumsal sitemiz için teklif almak istiyoruz; üç dilli olacak.'],
        ['Mert Demir', 'Mağaza modülü ve ödeme altyapısı hakkında bilgi rica ederim.'],
    ]) {
        await request.post('/api/v1/briefs', { data: { name, email: 'ornek@example.com', services: ['web'], message, consent: true, locale: 'tr', started_at: Date.now() - 60000 } });
    }

    await page.emulateMedia({ reducedMotion: 'reduce', colorScheme: 'light' });
    await page.setViewportSize({ width: 1440, height: 900 });
    await login(page);

    // 1) genel bakış (açık; iş kartları app'te, 4e), başlatıcı açık
    await page.goto('/app/');
    await expect(page.locator('[data-testid=kpis]')).toBeVisible();
    await cek('panel-genel-bakis');
    await openMenu(page);
    await cek('panel-baslatici');
    await page.keyboard.press('Escape');

    // 2) görevler: pano ve takvim
    await page.goto('/app/gorevler');
    await expect(page.locator('[data-testid=tasks-board-toggle]')).toBeVisible();
    await page.locator('[data-testid=tasks-board-toggle]').click();
    await expect(page.locator('[data-testid=tasks-board]')).toBeVisible();
    await cek('panel-gorev-panosu');
    await page.goto('/app/takvim');
    await expect(page.locator('[data-testid=calendar]')).toBeVisible();
    await cek('panel-takvim');

    // 3) koyu tema: genel bakış ve başlatıcı
    await page.emulateMedia({ reducedMotion: 'reduce', colorScheme: 'dark' });
    await page.goto('/app/');
    await expect(page.locator('[data-testid=kpis]')).toBeVisible();
    await cek('panel-genel-bakis-koyu');
    await openMenu(page);
    await cek('panel-baslatici-koyu');
    await page.keyboard.press('Escape');

    // 4) telefon: yüzen alt menü; başlatıcı
    await page.emulateMedia({ reducedMotion: 'reduce', colorScheme: 'light' });
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/yonetim/');
    await expect(page.locator('[data-testid=widgets]')).toBeVisible();
    await cek('panel-telefon');
    await page.getByRole('navigation', { name: 'Alt menü' }).getByRole('button', { name: 'Menü' }).click();
    await expect(page.getByTestId('launcher')).toBeVisible();
    await cek('panel-telefon-menu');

});
