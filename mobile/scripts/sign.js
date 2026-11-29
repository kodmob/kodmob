#!/usr/bin/env node

const fs = require('fs');
const path = require('path');
const crypto = require('crypto');
const { execSync } = require('child_process');

const ROOT = path.resolve(__dirname, '..');
const configPath = path.join(ROOT, 'app.config.json');

if (!fs.existsSync(configPath)) {
  console.error('[HATA] app.config.json bulunamadi.');
  process.exit(1);
}

const config = JSON.parse(fs.readFileSync(configPath, 'utf-8'));
const args = process.argv.slice(2);
const command = args[0] || 'create';

if (command === 'create') {
  createKeystore();
} else if (command === 'info') {
  showKeystoreInfo();
} else {
  console.log('Kullanim:');
  console.log('  node scripts/sign.js create   -> Yeni keystore olustur');
  console.log('  node scripts/sign.js info      -> Mevcut keystore bilgilerini goster');
}

function createKeystore() {
  const keystoreName = 'release-key.jks';
  const keystorePath = path.join(ROOT, keystoreName);
  const keyAlias = config.appId.replace(/\./g, '-');

  if (fs.existsSync(keystorePath)) {
    console.error(`[HATA] ${keystoreName} zaten mevcut.`);
    console.error('Mevcut keystore bilgilerini gormek icin: npm run sign:info');
    console.error('Yeniden olusturmak icin once dosyayi silin.');
    process.exit(1);
  }

  // Generate secure passwords
  const storePassword = generatePassword();
  const keyPassword = storePassword;

  // Build dname from config
  const cn = config.appName || 'App';
  const o = config.author || config.appName || 'Developer';
  const dname = `CN=${cn}, OU=Mobile, O=${o}, L=Unknown, ST=Unknown, C=TR`;

  console.log('');
  console.log('[IMZALAMA] Keystore olusturuluyor...');
  console.log(`  Dosya: ${keystoreName}`);
  console.log(`  Alias: ${keyAlias}`);
  console.log('');

  try {
    execSync(
      `keytool -genkeypair -v -storetype JKS -keyalg RSA -keysize 2048 -validity 10000 ` +
      `-keystore "${keystorePath}" -alias "${keyAlias}" ` +
      `-storepass "${storePassword}" -keypass "${keyPassword}" ` +
      `-dname "${dname}"`,
      { stdio: 'inherit' }
    );
  } catch (e) {
    console.error('[HATA] keytool komutu basarisiz. JDK kurulu oldugundan emin olun.');
    process.exit(1);
  }

  // Write keystore.properties for Gradle
  const propsPath = path.join(ROOT, 'android', 'keystore.properties');
  const propsContent = [
    `storeFile=../../${keystoreName}`,
    `storePassword=${storePassword}`,
    `keyAlias=${keyAlias}`,
    `keyPassword=${keyPassword}`,
  ].join('\n') + '\n';

  fs.writeFileSync(propsPath, propsContent, 'utf-8');

  // Inject signing config into build.gradle
  injectSigningConfig();

  console.log('');
  console.log('==============================================');
  console.log('  KEYSTORE OLUSTURULDU');
  console.log('==============================================');
  console.log('');
  console.log('  Dosyalar:');
  console.log(`    Keystore:   ${keystoreName}`);
  console.log(`    Properties: android/keystore.properties`);
  console.log('');
  console.log('  Bilgiler:');
  console.log(`    Alias:    ${keyAlias}`);
  console.log(`    Sifre:    ${storePassword}`);
  console.log('');
  console.log('  ONEMLI: Bu sifreleri guvenli bir yere kaydedin!');
  console.log('  Keystore veya sifre kaybedilirse store guncellemesi yapilamaz.');
  console.log('');
  console.log('  Bu dosyalar git\'e eklenmez (.gitignore\'da tanimli).');
  console.log('  Artik "npm run build:android:release" imzali build uretir.');
  console.log('');
}

function injectSigningConfig() {
  const buildGradlePath = path.join(ROOT, 'android', 'app', 'build.gradle');
  if (!fs.existsSync(buildGradlePath)) return;

  let content = fs.readFileSync(buildGradlePath, 'utf-8');

  // Remove existing signing injection (idempotent)
  content = content.replace(/\/\/ --- SIGNING-PROPS START ---[\s\S]*?\/\/ --- SIGNING-PROPS END ---\n?/g, '');
  content = content.replace(/\/\/ --- SIGNING-CONFIGS START ---[\s\S]*?\/\/ --- SIGNING-CONFIGS END ---\n/g, '');
  content = content.replace(/\s*signingConfig signingConfigs\.release\n?/g, '\n');

  // 1. Inject properties loading at the top (after apply plugin)
  const propsBlock = `// --- SIGNING-PROPS START ---
def keystorePropertiesFile = rootProject.file("keystore.properties")
def keystoreProperties = new Properties()
if (keystorePropertiesFile.exists()) {
    keystoreProperties.load(new FileInputStream(keystorePropertiesFile))
}
// --- SIGNING-PROPS END ---`;

  content = content.replace(
    /(apply plugin: 'com.android.application'\n)/,
    `$1\n${propsBlock}\n`
  );

  // 2. Inject signingConfigs block before buildTypes
  const signingBlock = `    // --- SIGNING-CONFIGS START ---
    signingConfigs {
        release {
            if (keystorePropertiesFile.exists()) {
                storeFile file(keystoreProperties['storeFile'])
                storePassword keystoreProperties['storePassword']
                keyAlias keystoreProperties['keyAlias']
                keyPassword keystoreProperties['keyPassword']
            }
        }
    }
    // --- SIGNING-CONFIGS END ---
`;

  content = content.replace(
    /(\s*buildTypes\s*\{)/,
    `\n${signingBlock}$1`
  );

  // 3. Add signingConfig to release buildType
  content = content.replace(
    /(buildTypes\s*\{\s*\n\s*release\s*\{)/,
    `$1\n            signingConfig signingConfigs.release`
  );

  fs.writeFileSync(buildGradlePath, content, 'utf-8');
  console.log('  [OK] build.gradle imzalama yapilandirmasi eklendi');
}

function showKeystoreInfo() {
  const keystorePath = path.join(ROOT, 'release-key.jks');
  if (!fs.existsSync(keystorePath)) {
    console.log('[BILGI] Keystore bulunamadi. Olusturmak icin: npm run sign:create');
    return;
  }

  const propsPath = path.join(ROOT, 'android', 'keystore.properties');
  if (fs.existsSync(propsPath)) {
    const props = fs.readFileSync(propsPath, 'utf-8');
    const lines = props.split('\n').filter(l => l.includes('='));
    console.log('\n[KEYSTORE BILGILERI]\n');
    for (const line of lines) {
      const [key, ...val] = line.split('=');
      const value = val.join('=');
      if (key.toLowerCase().includes('password')) {
        console.log(`  ${key}: ${'*'.repeat(value.length)}`);
      } else {
        console.log(`  ${key}: ${value}`);
      }
    }
    console.log('');
  }

  try {
    console.log('[SERTIFIKA DETAYLARI]\n');
    execSync(`keytool -list -v -keystore "${keystorePath}" -storepass "${getStorePassword()}"`, { stdio: 'inherit' });
  } catch (e) {
    console.log('Detaylari gormek icin: keytool -list -v -keystore release-key.jks');
  }
}

function getStorePassword() {
  const propsPath = path.join(ROOT, 'android', 'keystore.properties');
  if (!fs.existsSync(propsPath)) return '';
  const content = fs.readFileSync(propsPath, 'utf-8');
  const match = content.match(/storePassword=(.+)/);
  return match ? match[1].trim() : '';
}

function generatePassword() {
  const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
  const bytes = crypto.randomBytes(20);
  let password = '';
  for (let i = 0; i < 20; i++) {
    password += chars[bytes[i] % chars.length];
  }
  return password;
}
