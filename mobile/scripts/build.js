#!/usr/bin/env node

const fs = require('fs');
const path = require('path');
const { execSync } = require('child_process');

const ROOT = path.resolve(__dirname, '..');
const args = process.argv.slice(2);
const platform = args[0];
const mode = args[1] || 'debug';

if (!platform || !['android', 'ios'].includes(platform)) {
  console.error('Kullanim: node scripts/build.js <android|ios> [debug|release]');
  process.exit(1);
}

const configPath = path.join(ROOT, 'app.config.json');
if (!fs.existsSync(configPath)) {
  console.error('[HATA] app.config.json bulunamadi. Once npm run setup calistirin.');
  process.exit(1);
}
const config = JSON.parse(fs.readFileSync(configPath, 'utf-8'));

const distDir = path.join(ROOT, 'dist');
if (!fs.existsSync(distDir)) fs.mkdirSync(distDir, { recursive: true });

function run(cmd, opts = {}) {
  console.log(`> ${cmd}`);
  return execSync(cmd, { cwd: ROOT, stdio: 'inherit', ...opts });
}

// Sync before build
console.log(`\n[BUILD] ${config.appName} - ${platform} ${mode}\n`);
run('npx cap sync');

if (platform === 'android') {
  buildAndroid(mode);
} else if (platform === 'ios') {
  buildIOS(mode);
}

function buildAndroid(mode) {
  const androidDir = path.join(ROOT, 'android');
  if (!fs.existsSync(androidDir)) {
    console.error('[HATA] android/ klasoru bulunamadi. Once npm run setup calistirin.');
    process.exit(1);
  }

  const isWindows = process.platform === 'win32';
  const gradlew = isWindows
    ? path.join(androidDir, 'gradlew.bat')
    : path.join(androidDir, 'gradlew');

  if (mode === 'release') {
    console.log('\n[BUILD] Release AAB olusturuluyor...\n');
    run(`"${gradlew}" bundleRelease`, { cwd: androidDir });

    const aabSource = path.join(androidDir, 'app', 'build', 'outputs', 'bundle', 'release', 'app-release.aab');
    if (fs.existsSync(aabSource)) {
      const aabDest = path.join(distDir, `${sanitizeFilename(config.appName)}-v${config.version}.aab`);
      fs.copyFileSync(aabSource, aabDest);
      console.log(`\n[OK] AAB: ${aabDest}`);
    }

    // Also build APK for testing
    console.log('\n[BUILD] Release APK de olusturuluyor...\n');
    run(`"${gradlew}" assembleRelease`, { cwd: androidDir });

    const apkSigned = path.join(androidDir, 'app', 'build', 'outputs', 'apk', 'release', 'app-release.apk');
    const apkUnsigned = path.join(androidDir, 'app', 'build', 'outputs', 'apk', 'release', 'app-release-unsigned.apk');
    const apkSource = fs.existsSync(apkSigned) ? apkSigned : apkUnsigned;
    const isSigned = fs.existsSync(apkSigned);
    if (fs.existsSync(apkSource)) {
      const suffix = isSigned ? '' : '-unsigned';
      const apkDest = path.join(distDir, `${sanitizeFilename(config.appName)}-v${config.version}${suffix}.apk`);
      fs.copyFileSync(apkSource, apkDest);
      console.log(`[OK] APK${isSigned ? ' (imzali)' : ' (imzasiz)'}: ${apkDest}`);
    }
  } else {
    console.log('\n[BUILD] Debug APK olusturuluyor...\n');
    run(`"${gradlew}" assembleDebug`, { cwd: androidDir });

    const apkSource = path.join(androidDir, 'app', 'build', 'outputs', 'apk', 'debug', 'app-debug.apk');
    if (fs.existsSync(apkSource)) {
      const apkDest = path.join(distDir, `${sanitizeFilename(config.appName)}-v${config.version}-debug.apk`);
      fs.copyFileSync(apkSource, apkDest);
      console.log(`\n[OK] APK: ${apkDest}`);
    }
  }

  console.log(`\nCikti klasoru: ${distDir}`);
}

function buildIOS(mode) {
  if (process.platform !== 'darwin') {
    console.error('[HATA] iOS build yalnizca macOS uzerinde yapilabilir.');
    console.log('Alternatif: npm run open:ios ile Xcode\'da acip build alin.');
    process.exit(1);
  }

  const iosDir = path.join(ROOT, 'ios');
  if (!fs.existsSync(iosDir)) {
    console.error('[HATA] ios/ klasoru bulunamadi. Once npm run setup calistirin.');
    process.exit(1);
  }

  const workspace = path.join(iosDir, 'App', 'App.xcworkspace');
  const configuration = mode === 'release' ? 'Release' : 'Debug';

  console.log(`\n[BUILD] iOS ${configuration} build...\n`);
  run(`xcodebuild -workspace "${workspace}" -scheme App -configuration ${configuration} -destination "generic/platform=iOS" build`, { cwd: iosDir });

  console.log('\n[OK] iOS build tamamlandi.');
  console.log('Store icin arsiv olusturmak icin Xcode kullanin: Product > Archive');
}

function sanitizeFilename(name) {
  // Turkce harfler okunur kalsin (Magaza, degil Ma_aza)
  const TR = { ç: 'c', Ç: 'C', ğ: 'g', Ğ: 'G', ı: 'i', İ: 'I', ö: 'o', Ö: 'O', ş: 's', Ş: 'S', ü: 'u', Ü: 'U' };
  return name.replace(/[çÇğĞıİöÖşŞüÜ]/g, (c) => TR[c]).replace(/[^a-zA-Z0-9_-]/g, '_').replace(/_+/g, '_');
}
