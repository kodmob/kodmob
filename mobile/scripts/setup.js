#!/usr/bin/env node

const fs = require('fs');
const path = require('path');
const { execSync } = require('child_process');

const ROOT = path.resolve(__dirname, '..');

// --- Parse CLI args ---
const args = process.argv.slice(2);
let configSource = null;
const configIdx = args.indexOf('--config');
if (configIdx !== -1 && args[configIdx + 1]) {
  configSource = path.resolve(args[configIdx + 1]);
}

// --- Load or copy config ---
const targetConfigPath = path.join(ROOT, 'app.config.json');

if (configSource) {
  if (!fs.existsSync(configSource)) {
    console.error(`[HATA] Config dosyasi bulunamadi: ${configSource}`);
    process.exit(1);
  }
  fs.copyFileSync(configSource, targetConfigPath);
  console.log(`[OK] Config yuklendi: ${configSource}`);
}

if (!fs.existsSync(targetConfigPath)) {
  console.error('[HATA] app.config.json bulunamadi!');
  console.error('Lutfen app.config.json dosyasini duzenleyin veya --config ile belirtin.');
  process.exit(1);
}

const config = JSON.parse(fs.readFileSync(targetConfigPath, 'utf-8'));

// --- Validate config ---
const required = ['appId', 'appName', 'url'];
for (const field of required) {
  if (!config[field]) {
    console.error(`[HATA] app.config.json icinde "${field}" alani zorunludur!`);
    process.exit(1);
  }
}

if (!/^[a-z][a-z0-9]*(\.[a-z][a-z0-9]*){2,}$/i.test(config.appId)) {
  console.error(`[HATA] Gecersiz appId: "${config.appId}"`);
  console.error('Ornek: com.sirketadi.uygulamaadi');
  process.exit(1);
}

console.log('');
console.log('==============================================');
console.log(`  ${config.appName}`);
console.log(`  ${config.appId} v${config.version || '1.0.0'}`);
console.log(`  URL: ${config.url}`);
console.log('==============================================');
console.log('');

function run(cmd, opts = {}) {
  console.log(`> ${cmd}`);
  execSync(cmd, { cwd: ROOT, stdio: 'inherit', ...opts });
}

// --- Step 1: Ensure www directory ---
const wwwDir = path.join(ROOT, 'www');
if (!fs.existsSync(wwwDir)) fs.mkdirSync(wwwDir, { recursive: true });

// Generate initial capacitor.config.json (needed before cap add)
const { generateCapacitorConfig, generateIndexHtml, generateOfflineHtml } = require('./configure');
generateCapacitorConfig(config);
generateIndexHtml(config);
generateOfflineHtml(config);

// --- Step 2: Install dependencies ---
console.log('[1/5] Bagimliliklar yukleniyor...\n');
run('npm install');

// --- Step 3: Remove existing platforms ---
console.log('\n[2/5] Platformlar hazirlaniyor...\n');
['android', 'ios'].forEach(platform => {
  const dir = path.join(ROOT, platform);
  if (fs.existsSync(dir)) {
    console.log(`  Eski ${platform}/ kaldiriliyor...`);
    fs.rmSync(dir, { recursive: true, force: true });
  }
});

// --- Step 4: Add platforms ---
console.log('\n[3/5] Android ekleniyor...\n');
run('npx cap add android');

console.log('\n[4/5] iOS ekleniyor...\n');
run('npx cap add ios');

// --- Step 5: Configure native projects ---
console.log('\n[5/5] Native projeler yapilandiriliyor...\n');
const { configure } = require('./configure');
configure(config);

// --- Step 6: Resources directory ---
const resourcesDir = path.join(ROOT, 'resources');
if (!fs.existsSync(resourcesDir)) fs.mkdirSync(resourcesDir, { recursive: true });
for (const d of ['common/marka', 'common/onboarding', 'android', 'ios']) {
  const dir = path.join(resourcesDir, d);
  if (!fs.existsSync(dir)) fs.mkdirSync(dir, { recursive: true });
}

// --- Done ---
console.log('');
console.log('==============================================');
console.log('  KURULUM TAMAMLANDI!');
console.log('==============================================');
console.log('');
console.log('Sonraki adimlar:');
console.log('');
console.log('  1. Ikon ve splash ekleyin:');
console.log('     resources/common/marka/logo.png       (seffaf logo)');
console.log('     resources/common/marka/logo-yazi.png  (seffaf yazi)');
console.log('     Sonra: npm run brand && npm run icons   (ayrinti: resources/README.md)');
console.log('');
console.log('  1b. Onboarding slider gorselleri ekleyin (app.config.json > onboarding.slides):');
console.log('     resources/common/onboarding/<slides[].image>  (or. slider-1.png)');
console.log('     Sonra: npm run configure');
console.log('');
console.log('  2. Android icin:');
console.log('     npm run open:android     -> Android Studio\'da ac');
console.log('     npm run build:android    -> Debug APK olustur');
console.log('     npm run build:android:release -> Release AAB olustur');
console.log('');
console.log('  3. iOS icin (macOS gerekli):');
console.log('     npm run open:ios         -> Xcode\'da ac');
console.log('     npm run build:ios        -> Debug build');
console.log('');
console.log('  4. Baska uygulama icin:');
console.log('     Yeni config olusturun: configs/yeniuygulama.json');
console.log('     npm run setup -- --config configs/yeniuygulama.json');
console.log('');
