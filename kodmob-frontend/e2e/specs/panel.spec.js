/**
 * Panel kabuğu: giriş, menüdeki her sayfanın tembel yüklenerek açılması (src/panel/views.js),
 * derin adresler, bilinmeyen adres, kabuğun görünüm modüllerini taşımaması.
 */
import { test, expect } from '@playwright/test';
import { apiClient, consoleErrors, login, openMenu } from '../helpers.js';
import { mkdirSync } from 'node:fs';

mkdirSync('../.e2e/shots', { recursive: true });

const title = (page) => page.locator('h1[x-text="title"]');

test('menüdeki ve Tüm İşlemler\'deki her sayfa açılıyor, konsol hatası yok', async ({ page, request }) => {
    const errors = consoleErrors(page);
    const modules = (await (await apiClient(request)).get('/me')).json?.modules || [];
    await login(page);
    // Yan menü: en çok altı bölüm (grup), her grubun ilk sayfası bölümün adresi. Sayfası olmayan bölüm (ör. iş modülleri
    // kapalı projede "work") görünmez; görünenler bu sırada.
    await openMenu(page);
    const sections = await page.locator('aside nav a[data-section]:visible').evaluateAll((anchors) => anchors.map((a) => a.dataset.section));
    const ORDER = ['overview', 'content', 'work', 'inbox', 'growth', 'settings'];
    expect(sections).toEqual(ORDER.filter((s) => sections.includes(s)));
    expect(sections[0]).toBe('overview');
    await expect(page.locator('[data-testid=project-name]').first()).not.toBeEmpty();

    // Bölümlerin sayfaları başlatıcı menüde döşeme (sekme şeridi varsayılan kapalı): hepsi menüden toplanır.
    await expect(page.locator('[data-testid=section-tabs]')).toBeHidden();
    const links = new Map();
    for (const key of sections) {
        await openMenu(page);
        await page.locator(`aside nav a[data-section="${key}"]`).first().click();
        await expect(page.locator(`aside nav a[data-section="${key}"][aria-current=page]`).first(), `${key} açıldı`).toBeAttached();
        await expect(page.locator('main [aria-busy=true]')).toHaveCount(0);
        links.set(new URL(page.url()).pathname, key);
    }
    for (const href of await page.locator('aside nav a.pn-app').evaluateAll((anchors) => anchors.map((a) => a.getAttribute('href')))) {
        if (href && !links.has(href)) links.set(href, '');
    }
    expect([...links.keys()]).not.toContain('/yonetim/roller');
    expect([...links.keys()]).not.toContain('/yonetim/tum-islemler');

    for (const [href] of links) {
        await openMenu(page);
        await page.locator(`aside nav a[href="${href}"]:visible`).first().click();
        await expect.poll(() => new URL(page.url()).pathname, { message: href }).toBe(href);
        await expect(page.locator('[data-testid=forbidden]')).toHaveCount(0);
        await expect(page.locator('main [aria-busy=true]'), `${href} görünümü yüklendi`).toHaveCount(0);
        if (href === '/yonetim/sayfa-duzenleyici') { // menüde değil artık (Sayfalar'dan açılır); Tüm İşlemler'den gelirse
            // Sayfa düzenleyici tam ekran açılır (menünün üstünü kaplar); "Panele dön" ile çıkılır.
            await expect(page.locator('[data-testid=builder]')).toBeVisible();
            await page.getByRole('button', { name: 'Panele dön' }).click();
            await expect(page.locator('[data-testid=builder]')).toHaveCount(0);
        } else {
            await expect(page.locator(`aside nav a[href="${href}"][aria-current=page]`).first(), `${href} menüde etkin`).toBeAttached();
        }
    }

    // Menüde olmayan sayfalar Tüm İşlemler'den açılır (sayfa satırları; sekme kısayolları değil).
    await page.goto('/yonetim/tum-islemler');
    await expect(page.locator('[data-op] > a').first()).toBeVisible();
    const menu = new Set(links.keys());
    const others = (await page.locator('[data-op] > a:not(.ml-4)').evaluateAll((anchors) => anchors.map((a) => a.getAttribute('href'))))
        .filter((href, i, all) => all.indexOf(href) === i && !menu.has(href));
    for (const href of ['/yonetim/roller', '/yonetim/guvenlik', '/yonetim/islem-gecmisi']) expect(others).toContain(href);
    // Ana sayfalar menüde ya da (profil menüden çıkardıysa: MENU.hide) Tüm İşlemler'de; açık modülün sayfası da.
    const expected = ['/yonetim/seo', '/yonetim/proje-ayarlari', '/yonetim/sistem-ayarlari'];
    expect([...menu, ...others]).toEqual(expect.arrayContaining(expected));
    // 4e (K85): içerik türleri, Medya ve iş sayfaları app'te; yönetimin menüsünde yok.
    for (const href of ['/yonetim/blog', '/yonetim/medya', '/yonetim/talepler', '/yonetim/gorevler']) expect([...menu], href).not.toContain(href);
    for (const href of others) {
        await page.goto(href);
        await expect(page.locator('[data-testid=forbidden]'), href).toHaveCount(0);
        await expect(page.locator('main [aria-busy=true]'), `${href} görünümü yüklendi`).toHaveCount(0);
    }
    expect(errors()).toEqual([]);
});

test('menü uygulama başlatıcı: noktalı düğme açar, Esc / dışı / sayfa seçimi kapatır, temaya uyar, sürüm üstte', async ({ page }) => {
    const errors = consoleErrors(page);
    const shot = (name) => page.screenshot({ path: `../.e2e/shots/${name}.png` });
    await page.setViewportSize({ width: 1440, height: 900 });
    await login(page);
    const menu = page.getByTestId('launcher');
    const toggle = page.getByTestId('launcher-toggle');
    // sabit yan menü yok: içerik tam genişlik, menü kapalı
    await expect(menu).toBeHidden();
    expect(await page.locator('main').evaluate((el) => el.getBoundingClientRect().left)).toBeLessThan(200);

    // üst bar: başlık ekran okuyucu için (h1); görünen sayfa adı logonun sağında, Genel bakışta yok (gorunum.spec);
    // sağdaki öğeler (kullanıcı menüsü) sağ kenara yaslı
    const title = page.locator('header h1');
    await expect(title).toHaveText('Genel bakış');
    await expect(page.getByTestId('page-title')).toBeHidden();
    await page.setViewportSize({ width: 1920, height: 900 });
    const user = await page.getByRole('button', { name: 'Kullanıcı menüsü' }).boundingBox();
    expect(1920 - (user.x + user.width)).toBeLessThan(40);
    await shot('panel-header-wide');
    await page.setViewportSize({ width: 1440, height: 900 });

    await openMenu(page);
    await expect(menu.getByTestId('panel-version')).toContainText('kodmob panel · v');
    await expect(menu.getByTestId('panel-source')).toHaveCount(0);
    await expect(menu.getByText('Çıkış yap')).toHaveCount(0);
    await expect(menu.getByText('Siteyi aç')).toHaveCount(0);
    // açık tema: menü yüzeyi açık (eski menü temadan bağımsız koyu kalıyordu)
    const light = await menu.evaluate((el) => getComputedStyle(el).backgroundColor);
    await shot('panel-menu-light');
    await page.keyboard.press('Escape');
    await expect(menu).toBeHidden();

    // dışına tıklama kapatır; sayfa seçimi gider ve kapatır
    await toggle.click();
    await expect(menu).toBeVisible();
    await page.mouse.click(1200, 700);
    await expect(menu).toBeHidden();
    await openMenu(page);
    // menüdeki ilk sayfa (profil menüyü sadeleştirebilir: MENU.hide)
    await menu.locator('a[data-nav]:not([data-nav=builder])').first().click();
    await expect(menu).toBeHidden();
    await expect.poll(() => new URL(page.url()).pathname).not.toBe('/yonetim/');

    await page.emulateMedia({ colorScheme: 'dark' });
    await openMenu(page);
    expect(await menu.evaluate((el) => getComputedStyle(el).backgroundColor)).not.toBe(light);
    await shot('panel-menu-dark');
    await page.keyboard.press('Escape');

    // telefon: alt çubuktaki Menü de açar; kart ekrana sığar
    await page.emulateMedia({ colorScheme: 'light' });
    await page.setViewportSize({ width: 390, height: 844 });
    await page.getByRole('navigation', { name: 'Alt menü' }).getByRole('button', { name: 'Menü' }).click();
    await expect(menu).toBeVisible();
    const box = await menu.boundingBox();
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(390);
    await shot('panel-menu-mobile');
    expect(errors()).toEqual([]);
});

test('derin adresler yeniden yüklemede açılır; bilinmeyen adres "Sayfa bulunamadı"', async ({ page, request }) => {
    const errors = consoleErrors(page);
    const blog = ((await (await apiClient(request)).get('/me')).json?.modules || []).includes('blog');
    await login(page);
    for (const [url, expected, marker] of [
        ['/yonetim/sistem-ayarlari/e-posta', 'Sistem Ayarları', '[data-testid=mail]'],
        ['/yonetim/ayarlar/arka-plan', 'Sistem Ayarları', '[data-testid=jobs]'],
        ['/yonetim/proje-ayarlari', 'Proje Ayarları', '[data-testid=project-settings]'],
        ['/yonetim/sistem-ayarlari/yedekleme', 'Sistem Ayarları', '[data-testid=backup]'],
        ['/yonetim/coklu-dil/liste', 'Sayfalar ve Diller', '[data-testid=language-list]'],
        ['/yonetim/seo/404', 'SEO', '[data-testid=seo-links]'],
    ]) {
        await page.goto(url);
        await expect(title(page), url).toHaveText(expected);
        await expect(page.locator(marker).first(), url).toBeVisible();
    }
    // Yönetimden kalkan sayfanın eski adresi app'teki karşılığına (4e, K85).
    if (blog) {
        await page.goto('/yonetim/blog/yeni');
        await expect(page).toHaveURL(/\/app\/olustur\/blog$/);
        await expect(page.locator('.pn-editor').first()).toBeVisible();
    }
    await page.goto('/yonetim/olmayan-bir-sayfa');
    await expect(title(page)).toHaveText('Sayfa bulunamadı');
    expect(errors()).toEqual([]);
});

test('boştaki panel sunucuyu yormaz: aynı istek tekrarlanmaz, rozetler döngüye girmez', async ({ page }) => {
    // Alpine $watch değeri karşılaştırmaz: rozet listesi her yenilenişte yeniden atanınca rozetler sonsuz döngüde
    // çekiliyordu (boşta saniyede ~6 istek). Nabız izleyicileri whenChanged ile sarılı (src/panel/pulse.js).
    const calls = {};
    page.on('request', (req) => {
        const url = new URL(req.url());
        if (url.pathname.startsWith('/api/')) calls[url.pathname] = (calls[url.pathname] || 0) + 1;
    });
    await login(page);
    await expect(page.locator('main [aria-busy=true]')).toHaveCount(0);
    await page.waitForTimeout(1500);
    for (const path of ['/api/v1/me', '/api/v1/me/badges', '/api/v1/notifications']) {
        expect(calls[path] || 0, `${path} açılışta bir kez`).toBeLessThanOrEqual(1);
    }
    for (const key of Object.keys(calls)) delete calls[key];
    await page.waitForTimeout(5000);
    expect(calls, 'boşta 5 sn: API isteği yok (nabız statik dosyadan)').toEqual({});
});

test('kabuk görünüm modüllerini taşımaz (kod bölme)', async ({ request }) => {
    const html = await (await request.get('/yonetim/')).text();
    expect(html, 'düzenleyici ve tablo ilk açılışta inmez').not.toMatch(/richtext-|\/grid-[\w-]+\.js/);
    const entry = html.match(/src="(\/assets\/js\/panel-[^"]+\.js)"/)?.[1];
    expect(entry).toBeTruthy();
    const size = (await (await request.get(entry)).body()).length;
    expect(size, 'panel giriş dosyası').toBeLessThan(60_000);
});
