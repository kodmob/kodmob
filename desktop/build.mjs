/**
 * Masaüstü kurulum dosyası (Windows, NSIS): kök dizinde `node desktop/build.mjs` (docs/masaustu-raporu.md).
 *
 *   node desktop/build.mjs                 canlı paket (npm run release --no-content) + PHP + Electron → desktop/dist/<Ad>-Kurulum-<sürüm>.exe
 *   node desktop/build.mjs --prepare       yalnızca desktop/build/ (PHP + uygulama) ve lib/; `npm start` ile denenir
 *   node desktop/build.mjs --paketi-kullan release/ yeniden üretilmez (önceki paket)
 *
 * Ayarlar profilin site.config.js `desktop`'undan: { name, appId, port, icon }. Sürüm kodmob-frontend/package.json.
 * PHP windows.php.net'ten (8.4, NTS x64; sha256 denetlenir, desktop/.cache'te saklanır). Projenin kancası profilin
 * desktop/proje.mjs'i (varsa) uygulamaya proje.mjs olarak girer.
 */
import { execSync } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(HERE, '..');
const TV = path.join(ROOT, 'kodmob-frontend');
const RELEASE = path.join(ROOT, 'release');
const BUILD = path.join(HERE, 'build');
const CACHE = path.join(HERE, '.cache');
const args = new Set(process.argv.slice(2));
const log = (m) => console.log(`[masaüstü] ${m}`);
const fail = (m) => {
    console.error(`[masaüstü] DURDURULDU: ${m}`);
    process.exit(1);
};
const MAMP_PHP = 'C:/MAMP/bin/php/php8.4.1/php.exe';
const PHP = process.env.KM_PHP || (fs.existsSync(MAMP_PHP) ? MAMP_PHP : 'php');

// ------------------------------------------------------------------ projenin ayarı
const { PROFILE_DIR } = await import(pathToFileURL(path.join(TV, 'profile.js')).href);
const { SITE } = await import(pathToFileURL(path.join(PROFILE_DIR, 'site.config.js')).href);
const masaustu = SITE.desktop;
if (!masaustu?.name || !masaustu?.appId) fail('Profilin site.config.js\'inde desktop: { name, appId } yok.');
const version = JSON.parse(fs.readFileSync(path.join(TV, 'package.json'), 'utf-8')).version;
const slug = masaustu.appId.split('.').pop().replace(/[^a-z0-9-]/gi, '').toLowerCase() || 'kodmob';
log(`${masaustu.name} ${version} (${masaustu.appId})`);

// ------------------------------------------------------------------ canlı paket (ön yüz + Laravel, içeriksiz)
if (!args.has('--paketi-kullan') || !fs.existsSync(path.join(RELEASE, 'kodmob-core', 'artisan'))) {
    log('npm run release -- --no-content …');
    execSync('npm run release -- --no-content', { cwd: TV, stdio: 'inherit', env: { ...process.env, KM_PHP: PHP } });
}
for (const f of ['kodmob-core/artisan', 'kodmob-core/vendor/autoload.php', 'public_html/api/index.php']) {
    if (!fs.existsSync(path.join(RELEASE, f))) fail(`release/${f} yok; canlı paket eksik.`);
}
// Yönetim (6.0): klasörü sitenin varsayılan dilinden, yonetim/ ya da manage/.
if (!['yonetim', 'manage'].some((d) => fs.existsSync(path.join(RELEASE, 'public_html', d, 'index.html')))) fail('release/public_html/yonetim (ya da manage)/index.html yok; canlı paket eksik.');

// ------------------------------------------------------------------ PHP (taşınabilir, NTS x64)
async function phpIndir() {
    const hedef = path.join(BUILD, 'php');
    if (fs.existsSync(path.join(hedef, 'php.exe')) && !args.has('--php-yenile')) return hedef;
    fs.mkdirSync(CACHE, { recursive: true });
    const surumler = await (await fetch('https://windows.php.net/downloads/releases/releases.json')).json();
    const sec = surumler['8.4']?.['nts-vs17-x64']?.zip;
    if (!sec?.path || !sec?.sha256) fail('windows.php.net: PHP 8.4 NTS x64 bulunamadı.');
    const zip = path.join(CACHE, sec.path);
    if (!fs.existsSync(zip)) {
        log(`PHP indiriliyor: ${sec.path}`);
        const res = await fetch(`https://windows.php.net/downloads/releases/${sec.path}`);
        if (!res.ok) fail(`PHP indirilemedi (${res.status}).`);
        fs.writeFileSync(zip, Buffer.from(await res.arrayBuffer()));
    }
    const ozet = crypto.createHash('sha256').update(fs.readFileSync(zip)).digest('hex');
    if (ozet !== sec.sha256) {
        fs.rmSync(zip);
        fail(`PHP özeti tutmuyor (${ozet} ≠ ${sec.sha256}); dosya silindi, yeniden deneyin.`);
    }
    fs.rmSync(hedef, { recursive: true, force: true });
    fs.mkdirSync(hedef, { recursive: true });
    // Windows'un tar'ı (bsdtar) zip açar; Git Bash'in GNU tar'ı açmaz.
    const tar = process.platform === 'win32' && fs.existsSync('C:/Windows/System32/tar.exe') ? '"C:/Windows/System32/tar.exe"' : 'tar';
    execSync(`${tar} -xf "${zip}" -C "${hedef}"`, { stdio: 'inherit' });
    log(`PHP ${surumler['8.4'].version} → build/php (sha256 doğrulandı)`);
    return hedef;
}

// ------------------------------------------------------------------ uygulama (kodmob-core + public_html)
function kopyala(kaynak, hedef) {
    fs.rmSync(hedef, { recursive: true, force: true });
    fs.cpSync(kaynak, hedef, { recursive: true, dereference: true });
}

async function prepare() {
    await phpIndir();
    const app = path.join(BUILD, 'app');
    log('uygulama → build/app');
    kopyala(path.join(RELEASE, 'kodmob-core'), path.join(app, 'kodmob-core'));
    kopyala(path.join(RELEASE, 'public_html'), path.join(app, 'public_html'));
    // Canlı pakette olmayan: PHP'nin yerleşik sunucusunun yönlendiricisi.
    fs.mkdirSync(path.join(app, 'kodmob-core', 'dev'), { recursive: true });
    fs.copyFileSync(path.join(ROOT, 'kodmob-core', 'dev', 'router.php'), path.join(app, 'kodmob-core', 'dev', 'router.php'));
    // Veri pakete girmez (veri %APPDATA%'da): yerel ayar, veritabanı, depolama.
    for (const f of ['.env', 'database/database.sqlite']) fs.rmSync(path.join(app, 'kodmob-core', f), { force: true });

    fs.mkdirSync(path.join(HERE, 'lib'), { recursive: true });
    fs.copyFileSync(path.join(TV, 'scripts', 'php-pool.mjs'), path.join(HERE, 'lib', 'php-pool.mjs'));
    fs.writeFileSync(path.join(HERE, 'masaustu.json'), `${JSON.stringify({ name: masaustu.name, appId: masaustu.appId, port: masaustu.port || 8765, version }, null, 2)}\n`);
    const kanca = path.join(PROFILE_DIR, 'desktop', 'proje.mjs');
    fs.rmSync(path.join(HERE, 'proje.mjs'), { force: true });
    if (fs.existsSync(kanca)) fs.copyFileSync(kanca, path.join(HERE, 'proje.mjs'));
    await simge();
}

/** Simge: profilin PNG'si ya da SVG'si (SVG Chrome'da 512 px PNG'ye çevrilir; Playwright kodmob-frontend'de). */
async function simge() {
    const kaynak = path.join(PROFILE_DIR, masaustu.icon || 'desktop/icon.svg');
    const hedef = path.join(HERE, 'icon.png');
    if (!fs.existsSync(kaynak)) return log('simge yok: Electron\'un simgesi kullanılır');
    if (kaynak.endsWith('.png')) return fs.copyFileSync(kaynak, hedef);
    const { chromium } = await import(pathToFileURL(path.join(TV, 'node_modules', '@playwright', 'test', 'index.mjs')).href);
    const tarayici = await chromium.launch({ channel: process.env.E2E_CHANNEL ?? 'chrome' });
    const sayfa = await tarayici.newPage({ viewport: { width: 512, height: 512 } });
    await sayfa.setContent(`<html><body style="margin:0;background:transparent">${fs.readFileSync(kaynak, 'utf-8').replace('<svg ', '<svg width="512" height="512" ')}</body></html>`);
    await sayfa.screenshot({ path: hedef, omitBackground: true, clip: { x: 0, y: 0, width: 512, height: 512 } });
    await tarayici.close();
    log('simge → icon.png (512 px)');
}

await prepare();
if (args.has('--prepare')) {
    log('hazır: cd desktop && npm start');
    process.exit(0);
}

// ------------------------------------------------------------------ Electron kurulum dosyası
if (!fs.existsSync(path.join(HERE, 'node_modules', 'electron-builder'))) {
    log('npm install (Electron, electron-builder) …');
    execSync('npm install --no-audit --no-fund', { cwd: HERE, stdio: 'inherit' });
}
const { build, Platform, Arch } = await import(pathToFileURL(path.join(HERE, 'node_modules', 'electron-builder', 'out', 'index.js')).href);
log('electron-builder (NSIS) …');
const cikti = await build({
    targets: Platform.WINDOWS.createTarget(['nsis'], Arch.x64),
    projectDir: HERE,
    config: {
        appId: masaustu.appId,
        productName: masaustu.name,
        copyright: `© ${new Date().getFullYear()} ${masaustu.name}`,
        directories: { output: 'dist' },
        extraMetadata: { name: slug, version, main: 'main.mjs' },
        files: ['main.mjs', 'preload.cjs', 'acilis.html', 'acilis.js', 'kurulum.html', 'kurulum.js', 'ortak.css', 'lib/**', 'masaustu.json', 'icon.png', 'proje.mjs', 'package.json'],
        extraResources: [{ from: 'build/php', to: 'php' }, { from: 'build/app', to: 'app' }],
        asar: true,
        win: { target: 'nsis', icon: 'icon.png' },
        nsis: {
            oneClick: false, perMachine: false, allowToChangeInstallationDirectory: true,
            createDesktopShortcut: true, createStartMenuShortcut: true, shortcutName: masaustu.name,
            artifactName: `${slug}-kurulum-\${version}.\${ext}`, deleteAppDataOnUninstall: false,
            installerLanguages: ['tr_TR'], language: '1055',
        },
    },
});
log(`bitti → ${cikti.filter((f) => f.endsWith('.exe')).map((f) => path.relative(ROOT, f)).join(', ')}`);
