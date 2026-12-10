/**
 * Masaüstü uygulamasının uçtan uca denemesi (gerçek Electron penceresi, Playwright `_electron`): ilk kurulum sihirbazı →
 * panel yöneticiyle açık gelir (Geliştirici rolü varsa çekirdek sayfaları yok) → kapanışta yedek → yeniden açılışta
 * doğrudan panel. Projeye özgü adımlar: profilin desktop/test.mjs'i `export default async ({ pencere, adim, shot }) => …`.
 * Veri geçici klasörde (gerçek kullanıcı verisine dokunmaz).
 *
 *   node desktop/build.mjs --hazirla && node desktop/test.mjs      (görüntüler desktop/.cache/test-*.png)
 *   node desktop/build.mjs && node desktop/test.mjs --paket        paketlenmiş programla
 */
import assert from 'node:assert/strict';
import crypto from 'node:crypto';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const { _electron } = await import(pathToFileURL(path.join(HERE, '..', 'kodmob-frontend', 'node_modules', '@playwright', 'test', 'index.mjs')).href);
const VERI = fs.mkdtempSync(path.join(os.tmpdir(), 'km-masaustu-'));
const shot = (sayfa, ad) => sayfa.screenshot({ path: path.join(HERE, '.cache', `test-${ad}.png`) });
const adim = (m) => console.log(`[masaüstü test] ${m}`);

const env = { ...process.env, KM_VERI: VERI };
delete env.ELECTRON_RUN_AS_NODE; // VS Code terminali Electron'u Node kipinde çalıştırır

async function ac() {
    // --paket: paketlenmiş program (dist/win-unpacked); yoksa geliştirme kopyası.
    const paket = process.argv.includes('--paket');
    const exe = paket ? fs.readdirSync(path.join(HERE, 'dist', 'win-unpacked')).find((f) => f.endsWith('.exe') && !/uninst/i.test(f)) : null;
    const uyg = await _electron.launch(paket
        ? { executablePath: path.join(HERE, 'dist', 'win-unpacked', exe), env, timeout: 60_000 }
        : { executablePath: path.join(HERE, 'node_modules', 'electron', 'dist', 'electron.exe'), args: [HERE], env, timeout: 60_000 });
    const pencere = await uyg.firstWindow();
    return { uyg, pencere };
}

async function bekle(kosul, mesaj, sure = 90_000) {
    const son = Date.now() + sure;
    while (Date.now() < son) {
        if (await kosul()) return;
        await new Promise((r) => setTimeout(r, 300));
    }
    throw new Error(`zaman aşımı: ${mesaj}`);
}

fs.mkdirSync(path.join(HERE, '.cache'), { recursive: true });
try {
    // 1. İlk açılış: kurulum sihirbazı.
    let { uyg, pencere } = await ac();
    await bekle(() => pencere.url().includes('kurulum.html'), 'kurulum sihirbazı');
    adim('kurulum sihirbazı açıldı');
    const sifre = `Deneme-${crypto.randomBytes(4).toString('hex')}-26`;
    await pencere.fill('#isletme', 'Deneme İşletmesi');
    await pencere.fill('#ad', 'Deneme Yönetici');
    await pencere.fill('#kullanici', 'deneme');
    await pencere.fill('#sifre', sifre);
    const ikiHesap = await pencere.locator('#gelistiriciAlani').isVisible();
    if (ikiHesap) await pencere.fill('#gelistiriciSifre', `Gel-${sifre}`);
    await shot(pencere, 'kurulum');
    await pencere.click('#kaydet');

    // 2. Panel yöneticiyle açık; Geliştirici rolü varsa çekirdek sayfaları menüde yok.
    await bekle(() => /\/(yonetim|manage)\//.test(pencere.url()), 'panel');
    // Menü (başlatıcı) kapalı gelebilir (tanıtım turu yoksa): düğmeyle açılır.
    const dugme = pencere.locator('[data-testid=launcher-toggle]').first();
    await dugme.waitFor({ timeout: 60_000 });
    const menu = pencere.locator('aside nav').filter({ visible: true }).first();
    if (!(await menu.isVisible())) await dugme.click();
    await menu.waitFor({ timeout: 15_000 });
    await bekle(async () => (await menu.innerText()).trim().length > 0, 'panel menüsü');
    if (ikiHesap) {
        assert.ok(!(await menu.innerText()).includes('Sistem Ayarları'), "Yönetici Sistem Ayarları'nı görmemeli");
        adim('panel açık (Yönetici), çekirdek sayfaları yok');
    } else adim('panel açık (yönetici)');
    await shot(pencere, 'panel');

    // 3. Projenin kendi adımları (varsa).
    const { PROFILE_DIR } = await import(pathToFileURL(path.join(HERE, '..', 'kodmob-frontend', 'profile.js')).href);
    const projeTesti = path.join(PROFILE_DIR, 'desktop', 'test.mjs');
    if (fs.existsSync(projeTesti)) {
        await (await import(pathToFileURL(projeTesti).href)).default({ pencere, adim, shot, assert });
        adim('projenin adımları geçti');
    }

    // 4. Kapanış: yedek alınır.
    await uyg.close();
    const yedekler = fs.readdirSync(path.join(VERI, 'yedekler')).filter((f) => f.endsWith('.sqlite'));
    assert.ok(yedekler.length >= 1, 'kapanışta yedek alınmalı');
    adim(`kapanış yedeği: ${yedekler.join(', ')}`);

    // 5. Yeniden açılış: sihirbaz yok, panel (oturum sürer).
    ({ uyg, pencere } = await ac());
    await bekle(() => /\/(yonetim|manage)\//.test(pencere.url()), 'ikinci açılışta panel');
    // Oturum açık: başlatıcı düğmesi yalnızca girişli panelde; menü kapalı gelir (2. adımdaki gibi düğmeyle açılır).
    const dugme2 = pencere.locator('[data-testid=launcher-toggle]').first();
    await dugme2.waitFor({ timeout: 60_000 });
    const menu2 = pencere.locator('aside nav').filter({ visible: true }).first();
    if (!(await menu2.isVisible())) await dugme2.click();
    await menu2.waitFor({ timeout: 15_000 });
    await shot(pencere, 'ikinci-acilis');
    adim('ikinci açılış: doğrudan panel, oturum açık');
    await uyg.close();
    console.log('[masaüstü test] GEÇTİ');
} finally {
    // Electron kapanırken bazı dosyaları kısa süre kilitli tutar (Windows EBUSY): temizlik testi düşürmesin.
    try { fs.rmSync(VERI, { recursive: true, force: true, maxRetries: 5, retryDelay: 500 }); } catch (e) { console.warn(`[masaüstü test] geçici veri silinemedi: ${e.message}`); }
}
