/**
 * Canlıya yüklenecek paketi hazırlar (sunucuda npm/composer/SSH gerekmez):
 *
 *   npm run release                    → ön yüz + API + yereldeki içerik
 *   npm run release -- --no-content    → içeriksiz (güncelleme paketi)
 *   (kök dizinde: node build.mjs — testler + bu betik; bkz. build.md)
 *
 * Sürüm: kodmob-frontend/package.json `version` ile kodmob-core/config/kodmob.php `version` aynı olmalı.
 *
 * Çıktı: <proje>/release/
 *   <profil>-<sürüm>-canli.zip  → TEK zip, hostingdeki alan adı klasörünün aynası; oraya bir seferde açılır:
 *       public_html/   sayfalar, panel, assets, .htaccess, api/ (index.php, render.php, .htaccess)
 *       kodmob-core/   Laravel (vendor dahil) + ilk içerik; .env ve canlının storage'ı zip'te yok (üzerine yazılmaz)
 *       KURULUM.txt    ilk kurulum, güncelleme, denetim (gizli değer yok)
 *   ilk-kurulum/.env  → yalnızca ilk kurulumda kodmob-core/.env olarak yüklenir (anahtarlar hazır; gizli, zip'e girmez)
 *   public_html/, kodmob-core/, KURULUM.txt   zip'in klasör hali (FTP ile yükleyenler için)
 *
 * İki yarıya aynı derleme kimliği yazılır (kodmob-core/km-build.json, public_html/km-manifest.json `build`):
 * `php artisan kodmob:deploy --check` ve Sistem Sağlığı'nın Kurulum kartı ikisinin aynı paketten olduğunu denetler.
 *
 * İlk içerik: yerel API'nin (kodmob-core/.env) veritabanındaki içerik `kodmob:export`
 * ile kodmob-core/storage/app/backups/ilk-icerik.json ve görsel asılları media/
 * klasörüne yazılır; kurulum ekranı tek tıkla yükler.
 *
 * Composer: KM_COMPOSER (varsayılan MAMP PHP 8.4 + composer.phar), PHP: KM_PHP.
 */
import { execSync } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { routesPanel } from './htaccess-check.mjs';

const TV = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const PROJECT = path.resolve(TV, '..');
const API = path.join(PROJECT, 'kodmob-core');
const OUT = path.join(PROJECT, 'release');
const SITE = path.join(OUT, 'public_html');
const CORE = path.join(OUT, 'kodmob-core');
const FIRST = path.join(OUT, 'ilk-kurulum');

const MAMP_PHP = 'C:/MAMP/bin/php/php8.4.1/php.exe';
const PHP = process.env.KM_PHP || (fs.existsSync(MAMP_PHP) ? MAMP_PHP : 'php');
const COMPOSER = process.env.KM_COMPOSER || (fs.existsSync('C:/ProgramData/ComposerSetup/bin/composer.phar') ? `"${PHP}" C:/ProgramData/ComposerSetup/bin/composer.phar` : 'composer');
const args = new Set(process.argv.slice(2));

// Laravel'den pakete girmeyenler (geliştirme dosyaları, yerel ayar, yerel veriler).
const CORE_EXCLUDE = [
    /^\.env$/, /^\.git(\/|$)/, /^\.gitignore$/, /^\.gitattributes$/, /^\.editorconfig$/, /^vendor(\/|$)/, /^node_modules(\/|$)/,
    /^tests(\/|$)/, /^dev(\/|$)/, /^phpunit\.xml$/, /^\.phpunit/, /^phpstan(-baseline)?\.neon$/, /^public(\/|$)/,
    /^bootstrap\/cache\/.+\.php$/,
    // Araç paketlerinin panel sayfaları derlemesiz: çalışma anında extensions/<anahtar>/panel/'den sunulur
    // (ExtensionAssetsController); yalnızca derleme kaynakları (panel/src, site/src) ve testler geliştirmede kalır.
    /^extensions\/[^/]+\/(panel\/src|site\/src|tests)(\/|$)/,
    /^storage\/(?!.*\.gitignore$).+/,
    // Yerel veritabanı (database/database.sqlite: geliştirmenin yöneticisi, kişisel kayıtları). Pakete girerse sunucuya
    // taşınır; canlı SQLite kullanıyorsa güncelleme zip'i canlı veritabanının üstüne açılır.
    /\.sqlite(-journal|-wal|-shm)?$/i, /\.db$/i,
];
/** Pakete hiçbir koşulda girmeyecekler (CORE_EXCLUDE'dan kaçan olursa paketleme durur). */
const CORE_FORBIDDEN = [/(^|\/)\.env$/, /\.sqlite(-journal|-wal|-shm)?$/i, /\.db$/i];

const log = (message) => console.log(`[release] ${message}`);
function fail(message) {
    console.error(`[release] DURDURULDU: ${message}`);
    process.exit(1);
}

/** Klasör mü (bağlantı da: çatının deposunda kurulu paket kaynağa bağlantıdır). */
const isDir = (entry, full) => entry.isDirectory() || (entry.isSymbolicLink() && fs.statSync(full).isDirectory());

/** Klasördeki bütün dosyaların göreli yolları (/ ayraçlı). */
function listTree(dir, base = dir) {
    return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
        const full = path.join(dir, entry.name);
        return isDir(entry, full) ? listTree(full, base) : [path.relative(base, full).split(path.sep).join("/")];
    });
}

function copyTree(src, dest, exclude = [], base = src) {
    let count = 0;
    for (const entry of fs.readdirSync(src, { withFileTypes: true })) {
        const from = path.join(src, entry.name);
        const rel = path.relative(base, from).split(path.sep).join('/');
        if (exclude.some((re) => re.test(rel) || re.test(rel + '/'))) continue;
        if (isDir(entry, from)) {
            count += copyTree(from, path.join(dest, entry.name), exclude, base);
        } else {
            fs.mkdirSync(dest, { recursive: true });
            fs.copyFileSync(from, path.join(dest, entry.name));
            count++;
        }
    }
    return count;
}

/** Windows'un tar'ı (bsdtar) zip yazar ve yolları `/` ile kaydeder (Linux'ta doğru açılır). */
function zip(dir, file, entries = ['.']) {
    const tar = process.platform === 'win32' ? path.join(process.env.SystemRoot || 'C:\\Windows', 'System32', 'tar.exe') : 'tar';
    fs.rmSync(file, { force: true });
    try {
        execSync(`"${tar}" -a -c -f "${file}" -C "${dir}" ${entries.map((e) => `"${e}"`).join(' ')}`, { stdio: ['ignore', 'ignore', 'pipe'] });
        return true;
    } catch (error) {
        log(`UYARI: zip oluşturulamadı (${String(error.stderr || error.message).trim().split('\n')[0]}); klasörü yükleyin: ${dir}`);
        return false;
    }
}

const size = (dir) => fs.readdirSync(dir, { recursive: true, withFileTypes: true }).filter((e) => e.isFile()).reduce((n, e) => n + fs.statSync(path.join(e.parentPath ?? e.path, e.name)).size, 0);
const mb = (bytes) => (bytes / 1048576).toFixed(1) + ' MB';

// ------------------------------------------------------------ hazırlık
if (!fs.existsSync(path.join(API, 'artisan'))) fail(`kodmob-core bulunamadı: ${API}`);
const VERSION = JSON.parse(fs.readFileSync(path.join(TV, 'package.json'), 'utf-8')).version;
const apiVersion = (fs.readFileSync(path.join(API, 'config', 'kodmob.php'), 'utf-8').match(/'version'\s*=>\s*'([^']+)'/) || [])[1];
if (VERSION !== apiVersion) fail(`sürümler farklı: kodmob-frontend/package.json ${VERSION}, kodmob-core/config/kodmob.php ${apiVersion}. İkisini eşitleyin (node build.mjs --bump …).`);
log(`sürüm ${VERSION}`);
if (fs.existsSync(OUT) && !fs.existsSync(path.join(OUT, '.km-release'))) fail(`${OUT} bu betiğin klasörü değil (içinde .km-release yok); elle kontrol edin.`);
// Yalnızca bu betiğin ürettikleri yenilenir (eski iki zip'li düzenin çıktıları da); ilk-kurulum/.env korunur
// (anahtarlar her pakette aynı kalsın).
const outputs = fs.existsSync(OUT) ? fs.readdirSync(OUT).filter((n) => /^kodmob-(site|core)(-v[\d.]+)?\.zip$/.test(n) || /-canli\.zip$/.test(n)) : [];
for (const name of ['public_html', 'kodmob-core', 'OKUBENI.txt', 'KURULUM.txt', ...outputs]) {
    fs.rmSync(path.join(OUT, name), { recursive: true, force: true });
}
fs.mkdirSync(OUT, { recursive: true });
fs.writeFileSync(path.join(OUT, '.km-release'), new Date().toISOString());

// ------------------------------------------------------------ ön yüz
log('npm run build:prod …');
execSync('npm run build:prod', { cwd: TV, stdio: 'inherit' });
const DIST = path.join(TV, 'dist');
if (!fs.existsSync(path.join(DIST, 'km-manifest.json'))) fail('dist/km-manifest.json yok; derleme eksik.');
const manifest = JSON.parse(fs.readFileSync(path.join(DIST, 'km-manifest.json'), 'utf-8'));
// Sayfa kabukları _pages/<dil>/ altında (vite/site-urls.js SHELLS); varsayılan dilin ana sayfası olmalı.
// Yönetimin kabuğu 6.0'dan beri /yonetim/'de (panel/'de yalnızca SDK kalır).
const panelFolder = String(manifest.panel?.base || '/yonetim').replace(/^\/+|\/+$/g, '');
for (const required of [`_pages/${manifest.default || 'tr'}/index.html`, '.htaccess', `${panelFolder}/index.html`]) {
    if (!fs.existsSync(path.join(DIST, required))) fail(`dist/${required} yok; derleme eksik.`);
}
// public/.htaccess projenindir (projeye özel kurallar; kodmob:upgrade yenilemez): 6.0'dan önceki kopya yönetimi açmaz (canlıda /yonetim/ 404).
if (!routesPanel(fs.readFileSync(path.join(DIST, '.htaccess'), 'utf-8'), panelFolder)) {
    fail(`kodmob-frontend/public/.htaccess eski: /${panelFolder}/ adresini açmıyor (canlıda yönetim 404 verir). Çatının güncel kopyasını alın, projeye özel satırlarınızı ona taşıyın.`);
}
const PRODUCT = String(typeof manifest.profile === 'string' ? manifest.profile : manifest.profile?.name || 'kodmob').replace(/[^a-z0-9-]/gi, '').toLowerCase() || 'kodmob';
const ZIP = `${PRODUCT}-${VERSION}-canli.zip`;
const siteFiles = copyTree(DIST, SITE);
for (const name of ['index.php', 'render.php', '.htaccess']) {
    fs.mkdirSync(path.join(SITE, 'api'), { recursive: true });
    fs.copyFileSync(path.join(API, 'public', name), path.join(SITE, 'api', name));
}
log(`public_html → ${siteFiles} dosya + api/ (${manifest.siteUrl}, ${manifest.indexable ? 'arama motorlarına AÇIK' : 'arama motorlarına kapalı'})`);

// ------------------------------------------------------------ Laravel çekirdeği
const coreFiles = copyTree(API, CORE, CORE_EXCLUDE);
fs.copyFileSync(path.join(API, '.env.example'), path.join(CORE, '.env.example'));
const forbidden = listTree(CORE).filter((rel) => CORE_FORBIDDEN.some((re) => re.test(rel)));
if (forbidden.length) fail(`pakete gizli / yerel dosya girdi: ${forbidden.slice(0, 5).join(', ')}`);
log(`kodmob-core → ${coreFiles} dosya; composer install --no-dev …`);
try {
    execSync(`${COMPOSER} install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts --working-dir="${CORE}"`, { stdio: ['ignore', 'ignore', 'pipe'] });
} catch (error) {
    fail(`composer çalışmadı: ${String(error.stderr || error.message).split('\n').filter((l) => l.trim() && !l.includes('Deprecation')).slice(0, 4).join(' ')}`);
}
if (!fs.existsSync(path.join(CORE, 'vendor', 'autoload.php'))) fail('vendor/autoload.php oluşmadı.');
// Kurulum ekranı ve günlük için yazılabilir klasörler (zip boş klasörü taşımaz: .gitignore dosyaları var).
for (const dir of ['storage/app/backups/media', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/framework/pages', 'storage/logs', 'bootstrap/cache']) {
    fs.mkdirSync(path.join(CORE, dir), { recursive: true });
    const keep = path.join(CORE, dir, '.gitignore');
    if (!fs.readdirSync(path.join(CORE, dir)).length) fs.writeFileSync(keep, '*\n!.gitignore\n');
}
fs.writeFileSync(path.join(CORE, 'storage', 'app', 'backups', '.htaccess'), 'Require all denied\n');
fs.writeFileSync(path.join(CORE, '.htaccess'), '# Çekirdek web kökünün içine (_core) konursa dışarıdan açılmasın.\nRequire all denied\n');
fs.writeFileSync(path.join(CORE, 'VERSION'), `${VERSION}\n`);

// ------------------------------------------------------------ derleme kimliği (iki yarıya aynısı)
const git = (cmd) => {
    try {
        return execSync(`git ${cmd}`, { cwd: PROJECT, encoding: 'utf-8', stdio: ['ignore', 'pipe', 'ignore'] }).trim();
    } catch {
        return '';
    }
};
const commit = git('rev-parse --short=12 HEAD');
const BUILD = {
    id: `${PRODUCT}-${VERSION}-${commit || 'yerel'}-${crypto.randomBytes(4).toString('hex')}`,
    product: PRODUCT,
    version: VERSION,
    commit,
    dirty: commit !== '' && git('status --porcelain') !== '',
    built_at: new Date().toISOString().replace(/\.\d+Z$/, 'Z'),
    content: !args.has('--no-content'),
};
fs.writeFileSync(path.join(CORE, 'km-build.json'), `${JSON.stringify(BUILD, null, 2)}\n`);
const siteManifest = path.join(SITE, 'km-manifest.json');
fs.writeFileSync(siteManifest, JSON.stringify({ ...JSON.parse(fs.readFileSync(siteManifest, 'utf-8')), build: BUILD }));
if (BUILD.dirty) log('UYARI: depoda commit\'lenmemiş değişiklik var; paket bunu içerir (derleme bilgisinde dirty: true).');

// ------------------------------------------------------------ ilk içerik
let content = null;
if (!args.has('--no-content')) {
    try {
        const out = execSync(`"${PHP}" artisan kodmob:export "${path.join(CORE, 'storage', 'app', 'backups', 'ilk-icerik.json')}" --media="${path.join(CORE, 'storage', 'app', 'backups', 'media')}"`, { cwd: API, encoding: 'utf-8', stdio: ['ignore', 'pipe', 'pipe'] });
        content = out.replace(/\x1b\[[0-9;]*m/g, '').trim();
        log(`ilk içerik: ${content}`);
    } catch (error) {
        log(`UYARI: yerel içerik dışa aktarılamadı (yerel veritabanı açık mı?); paket içeriksiz. ${String(error.stderr || error.message).split('\n')[0]}`);
    }
}

// ------------------------------------------------------------ ilk kurulum .env (bir kez üretilir, sonra korunur)
const envFile = path.join(FIRST, '.env');
if (!fs.existsSync(envFile)) {
    fs.mkdirSync(FIRST, { recursive: true });
    const env = fs.readFileSync(path.join(API, '.env.example'), 'utf-8')
        .replace(/^APP_URL=.*$/m, `APP_URL=${manifest.siteUrl}`)
        .replace(/^APP_KEY=.*$/m, `APP_KEY=base64:${crypto.randomBytes(32).toString('base64')}`)
        .replace(/^JWT_SECRET=.*$/m, `JWT_SECRET=${crypto.randomBytes(48).toString('hex')}`)
        .replace(/^SETUP_TOKEN=.*$/m, `SETUP_TOKEN=${crypto.randomBytes(18).toString('hex')}`);
    fs.writeFileSync(envFile, env);
    log('ilk-kurulum/.env üretildi (APP_KEY, JWT_SECRET, SETUP_TOKEN hazır)');
}

// ------------------------------------------------------------ yönerge + zip
// Hostinger'daki alan adı klasörü sitenin adresinden (domains/<alan adı>/).
const HOST = (() => { try { return new URL(manifest.siteUrl).host; } catch { return '<alan-adı>'; } })();

// KURULUM.txt zip'in içindedir: gizli değer (SETUP_TOKEN, anahtarlar) yazılmaz, .env'e başvurulur.
fs.writeFileSync(path.join(OUT, 'KURULUM.txt'), `${PRODUCT} ${VERSION} — CANLIYA KURULUM · ${BUILD.built_at.slice(0, 10)}
Site: ${manifest.siteUrl}
Paket: ${ZIP} (public_html ${mb(size(SITE))}, kodmob-core ${mb(size(CORE))}) · derleme ${BUILD.id}

Zip alan adının klasörüne (Hostinger: domains/${HOST}/) TEK SEFERDE açılır:
  domains/${HOST}/public_html/   site, panel, api/ (giriş)
  domains/${HOST}/kodmob-core/   Laravel; .env ve storage/ burada (web'den erişilemez)
  domains/${HOST}/KURULUM.txt    bu dosya (silinebilir)
Hosting public_html dışına izin vermiyorsa: kodmob-core klasörünü public_html/api/_core adıyla koyun.

İLK KURULUM
1) Eski site varsa önce tam yedeğini alın (dosyalar + veritabanı), public_html'deki dosyalarını bir klasöre taşıyın.
2) Zip'i domains/${HOST}/ içine açın.
3) ilk-kurulum/.env → kodmob-core/.env (zip'te yok: gizli). DB_DATABASE, DB_USERNAME, DB_PASSWORD doldurun;
   APP_KEY, JWT_SECRET, SETUP_TOKEN hazır, değiştirmeyin (APP_KEY değişirse panelde girilen şifreler açılamaz).
4) PHP 8.4 seçin; eklentiler: pdo_mysql, mbstring, gd, curl, fileinfo, openssl.
5) Tarayıcıda: ${manifest.siteUrl}/api/v1/setup?token=<.env'deki SETUP_TOKEN>
   Sunucu denetimi, tablolar, ilk yönetici${BUILD.content ? ' ("Paketle gelen içeriği yükle" işaretli kalsın)' : ''}.
6) Bitince .env'de SETUP_TOKEN= satırını boşaltın.
7) Cron (önerilir), her dakika:
     php /home/<kullanıcı>/domains/${HOST}/kodmob-core/artisan schedule:run >> /dev/null 2>&1

GÜNCELLEME
1) Yeni zip'i aynı yere, üzerine yazarak açın. kodmob-core/.env, kodmob-core/storage/ ve public_html/media/ zip'te
   yok: korunur, silmeyin.
2) SSH varsa kodmob-core içinde:  php artisan kodmob:deploy
   (tablolar, alt projeler, SEO ve dil yapılandırması, sayfa önbelleği; sonra denetim)
   SSH yoksa kurulum adresini bir kez açın (SETUP_TOKEN'ı geçici olarak yeniden yazıp sonra boşaltın).
3) Sürüm notları: CHANGELOG.md "Yükseltme" başlıkları.

TEMİZ KURULUM (kurulmuş siteyi baştan kurmak${BUILD.content ? ', paketin içeriğiyle' : ''})
1) Zip'i güncellemedeki gibi açın; kurulum adresini açın (SETUP_TOKEN dolu olmalı).
2) "Temiz kurulum" bölümünde alan adını yazın; gerekirse "Yüklenen görselleri de sil"i işaretleyin.
   Önce bütün verinin yedeği alınır (kodmob-core/storage/app/backups/), sonra veritabanındaki BÜTÜN tablolar silinip
   yeniden kurulur. .env ve paketin içeriği kalır.
3) Açılan formda yönetici hesabını oluşturun${BUILD.content ? ' ("Paketle gelen içeriği yükle" işaretli kalsın)' : ''}; sonra SETUP_TOKEN'ı boşaltın.

DENETİM
- SSH:   php artisan kodmob:deploy --check   (sunucu, .env, paketin iki yarısı, tablolar, yazma izinleri, cron)
- Panel: Sistem Sağlığı › Kurulum kartı.

SORUN GİDERME
- /api/... 500: kodmob-core/storage/logs; .env ve izinler (storage, bootstrap/cache yazılabilir).
- "kodmob-core klasörü bulunamadı": zip alan adının klasörüne değil public_html'in içine açılmış.
- Kurulum kartı "farklı paketlerden": zip'in bir yarısı açılmamış; tamamını yeniden açın.
- Giriş sonrası oturum düşüyor: public_html/api/.htaccess yüklü mü (Authorization başlığı).
- E-posta gelmiyor: Ayarlar › E-posta › Deneme gönder; gerekirse SMTP (smtp.hostinger.com, 465, SSL).
- E-postalar geç gidiyor: cron yok (7. adım).
`);

const zipped = zip(OUT, path.join(OUT, ZIP), ['public_html', 'kodmob-core', 'KURULUM.txt']);

log(`bitti → ${OUT}${zipped ? ` (${ZIP}; ilk kurulumda ilk-kurulum/.env)` : ''} · derleme ${BUILD.id}`);
