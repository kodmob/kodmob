/**
 * Birlikte çalışma (docs/birlikte-calisma-raporu.md):
 * - Çakışma koruması (çekirdek, her kurulumda): aynı yazıyı iki pencerede açıp ikisi de kaydedince ikincisi durur,
 *   pencere kimin kaydettiğini söyler; "Vazgeç" formu bırakır, "Yine de kaydet" üstüne yazar.
 * - Kim burada (Kodmob paketi `collab`, isteğe bağlı): aynı yazıyı açan iki kişi üst barda birbirini görür, birinin
 *   odaklandığı alan ötekinde işaretlenir.
 */
import { test, expect } from '@playwright/test';
import { apiClient, login, requires, saveEditor, stamp } from '../helpers.js';

const dialog = (page) => page.getByRole('alertdialog');

async function newPost(page, title) {
    await page.goto('/yonetim/blog/yeni');
    await page.fill('#f-s-title', title);
    await saveEditor(page);
    await expect(page).not.toHaveURL(/\/yeni$/);
    return page.url();
}

test('çakışma: ikinci kayıt durur; vazgeç formu bırakır, yine de kaydet üstüne yazar', async ({ browser, request }) => {
    await requires(request, { modules: ['blog'] });
    const s = stamp();
    const [a, b] = [await browser.newContext(), await browser.newContext()];
    const [pa, pb] = [await a.newPage(), await b.newPage()];
    try {
        await login(pa);
        const url = await newPost(pa, `E2E çakışma ${s}`);
        await login(pb);
        await pb.goto(url);
        await expect(pb.locator('#f-s-title')).toHaveValue(`E2E çakışma ${s}`);

        // İkinci pencere önce kaydeder (sürüm saniye duyarlı: aynı saniyede iki kayıt ayırt edilmez).
        await pb.waitForTimeout(1100);
        await pb.fill('#f-s-title', `B ${s}`);
        await saveEditor(pb);

        // Birinci pencere eski sürümle kaydetmeye çalışır: durur, kim olduğu yazar (aynı hesap: "Siz").
        await pa.fill('#f-s-title', `A ${s}`);
        await pa.keyboard.press('Control+s');
        await expect(dialog(pa)).toBeVisible();
        await expect(dialog(pa)).toContainText('Bu kayıt siz açtıktan sonra değişti');
        await expect(dialog(pa)).toContainText('Siz (başka bir sekmede');
        await dialog(pa).getByRole('button', { name: 'Vazgeç' }).click();
        await expect(pa.locator('#f-s-title')).toHaveValue(`A ${s}`);

        // Bilerek üstüne yazma.
        await pa.keyboard.press('Control+s');
        await dialog(pa).getByRole('button', { name: 'Yine de kaydet' }).click();
        await expect(dialog(pa)).toBeHidden();
        await pb.reload();
        await expect(pb.locator('#f-s-title')).toHaveValue(`A ${s}`, { timeout: 15000 });
    } finally {
        await a.close();
        await b.close();
    }
});

test('kim burada: aynı yazıyı açan iki kişi birbirini görür, odaklanılan alan işaretlenir', async ({ browser, request }) => {
    test.setTimeout(120000);
    await requires(request, { modules: ['blog'], packages: ['collab'] });
    const api = await apiClient(request);
    const s = stamp();
    const username = `ortak${s}`.slice(0, 30);
    const pass = `Ortak-${s}-Sifre9`;
    // Paket kurulu (requires); açık değilse açılır.
    const enabled = await api.put('/system/tools/collab', { enabled: true });
    expect(enabled.status, JSON.stringify(enabled.json)).toBe(200);
    const user = await api.post('/users', { username, email: `${username}@example.com`, display_name: 'Ortak Personel', role: 'editor', password: pass });
    expect(user.status, JSON.stringify(user.json)).toBe(201);

    const [a, b] = [await browser.newContext(), await browser.newContext()];
    const [pa, pb] = [await a.newPage(), await b.newPage()];
    try {
        await login(pa);
        const url = await newPost(pa, `E2E birlikte ${s}`);
        await expect(pa.getByTestId('collab-bar')).toBeHidden();

        await pb.goto('/yonetim/');
        await pb.fill('#login-user', username);
        await pb.fill('#login-pass', pass);
        await pb.click('button[type=submit]');
        await expect(pb.getByTestId('launcher-toggle')).toBeVisible({ timeout: 20000 });
        await pb.goto(url);

        // İkinci kişi odaya girince nabız yalnız olanı uyarır: ikisi de birbirini görür (yalnızken 30 sn beklenmez).
        await expect(pa.getByTestId('collab-avatar')).toHaveAttribute('title', /Ortak Personel/, { timeout: 25000 });
        await expect(pb.getByTestId('collab-avatar')).toHaveCount(1, { timeout: 15000 });

        // Odaklanılan alan ötekinde işaretlenir (birlikteyken kısa aralıkla).
        await pb.locator('#f-s-title').focus();
        await expect(pa.locator('.collab-field[data-collab="Ortak Personel"]')).toBeVisible({ timeout: 20000 });

        // Sayfadan çıkan odadan düşer.
        await pb.goto('/yonetim/');
        await expect(pa.getByTestId('collab-bar')).toBeHidden({ timeout: 25000 });
    } finally {
        await a.close();
        await b.close();
        await api.del(`/users/${user.json.id}`);
        // Profilde yok: kapalı başlamıştı, kapalı bırakılır.
        await api.put('/system/tools/collab', { enabled: false });
    }
});
