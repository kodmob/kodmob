/**
 * Kodmob mobil uygulaması (Capacitor WebView kabuğu, Android + iOS): projenin ayarı etkin profilin mobile/ klasöründe,
 * kabuk çatıda (mobile/scripts: setup, configure, build, brand, assets, sign). kodmob-frontend'den:
 *
 *   npm run mobile                 ilk kurulum: bağımlılıklar, android/ ve ios/ üretilir, simge ve açılış görselleri
 *   npm run mobile:setup          profil değişince (sürüm, renk, izinler, logo): yeniden uygular
 *   npm run mobile:android         hata ayıklama APK'sı → mobile/dist/
 *   npm run mobile:android:pack   mağaza için AAB + APK (önce bir kez: npm run mobile:sign)
 *   npm run mobile:ios:pack       yalnızca macOS (Xcode)
 *   npm run mobile:open -- android   Android Studio'da aç (ios: Xcode)
 *
 * Profil (kodmob-frontend/src/profiles/<ad>/mobile/; çatı güncellemesi dokunmaz):
 *   app.config.json               uygulamanın kimliği, adresi, renkleri, izinleri (biçim: mobile/app.config.example.json)
 *   logo.svg                      simge (resources/common/marka/logo.png yoksa ondan üretilir)
 *   resources/                    elle hazırlanan görseller: common/marka/logo.png, logo-yazi.png, common/onboarding/*.png,
 *                                 android/google-services.json, ios/GoogleService-Info.plist (Firebase; push için)
 *   well-known/                   (isteğe bağlı) sitenin /.well-known/'ına olduğu gibi giden dosyalar; yoksa site derlemesi
 *                                 assetlinks.json ve apple-app-site-association'ı app.config.json'dan üretir
 *   native/                       elle yönetilen yerel dosyalar (ör. native/android/app/src/main/java/…/MainActivity.java);
 *                                 her kurulumda mobile/'a kopyalanır; dosyada `km:elle-yonetilir` işareti olmalı
 *
 * mobile/android, mobile/ios, mobile/resources (README dışında), mobile/www, mobile/dist üretilir; depoya girmez.
 */
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';
import { fileURLToPath, pathToFileURL } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(HERE, '..');
const WIN = process.platform === 'win32';
const log = (m) => console.log(`[mobil] ${m}`);
const fail = (m) => {
    console.error(`[mobil] DURDURULDU: ${m}`);
    process.exit(1);
};
const node = (script, ...args) => execFileSync(process.execPath, [path.join(HERE, 'scripts', script), ...args], { cwd: HERE, stdio: 'inherit' });
const npx = (...args) => execFileSync(WIN ? 'npx.cmd' : 'npx', args, { cwd: HERE, stdio: 'inherit', shell: WIN });

const { PROFILE, PROFILE_DIR } = await import(pathToFileURL(path.join(ROOT, 'kodmob-frontend', 'profile.js')).href);
const PM = path.join(PROFILE_DIR, 'mobile');

function copyDir(from, to) {
    if (!fs.existsSync(from)) return 0;
    let n = 0;
    for (const e of fs.readdirSync(from, { withFileTypes: true })) {
        const a = path.join(from, e.name), b = path.join(to, e.name);
        if (e.isDirectory()) n += copyDir(a, b);
        else {
            fs.mkdirSync(to, { recursive: true });
            fs.copyFileSync(a, b);
            n++;
        }
    }
    return n;
}

/** Profilin ayarı ve görselleri kabuğa. */
function sync() {
    const src = path.join(PM, 'app.config.json');
    if (!fs.existsSync(src)) {
        fail(`Profilde mobil ayar yok: ${path.relative(ROOT, src)}\n  Yeni projede: npm run new -- … --mobil\n  Var olan projede: mobile/app.config.example.json'ı oraya kopyalayıp doldurun.`);
    }
    const config = JSON.parse(fs.readFileSync(src, 'utf-8'));
    fs.copyFileSync(src, path.join(HERE, 'app.config.json'));
    const n = copyDir(path.join(PM, 'resources'), path.join(HERE, 'resources'));
    log(`${PROFILE}: ${config.appName} (${config.appId}) ${config.version || ''} → app.config.json${n ? `, ${n} görsel/dosya` : ''}`);
    return config;
}

/** Elle yönetilen yerel dosyalar (profilin native/'i) android/ ve ios/'a. */
function overlay() {
    const n = copyDir(path.join(PM, 'native'), HERE);
    if (n) log(`profilin yerel dosyaları: ${n} (native/)`);
    // İmza ayarı (npm run mobile:sign; şifre içerir, depoya girmez): android/ her kurulumda yeniden üretildiği için
    // mobile/keystore.properties'te saklanır ve geri konur.
    const props = path.join(HERE, 'keystore.properties');
    if (fs.existsSync(props) && fs.existsSync(path.join(HERE, 'android'))) fs.copyFileSync(props, path.join(HERE, 'android', 'keystore.properties'));
    rememberFingerprint();
}

/**
 * Yükleme anahtarının SHA-256 parmak izi profilin app.config.json'una (android.certFingerprints): sitenin
 * /.well-known/assetlinks.json'u bir sonraki site derlemesinde onunla çıkar (kodmob-frontend/vite/well-known.js).
 * Parmak izi gizli değildir. Play App Signing'in anahtarınınki Play Console'dan elle eklenir.
 */
function rememberFingerprint() {
    const wk = createRequire(import.meta.url)('./scripts/well-known.js');
    const fp = wk.uploadKeyFingerprint(path.join(HERE, 'android'));
    const src = path.join(PM, 'app.config.json');
    if (!fp || !fs.existsSync(src)) return;
    const text = fs.readFileSync(src, 'utf-8');
    const config = JSON.parse(text);
    const list = config.android?.certFingerprints || [];
    if (list.map(wk.normalizeFingerprint).includes(fp)) return;
    config.android = { ...config.android, certFingerprints: [...list, fp] };
    const indent = (text.match(/\n( +)"/) || [, '  '])[1].length;
    fs.writeFileSync(src, JSON.stringify(config, null, indent) + '\n');
    fs.copyFileSync(src, path.join(HERE, 'app.config.json'));
    log(`yükleme anahtarının parmak izi profile yazıldı (app.config.json android.certFingerprints): sitenin /.well-known/assetlinks.json'u bir sonraki site derlemesinde.`);
    log(`Play'den dağıtımda Play Console › Uygulama bütünlüğü › Uygulama imzalama anahtarı SHA-256'sını da aynı listeye ekleyin.`);
}

/** Marka görselleri yoksa üretir: simge logo.svg'den (ya da masaüstü simgesinden), yazı uygulamanın adından. */
async function brandSources(config) {
    const marka = path.join(HERE, 'resources', 'common', 'marka');
    const logo = path.join(marka, 'logo.png'), yazi = path.join(marka, 'logo-yazi.png');
    if (fs.existsSync(logo) && fs.existsSync(yazi)) return;
    let sharp;
    try {
        sharp = createRequire(path.join(HERE, 'package.json'))('sharp');
    } catch {
        fail('sharp yok: önce npm run mobile (bağımlılıkları kurar).');
    }
    fs.mkdirSync(marka, { recursive: true });
    if (!fs.existsSync(logo)) {
        const svg = [path.join(PM, 'logo.svg'), path.join(PROFILE_DIR, 'desktop', 'icon.svg')].find((f) => fs.existsSync(f));
        if (!svg) fail(`Logo yok: ${path.relative(ROOT, path.join(PM, 'resources', 'common', 'marka', 'logo.png'))} ya da ${path.relative(ROOT, path.join(PM, 'logo.svg'))} koyun.`);
        await sharp(fs.readFileSync(svg), { density: 300 }).resize(1024, 1024, { fit: 'contain', background: { r: 0, g: 0, b: 0, alpha: 0 } }).png().toFile(logo);
        log(`logo.png ← ${path.relative(ROOT, svg)}`);
    }
    if (!fs.existsSync(yazi)) {
        const ad = String(config.appName || '').replace(/[&<>]/g, '');
        const renk = config.theme?.primaryColor || '#111827';
        const w = Math.max(400, ad.length * 120);
        const metin = `<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="240"><text x="50%" y="170" text-anchor="middle" font-family="Segoe UI, Arial, sans-serif" font-size="160" font-weight="700" fill="${renk}">${ad}</text></svg>`;
        await sharp(Buffer.from(metin)).png().toFile(yazi);
        log(`logo-yazi.png ← "${ad}" (kendi yazı logonuz için profilin resources/common/marka/logo-yazi.png'si)`);
    }
}

async function brand(config) {
    await brandSources(config);
    node('brand.js');
    node('assets.js');
}

const [cmd = 'yardim', ...rest] = process.argv.slice(2);
switch (cmd) {
    case 'install': {
        const config = sync();
        node('setup.js');                       // npm install, android/ + ios/ sıfırdan, configure
        overlay();
        await brand(config);
        node('configure.js');                   // onboarding görselleri, Android 12 açılış simgesi, cap sync
        log(`hazır. Hata ayıklama APK'sı: npm run mobile:android · Android Studio: npm run mobile:open -- android`);
        break;
    }
    case 'setup': {
        const config = sync();
        if (!fs.existsSync(path.join(HERE, 'android')) && !fs.existsSync(path.join(HERE, 'ios'))) fail('Önce: npm run mobile (ilk kurulum).');
        overlay();
        await brand(config);
        node('configure.js');
        break;
    }
    case 'android':
    case 'ios': {
        sync();
        if (!fs.existsSync(path.join(HERE, cmd))) fail(`${cmd}/ yok: önce npm run mobile.`);
        overlay();
        node('configure.js');
        node('build.js', cmd, rest[0] === 'release' ? 'release' : 'debug');
        break;
    }
    case 'sign':
        if (!fs.existsSync(path.join(HERE, 'android'))) fail('Önce: npm run mobile (ilk kurulum).');
        node('sign.js', rest[0] || 'create');
        if (fs.existsSync(path.join(HERE, 'android', 'keystore.properties'))) fs.copyFileSync(path.join(HERE, 'android', 'keystore.properties'), path.join(HERE, 'keystore.properties'));
        rememberFingerprint();
        log('Anahtar mobile/release-key.jks (depoya girmez). Kaybolursa Play\'de güncelleme yayımlanamaz: güvenli bir yere yedekleyin.');
        break;
    case 'open':
        npx('cap', 'open', rest[0] === 'ios' ? 'ios' : 'android');
        break;
    default:
        console.log(fs.readFileSync(fileURLToPath(import.meta.url), 'utf-8').split('*/')[0].replace(/^\/\*\*\n/, '').replace(/^ \* ?/gm, ''));
}
