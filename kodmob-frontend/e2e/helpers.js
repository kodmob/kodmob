/**
 * Senaryoların ortak yardımcıları: panele giriş, API istemcisi (durum hazırlamak için), konsol
 * hatası toplayıcı, onay penceresi ve kayıt kısayolları. Her senaryo kendi verisini API ile kurar.
 */
import { execFileSync } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { expect, test } from '@playwright/test';
import { API, DB, PHP } from './env.js';

/** TOTP kodu (RFC 6238; kodmob-core TwoFactor ile aynı): `offset` adım ileri/geri. */
export function totp(secret, offset = 0) {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    const bits = secret.replace(/[^A-Z2-7]/gi, '').toUpperCase().split('').map((c) => alphabet.indexOf(c).toString(2).padStart(5, '0')).join('');
    const key = Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)));
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000) + offset));
    const hash = crypto.createHmac('sha1', key).update(counter).digest();
    const at = hash[19] & 0x0f;
    return String((hash.readUInt32BE(at) & 0x7fffffff) % 1_000_000).padStart(6, '0');
}

export const USER = 'e2e';
export const password = () => process.env.E2E_PASSWORD;

/** Benzersiz ek (aynı çalıştırmadaki kayıtlar çakışmasın). */
export const stamp = () => `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 5)}`;

/** Yönetime giriş: oturumsuz yönetim sitenin giriş sayfasına (`/giris/?next=/yonetim/`) gider, girişten sonra geri döner (6.0). */
export async function login(page) {
    await page.goto('/yonetim/');
    await page.fill('#login-user', USER);
    await page.fill('#login-pass', password());
    await page.click('button[type=submit]');
    // İki aşama ayrı beklenir, düşerse hangisi olduğu yazar. Yerel PHP sunucusu tek iş parçacıklı: panelin açılış
    // istekleri sırayla yanıtlanır, yavaş makinede kabuk 20 sn'yi aşabiliyordu; süre senaryonun süresinden (90 sn) pay.
    await expect(page, 'giriş sayfasından yönetime dönülmedi').toHaveURL((url) => url.pathname.startsWith('/yonetim/'), { timeout: 45000 });
    // Kabuk çizildi, menü kuruldu (Genel bakış her yöneticide); senaryolar sitenin profiline bağlı değil.
    await expect(page.getByTestId('launcher-toggle'), 'yönetim kabuğu açılmadı').toBeVisible({ timeout: 45000 });
    await expect(section(page, 'overview')).toBeAttached();
}

/** Uygulama başlatıcıyı (menü; üst barda noktalı düğme) açar; açıksa dokunmaz. */
export async function openMenu(page) {
    // durum düğmeden (kapanış animasyonunda kart bir an görünür kalır). Sayfa açılışındaki yönlendirme menüyü kapatır
    // (app.js apply): tık ona denk gelirse yeniden dene.
    const toggle = page.getByTestId('launcher-toggle');
    await expect(async () => {
        if ((await toggle.getAttribute('aria-expanded')) !== 'true') await toggle.click();
        await expect(toggle).toHaveAttribute('aria-expanded', 'true', { timeout: 2000 });
    }).toPass({ timeout: 15000 });
    await expect(page.getByTestId('launcher')).toBeVisible();
}

/** Menünün bölümü (src/panel/meta.js SECTIONS: overview, content, inbox, growth, settings); tıklamadan önce `openMenu`. */
export const section = (page, key) => page.locator(`aside nav a[data-section="${key}"]`).first();

/**
 * Başlatıcı menüdeki sayfa döşemesi (`_nav.njk` `.pn-app`). Menü kapalıyken DOM'da ama görünmez (`toBeAttached`);
 * görünür olması için önce `openMenu`. (Bölüm sekme şeridi 4.4'ten beri varsayılan kapalı: profilin MENU.tabs.)
 */
export const tabLink = (page, href) => page.locator(`aside nav a.pn-app[href="${href}"]`);

/** Sayfaya menüden gider: başlatıcıyı açar, sayfanın döşemesine tıklar (`key`: bölüm, hata iletisi için). */
export async function openFromMenu(page, key, href) {
    // Az önce yapılan iş sayfayı yenileyebilir (ör. araç kurulunca panel yeniden yüklenir) ve yenileme menüyü kapatır:
    // menü açılıp döşemeye tıklanamazsa yeniden açılır.
    const here = () => new URL(page.url()).pathname === href;
    await expect(async () => {
        if (here()) return;
        await openMenu(page);
        await tabLink(page, href).first().click({ timeout: 3000 });
    }).toPass({ timeout: 30000 });
    await expect.poll(here, { message: `${key} › ${href}` }).toBeTruthy();
}

/** API istemcisi: `{ status, json }` döner. */
export async function apiClient(request) {
    const auth = await request.post('/api/v1/auth/token', { data: { username: USER, password: password() } });
    expect(auth.ok(), 'API oturumu').toBeTruthy();
    const { token } = await auth.json();
    const call = async (method, url, body, extra = {}) => {
        const res = await request.fetch(`/api/v1${url}`, { method, headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' }, data: body, ...extra });
        return { status: res.status(), json: await res.json().catch(() => null) };
    };
    return {
        get: (url) => call('GET', url),
        post: (url, body) => call('POST', url, body),
        put: (url, body) => call('PUT', url, body),
        del: (url) => call('DELETE', url),
        upload: (url, multipart) => call('POST', url, undefined, { multipart }),
    };
}

/** Bu çalıştırmada kurulu paketlerin anahtarları (run.mjs `E2E_PACKAGES`; Playwright doğrudan çalıştıysa kodmob-core/extensions). */
export function installedPackages() {
    if (process.env.E2E_PACKAGES !== undefined) return process.env.E2E_PACKAGES.split(',').filter(Boolean);
    const dir = path.join(API, 'extensions');
    return fs.existsSync(dir) ? fs.readdirSync(dir).filter((name) => fs.existsSync(path.join(dir, name, 'kodmob-tool.json'))) : [];
}

/**
 * Senaryonun istediği içerik türü ya da modül bu derlemede yoksa senaryo atlanır (nedeniyle raporda görünür): ör.
 * başlangıç profilinde portföy türü (`projects`) ve SMS yok. Senaryolar sitenin profiline bağlı değil; profil ne
 * veriyorsa onu sınar. `packages`: kurulu olması gereken paketler (açık olması gerekmez; senaryo kendisi açıp
 * kapatabilir): açık depoda Kodmob'un paketleri yok (Keşfet'ten kurulur), senaryosu atlanır.
 */
export async function requires(request, { types = [], modules = [], packages = [] } = {}) {
    const missing = packages.filter((p) => !installedPackages().includes(p)).map((p) => `${p} paketi`);
    test.skip(missing.length > 0, `kurulu değil: ${missing.join(', ')}`);
    const api = await apiClient(request);
    const have = (await api.get('/me')).json?.modules || [];
    missing.push(...modules.filter((m) => !have.includes(m)));
    for (const type of types) if ((await api.get(`/admin/content/${type}?per_page=1`)).status === 404) missing.push(`${type} türü`);
    test.skip(missing.length > 0, `bu derlemede yok: ${missing.join(', ')}`);
}

/** Yalnızca Türkçe yayında bir proje. */
export async function createProject(api, { title, slug, summary = '', status = 'publish' }) {
    const res = await api.post('/admin/content/projects', { status, locales: { tr: { status } }, i18n: { tr: { title, slug, summary } } });
    expect(res.status, `proje oluşturuldu: ${title}`).toBe(201);
    return res.json;
}

/**
 * Konsol hataları ve yakalanmamış istisnalar. Beklenen HTTP hataları (404 sayfası, 410, alan
 * hatası) sayılmaz. Senaryonun sonunda `expect(errors()).toEqual([])`.
 *
 * Sayfalar arası geçişi (View Transitions) Chrome yarıda bırakınca sayfaya yakalanmamış hata yazar
 * ("Transition was aborted because of invalid state"); sayfa yine açılır. Nedeni açık (docs/dikkat.md
 * "Site ve SEO"); bağlantıya tıklayarak gezen senaryo bunun için düşmesin.
 */
const TRANSITION_ABORTED = /^Transition was aborted because of invalid state/;

export function consoleErrors(page, ignore = /status of (401|404|410|422|429)/) {
    const list = [];
    page.on('pageerror', (error) => {
        if (!TRANSITION_ABORTED.test(error.message)) list.push(`${error.message}`);
    });
    page.on('console', (message) => {
        if (message.type() === 'error' && !ignore.test(message.text())) list.push(message.text());
    });
    return () => list;
}

/** Açık onay penceresini onaylar (ui/confirm). */
export async function confirmYes(page) {
    await page.waitForFunction(() => window.Alpine.store('confirm').open, null, { timeout: 5000 });
    await page.evaluate(() => window.Alpine.store('confirm').answer(true));
}

/**
 * dfGrid'de satır (masaüstü tablosu): `root` tablonun kabı (ör. `[data-testid=tools-installed]`); `search` verilirse
 * önce aranır (satır başka sayfada kalmasın).
 */
export async function gridRow(page, root, key, search = null) {
    if (search !== null) await page.locator(`${root} input[type=search]`).fill(search);
    return page.locator(`${root} tr[data-key="${key}"]`);
}

/** Satır işlemi: satırdaki düğme ya da "⋮" menüsündeki öğe (`data-action`). */
export async function rowAction(row, action) {
    // Tablo yüklenmeden sayılırsa satırda düğme yok sanılır.
    await expect(row).toBeVisible();
    const inline = row.locator(`td button[data-action="${action}"]:not([role=menuitem])`);
    if (await inline.count()) return inline.click();
    await row.getByRole('button', { name: 'Diğer işlemler' }).click();
    return row.locator(`[role=menuitem][data-action="${action}"]`).click();
}

/**
 * App'in kişisi (6.0): yönetimin kişi ekleme adresiyle Üye rolünde açılır, e-postası doğrulanmış (yalnızca .e2e
 * veritabanında, doğrudan). Döner: { username, email, pass }; app'e giriş `appSignIn`.
 */
export async function appUser(api, name, role = 'member') {
    const s = stamp();
    const username = `${name.toLowerCase().replace(/[^a-z]/g, '')}${s}`.slice(0, 30);
    const email = `${username}@example.com`;
    const pass = `App-${s}-Sifre9`;
    const res = await api.post('/users', { username, email, display_name: name, role, password: pass });
    expect(res.status, JSON.stringify(res.json)).toBe(201);
    const code = `$p = new PDO('sqlite:' . getenv('E2E_DB')); $s = $p->prepare("update users set email_verified_at = datetime('now') where username = ?"); $s->execute([getenv('E2E_USER')]);`;
    execFileSync(PHP, ['-r', code], { env: { ...process.env, E2E_DB: DB, E2E_USER: username } });
    return { username, email, pass };
}

/** `appUser`'ın kişisi app'e girer (sitenin giriş sayfasından); app'in Genel bakışında biter. */
export async function appSignIn(page, who) {
    await page.goto('/app/');
    await page.fill('#login-user', who.username);
    await page.fill('#login-pass', who.pass);
    await page.click('button[type=submit]');
    await expect(page, 'giriş sayfasından app\'e dönülmedi').toHaveURL(/\/app\/$/, { timeout: 45000 });
}

/**
 * Kişiye bildirim (yalnızca .e2e veritabanında, doğrudan): `surface` app (kişisel) ya da manage (sistem; K56). Zili
 * yenileyen nabza dokunmaz: sayfa açılırken ya da zil açılınca görünür.
 */
export function notify(username, { surface = 'app', title, type = 'e2e.note' }) {
    const code = `$p = new PDO('sqlite:' . getenv('E2E_DB')); $u = $p->prepare('select id from users where username = ?'); $u->execute([getenv('E2E_USER')]); $s = $p->prepare("insert into notifications (user_id, surface, type, tone, title, is_read, created_at) values (?, ?, ?, 'primary', ?, 0, datetime('now'))"); $s->execute([$u->fetchColumn(), getenv('E2E_SURFACE'), getenv('E2E_TYPE'), getenv('E2E_TITLE')]);`;
    execFileSync(PHP, ['-r', code], { env: { ...process.env, E2E_DB: DB, E2E_USER: username, E2E_SURFACE: surface, E2E_TYPE: type, E2E_TITLE: title } });
}

/** Düzenleyicide Ctrl+S; kayıt isteği bitene kadar bekler. */
export async function saveEditor(page) {
    // İçerik uçları 6.0'da /v1/content/… (yönetimin /v1/admin/content/… takma adı 4e'ye dek; K68).
    const done = page.waitForResponse((r) => /\/v1\/(admin\/)?content\/(projects|posts)/.test(r.url()) && ['POST', 'PUT'].includes(r.request().method()), { timeout: 20000 });
    await page.waitForTimeout(150);
    await page.keyboard.press('Control+s');
    await done;
    await page.waitForTimeout(500);
}

/** Yönlendirmeyi izlemeden durum kodu (ve Location). */
export async function statusOf(request, url) {
    const res = await request.get(url, { maxRedirects: 0 });
    return { status: res.status(), location: res.headers().location || null };
}
