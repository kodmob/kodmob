/**
 * Kodmob masaüstü kabuğu (Electron ana süreci; docs/masaustu-raporu.md). Projenin paneli kendi penceresinde, internetsiz:
 *
 *   kurulum klasörü (salt okunur sayılır)      veri klasörü %APPDATA%\<ad> (güncellemede ve kaldırmada kalır)
 *   resources/php/        taşınabilir PHP      ayar.json      anahtarlar (APP_KEY, JWT_SECRET), sürüm, son yedek
 *   resources/app/        kodmob-core +        database.sqlite
 *                         public_html          storage/  media/  onbellek/  yedekler/  masaustu.log
 *
 * Açılış: tek örnek → veri klasörü ve anahtarlar → (sürüm değiştiyse önce yedek) tablolar → PHP havuzu (php-pool.mjs,
 * yalnızca 127.0.0.1) → hiç kullanıcı yoksa kurulum sihirbazı → panel. Açıkken dakikada bir `schedule:run` (cron'un
 * karşılığı: planlı işler, temizlik). Kapanış: zamanlayıcı ve havuz durur, günlük yedek.
 * Projenin kancası: `proje.mjs` varsa (profilin desktop/proje.mjs'i) `baslat({ app, pencere, veri, env, ayar })`.
 */
import { app, BrowserWindow, Menu, dialog, shell, ipcMain } from 'electron';
import { execFile } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import net from 'node:net';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { startPool } from './lib/php-pool.mjs';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const AYAR = JSON.parse(fs.readFileSync(path.join(HERE, 'masaustu.json'), 'utf-8')); // derlemede yazılır: { name, appId, port, version }
const KAYNAK = app.isPackaged ? process.resourcesPath : path.join(HERE, 'build');
const PHP = path.join(KAYNAK, 'php', 'php.exe');
const CORE = path.join(KAYNAK, 'app', 'kodmob-core');
const SITE = path.join(KAYNAK, 'app', 'public_html');
const ROUTER = path.join(CORE, 'dev', 'router.php');

/** Yönetimin kökü (6.0: sitenin varsayılan dilinden, /yonetim ya da /manage; derlemenin km-manifest.json'ı). */
function yonetim() {
    try {
        return JSON.parse(fs.readFileSync(path.join(SITE, 'km-manifest.json'), 'utf8')).panel?.base || '/panel';
    } catch {
        return '/panel';
    }
}
const YEDEK_SAYISI = 30;

app.setName(AYAR.name);
if (process.platform === 'win32') app.setAppUserModelId(AYAR.appId);
// Deneme ve test: veri klasörü başka yere (gerçek kullanıcı verisine dokunmadan).
if (process.env.KM_VERI) app.setPath('userData', process.env.KM_VERI);

const VERI = app.getPath('userData');
const yol = {
    ayar: path.join(VERI, 'ayar.json'),
    db: path.join(VERI, 'database.sqlite'),
    storage: path.join(VERI, 'storage'),
    media: path.join(VERI, 'media'),
    onbellek: path.join(VERI, 'onbellek'),
    yedekler: path.join(VERI, 'yedekler'),
    log: path.join(VERI, 'masaustu.log'),
    phpIni: path.join(VERI, 'php'),
};

/** PHP ayarı: eklenti klasörü mutlak yol olmalı (kurulum yeri değişebilir); her açılışta veri klasörüne yazılır. */
function phpIniYaz() {
    fs.mkdirSync(yol.phpIni, { recursive: true });
    const ileri = (p) => p.split(path.sep).join('/');
    const ext = ileri(path.join(path.dirname(PHP), 'ext'));
    const eklentiler = ['curl', 'fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo_sqlite', 'sqlite3', 'zip', 'sodium'];
    fs.writeFileSync(path.join(yol.phpIni, 'php.ini'), [
        '[PHP]', `extension_dir = "${ext}"`, 'memory_limit = 512M', 'max_execution_time = 120', 'upload_max_filesize = 64M', 'post_max_size = 64M',
        'display_errors = Off', 'log_errors = On', `error_log = "${ileri(path.join(yol.storage, 'logs', 'php.log'))}"`,
        'date.timezone = Europe/Istanbul', 'default_charset = "UTF-8"', ...eklentiler.map((e) => `extension=${e}`), 'zend_extension=opcache',
        '[opcache]', 'opcache.enable=1', 'opcache.enable_cli=0', 'opcache.memory_consumption=128', 'opcache.validate_timestamps=0', '',
    ].join('\n'));
}

const log = (mesaj) => {
    try {
        fs.appendFileSync(yol.log, `${new Date().toISOString()} ${mesaj}\n`);
    } catch {
        // günlük yazılamazsa çalışmayı durdurmaz
    }
};

if (!app.requestSingleInstanceLock()) {
    app.quit();
    process.exit(0);
}

let pencere = null;
let havuz = null;
let port = null;
let ayar = {};
let env = {};

// ------------------------------------------------------------------ veri klasörü ve ortam

function hazirla() {
    for (const d of [VERI, yol.media, yol.onbellek, yol.yedekler, ...['app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'framework/pages', 'logs'].map((p) => path.join(yol.storage, p))]) {
        fs.mkdirSync(d, { recursive: true });
    }
    ayar = fs.existsSync(yol.ayar) ? JSON.parse(fs.readFileSync(yol.ayar, 'utf-8')) : {};
    let degisti = false;
    if (!ayar.appKey) {
        ayar.appKey = `base64:${crypto.randomBytes(32).toString('base64')}`;
        ayar.jwtSecret = crypto.randomBytes(48).toString('hex');
        ayar.olusturuldu = new Date().toISOString();
        degisti = true;
    }
    if (!fs.existsSync(yol.db)) fs.writeFileSync(yol.db, '');
    phpIniYaz();
    if (degisti) ayarKaydet();
}

function ayarKaydet() {
    fs.writeFileSync(yol.ayar, `${JSON.stringify(ayar, null, 2)}\n`);
}

function ortam(p) {
    const url = `http://127.0.0.1:${p}`;
    const cache = (ad) => path.join(yol.onbellek, `${ad}.php`);
    return {
        ...process.env,
        APP_NAME: AYAR.name, APP_ENV: 'production', APP_DEBUG: 'false', APP_KEY: ayar.appKey, APP_URL: url, SITE_URL: url,
        JWT_SECRET: ayar.jwtSecret, KODMOB_MASAUSTU: '1',
        DB_CONNECTION: 'sqlite', DB_DATABASE: yol.db, DB_FOREIGN_KEYS: 'true',
        LARAVEL_STORAGE_PATH: yol.storage, KODMOB_MAIN_STORAGE: yol.storage,
        SITE_ROOT: SITE, MEDIA_ROOT: yol.media, MEDIA_URL: '/media',
        APP_SERVICES_CACHE: cache('services'), APP_PACKAGES_CACHE: cache('packages'), APP_CONFIG_CACHE: cache('config'),
        APP_ROUTES_CACHE: cache('routes'), APP_EVENTS_CACHE: cache('events'),
        CACHE_STORE: 'file', SESSION_DRIVER: 'file', QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'log', LOG_CHANNEL: 'single',
        PHPRC: yol.phpIni,
    };
}

/** `php artisan …` (çıktı günlüğe). */
function artisan(args, { gizli = false } = {}) {
    return new Promise((resolve, reject) => {
        execFile(PHP, ['artisan', ...args, '--no-ansi', '--no-interaction'], { cwd: CORE, env, windowsHide: true, timeout: 300_000 }, (err, stdout, stderr) => {
            log(`artisan ${gizli ? args[0] : args.join(' ')} → ${err ? `HATA ${err.message}` : 'tamam'}\n${stdout}${stderr}`.trim());
            if (err) reject(new Error((stderr || stdout || err.message).trim().split('\n').slice(-3).join('\n')));
            else resolve(stdout.trim());
        });
    });
}

/** PHP ile tek satırlık işlem (yedek, kullanıcı sayısı); değerler ortamdan, tırnak sorunu olmasın. */
function phpCalistir(kod, ek = {}) {
    return new Promise((resolve, reject) => {
        execFile(PHP, ['-r', kod], { env: { ...env, ...ek }, windowsHide: true, timeout: 120_000 }, (err, stdout, stderr) => (err ? reject(new Error(stderr || err.message)) : resolve(stdout.trim())));
    });
}

const kullaniciSayisi = () => phpCalistir("$p=new PDO('sqlite:'.getenv('KM_DB')); echo (int) $p->query('select count(*) from users')->fetchColumn();", { KM_DB: yol.db }).then(Number).catch(() => 0);

function bosPort(tercih) {
    return new Promise((resolve) => {
        const s = net.createServer();
        s.once('error', () => {
            const t = net.createServer();
            t.listen(0, '127.0.0.1', () => {
                const p = t.address().port;
                t.close(() => resolve(p));
            });
        });
        s.listen(tercih, '127.0.0.1', () => s.close(() => resolve(tercih)));
    });
}

// ------------------------------------------------------------------ yedek

const damga = () => new Date().toISOString().slice(0, 19).replace(/[:T]/g, '-');

/** Tutarlı yedek (VACUUM INTO: çalışırken de güvenli). */
async function yedekAl(hedef) {
    if (!fs.existsSync(yol.db) || fs.statSync(yol.db).size === 0) return null;
    if (fs.existsSync(hedef)) fs.rmSync(hedef);
    await phpCalistir("$p=new PDO('sqlite:'.getenv('KM_DB')); $p->exec(\"VACUUM INTO '\".str_replace(\"'\", \"''\", getenv('KM_HEDEF')).\"'\");", { KM_DB: yol.db, KM_HEDEF: hedef });
    log(`yedek → ${hedef}`);
    return hedef;
}

/** Otomatik yedek (günde bir ve sürüm değişmeden önce); en yeni YEDEK_SAYISI kadarı kalır. */
async function otomatikYedek(neden) {
    const hedef = path.join(yol.yedekler, `${neden}-${damga()}.sqlite`);
    const sonuc = await yedekAl(hedef).catch((e) => log(`yedek hatası: ${e.message}`));
    const eskiler = fs.readdirSync(yol.yedekler).filter((f) => f.endsWith('.sqlite')).sort().reverse().slice(YEDEK_SAYISI);
    for (const f of eskiler) fs.rmSync(path.join(yol.yedekler, f), { force: true });
    if (sonuc) {
        ayar.sonYedek = new Date().toISOString();
        ayarKaydet();
    }
}

async function yedekKaydetDiyalog() {
    const { canceled, filePath } = await dialog.showSaveDialog(pencere, {
        title: 'Yedek al', defaultPath: path.join(app.getPath('documents'), `${AYAR.name}-yedek-${damga()}.sqlite`),
        filters: [{ name: 'Yedek', extensions: ['sqlite'] }],
    });
    if (canceled || !filePath) return;
    try {
        await yedekAl(filePath);
        dialog.showMessageBox(pencere, { type: 'info', message: 'Yedek alındı.', detail: filePath });
    } catch (e) {
        dialog.showErrorBox('Yedek alınamadı', e.message);
    }
}

async function yedektenDon() {
    const { canceled, filePaths } = await dialog.showOpenDialog(pencere, {
        title: 'Yedekten geri yükle', defaultPath: yol.yedekler, properties: ['openFile'], filters: [{ name: 'Yedek', extensions: ['sqlite'] }],
    });
    if (canceled || !filePaths?.[0]) return;
    const { response } = await dialog.showMessageBox(pencere, {
        type: 'warning', buttons: ['Geri yükle', 'Vazgeç'], defaultId: 1, cancelId: 1,
        message: 'Bütün kayıtlar seçilen yedekteki hâline döner.', detail: `${filePaths[0]}\n\nŞimdiki veri önce yedeklenir (yedekler klasörü).`,
    });
    if (response !== 0) return;
    try {
        await otomatikYedek('geri-yukleme-oncesi');
        havuz?.close();
        havuz = null;
        fs.copyFileSync(filePaths[0], yol.db);
        await artisan(['migrate', '--force']);
        await sunucuBaslat();
        pencere.loadURL(`http://127.0.0.1:${port}${yonetim()}/`);
    } catch (e) {
        dialog.showErrorBox('Geri yüklenemedi', e.message);
    }
}

// ------------------------------------------------------------------ sunucu

async function sunucuBaslat() {
    port = await bosPort(Number(AYAR.port) || 8765);
    env = ortam(port);
    havuz = await startPool({ php: PHP, port, root: SITE, router: ROUTER, env, workers: 3, stdio: 'ignore' });
    log(`sunucu http://127.0.0.1:${port}`);
    zamanlayiciBaslat();
}

/** Zamanlanmış görevler: dakikada bir `artisan schedule:run`; önceki tur bitmeden yenisi başlamaz, yalnızca hata günlüğe. */
let zamanlayici = null;
function zamanlayiciBaslat() {
    if (zamanlayici) return;
    let mesgul = false;
    const tur = () => {
        if (mesgul || !havuz) return;
        mesgul = true;
        execFile(PHP, ['artisan', 'schedule:run', '--no-ansi', '--no-interaction'], { cwd: CORE, env, windowsHide: true, timeout: 300_000 }, (err, stdout, stderr) => {
            mesgul = false;
            if (err) log(`schedule:run → HATA ${(stderr || stdout || err.message).trim().split('\n').slice(-3).join(' ')}`);
        });
    };
    zamanlayici = setInterval(tur, 60_000);
    setTimeout(tur, 10_000);
}

async function baslat() {
    hazirla();
    env = ortam(AYAR.port || 8765);
    pencere = new BrowserWindow({
        width: 1440, height: 900, minWidth: 1024, minHeight: 640, show: false, title: AYAR.name, backgroundColor: '#f4f6fb',
        icon: path.join(HERE, 'icon.png'),
        webPreferences: { preload: path.join(HERE, 'preload.cjs'), contextIsolation: true, nodeIntegration: false, spellcheck: false },
    });
    pencere.once('ready-to-show', () => {
        pencere.maximize();
        pencere.show();
    });
    pencere.loadFile(path.join(HERE, 'acilis.html'));
    menuKur();

    // Panelin dışına giden bağlantılar varsayılan tarayıcıda.
    pencere.webContents.setWindowOpenHandler(({ url }) => {
        // Panelin ürettiği PDF (belge yazdırma yedek yolu: blob:http://127.0.0.1:port/…) uygulamanın penceresinde açılır.
        const ic = url.startsWith(`http://127.0.0.1:${port}/`) || url.startsWith(`blob:http://127.0.0.1:${port}/`);
        if (!ic && /^(https?|mailto|tel):/i.test(url)) shell.openExternal(url);
        return { action: ic ? 'allow' : 'deny' };
    });

    try {
        const surumDegisti = ayar.surum && ayar.surum !== AYAR.version;
        const gunluk = !ayar.sonYedek || Date.now() - Date.parse(ayar.sonYedek) > 20 * 3600_000;
        if (surumDegisti) await otomatikYedek(`surum-${ayar.surum}`);
        else if (gunluk) await otomatikYedek('gunluk');
        await artisan(['migrate', '--force']);
        ayar.surum = AYAR.version;
        ayarKaydet();
        await sunucuBaslat();
        if ((await kullaniciSayisi()) === 0) {
            pencere.loadFile(path.join(HERE, 'kurulum.html'));
        } else {
            pencere.loadURL(`http://127.0.0.1:${port}${yonetim()}/`);
        }
        await projeKancasi();
    } catch (e) {
        log(`açılış hatası: ${e.stack || e.message}`);
        dialog.showErrorBox(`${AYAR.name} açılamadı`, `${e.message}\n\nAyrıntı: ${yol.log}`);
        app.quit();
    }
}

async function projeKancasi() {
    const dosya = path.join(HERE, 'proje.mjs');
    if (!fs.existsSync(dosya)) return;
    try {
        const proje = await import(pathToFileURL(dosya).href);
        await proje.baslat?.({ app, pencere, veri: VERI, env, ayar: AYAR, log });
    } catch (e) {
        log(`proje kancası: ${e.stack || e.message}`);
    }
}

// ------------------------------------------------------------------ ilk kurulum sihirbazı (kurulum.html)

/**
 * Çekirdekte Geliştirici rolü var mı (`kodmob:admin --manager`; docs/gelistirici-rolu-raporu.md)? Varsa sihirbaz iki
 * hesap açar (çekirdek ayarları geliştiricide), yoksa tek yönetici.
 */
let gelistiriciRolu = null;
async function gelistiriciRoluVar() {
    if (gelistiriciRolu === null) gelistiriciRolu = (await artisan(['kodmob:admin', '--help']).catch(() => '')).includes('--manager');
    return gelistiriciRolu;
}

ipcMain.handle('kurulum', async (_e, v) => {
    const temiz = (s) => String(s ?? '').trim();
    const ad = (x) => temiz(x).toLocaleLowerCase('tr').replace(/[^a-z0-9._-]/g, '');
    const ikiHesap = await gelistiriciRoluVar();
    const kullanici = ad(v.kullanici);
    const gelistirici = ikiHesap ? ad(v.gelistirici) : '';
    if (!temiz(v.isletme) || !temiz(v.ad) || kullanici.length < 3 || (ikiHesap && gelistirici.length < 3)) return { hata: 'Bütün alanları doldurun (kullanıcı adları en az 3 harf: a-z, rakam).' };
    if (ikiHesap && kullanici === gelistirici) return { hata: 'Yönetici ve geliştirici kullanıcı adları farklı olmalı.' };
    if (temiz(v.sifre).length < 10 || (ikiHesap && temiz(v.gelistiriciSifre).length < 10)) return { hata: 'Şifreler en az 10 karakter olmalı.' };
    if ((await kullaniciSayisi()) > 0) return { hata: 'Kurulum zaten yapılmış.' };
    try {
        if (ikiHesap) {
            await artisan(['kodmob:admin', gelistirici, `${gelistirici}@masaustu.local`, `--password=${temiz(v.gelistiriciSifre)}`, '--name=Geliştirici'], { gizli: true });
            await artisan(['kodmob:admin', kullanici, `${kullanici}@masaustu.local`, `--password=${temiz(v.sifre)}`, `--name=${temiz(v.ad)}`, '--manager'], { gizli: true });
        } else {
            await artisan(['kodmob:admin', kullanici, `${kullanici}@masaustu.local`, `--password=${temiz(v.sifre)}`, `--name=${temiz(v.ad)}`], { gizli: true });
        }
        await artisan(['kodmob:setting', 'site.name', temiz(v.isletme)]);
        // Müşterinin yöneticisiyle oturum açık gelsin (tek kullanımlık bağlantı).
        const link = await artisan(['kodmob:login', kullanici, '--print', '--ttl=60'], { gizli: true });
        pencere.loadURL(link.split('\n').pop().trim().replace(/^https?:\/\/[^/]+/, `http://127.0.0.1:${port}`));
        return { tamam: true };
    } catch (e) {
        return { hata: e.message };
    }
});

ipcMain.handle('bilgi', async () => ({ ad: AYAR.name, surum: AYAR.version, gelistiriciRolu: await gelistiriciRoluVar() }));

// ------------------------------------------------------------------ menü

function menuKur() {
    const yenidenYukle = () => pencere?.webContents.reload();
    Menu.setApplicationMenu(Menu.buildFromTemplate([
        {
            label: 'Dosya',
            submenu: [
                { label: 'Yedek al…', accelerator: 'CmdOrCtrl+Shift+B', click: yedekKaydetDiyalog },
                { label: 'Yedekten geri yükle…', click: yedektenDon },
                { label: 'Yedekler klasörünü aç', click: () => shell.openPath(yol.yedekler) },
                { label: 'Veri klasörünü aç', click: () => shell.openPath(VERI) },
                { type: 'separator' },
                { label: 'Çıkış', role: 'quit' },
            ],
        },
        {
            label: 'Görünüm',
            submenu: [
                { label: 'Yenile', accelerator: 'F5', click: yenidenYukle },
                { label: 'Tam ekran', role: 'togglefullscreen' },
                { type: 'separator' },
                { label: 'Yakınlaştır', role: 'zoomIn' }, { label: 'Uzaklaştır', role: 'zoomOut' }, { label: 'Gerçek boyut', role: 'resetZoom' },
                ...(app.isPackaged ? [] : [{ type: 'separator' }, { label: 'Geliştirici araçları', role: 'toggleDevTools' }]),
            ],
        },
        {
            label: 'Yardım',
            submenu: [
                { label: 'Klavye kısayolları (F1)', click: () => pencere?.webContents.sendInputEvent({ type: 'keyDown', keyCode: 'F1' }) },
                {
                    label: 'Hakkında', click: () => dialog.showMessageBox(pencere, {
                        type: 'info', message: `${AYAR.name} ${AYAR.version}`,
                        detail: `Veri klasörü: ${VERI}\nSon otomatik yedek: ${ayar.sonYedek ? new Date(ayar.sonYedek).toLocaleString('tr-TR') : '—'}\nYerel adres: http://127.0.0.1:${port}`,
                    }),
                },
            ],
        },
    ]));
}

// ------------------------------------------------------------------ yaşam döngüsü

app.on('second-instance', () => {
    if (pencere) {
        if (pencere.isMinimized()) pencere.restore();
        pencere.focus();
    }
});

app.whenReady().then(baslat);

let kapaniyor = false;
app.on('before-quit', async (e) => {
    if (kapaniyor) return;
    kapaniyor = true;
    e.preventDefault();
    clearInterval(zamanlayici);
    havuz?.close();
    havuz = null;
    const gunluk = !ayar.sonYedek || Date.now() - Date.parse(ayar.sonYedek) > 20 * 3600_000;
    if (gunluk) await otomatikYedek('gunluk').catch(() => {});
    app.exit(0);
});

app.on('window-all-closed', () => app.quit());
