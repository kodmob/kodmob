#!/usr/bin/env node
// Native ikon/splash kaynaklarini uretir (@capacitor/assets).
//   node scripts/assets.js            -> android + ios
//   node scripts/assets.js android    -> yalniz android
//
// resources/ yerlesimi:
//   common/   her iki platformda kullanilan dosyalar
//   android/  yalniz Android (adaptive ikon katmanlari, Android 12+ acilis ikonu)
//   ios/      yalniz iOS; ayni adli dosya common'dakini ezer (or. ios/icon-only.png)
// Her platform icin common + platform klasoru gecici bir klasorde birlestirilip
// @capacitor/assets o klasorle calistirilir.

const fs = require('fs');
const path = require('path');
const { execSync } = require('child_process');

const ROOT = path.resolve(__dirname, '..');
const RES = path.join(ROOT, 'resources');
// @capacitor/assets --assetPath'i proje kokune gore cozer; goreli olmali.
const GECICI = '.assets-tmp';

// @capacitor/assets'in okudugu dosya adlari (marka/ ve onboarding/ bilincli olarak disarida)
const DOSYALAR = ['icon-only.png', 'icon-foreground.png', 'icon-background.png', 'splash.png', 'splash-dark.png'];
// scripts/brand.js ile ayni: koyu zemin app.config.json > theme.darkBackgroundColor
const RENK = (() => {
  let koyu = '#0f172a';
  try {
    koyu = JSON.parse(fs.readFileSync(path.join(ROOT, 'app.config.json'), 'utf-8')).theme?.darkBackgroundColor || koyu;
  } catch {}
  return { zemin: '#ffffff', koyuZemin: koyu };
})();

const istenen = process.argv[2];
const platformlar = istenen ? [istenen] : ['android', 'ios'];
for (const p of platformlar) {
  if (!['android', 'ios'].includes(p)) {
    console.error('Kullanim: node scripts/assets.js [android|ios]');
    process.exit(1);
  }
}

function birlestir(platform) {
  const hedef = path.join(ROOT, GECICI);
  fs.rmSync(hedef, { recursive: true, force: true });
  fs.mkdirSync(hedef, { recursive: true });
  const kaynak = {};
  for (const klasor of ['common', platform]) {
    for (const ad of DOSYALAR) {
      const f = path.join(RES, klasor, ad);
      if (fs.existsSync(f)) {
        fs.copyFileSync(f, path.join(hedef, ad));
        kaynak[ad] = `${klasor}/${ad}`;
      }
    }
  }
  return kaynak;
}

// Android 12+ SplashScreen API'si tam ekran splash'i degil, daire icindeki ikonu gosterir.
// configure.js styles.xml'de @drawable/splash_icon'u kullanir (dosya varsa).
function androidAcilisIkonu() {
  const kaynak = path.join(RES, 'android', 'splash-icon.png');
  const resDir = path.join(ROOT, 'android', 'app', 'src', 'main', 'res', 'drawable-nodpi');
  if (!fs.existsSync(kaynak) || !fs.existsSync(path.dirname(resDir))) return;
  fs.mkdirSync(resDir, { recursive: true });
  fs.copyFileSync(kaynak, path.join(resDir, 'splash_icon.png'));
  console.log('  [OK] android/.../drawable-nodpi/splash_icon.png (Android 12+ acilis ikonu)');
}

// Push bildirimi kucuk ikonu (AndroidManifest: com.google.firebase.messaging.default_notification_icon
// -> @drawable/ic_stat_bildirim). 24dp; yogunluk basina ayri PNG.
async function androidBildirimIkonu() {
  const kaynak = path.join(RES, 'android', 'bildirim-ikonu.png');
  const res = path.join(ROOT, 'android', 'app', 'src', 'main', 'res');
  if (!fs.existsSync(kaynak) || !fs.existsSync(res)) return;
  const sharp = require('sharp');
  const yogunluk = { mdpi: 24, hdpi: 36, xhdpi: 48, xxhdpi: 72, xxxhdpi: 96 };
  for (const [ad, px] of Object.entries(yogunluk)) {
    const dir = path.join(res, `drawable-${ad}`);
    fs.mkdirSync(dir, { recursive: true });
    await sharp(kaynak).resize(px, px).png({ compressionLevel: 9 }).toFile(path.join(dir, 'ic_stat_bildirim.png'));
  }
  console.log('  [OK] android/.../drawable-*dpi/ic_stat_bildirim.png (bildirim ikonu)');
}

// iOS: MainViewController'in yukleme kaplamasindaki logo (UIImage(named: "LaunchLogo")).
// Tam ekran Splash gorseli 120pt kutuya sigdirilinca logo cok kucuk kaliyordu.
async function iosYuklemeLogosu() {
  const kaynak = path.join(RES, 'ios', 'launch-logo.png');
  const xcassets = path.join(ROOT, 'ios', 'App', 'App', 'Assets.xcassets');
  if (!fs.existsSync(kaynak) || !fs.existsSync(xcassets)) return;
  const sharp = require('sharp');
  const dir = path.join(xcassets, 'LaunchLogo.imageset');
  fs.mkdirSync(dir, { recursive: true });
  const images = [];
  for (const olcek of [1, 2, 3]) {
    const ad = `launch-logo@${olcek}x.png`;
    await sharp(kaynak).resize(120 * olcek, 120 * olcek).png({ compressionLevel: 9 }).toFile(path.join(dir, ad));
    images.push({ filename: ad, idiom: 'universal', scale: `${olcek}x` });
  }
  fs.writeFileSync(path.join(dir, 'Contents.json'), JSON.stringify({ images, info: { author: 'xcode', version: 1 } }, null, 2) + '\n');
  console.log('  [OK] ios/.../Assets.xcassets/LaunchLogo.imageset (yukleme kaplamasi logosu)');
}

(async () => {
  for (const platform of platformlar) {
    if (!fs.existsSync(path.join(ROOT, platform))) {
      console.warn(`[ATLANDI] ${platform}/ native projesi yok (once npm run setup)`);
      continue;
    }
    console.log(`\n[${platform.toUpperCase()}] kaynaklar birlestiriliyor...`);
    const kaynak = birlestir(platform);
    Object.entries(kaynak).forEach(([ad, k]) => console.log(`  ${ad.padEnd(20)} <- resources/${k}`));
    execSync(
      `npx capacitor-assets generate --${platform} --assetPath ${GECICI}` +
        ` --iconBackgroundColor "${RENK.zemin}" --iconBackgroundColorDark "${RENK.koyuZemin}"` +
        ` --splashBackgroundColor "${RENK.zemin}" --splashBackgroundColorDark "${RENK.koyuZemin}"`,
      { cwd: ROOT, stdio: 'inherit' }
    );
    if (platform === 'android') {
      androidAcilisIkonu();
      await androidBildirimIkonu();
    }
    if (platform === 'ios') await iosYuklemeLogosu();
  }
})()
  .catch((e) => {
    console.error(e.message || e);
    process.exitCode = 1;
  })
  .finally(() => fs.rmSync(path.join(ROOT, GECICI), { recursive: true, force: true }));
