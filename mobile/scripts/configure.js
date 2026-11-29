#!/usr/bin/env node

const fs = require('fs');
const path = require('path');
const { execSync } = require('child_process');
const wellKnown = require('./well-known');

const ROOT = path.resolve(__dirname, '..');

function loadConfig() {
  const configPath = path.join(ROOT, 'app.config.json');
  if (!fs.existsSync(configPath)) {
    console.error('[HATA] app.config.json bulunamadi!');
    process.exit(1);
  }
  return JSON.parse(fs.readFileSync(configPath, 'utf-8'));
}

function writeFile(filePath, content) {
  const dir = path.dirname(filePath);
  if (!fs.existsSync(dir)) fs.mkdirSync(dir, { recursive: true });
  fs.writeFileSync(filePath, content, 'utf-8');
}

function readFile(filePath) {
  if (!fs.existsSync(filePath)) return null;
  return fs.readFileSync(filePath, 'utf-8');
}

function replaceInFile(filePath, replacements) {
  let content = readFile(filePath);
  if (!content) {
    console.warn(`  [UYARI] Dosya bulunamadi: ${filePath}`);
    return;
  }
  for (const [pattern, replacement] of replacements) {
    if (pattern instanceof RegExp) {
      content = content.replace(pattern, replacement);
    } else {
      content = content.split(pattern).join(replacement);
    }
  }
  fs.writeFileSync(filePath, content, 'utf-8');
}

// --- Capacitor Config ---
function generateCapacitorConfig(config) {
  const capConfig = {
    appId: config.appId,
    appName: config.appName,
    webDir: 'www',
    server: {
      url: config.url,
      cleartext: config.android?.allowCleartext || config.url.startsWith('http://'),
      errorPath: 'offline.html',
    },
    ios: {
      // WKWebView icerigi safe area'ya gore otomatik pay birakir (ust status bar ve alt home indicator)
      contentInset: 'always',
    },
    plugins: {
      SplashScreen: {
        launchAutoHide: config.display?.splashAutoHide !== false,
        launchShowDuration: config.display?.splashShowDuration || 2500,
        backgroundColor: config.display?.splashBackgroundColor || config.theme?.backgroundColor || '#FFFFFF',
        showSpinner: true,
        spinnerColor: config.theme?.primaryColor || '#4A90D9',
        androidScaleType: 'CENTER_CROP',
      },
      StatusBar: {
        style: config.theme?.statusBarStyle === 'light' ? 'LIGHT' : 'DARK',
        backgroundColor: config.theme?.statusBarColor || config.theme?.primaryColor || '#FFFFFF',
      },
      // Capacitor 8 cekirdek SystemBars eklentisi varsayilan olarak inset'leri WebView'e de
      // aktarir (env(safe-area-inset-*) + --safe-area-inset-* CSS degiskenleri). MainActivity
      // WebView'i sistem cubuklari kadar margin ile zaten kucultuyor; ikisi birlikte alt menunun
      // altinda cift bosluk birakiyordu (gorev cubugu/3 tuslu gezinme). Inset'ler native'de.
      SystemBars: {
        insetsHandling: 'disable',
      },
      // iOS: uygulama acikken gelen push da banner/ses/rozet olarak gosterilsin (varsayilan da bu;
      // acikca yazildi). Android'de on plandaki bildirimi site uygulama ici uyari olarak gosterir.
      FirebaseMessaging: {
        presentationOptions: ['alert', 'badge', 'sound'],
      },
    },
  };

  if (config.advanced?.appendUserAgent) {
    capConfig.server.appendUserAgent = config.advanced.appendUserAgent;
  }
  if (config.advanced?.userAgent) {
    capConfig.server.overrideUserAgent = config.advanced.userAgent;
  }
  if (config.navigation?.allowedDomains && config.navigation.allowedDomains[0] !== '*') {
    capConfig.server.allowNavigation = config.navigation.allowedDomains;
  }

  const outPath = path.join(ROOT, 'capacitor.config.json');
  writeFile(outPath, JSON.stringify(capConfig, null, 2));
  console.log('  [OK] capacitor.config.json');
}

// --- Android ---
function configureAndroid(config) {
  const base = path.join(ROOT, 'android');
  if (!fs.existsSync(base)) {
    console.log('  [ATLANDI] android/ klasoru bulunamadi');
    return;
  }
  console.log('  Android yapilandiriliyor...');

  // -- variables.gradle --
  const varsPath = path.join(base, 'variables.gradle');
  if (fs.existsSync(varsPath)) {
    replaceInFile(varsPath, [
      [/minSdkVersion\s*=\s*\d+/, `minSdkVersion = ${config.android?.minSdk || 24}`],
      [/compileSdkVersion\s*=\s*\d+/, `compileSdkVersion = ${config.android?.compileSdk || config.android?.targetSdk || 35}`],
      [/targetSdkVersion\s*=\s*\d+/, `targetSdkVersion = ${config.android?.targetSdk || 35}`],
    ]);
    console.log('    [OK] variables.gradle');
  }

  // -- app/build.gradle --
  const buildGradlePath = path.join(base, 'app', 'build.gradle');
  if (fs.existsSync(buildGradlePath)) {
    replaceInFile(buildGradlePath, [
      // Hem eski (versionCode 22) hem yeni Gradle (versionCode = 22) sozdizimini tanir, mevcut bicimi korur
      [/versionCode(\s*=\s*|\s+)\d+/, (_, ayrac) => `versionCode${ayrac}${config.versionCode || 1}`],
      [/versionName(\s*=\s*|\s+)"[^"]*"/, (_, ayrac) => `versionName${ayrac}"${config.version || '1.0.0'}"`],
    ]);
    console.log('    [OK] app/build.gradle');
  }

  // -- strings.xml --
  const stringsPath = path.join(base, 'app', 'src', 'main', 'res', 'values', 'strings.xml');
  if (fs.existsSync(stringsPath)) {
    replaceInFile(stringsPath, [
      [/<string name="app_name">[^<]*<\/string>/, `<string name="app_name">${escapeXml(config.appName)}</string>`],
      [/<string name="title_activity_main">[^<]*<\/string>/, `<string name="title_activity_main">${escapeXml(config.appName)}</string>`],
    ]);
    console.log('    [OK] strings.xml');
  }

  // -- colors.xml --
  const colorsPath = path.join(base, 'app', 'src', 'main', 'res', 'values', 'colors.xml');
  const primary = config.theme?.primaryColor || '#4A90D9';
  const primaryDark = darkenColor(primary, 20);
  writeFile(colorsPath, `<?xml version="1.0" encoding="utf-8"?>
<resources>
    <color name="colorPrimary">${primary}</color>
    <color name="colorPrimaryDark">${primaryDark}</color>
    <color name="colorAccent">${primary}</color>
</resources>
`);
  console.log('    [OK] colors.xml');

  // -- styles.xml / themes --
  const stylesPath = path.join(base, 'app', 'src', 'main', 'res', 'values', 'styles.xml');
  if (fs.existsSync(stylesPath)) {
    const statusBarColor = config.theme?.statusBarColor || primary;
    const navBarColor = config.theme?.navigationBarColor || '#FFFFFF';
    const splashBg = config.display?.splashBackgroundColor || config.theme?.backgroundColor || '#FFFFFF';
    // Android 12+ acilis ekrani tam ekran splash'i degil, daire maskeli bir ikonu gosterir;
    // resources/android/splash-icon.png varsa onu kullan (bkz. scripts/assets.js).
    const splashIconSrc = path.join(ROOT, 'resources', 'android', 'splash-icon.png');
    let splashIcon = '@drawable/splash';
    if (fs.existsSync(splashIconSrc)) {
      const nodpi = path.join(base, 'app', 'src', 'main', 'res', 'drawable-nodpi');
      fs.mkdirSync(nodpi, { recursive: true });
      fs.copyFileSync(splashIconSrc, path.join(nodpi, 'splash_icon.png'));
      splashIcon = '@drawable/splash_icon';
    }
    const statusBarLightIcons = isLightColor(statusBarColor);
    const navBarLightIcons = isLightColor(navBarColor);
    // windowOptOutEdgeToEdgeEnforcement targetSdk 36'da islevsiz oldugundan (Android artik zorla
    // edge-to-edge uyguluyor) buna guvenmiyoruz; MainActivity/OnboardingActivity kodu, pencere
    // arkaplanini ve WebView/kok layout sinirlarini gercek sistem bari inset'lerine gore manuel
    // yonetiyor (bkz. fixMainActivity, configureOnboardingAndroid). windowBackground beyaz, cunku
    // edge-to-edge'te statusBarColor/navigationBarColor API 35+'ta islevsiz olup pencere
    // arkaplani gorunur hale geliyor.
    writeFile(stylesPath, `<?xml version="1.0" encoding="utf-8"?>
<resources xmlns:tools="http://schemas.android.com/tools">
    <style name="AppTheme" parent="Theme.AppCompat.Light.DarkActionBar">
        <item name="colorPrimary">${primary}</item>
        <item name="colorPrimaryDark">${primaryDark}</item>
        <item name="colorAccent">${primary}</item>
        <item name="android:windowBackground">#FFFFFF</item>
        <item name="android:statusBarColor">${statusBarColor}</item>
        <item name="android:navigationBarColor">${navBarColor}</item>
        <item name="android:windowLightStatusBar" tools:targetApi="23">${statusBarLightIcons}</item>
        <item name="android:windowLightNavigationBar" tools:targetApi="27">${navBarLightIcons}</item>
    </style>
    <style name="AppTheme.NoActionBar" parent="Theme.AppCompat.DayNight.NoActionBar">
        <item name="windowActionBar">false</item>
        <item name="windowNoTitle">true</item>
        <item name="android:windowBackground">#FFFFFF</item>
        <item name="android:statusBarColor">${statusBarColor}</item>
        <item name="android:navigationBarColor">${navBarColor}</item>
        <item name="android:windowLightStatusBar" tools:targetApi="23">${statusBarLightIcons}</item>
        <item name="android:windowLightNavigationBar" tools:targetApi="27">${navBarLightIcons}</item>
    </style>
    <style name="AppTheme.NoActionBarLaunch" parent="Theme.SplashScreen">
        <item name="windowSplashScreenBackground">${splashBg}</item>
        <item name="windowSplashScreenAnimatedIcon">${splashIcon}</item>
        <item name="windowSplashScreenAnimationDuration">200</item>
        <item name="postSplashScreenTheme">@style/AppTheme.NoActionBar</item>
        <item name="android:windowBackground">#FFFFFF</item>
        <item name="android:statusBarColor">${statusBarColor}</item>
        <item name="android:navigationBarColor">${navBarColor}</item>
        <item name="android:windowLightStatusBar" tools:targetApi="23">${statusBarLightIcons}</item>
        <item name="android:windowLightNavigationBar" tools:targetApi="27">${navBarLightIcons}</item>
    </style>
    <style name="AppTheme.Onboarding" parent="Theme.AppCompat.DayNight.NoActionBar">
        <item name="windowActionBar">false</item>
        <item name="windowNoTitle">true</item>
        <item name="android:windowBackground">#FFFFFF</item>
        <item name="android:statusBarColor">#FFFFFF</item>
        <item name="android:navigationBarColor">#FFFFFF</item>
        <item name="android:windowLightStatusBar" tools:targetApi="23">true</item>
        <item name="android:windowLightNavigationBar" tools:targetApi="27">true</item>
    </style>
</resources>
`);
    console.log('    [OK] styles.xml');
  }

  // -- MainActivity.java: disable edge-to-edge --
  fixMainActivity(config, base);

  // -- Play Core (uygulama ici guncelleme) bagimliligi --
  const buildGradlePathForUpdate = path.join(base, 'app', 'build.gradle');
  const buildGradleContentForUpdate = readFile(buildGradlePathForUpdate);
  if (buildGradleContentForUpdate && !buildGradleContentForUpdate.includes('com.google.android.play:app-update')) {
    const updated = buildGradleContentForUpdate.replace(
      /(implementation "androidx\.core:core-splashscreen:\$coreSplashScreenVersion"\n)/,
      `$1    implementation "com.google.android.play:app-update:2.1.0"\n`
    );
    fs.writeFileSync(buildGradlePathForUpdate, updated, 'utf-8');
    console.log('    [OK] build.gradle (Play Core app-update eklendi)');
  }

  // -- Google Play Billing bagimliligi --
  const buildGradleContentForBilling = readFile(buildGradlePathForUpdate);
  if (buildGradleContentForBilling && !buildGradleContentForBilling.includes('com.android.billingclient:billing')) {
    const updated = buildGradleContentForBilling.replace(
      /(implementation "androidx\.core:core-splashscreen:\$coreSplashScreenVersion"\n)/,
      `$1    implementation "com.android.billingclient:billing:9.1.0"\n`
    );
    fs.writeFileSync(buildGradlePathForUpdate, updated, 'utf-8');
    console.log('    [OK] build.gradle (Play Billing eklendi)');
  }

  // -- AppBilling native plugin (JS: Capacitor.Plugins.AppBilling.purchase) --
  configureBillingAndroid(config, base);

  // -- signing config in build.gradle --
  const buildGradleContent = readFile(buildGradlePath);
  const propsPath = path.join(base, 'keystore.properties');
  if (fs.existsSync(propsPath) && buildGradleContent && !buildGradleContent.includes('SIGNING-PROPS START')) {
    injectSigningIntoBuildGradle(buildGradlePath);
    console.log('    [OK] build.gradle signing config');
  }

  // -- AndroidManifest.xml: permissions & orientation --
  const manifestPath = path.join(base, 'app', 'src', 'main', 'AndroidManifest.xml');
  if (fs.existsSync(manifestPath)) {
    let manifest = readFile(manifestPath);

    // Remove existing permission lines we manage
    manifest = manifest.replace(/\s*<uses-permission android:name="android\.permission\.(CAMERA|RECORD_AUDIO|ACCESS_FINE_LOCATION|ACCESS_COARSE_LOCATION|POST_NOTIFICATIONS)"[^/]*\/>/g, '');
    manifest = manifest.replace(/\s*<uses-feature android:name="android\.hardware\.(camera|camera\.autofocus|location\.gps|microphone)"[^/]*\/>/g, '');

    // Build permission block
    const perms = [];
    // CAMERA izni Google Play'de "kamera donanimi zorunlu" sayilir; kamerasiz tablet/Chromebook
    // cihazlar uygulamayi magazada goremez. Kamera/konum/mikrofon istege bagli: foto galeriden de
    // secilebiliyor, konum elle girilebiliyor.
    if (config.permissions?.camera) {
      perms.push('    <uses-feature android:name="android.hardware.camera" android:required="false" />');
      perms.push('    <uses-feature android:name="android.hardware.camera.autofocus" android:required="false" />');
    }
    if (config.permissions?.geolocation) perms.push('    <uses-feature android:name="android.hardware.location.gps" android:required="false" />');
    if (config.permissions?.microphone) perms.push('    <uses-feature android:name="android.hardware.microphone" android:required="false" />');
    if (config.permissions?.camera) perms.push('    <uses-permission android:name="android.permission.CAMERA" />');
    if (config.permissions?.microphone) perms.push('    <uses-permission android:name="android.permission.RECORD_AUDIO" />');
    if (config.permissions?.geolocation) {
      perms.push('    <uses-permission android:name="android.permission.ACCESS_FINE_LOCATION" />');
      perms.push('    <uses-permission android:name="android.permission.ACCESS_COARSE_LOCATION" />');
    }
    if (config.permissions?.notifications) perms.push('    <uses-permission android:name="android.permission.POST_NOTIFICATIONS" />');

    if (perms.length > 0) {
      const permBlock = perms.join('\n');
      manifest = manifest.replace(/<manifest([^>]*)>/, `<manifest$1>\n${permBlock}`);
    }

    // Android 11+ paket gorunurlugu: <queries> olmadan resolveActivity(IMAGE_CAPTURE) null doner ve
    // Capacitor'un dosya secicisi kamerayi hic acamaz ("Media capture intent could not be launched",
    // galeriye duser). Kamera aciksa fotograf/video cekme niyetleri bildirilir.
    manifest = manifest.replace(/\s*<!-- tv:queries -->[\s\S]*?<\/queries>/, '');
    if (config.permissions?.camera) {
      const queries = [
        '    <!-- tv:queries -->',
        '    <queries>',
        '        <intent><action android:name="android.media.action.IMAGE_CAPTURE" /></intent>',
        '        <intent><action android:name="android.media.action.VIDEO_CAPTURE" /></intent>',
        '    </queries>',
      ].join('\n');
      manifest = manifest.replace(/(\n\s*<application\b)/, `\n${queries}\n$1`);
    }

    // Orientation
    const orientation = config.display?.orientation || 'portrait';
    const orientMap = {
      portrait: 'portrait',
      landscape: 'landscape',
      both: 'unspecified',
      auto: 'fullSensor',
    };
    const androidOrientation = orientMap[orientation] || 'portrait';
    manifest = manifest.replace(
      /android:screenOrientation="[^"]*"/,
      `android:screenOrientation="${androidOrientation}"`
    );
    if (!manifest.includes('android:screenOrientation')) {
      manifest = manifest.replace(
        /(<activity[\s\S]*?)(>)/,
        `$1\n            android:screenOrientation="${androidOrientation}"$2`
      );
    }

    // Cleartext traffic
    if (config.android?.allowCleartext || config.url.startsWith('http://')) {
      if (!manifest.includes('usesCleartextTraffic')) {
        manifest = manifest.replace(
          /(<application[\s\S]*?)(>)/,
          `$1\n        android:usesCleartextTraffic="true"$2`
        );
      }
    }

    fs.writeFileSync(manifestPath, bosSatirTopla(manifest), 'utf-8');
    console.log('    [OK] AndroidManifest.xml');
  }

  // -- AndroidManifest.xml: App Links (deep linking) --
  configureAppLinksAndroid(config, base);

  // -- Onboarding slider --
  configureOnboardingAndroid(config, base);

  // -- Push notifications (FCM) --
  configurePushNotificationsAndroid(config, base);

  // -- Uygulama ici reklam (AdMob) --
  configureAdMobAndroid(config, base);
}

// --- Uygulama ici reklam (Google AdMob, @capacitor-community/admob) ---
// Gosterimi site yonetir (sitenin kendi betigi). Burada yalniz
// uygulamaya derlenmesi gereken AdMob UYGULAMA kimligi (ca-app-pub-XXXX~YYYY):
//   app.config.json > admob.androidAppId / admob.iosAppId (AdMob > Uygulamalar > Uygulama ayarlari)
// Google Mobile Ads SDK bu kimlik olmadan uygulamayi ACILISTA COKERTIR; bu yuzden bos birakilirsa
// Google'in herkese acik test kimligi yazilir (yalniz test reklamlari calisir) ve uyari verilir.
const ADMOB_TEST_UYGULAMA = {
  android: 'ca-app-pub-3940256099942544~3347511713',
  ios: 'ca-app-pub-3940256099942544~1458002511',
};
const ADMOB_KIMLIK_KALIBI = /^ca-app-pub-\d{10,20}~\d{6,14}$/;

function admobUygulamaKimligi(config, platform) {
  const alan = platform === 'ios' ? 'iosAppId' : 'androidAppId';
  const deger = String(config.admob?.[alan] || '').trim();
  if (deger && !ADMOB_KIMLIK_KALIBI.test(deger)) {
    throw new Error(`app.config.json admob.${alan} gecersiz: "${deger}" (beklenen: ca-app-pub-1234567890123456~1234567890)`);
  }
  if (!deger) {
    console.log(`    [UYARI] AdMob ${platform}: admob.${alan} bos -> Google TEST uygulama kimligi yazildi (gercek reklam/gelir YOK). Magazaya cikmadan once doldurun.`);
    return ADMOB_TEST_UYGULAMA[platform];
  }
  return deger;
}

function configureAdMobAndroid(config, androidBase) {
  const manifestPath = path.join(androidBase, 'app', 'src', 'main', 'AndroidManifest.xml');
  if (!fs.existsSync(manifestPath)) return;
  let manifest = readFile(manifestPath).replace(/\r\n/g, '\n');
  manifest = manifest.replace(/\n?[ \t]*<!-- tv:admob -->[\s\S]*?<!-- \/tv:admob -->\n?/g, '\n');
  const kimlik = admobUygulamaKimligi(config, 'android');
  // OPTIMIZE_*: SDK baslatmasini ve reklam yuklemesini arka plan is parcacigina alir (acilis/ANR).
  const blok = `
        <!-- tv:admob -->
        <meta-data android:name="com.google.android.gms.ads.APPLICATION_ID" android:value="${escapeXml(kimlik)}" />
        <meta-data android:name="com.google.android.gms.ads.flag.OPTIMIZE_INITIALIZATION" android:value="true" />
        <meta-data android:name="com.google.android.gms.ads.flag.OPTIMIZE_AD_LOADING" android:value="true" />
        <!-- /tv:admob -->
`;
  manifest = manifest.replace(/(\s*<provider)/, `${blok}$1`);
  fs.writeFileSync(manifestPath, bosSatirTopla(manifest), 'utf-8');
  console.log(`    [OK] AdMob uygulama kimligi (Android): ${kimlik}`);
}

// Google'in SKAdNetwork kimligi (iOS 14+ reklam atfi). Arabulucu ag eklenirse genisletilir.
const SKADNETWORK_KIMLIKLERI = ['cstr6suwn9.skadnetwork'];

function configureAdMobIOS(config, iosBase) {
  const plistPath = path.join(iosBase, 'App', 'App', 'Info.plist');
  if (!fs.existsSync(plistPath)) return;
  let plist = readFile(plistPath).replace(/\r\n/g, '\n');
  const kimlik = admobUygulamaKimligi(config, 'ios');
  plist = plist.replace(/\s*<key>GADApplicationIdentifier<\/key>\s*<string>[^<]*<\/string>/, '');
  plist = plist.replace(/\s*<key>SKAdNetworkItems<\/key>\s*<array>[\s\S]*?<\/array>/, '');
  const ogeler = SKADNETWORK_KIMLIKLERI
    .map((k) => `\t\t<dict>\n\t\t\t<key>SKAdNetworkIdentifier</key>\n\t\t\t<string>${k}</string>\n\t\t</dict>`)
    .join('\n');
  plist = plist.replace(
    '</dict>\n</plist>',
    `\t<key>GADApplicationIdentifier</key>\n\t<string>${escapeXml(kimlik)}</string>\n\t<key>SKAdNetworkItems</key>\n\t<array>\n${ogeler}\n\t</array>\n</dict>\n</plist>`
  );
  fs.writeFileSync(plistPath, plist, 'utf-8');
  console.log(`    [OK] AdMob uygulama kimligi (iOS): ${kimlik}`);
}

// --- Android Push Notifications (FCM) ---
// Bildirimleri @capacitor-firebase/messaging eklentisi alir (kendi MessagingService'i var);
// token kaydi ve dokunma yonlendirmesi sitede (sitenin betigi), gonderim sunucuda
// (FCM). Burada yalniz yerel ayarlar:
//   - resources/android/google-services.json -> android/app/ (Firebase Console > Proje Ayarlari)
//     Dosya yoksa app/build.gradle google-services eklentisini uygulamaz; uygulama calisir ama
//     token alinamaz (site tarafi bunu sessizce atlar).
//   - varsayilan bildirim ikonu/rengi/kanali (manifest meta-data)
//   - MainActivity'de BILDIRIM_AC eylemi: sunucu FCM mesajlarinda click_action olarak gonderir
//     (Kodmob: sabit "kodmob.BILDIRIM_AC", kodmob-core Core\Push\Fcm::CLICK_ACTION; "<appId>.BILDIRIM_AC"
//     kendi sunucusunu kullanan projeler icin). Firebase eylemi uygulamanin kendi paketine sinirlar.
//     Bildirime dokununca dogrudan MainActivity acilir (baslatici OnboardingActivity atlanir,
//     yoksa bildirimin verisi aradaki activity'de kaybolurdu).
const PUSH_KANAL_ID = 'genel';
const PUSH_TIKLAMA_EYLEMI = 'BILDIRIM_AC';
const KODMOB_TIKLAMA_EYLEMI = 'kodmob.BILDIRIM_AC';

function configurePushNotificationsAndroid(config, androidBase) {
  const packagePath = config.appId.replace(/\./g, '/');
  const eskiServis = path.join(androidBase, 'app', 'src', 'main', 'java', packagePath, 'MyFirebaseMessagingService.java');
  const manifestPath = path.join(androidBase, 'app', 'src', 'main', 'AndroidManifest.xml');
  const buildGradlePath = path.join(androidBase, 'app', 'build.gradle');
  const googleServicesHedef = path.join(androidBase, 'app', 'google-services.json');
  const googleServicesKaynak = path.join(ROOT, 'resources', 'android', 'google-services.json');
  const enabled = config.pushNotifications?.enabled !== false;

  // Eski elle yazilmis servis (eklentinin servisiyle cakisir: MESSAGING_EVENT'i yalniz biri alir)
  if (fs.existsSync(eskiServis)) fs.unlinkSync(eskiServis);
  const gradle = readFile(buildGradlePath);
  if (gradle) {
    const temiz = gradle.replace(
      /\s*implementation platform\('com\.google\.firebase:firebase-bom:[^']*'\)\n\s*implementation 'com\.google\.firebase:firebase-messaging'\n/,
      '\n'
    );
    if (temiz !== gradle) fs.writeFileSync(buildGradlePath, temiz, 'utf-8');
  }

  if (enabled && fs.existsSync(googleServicesKaynak)) {
    fs.copyFileSync(googleServicesKaynak, googleServicesHedef);
    console.log('    [OK] google-services.json (resources/android -> android/app)');
  }

  if (fs.existsSync(manifestPath)) {
    let manifest = readFile(manifestPath).replace(/\r\n/g, '\n');
    manifest = manifest.replace(/\n?[ \t]*<service\b[^>]*android:name="\.MyFirebaseMessagingService"[\s\S]*?<\/service>\n?/, '\n');
    manifest = manifest.replace(/\n?[ \t]*<!-- tv:push -->[\s\S]*?<!-- \/tv:push -->\n?/g, '\n');

    if (enabled) {
      const metaBlock = `
        <!-- tv:push -->
        <meta-data android:name="com.google.firebase.messaging.default_notification_icon" android:resource="@drawable/ic_stat_bildirim" />
        <meta-data android:name="com.google.firebase.messaging.default_notification_color" android:resource="@color/colorPrimary" />
        <meta-data android:name="com.google.firebase.messaging.default_notification_channel_id" android:value="${PUSH_KANAL_ID}" />
        <!-- /tv:push -->
`;
      manifest = manifest.replace(/(\s*<provider)/, `${metaBlock}$1`);

      const filterBlock = `
            <!-- tv:push -->
            <intent-filter>
                <action android:name="${escapeXml(config.appId)}.${PUSH_TIKLAMA_EYLEMI}" />
                <action android:name="${KODMOB_TIKLAMA_EYLEMI}" />
                <category android:name="android.intent.category.DEFAULT" />
            </intent-filter>
            <!-- /tv:push -->`;
      manifest = manifest.replace(
        /<activity\b([^>]*android:name="\.MainActivity"[^>]*?)\s*\/>/,
        '<activity$1>\n        </activity>'
      );
      manifest = manifest.replace(/(<activity\b[^>]*android:name="\.MainActivity"[^>]*>)/, `$1${filterBlock}`);
    }
    fs.writeFileSync(manifestPath, bosSatirTopla(manifest), 'utf-8');
  }

  if (!enabled) return;

  // Bildirim ikonu scripts/assets.js ile uretilir; yoksa manifest bos bir kaynaga isaret etmesin
  const ikon = path.join(androidBase, 'app', 'src', 'main', 'res', 'drawable-mdpi', 'ic_stat_bildirim.png');
  if (!fs.existsSync(ikon)) {
    console.log('    [UYARI] ic_stat_bildirim.png yok: "npm run icons:android" calistirin (bildirim ikonu).');
  }
  if (fs.existsSync(googleServicesHedef)) {
    console.log('    [OK] Push bildirimleri (FCM, @capacitor-firebase/messaging)');
  } else {
    console.log('    [BILGI] Push hazir ama pasif: resources/android/google-services.json ekleyip "npm run configure" calistirin.');
  }
}

// --- Android App Links (deep linking) ---
// Site tarafinda https://<domain>/.well-known/assetlinks.json barindirilmadan
// (bkz. generateAssetLinksJson) bu intent-filter tek basina calismaz; Android
// her iki tarafi da (manifest + assetlinks.json) karsilastirip dogrular.
function configureAppLinksAndroid(config, androidBase) {
  const manifestPath = path.join(androidBase, 'app', 'src', 'main', 'AndroidManifest.xml');
  if (!fs.existsSync(manifestPath)) return;

  const allowedDomains = (config.navigation?.allowedDomains || []).filter(d => d && d !== '*');

  let manifest = readFile(manifestPath);

  // Idempotent re-run: onceki App Links intent-filter'ini kaldir
  manifest = manifest.replace(/\n?[ \t]*<intent-filter android:autoVerify="true">[\s\S]*?<\/intent-filter>\n?/, '\n');

  if (allowedDomains.length === 0) {
    fs.writeFileSync(manifestPath, bosSatirTopla(manifest), 'utf-8');
    return;
  }

  const dataLines = allowedDomains
    .map(host => `                <data android:scheme="https" android:host="${escapeXml(host)}" />`)
    .join('\n');

  // NOT: iOS AASA'daki haric listesini (wp-admin, api, wp-json...) Android'e
  // <uri-relative-filter-group android:allow="false"> ile tasimayi denedik (Kasim 2026).
  // APK'da allow=false dogru derlenmesine ragmen Android 16 (API 36) emulatorunde
  // platform gruplari allow=1 (izin ver) okudu: uygulama YALNIZ haric adresleri sahiplenip
  // tum normal linkleri tarayiciya birakti. Ozellik platformda bayrak arkasinda
  // (relative_reference_intent_filters); cihaza gore degisen davranis riski yuzunden
  // kullanilmiyor. Android'de tum adresler uygulamada acilir.
  const appLinksBlock = `
            <intent-filter android:autoVerify="true">
                <action android:name="android.intent.action.VIEW" />
                <category android:name="android.intent.category.DEFAULT" />
                <category android:name="android.intent.category.BROWSABLE" />
${dataLines}
            </intent-filter>`;

  // MainActivity'nin cocuksuz (self-closing "/>") hali varsa once acik/kapali
  // etiket ciftine cevir, yoksa intent-filter etiketin DISINA, alakasiz bir
  // kardes element olarak eklenir (Android bunu MainActivity'ye ait saymaz).
  manifest = manifest.replace(
    /<activity\b([^>]*android:name="\.MainActivity"[^>]*?)\s*\/>/,
    '<activity$1>\n        </activity>'
  );

  manifest = manifest.replace(
    /(<activity\b[^>]*android:name="\.MainActivity"[^>]*>)/,
    `$1${appLinksBlock}`
  );

  fs.writeFileSync(manifestPath, bosSatirTopla(manifest), 'utf-8');
  console.log('    [OK] AndroidManifest.xml (App Links / deep linking)');

  generateAssetLinksJson(config);
}

// --- assetlinks.json (Android App Links dogrulama dosyasi) ---
// Sitenin https://<domain>/.well-known/assetlinks.json adresinde olmali. Kodmob'un site derlemesi bunu profilin
// app.config.json'undan kendisi uretir (kodmob-frontend/vite/well-known.js); buradaki mobile/dist/ kopyasi baska
// sunucular icin. Parmak izleri: app.config.json android.certFingerprints + yukleme anahtari (keystore.properties).
function generateAssetLinksJson(config) {
  const upload = wellKnown.uploadKeyFingerprint(path.join(ROOT, 'android'));
  const assetLinks = wellKnown.assetLinks(config, upload ? [upload] : []);
  if (!assetLinks) {
    console.log('    [BILGI] assetlinks.json uretilemedi: parmak izi yok (npm run mobile:sign ya da app.config.json android.certFingerprints)');
    return;
  }
  const outPath = path.join(ROOT, 'dist', 'assetlinks.json');
  writeFile(outPath, JSON.stringify(assetLinks, null, 2));
  console.log(`    [OK] dist/assetlinks.json uretildi (siteye .well-known/assetlinks.json olarak; Kodmob sitesi kendisi yayimlar)`);
}


// --- App.entitlements: Universal Links icin Associated Domains ---
// Bu yetki olmadan sitedeki apple-app-site-association dosyasi ise yaramaz; iOS
// sitenin baglantilarini uygulamada degil Safari'de acar.
function configureEntitlementsIOS(config, iosBase) {
  const entPath = path.join(iosBase, 'App', 'App', 'App.entitlements');
  const domains = (config.navigation?.allowedDomains || []).filter((d) => d && d !== '*');
  if (!fs.existsSync(entPath) || domains.length === 0) return;
  let ent = readFile(entPath);
  const dizi = domains.map((d) => `\t\t<string>applinks:${d}</string>`).join('\n');
  const blok = `\t<key>com.apple.developer.associated-domains</key>\n\t<array>\n${dizi}\n\t</array>`;
  if (/<key>com\.apple\.developer\.associated-domains<\/key>/.test(ent)) {
    ent = ent.replace(/\t?<key>com\.apple\.developer\.associated-domains<\/key>\s*<array>[\s\S]*?<\/array>/, blok);
  } else {
    ent = ent.replace(/<dict>\n?/, `<dict>\n${blok}\n`);
  }
  fs.writeFileSync(entPath, ent, 'utf-8');
  console.log(`    [OK] App.entitlements (associated-domains: ${domains.join(', ')})`);
}

// --- iOS Push Notifications (APNs -> FCM) ---
// @capacitor-firebase/messaging, GoogleService-Info.plist uygulama paketindeyse Firebase'i kendisi
// baslatir; yoksa push devre disi kalir, uygulama cokmez. Burada:
//   - resources/ios/GoogleService-Info.plist -> ios/App/App/ (+ Xcode projesine Resources olarak)
//   - App.entitlements: aps-environment (Xcode "Push Notifications" yetenegi). "development" yazilir;
//     App Store/TestFlight arsivinde Xcode dagitim profiline gore "production" yapar.
//   - Info.plist: UIBackgroundModes remote-notification (sessiz bildirimler)
// AppDelegate'teki APNs iletimi elle yonetilir (AppDelegate.swift, tv:elle-yonetilir).
const GSI_DOSYA_ID = 'A1F00000000000000000F101'; // PBXFileReference
const GSI_DERLEME_ID = 'A1F00000000000000000F102'; // PBXBuildFile

function configurePushNotificationsIOS(config, iosBase) {
  if (config.pushNotifications?.enabled === false) return;
  const appDir = path.join(iosBase, 'App', 'App');

  const entPath = path.join(appDir, 'App.entitlements');
  if (fs.existsSync(entPath)) {
    let ent = readFile(entPath).replace(/\r\n/g, '\n');
    if (!ent.includes('<key>aps-environment</key>')) {
      ent = ent.replace(/<dict>\n?/, `<dict>\n\t<key>aps-environment</key>\n\t<string>development</string>\n`);
      fs.writeFileSync(entPath, ent, 'utf-8');
    }
    console.log('    [OK] App.entitlements (aps-environment)');
  }

  const plistPath = path.join(appDir, 'Info.plist');
  if (fs.existsSync(plistPath)) {
    let plist = readFile(plistPath).replace(/\r\n/g, '\n');
    const modlar = plist.match(/<key>UIBackgroundModes<\/key>\s*<array>([\s\S]*?)<\/array>/);
    if (!modlar) {
      plist = plist.replace('</dict>\n</plist>', '\t<key>UIBackgroundModes</key>\n\t<array>\n\t\t<string>remote-notification</string>\n\t</array>\n</dict>\n</plist>');
    } else if (!modlar[1].includes('remote-notification')) {
      plist = plist.replace(modlar[0], modlar[0].replace('</array>', '\t<string>remote-notification</string>\n\t</array>'));
    }
    fs.writeFileSync(plistPath, plist, 'utf-8');
  }

  const kaynak = path.join(ROOT, 'resources', 'ios', 'GoogleService-Info.plist');
  const hedef = path.join(appDir, 'GoogleService-Info.plist');
  if (!fs.existsSync(kaynak)) {
    console.log('    [BILGI] iOS push hazir ama pasif: resources/ios/GoogleService-Info.plist ekleyip "npm run configure" calistirin.');
    return;
  }
  fs.copyFileSync(kaynak, hedef);

  const pbxPath = path.join(iosBase, 'App', 'App.xcodeproj', 'project.pbxproj');
  if (fs.existsSync(pbxPath)) {
    let pbx = readFile(pbxPath).replace(/\r\n/g, '\n');
    if (!pbx.includes('GoogleService-Info.plist')) {
      const ad = 'GoogleService-Info.plist';
      const ekle = (desen, satir) => {
        const once = pbx;
        pbx = pbx.replace(desen, (m) => m + satir);
        if (pbx === once) throw new Error('project.pbxproj beklenen yapida degil: ' + desen);
      };
      ekle(/[^\n]*\/\* capacitor\.config\.json in Resources \*\/ = \{isa = PBXBuildFile;[^\n]*\n/,
        `\t\t${GSI_DERLEME_ID} /* ${ad} in Resources */ = {isa = PBXBuildFile; fileRef = ${GSI_DOSYA_ID} /* ${ad} */; };\n`);
      ekle(/[^\n]*\/\* capacitor\.config\.json \*\/ = \{isa = PBXFileReference;[^\n]*\n/,
        `\t\t${GSI_DOSYA_ID} /* ${ad} */ = {isa = PBXFileReference; lastKnownFileType = text.plist.xml; path = "${ad}"; sourceTree = "<group>"; };\n`);
      ekle(/\n\t\t\t\t[0-9A-F]{24} \/\* capacitor\.config\.json \*\/,\n/,
        `\t\t\t\t${GSI_DOSYA_ID} /* ${ad} */,\n`);
      ekle(/\n\t\t\t\t[0-9A-F]{24} \/\* capacitor\.config\.json in Resources \*\/,\n/,
        `\t\t\t\t${GSI_DERLEME_ID} /* ${ad} in Resources */,\n`);
      fs.writeFileSync(pbxPath, pbx, 'utf-8');
    }
  }
  console.log('    [OK] GoogleService-Info.plist (resources/ios -> ios/App/App + Xcode projesi)');
}

// --- apple-app-site-association (iOS Universal Links dogrulama dosyasi) ---
// Sitenin https://<domain>/.well-known/apple-app-site-association adresinde (uzantisiz, Content-Type:
// application/json) olmali; Kodmob'un site derlemesi kendisi uretir. Buradaki mobile/dist/ kopyasi baska sunucular icin.
function generateAppleAppSiteAssociation(config) {
  const aasa = wellKnown.appleAppSiteAssociation(config);
  if (!aasa) {
    console.log('    [BILGI] apple-app-site-association uretilemedi: app.config.json > ios.teamId eksik');
    return;
  }
  const outPath = path.join(ROOT, 'dist', 'apple-app-site-association');
  writeFile(outPath, JSON.stringify(aasa, null, 2));
  console.log('    [OK] dist/apple-app-site-association uretildi (siteye .well-known/ altina uzantisiz; Kodmob sitesi kendisi yayimlar)');
}

// --- Android Billing (custom Capacitor plugin) ---
// Site tarafinin (JS) cagirdigi kontrat:
//   Capacitor.Plugins.AppBilling.purchase({ productId }) -> Promise<{ purchaseToken, productId }>
// Tek seferlik (INAPP) urunler icin Play Billing Library kullanir; satin alma
// tamamlaninca consumeAsync ile tuketir (ayni urun tekrar satin alinabilsin).
function configureBillingAndroid(config, androidBase) {
  const packagePath = config.appId.replace(/\./g, '/');
  const javaDir = path.join(androidBase, 'app', 'src', 'main', 'java', packagePath);
  const pluginPath = path.join(javaDir, 'AppBilling.java');

  const content = `package ${config.appId};

import android.app.Activity;
import com.android.billingclient.api.BillingClient;
import com.android.billingclient.api.BillingClientStateListener;
import com.android.billingclient.api.BillingFlowParams;
import com.android.billingclient.api.BillingResult;
import com.android.billingclient.api.ConsumeParams;
import com.android.billingclient.api.PendingPurchasesParams;
import com.android.billingclient.api.ProductDetails;
import com.android.billingclient.api.Purchase;
import com.android.billingclient.api.PurchasesUpdatedListener;
import com.android.billingclient.api.QueryProductDetailsParams;
import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.security.NoSuchAlgorithmException;
import java.util.Collections;
import java.util.List;

@CapacitorPlugin(name = "AppBilling")
public class AppBilling extends Plugin implements PurchasesUpdatedListener {

    private BillingClient billingClient;
    private PluginCall pendingCall;

    @Override
    public void load() {
        billingClient = BillingClient.newBuilder(getContext())
            .setListener(this)
            .enablePendingPurchases(PendingPurchasesParams.newBuilder().enableOneTimeProducts().build())
            .build();
    }

    @PluginMethod
    public void purchase(PluginCall call) {
        String productId = call.getString("productId");
        if (productId == null || productId.isEmpty()) {
            call.reject("productId zorunlu");
            return;
        }
        String accountId = call.getString("accountId");

        pendingCall = call;
        call.setKeepAlive(true);

        ensureConnected(() -> queryAndLaunch(productId, accountId));
    }

    private void ensureConnected(Runnable onReady) {
        if (billingClient.isReady()) {
            onReady.run();
            return;
        }
        billingClient.startConnection(new BillingClientStateListener() {
            @Override
            public void onBillingSetupFinished(BillingResult billingResult) {
                if (billingResult.getResponseCode() == BillingClient.BillingResponseCode.OK) {
                    onReady.run();
                } else {
                    failPending("BILLING_UNAVAILABLE", billingResult.getDebugMessage());
                }
            }

            @Override
            public void onBillingServiceDisconnected() {
                // Bir sonraki purchase() cagrisinda ensureConnected tekrar baglanmayi dener
            }
        });
    }

    private void queryAndLaunch(String productId, String accountId) {
        QueryProductDetailsParams.Product product = QueryProductDetailsParams.Product.newBuilder()
            .setProductId(productId)
            .setProductType(BillingClient.ProductType.INAPP)
            .build();

        QueryProductDetailsParams params = QueryProductDetailsParams.newBuilder()
            .setProductList(Collections.singletonList(product))
            .build();

        billingClient.queryProductDetailsAsync(params, (billingResult, queryProductDetailsResult) -> {
            if (billingResult.getResponseCode() != BillingClient.BillingResponseCode.OK) {
                failPending("QUERY_FAILED", billingResult.getDebugMessage());
                return;
            }
            List<ProductDetails> productDetailsList = queryProductDetailsResult.getProductDetailsList();
            if (productDetailsList.isEmpty()) {
                failPending("PRODUCT_NOT_FOUND", ${javaStringLiteral("Play Console'da bu ID ile bir ürün bulunamadı: ")} + productId);
                return;
            }

            ProductDetails productDetails = productDetailsList.get(0);
            BillingFlowParams.ProductDetailsParams detailsParams = BillingFlowParams.ProductDetailsParams.newBuilder()
                .setProductDetails(productDetails)
                .build();

            BillingFlowParams.Builder flowParamsBuilder = BillingFlowParams.newBuilder()
                .setProductDetailsParamsList(Collections.singletonList(detailsParams));

            String obfuscatedAccountId = hashAccountId(accountId);
            if (obfuscatedAccountId != null) {
                flowParamsBuilder.setObfuscatedAccountId(obfuscatedAccountId);
            }

            Activity activity = getActivity();
            if (activity == null) {
                failPending("NO_ACTIVITY", ${javaStringLiteral("Satın alma ekranı açılamadı")});
                return;
            }
            billingClient.launchBillingFlow(activity, flowParamsBuilder.build());
        });
    }

    // Google hash'lenmis hesap kimligi bekliyor (obfuscated); ayni kullanici her satin
    // almada ayni hash'i uretir, bu da sahte hesap tespitine yardimci olur.
    private String hashAccountId(String rawAccountId) {
        if (rawAccountId == null || rawAccountId.isEmpty()) {
            return null;
        }
        try {
            MessageDigest digest = MessageDigest.getInstance("SHA-256");
            byte[] hash = digest.digest(rawAccountId.getBytes(StandardCharsets.UTF_8));
            StringBuilder hex = new StringBuilder();
            for (byte b : hash) {
                hex.append(String.format("%02x", b));
            }
            return hex.toString();
        } catch (NoSuchAlgorithmException e) {
            return null;
        }
    }

    @Override
    public void onPurchasesUpdated(BillingResult billingResult, List<Purchase> purchases) {
        if (billingResult.getResponseCode() == BillingClient.BillingResponseCode.USER_CANCELED) {
            failPending("USER_CANCELED", ${javaStringLiteral("Kullanıcı satın almayı iptal etti")});
            return;
        }
        if (billingResult.getResponseCode() != BillingClient.BillingResponseCode.OK || purchases == null) {
            failPending("PURCHASE_FAILED", billingResult.getDebugMessage());
            return;
        }

        for (Purchase purchase : purchases) {
            handlePurchase(purchase);
        }
    }

    private void handlePurchase(Purchase purchase) {
        if (purchase.getPurchaseState() != Purchase.PurchaseState.PURCHASED) {
            return;
        }

        String productId = purchase.getProducts().isEmpty() ? "" : purchase.getProducts().get(0);
        String purchaseToken = purchase.getPurchaseToken();

        ConsumeParams consumeParams = ConsumeParams.newBuilder()
            .setPurchaseToken(purchaseToken)
            .build();

        billingClient.consumeAsync(consumeParams, (billingResult, token) -> {
            if (pendingCall == null) return;

            if (billingResult.getResponseCode() == BillingClient.BillingResponseCode.OK) {
                JSObject result = new JSObject();
                result.put("purchaseToken", purchaseToken);
                result.put("productId", productId);
                result.put("platform", "android");
                pendingCall.resolve(result);
            } else {
                pendingCall.reject(billingResult.getDebugMessage(), "CONSUME_FAILED");
            }
            pendingCall.setKeepAlive(false);
            pendingCall = null;
        });
    }

    private void failPending(String code, String message) {
        if (pendingCall == null) return;
        pendingCall.reject(message != null && !message.isEmpty() ? message : code, code);
        pendingCall.setKeepAlive(false);
        pendingCall = null;
    }
}
`;
  writeFile(pluginPath, content);
  console.log('    [OK] AppBilling.java (Play Billing native plugin)');
}

// --- Android Onboarding ---
// onboarding.platforms verilmezse iki platformda da acik
function onboardingPlatformda(config, platform) {
  const p = config.onboarding?.platforms;
  return !Array.isArray(p) || p.includes(platform);
}

function configureOnboardingAndroid(config, androidBase) {
  const slides = config.onboarding?.slides || [];
  const enabled = !!(config.onboarding?.enabled && slides.length > 0 && onboardingPlatformda(config, 'android'));
  const packagePath = config.appId.replace(/\./g, '/');
  const javaDir = path.join(androidBase, 'app', 'src', 'main', 'java', packagePath);
  const resDir = path.join(androidBase, 'app', 'src', 'main', 'res');
  const manifestPath = path.join(androidBase, 'app', 'src', 'main', 'AndroidManifest.xml');
  const onboardingActivityPath = path.join(javaDir, 'OnboardingActivity.java');

  if (!fs.existsSync(manifestPath)) return;
  let manifest = readFile(manifestPath);

  // Strip any previously generated OnboardingActivity block (idempotent re-run)
  manifest = manifest.replace(/\n?[ \t]*<activity\b[^>]*android:name="\.OnboardingActivity"[\s\S]*?<\/activity>\n?/, '\n');

  // Strip MAIN/LAUNCHER intent-filter from MainActivity (idempotent re-run)
  manifest = manifest.replace(
    /(<activity\b[^>]*android:name="\.MainActivity"[^>]*>)([\s\S]*?)(<\/activity>)/,
    (m, open, body, close) => {
      const stripped = body.replace(/\s*<intent-filter>\s*<action android:name="android\.intent\.action\.MAIN"\s*\/>\s*<category android:name="android\.intent\.category\.LAUNCHER"\s*\/>\s*<\/intent-filter>/, '');
      return open + stripped + close;
    }
  );

  if (!enabled) {
    if (fs.existsSync(onboardingActivityPath)) fs.unlinkSync(onboardingActivityPath);
    manifest = manifest.replace(
      /(<activity\b[^>]*android:name="\.MainActivity"[^>]*>)/,
      `$1\n            <intent-filter>\n                <action android:name="android.intent.action.MAIN" />\n                <category android:name="android.intent.category.LAUNCHER" />\n            </intent-filter>`
    );
    fs.writeFileSync(manifestPath, bosSatirTopla(manifest), 'utf-8');
    return;
  }

  const orientMap = { portrait: 'portrait', landscape: 'landscape', both: 'unspecified', auto: 'fullSensor' };
  const androidOrientation = orientMap[config.display?.orientation || 'portrait'] || 'portrait';

  const onboardingBlock = `
        <activity
            android:name=".OnboardingActivity"
            android:label="@string/title_activity_main"
            android:theme="@style/AppTheme.Onboarding"
            android:exported="true"
            android:screenOrientation="${androidOrientation}">
            <intent-filter>
                <action android:name="android.intent.action.MAIN" />
                <category android:name="android.intent.category.LAUNCHER" />
            </intent-filter>
        </activity>
`;
  manifest = manifest.replace(/(\s*<activity\b[^>]*android:name="\.MainActivity")/, `${onboardingBlock}$1`);
  fs.writeFileSync(manifestPath, bosSatirTopla(manifest), 'utf-8');
  console.log('    [OK] AndroidManifest.xml (onboarding launcher)');

  // -- copy slide images (drawable-nodpi: tek boyut, olcekleme yok) --
  const srcDir = path.join(ROOT, 'resources', 'common', 'onboarding');
  const drawableNodpi = path.join(resDir, 'drawable-nodpi');
  if (!fs.existsSync(drawableNodpi)) fs.mkdirSync(drawableNodpi, { recursive: true });
  const missingImages = [];
  slides.forEach((slide, i) => {
    const srcFile = path.join(srcDir, slide.image || `slide-${i + 1}.png`);
    const destFile = path.join(drawableNodpi, `onboarding_slide_${i + 1}.png`);
    if (fs.existsSync(srcFile)) {
      fs.copyFileSync(srcFile, destFile);
    } else {
      missingImages.push(srcFile);
    }
  });
  if (missingImages.length > 0) {
    console.warn('    [UYARI] Onboarding gorseli bulunamadi (build oncesi eklenmeli):');
    missingImages.forEach(f => console.warn(`      - ${path.relative(ROOT, f)}`));
  }

  // -- drawables: noktalar + buton arka plani --
  const primary = config.theme?.primaryColor || '#4A90D9';
  writeFile(path.join(resDir, 'drawable', 'onboarding_dot_active.xml'), `<?xml version="1.0" encoding="utf-8"?>
<shape xmlns:android="http://schemas.android.com/apk/res/android" android:shape="oval">
    <solid android:color="${primary}" />
</shape>
`);
  writeFile(path.join(resDir, 'drawable', 'onboarding_dot_inactive.xml'), `<?xml version="1.0" encoding="utf-8"?>
<shape xmlns:android="http://schemas.android.com/apk/res/android" android:shape="oval">
    <solid android:color="#DDDDDD" />
</shape>
`);
  writeFile(path.join(resDir, 'drawable', 'onboarding_button_bg.xml'), `<?xml version="1.0" encoding="utf-8"?>
<shape xmlns:android="http://schemas.android.com/apk/res/android" android:shape="rectangle">
    <solid android:color="${primary}" />
    <corners android:radius="24dp" />
</shape>
`);

  // -- layouts --
  const nextTextXml = escapeXml(config.onboarding?.nextButtonText || 'İleri');
  writeFile(path.join(resDir, 'layout', 'activity_onboarding.xml'), `<?xml version="1.0" encoding="utf-8"?>
<RelativeLayout xmlns:android="http://schemas.android.com/apk/res/android"
    android:id="@+id/onboarding_root"
    android:layout_width="match_parent"
    android:layout_height="match_parent"
    android:background="#FFFFFF">

    <androidx.viewpager2.widget.ViewPager2
        android:id="@+id/onboarding_view_pager"
        android:layout_width="match_parent"
        android:layout_height="match_parent"
        android:layout_above="@id/onboarding_bottom_bar" />

    <LinearLayout
        android:id="@+id/onboarding_bottom_bar"
        android:layout_width="match_parent"
        android:layout_height="wrap_content"
        android:layout_alignParentBottom="true"
        android:orientation="horizontal"
        android:gravity="center_vertical"
        android:background="#FFFFFF"
        android:paddingLeft="24dp"
        android:paddingRight="24dp"
        android:paddingTop="16dp"
        android:paddingBottom="24dp">

        <LinearLayout
            android:id="@+id/onboarding_dots"
            android:layout_width="0dp"
            android:layout_height="wrap_content"
            android:layout_weight="1"
            android:orientation="horizontal"
            android:gravity="start|center_vertical" />

        <Button
            android:id="@+id/onboarding_next_button"
            android:layout_width="wrap_content"
            android:layout_height="44dp"
            android:minWidth="110dp"
            android:paddingLeft="20dp"
            android:paddingRight="20dp"
            android:text="${nextTextXml}"
            android:textColor="#FFFFFF"
            android:textAllCaps="false"
            android:background="@drawable/onboarding_button_bg" />

    </LinearLayout>
</RelativeLayout>
`);

  writeFile(path.join(resDir, 'layout', 'item_onboarding_slide.xml'), `<?xml version="1.0" encoding="utf-8"?>
<ImageView xmlns:android="http://schemas.android.com/apk/res/android"
    android:layout_width="match_parent"
    android:layout_height="match_parent"
    android:scaleType="matrix" />
`);

  // -- OnboardingActivity.java --
  const nextButtonText = config.onboarding?.nextButtonText || 'İleri';
  const startButtonText = config.onboarding?.startButtonText || 'Başla';
  const imagesJava = slides.map((_, i) => `R.drawable.onboarding_slide_${i + 1}`).join(', ');

  const onboardingActivityContent = `package ${config.appId};

import android.content.Intent;
import android.content.SharedPreferences;
import android.graphics.Color;
import android.graphics.Matrix;
import android.graphics.drawable.Drawable;
import android.os.Bundle;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.Button;
import android.widget.ImageView;
import android.widget.LinearLayout;
import androidx.annotation.NonNull;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.content.ContextCompat;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowCompat;
import androidx.core.view.WindowInsetsCompat;
import androidx.core.view.WindowInsetsControllerCompat;
import androidx.recyclerview.widget.RecyclerView;
import androidx.viewpager2.widget.ViewPager2;

public class OnboardingActivity extends AppCompatActivity {

    private static final String PREFS_NAME = "onboarding_prefs";
    private static final String KEY_SHOWN = "onboarding_shown";

    private static final int[] IMAGES = { ${imagesJava} };
    private static final String NEXT_TEXT = ${javaStringLiteral(nextButtonText)};
    private static final String START_TEXT = ${javaStringLiteral(startButtonText)};

    private ViewPager2 viewPager;
    private LinearLayout dotsContainer;
    private Button nextButton;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);

        SharedPreferences prefs = getSharedPreferences(PREFS_NAME, MODE_PRIVATE);
        if (prefs.getBoolean(KEY_SHOWN, false)) {
            goToMain();
            return;
        }

        // Edge-to-edge zorunlu (targetSdk 36); pencere arkaplanini beyaz yapip kok layout'u
        // manuel padding ile safe area'ya sikistiriyoruz (bkz. applySafeAreaInsets).
        WindowCompat.setDecorFitsSystemWindows(getWindow(), false);
        getWindow().getDecorView().setBackgroundColor(Color.WHITE);
        WindowInsetsControllerCompat insetsController = WindowCompat.getInsetsController(getWindow(), getWindow().getDecorView());
        insetsController.setAppearanceLightStatusBars(true);
        insetsController.setAppearanceLightNavigationBars(true);
        getWindow().setStatusBarColor(Color.parseColor("#FFFFFF"));
        getWindow().setNavigationBarColor(Color.parseColor("#FFFFFF"));

        setContentView(R.layout.activity_onboarding);
        applySafeAreaInsets(findViewById(R.id.onboarding_root));

        viewPager = findViewById(R.id.onboarding_view_pager);
        dotsContainer = findViewById(R.id.onboarding_dots);
        nextButton = findViewById(R.id.onboarding_next_button);

        viewPager.setAdapter(new OnboardingPagerAdapter());
        setupDots();

        viewPager.registerOnPageChangeCallback(new ViewPager2.OnPageChangeCallback() {
            @Override
            public void onPageSelected(int position) {
                updateDots(position);
                nextButton.setText(position == IMAGES.length - 1 ? START_TEXT : NEXT_TEXT);
            }
        });

        nextButton.setOnClickListener(v -> {
            int next = viewPager.getCurrentItem() + 1;
            if (next < IMAGES.length) {
                viewPager.setCurrentItem(next);
            } else {
                finishOnboarding();
            }
        });
    }

    // targetSdk 36'da windowOptOutEdgeToEdgeEnforcement artik islevsiz oldugundan (Android bunu yok sayiyor),
    // kok layout'u sistem cubuklari + ekran centigi (cutout) inset'lerine gore manuel padding'liyoruz.
    private void applySafeAreaInsets(View root) {
        ViewCompat.setOnApplyWindowInsetsListener(root, (view, windowInsets) -> {
            Insets bars = windowInsets.getInsets(WindowInsetsCompat.Type.systemBars() | WindowInsetsCompat.Type.displayCutout());
            view.setPadding(bars.left, bars.top, bars.right, bars.bottom);
            return WindowInsetsCompat.CONSUMED;
        });
        ViewCompat.requestApplyInsets(root);
    }

    private void setupDots() {
        dotsContainer.removeAllViews();
        int size = (int) (8 * getResources().getDisplayMetrics().density);
        for (int i = 0; i < IMAGES.length; i++) {
            View dot = new View(this);
            LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(size, size);
            params.setMargins(0, 0, size, 0);
            dot.setLayoutParams(params);
            dot.setBackgroundResource(i == 0 ? R.drawable.onboarding_dot_active : R.drawable.onboarding_dot_inactive);
            dotsContainer.addView(dot);
        }
    }

    private void updateDots(int position) {
        for (int i = 0; i < dotsContainer.getChildCount(); i++) {
            dotsContainer.getChildAt(i).setBackgroundResource(i == position ? R.drawable.onboarding_dot_active : R.drawable.onboarding_dot_inactive);
        }
    }

    private void finishOnboarding() {
        getSharedPreferences(PREFS_NAME, MODE_PRIVATE).edit().putBoolean(KEY_SHOWN, true).apply();
        goToMain();
    }

    private void goToMain() {
        startActivity(new Intent(this, MainActivity.class));
        finish();
    }

    private class OnboardingPagerAdapter extends RecyclerView.Adapter<OnboardingPagerAdapter.SlideViewHolder> {

        @NonNull
        @Override
        public SlideViewHolder onCreateViewHolder(@NonNull ViewGroup parent, int viewType) {
            View view = LayoutInflater.from(parent.getContext()).inflate(R.layout.item_onboarding_slide, parent, false);
            return new SlideViewHolder(view);
        }

        @Override
        public void onBindViewHolder(@NonNull SlideViewHolder holder, int position) {
            applyTopCrop(holder.image, IMAGES[position]);
        }

        // scaleType="centerCrop" gorseli ortadan kirpar (ust/alt esit). Bunun yerine
        // genisligi doldurup ustten hizalayarak sadece alttan tasan kismi kirpariz
        // (CSS object-fit: cover; object-position: top ile ayni mantik).
        // Katlanabilir ic ekran / tablet / yatay: ekran gorselden belirgin genisse
        // ustten kirpmak gorselin buyuk kismini keser; o durumda gorsel tamami
        // gorunecek sekilde ortalanir (object-fit: contain), kenarlar beyaz kalir.
        private void applyTopCrop(ImageView imageView, int drawableRes) {
            Drawable drawable = ContextCompat.getDrawable(imageView.getContext(), drawableRes);
            imageView.setImageDrawable(drawable);
            imageView.post(() -> updateImageMatrix(imageView));
        }

        private void updateImageMatrix(ImageView imageView) {
            Drawable drawable = imageView.getDrawable();
            if (drawable == null) return;
            int viewWidth = imageView.getWidth();
            int viewHeight = imageView.getHeight();
            int drawableWidth = drawable.getIntrinsicWidth();
            int drawableHeight = drawable.getIntrinsicHeight();
            if (viewWidth == 0 || viewHeight == 0 || drawableWidth <= 0 || drawableHeight <= 0) return;

            float viewRatio = (float) viewWidth / viewHeight;
            float imageRatio = (float) drawableWidth / drawableHeight;
            boolean wide = viewRatio > imageRatio * 1.35f;
            float scale = wide
                ? Math.min((float) viewWidth / drawableWidth, (float) viewHeight / drawableHeight)
                : Math.max((float) viewWidth / drawableWidth, (float) viewHeight / drawableHeight);
            float dx = (viewWidth - drawableWidth * scale) / 2f;
            float dy = wide ? (viewHeight - drawableHeight * scale) / 2f : 0f;

            Matrix matrix = new Matrix();
            matrix.setScale(scale, scale);
            matrix.postTranslate(dx, dy);
            imageView.setImageMatrix(matrix);
        }

        @Override
        public int getItemCount() {
            return IMAGES.length;
        }

        class SlideViewHolder extends RecyclerView.ViewHolder {
            ImageView image;

            SlideViewHolder(@NonNull View itemView) {
                super(itemView);
                image = (ImageView) itemView;
                // Coklu pencere / katlama ile boyut degisince yeniden hesapla
                image.addOnLayoutChangeListener((v, l, t, r, b, ol, ot, orr, ob) -> {
                    if (r - l != orr - ol || b - t != ob - ot) updateImageMatrix(image);
                });
            }
        }
    }
}
`;
  writeFile(onboardingActivityPath, onboardingActivityContent);
  console.log('    [OK] OnboardingActivity.java');

  // -- viewpager2 bagimliligi --
  const buildGradlePath = path.join(androidBase, 'app', 'build.gradle');
  const buildGradleContent = readFile(buildGradlePath);
  if (buildGradleContent && !buildGradleContent.includes('androidx.viewpager2:viewpager2')) {
    const updated = buildGradleContent.replace(
      /(implementation "androidx\.core:core-splashscreen:\$coreSplashScreenVersion"\n)/,
      `$1    implementation "androidx.viewpager2:viewpager2:1.0.0"\n`
    );
    fs.writeFileSync(buildGradlePath, updated, 'utf-8');
    console.log('    [OK] build.gradle (viewpager2 eklendi)');
  }
}

// --- iOS ---
// App Store ve Play Store build sayaclari bagimsiz: ios.buildNumber yoksa versionCode
function iosBuildNumber(config) {
  return config.ios?.buildNumber || config.versionCode || 1;
}

function configureIOS(config) {
  const base = path.join(ROOT, 'ios');
  if (!fs.existsSync(base)) {
    console.log('  [ATLANDI] ios/ klasoru bulunamadi');
    return;
  }
  console.log('  iOS yapilandiriliyor...');

  // -- Info.plist --
  const plistPath = path.join(base, 'App', 'App', 'Info.plist');
  if (fs.existsSync(plistPath)) {
    let plist = readFile(plistPath);

    // Display name
    if (plist.includes('CFBundleDisplayName')) {
      plist = plist.replace(
        /(<key>CFBundleDisplayName<\/key>\s*<string>)[^<]*(<\/string>)/,
        `$1${escapeXml(config.appName)}$2`
      );
    } else {
      plist = plist.replace(
        '</dict>\n</plist>',
        `\t<key>CFBundleDisplayName</key>\n\t<string>${escapeXml(config.appName)}</string>\n</dict>\n</plist>`
      );
    }

    // Version
    plist = plist.replace(
      /(<key>CFBundleShortVersionString<\/key>\s*<string>)[^<]*(<\/string>)/,
      `$1${config.version || '1.0.0'}$2`
    );
    plist = plist.replace(
      /(<key>CFBundleVersion<\/key>\s*<string>)[^<]*(<\/string>)/,
      `$1${iosBuildNumber(config)}$2`
    );

    // Orientation
    const orientation = config.display?.orientation || 'portrait';
    let iphoneOrientations, ipadOrientations;
    if (orientation === 'portrait') {
      iphoneOrientations = ['UIInterfaceOrientationPortrait'];
      // iPad Split View/Stage Manager ve iPhone Duo ic ekrani yon kilidini yok sayar;
      // Apple uyarlanabilir uygulamalardan dort yonu de bekler (UIRequiresFullScreen kullanim disi).
      ipadOrientations = ['UIInterfaceOrientationPortrait', 'UIInterfaceOrientationPortraitUpsideDown', 'UIInterfaceOrientationLandscapeLeft', 'UIInterfaceOrientationLandscapeRight'];
    } else if (orientation === 'landscape') {
      iphoneOrientations = ['UIInterfaceOrientationLandscapeLeft', 'UIInterfaceOrientationLandscapeRight'];
      ipadOrientations = ['UIInterfaceOrientationLandscapeLeft', 'UIInterfaceOrientationLandscapeRight'];
    } else {
      iphoneOrientations = ['UIInterfaceOrientationPortrait', 'UIInterfaceOrientationLandscapeLeft', 'UIInterfaceOrientationLandscapeRight'];
      ipadOrientations = ['UIInterfaceOrientationPortrait', 'UIInterfaceOrientationPortraitUpsideDown', 'UIInterfaceOrientationLandscapeLeft', 'UIInterfaceOrientationLandscapeRight'];
    }

    const orientBlock = (arr) => arr.map(o => `\t\t<string>${o}</string>`).join('\n');

    plist = plist.replace(
      /(<key>UISupportedInterfaceOrientations<\/key>\s*<array>)[\s\S]*?(<\/array>)/,
      `$1\n${orientBlock(iphoneOrientations)}\n\t$2`
    );
    plist = plist.replace(
      /(<key>UISupportedInterfaceOrientations~ipad<\/key>\s*<array>)[\s\S]*?(<\/array>)/,
      `$1\n${orientBlock(ipadOrientations)}\n\t$2`
    );

    // iOS 11+ yalniz 64 bit; armv7 gereksinimi eski sablondan kalma
    plist = plist.replace(/(<key>UIRequiredDeviceCapabilities<\/key>\s*<array>\s*<string>)armv7(<\/string>)/, '$1arm64$2');
    // UIRequiresFullScreen iOS 26'da kullanim disi; uygulama her boyuta uyarlanmali
    plist = plist.replace(/\s*<key>UIRequiresFullScreen<\/key>\s*<(true|false)\/>/, '');

    // UIScene yasam dongusu (Capacitor 8.5+; Xcode 27 / iOS 27 SDK ile zorunlu, yoksa uygulama
    // acilmaz). ios/App/App/SceneDelegate.swift ile birlikte calisir.
    if (!plist.includes('<key>UIApplicationSceneManifest</key>')) {
      const sceneManifest = [
        '\t<key>UIApplicationSceneManifest</key>',
        '\t<dict>',
        '\t\t<key>UIApplicationSupportsMultipleScenes</key>',
        '\t\t<false/>',
        '\t\t<key>UISceneConfigurations</key>',
        '\t\t<dict>',
        '\t\t\t<key>UIWindowSceneSessionRoleApplication</key>',
        '\t\t\t<array>',
        '\t\t\t\t<dict>',
        '\t\t\t\t\t<key>UISceneConfigurationName</key>',
        '\t\t\t\t\t<string>Default Configuration</string>',
        '\t\t\t\t\t<key>UISceneDelegateClassName</key>',
        '\t\t\t\t\t<string>$(PRODUCT_MODULE_NAME).SceneDelegate</string>',
        '\t\t\t\t\t<key>UISceneStoryboardFile</key>',
        '\t\t\t\t\t<string>Main</string>',
        '\t\t\t\t</dict>',
        '\t\t\t</array>',
        '\t\t</dict>',
        '\t</dict>',
      ].join('\n');
      plist = plist.replace(/(\t<key>UILaunchStoryboardName<\/key>)/, () => `${sceneManifest}\n$1`.replace('$1', '\t<key>UILaunchStoryboardName</key>'));
    }

    // Permission descriptions (iOS requires usage descriptions)
    const permDescriptions = [];
    if (config.permissions?.camera) {
      permDescriptions.push(['NSCameraUsageDescription', config.permissions.cameraDescription || 'This app needs camera access']);
    }
    if (config.permissions?.microphone) {
      permDescriptions.push(['NSMicrophoneUsageDescription', config.permissions.microphoneDescription || 'This app needs microphone access']);
    }
    if (config.permissions?.geolocation) {
      permDescriptions.push(['NSLocationWhenInUseUsageDescription', config.permissions.geolocationDescription || 'This app needs location access']);
    }

    for (const [key, desc] of permDescriptions) {
      if (plist.includes(key)) {
        plist = plist.replace(
          new RegExp(`(<key>${key}</key>\\s*<string>)[^<]*(</string>)`),
          `$1${escapeXml(desc)}$2`
        );
      } else {
        plist = plist.replace(
          '</dict>\n</plist>',
          `\t<key>${key}</key>\n\t<string>${escapeXml(desc)}</string>\n</dict>\n</plist>`
        );
      }
    }

    fs.writeFileSync(plistPath, plist, 'utf-8');
    console.log('    [OK] Info.plist');
  }

  // -- Onboarding slider images --
  const onboardingInfo = configureOnboardingIOS(config, base);

  // -- AppDelegate.swift: status bar background fix + onboarding --
  fixAppDelegate(config, base, onboardingInfo);

  // -- Universal Links (deep linking) dogrulama dosyasi --
  generateAppleAppSiteAssociation(config);
  configureEntitlementsIOS(config, base);
  configurePushNotificationsIOS(config, base);
  configureAdMobIOS(config, base);

  // -- Deployment target & build settings in Podfile & project.pbxproj --
  const podfilePath = path.join(base, 'App', 'Podfile');
  if (fs.existsSync(podfilePath)) {
    let replacements = [];
    if (config.ios?.deploymentTarget) {
      replacements.push([/platform :ios, '[^']*'/, `platform :ios, '${config.ios.deploymentTarget}'`]);
    }
    const postInstallWithQuotedFix = `post_install do |installer|\n  assertDeploymentTarget(installer)\n  installer.pods_project.targets.each do |target|\n    target.build_configurations.each do |config|\n      config.build_settings['CLANG_WARN_QUOTED_INCLUDE_IN_FRAMEWORK_HEADER'] = 'NO'\n      config.build_settings['ENABLE_USER_SCRIPT_SANDBOXING'] = 'NO'\n    end\n  end\nend`;
    replacements.push([/post_install do \|installer\|\s*assertDeploymentTarget\(installer\)\s*end/, postInstallWithQuotedFix]);
    replaceInFile(podfilePath, replacements);
    console.log('    [OK] Podfile');
  }

  const pbxprojPath = path.join(base, 'App', 'App.xcodeproj', 'project.pbxproj');
  if (fs.existsSync(pbxprojPath)) {
    let pbxReplacements = [
      [/CLANG_WARN_QUOTED_INCLUDE_IN_FRAMEWORK_HEADER = YES;/g, 'CLANG_WARN_QUOTED_INCLUDE_IN_FRAMEWORK_HEADER = NO;'],
      [/ENABLE_USER_SCRIPT_SANDBOXING = YES;/g, 'ENABLE_USER_SCRIPT_SANDBOXING = NO;']
    ];
    if (config.ios?.deploymentTarget) {
      pbxReplacements.push([/IPHONEOS_DEPLOYMENT_TARGET = [^;]+;/g, `IPHONEOS_DEPLOYMENT_TARGET = ${config.ios.deploymentTarget};`]);
    }
    // Xcode arsivi bu ayarlari kullanir; Info.plist ile esit tutulur
    pbxReplacements.push([/CURRENT_PROJECT_VERSION = [^;]+;/g, `CURRENT_PROJECT_VERSION = ${iosBuildNumber(config)};`]);
    pbxReplacements.push([/MARKETING_VERSION = [^;]+;/g, `MARKETING_VERSION = ${config.version || '1.0.0'};`]);
    replaceInFile(pbxprojPath, pbxReplacements);
    console.log('    [OK] project.pbxproj (ENABLE_USER_SCRIPT_SANDBOXING = NO)');
  }
}

// --- www/index.html ---
function generateIndexHtml(config) {
  const htmlPath = path.join(ROOT, 'www', 'index.html');
  const bgColor = config.display?.splashBackgroundColor || config.theme?.backgroundColor || '#FFFFFF';
  const spinnerColor = config.theme?.primaryColor || '#4A90D9';

  const gradientEnd = spinnerColor;
  const gradientMid = blendHexColors(bgColor, gradientEnd, 0.45);
  const gradientLight = blendHexColors(bgColor, gradientEnd, 0.12);

  const html = `<!DOCTYPE html>
<html lang="tr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
  <title>${escapeXml(config.appName)}</title>
  <style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    html, body {
      height: 100%;
      min-height: 100dvh;
      padding-bottom: env(safe-area-inset-bottom);
    }
    body {
      font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
      display: flex;
      flex-direction: column;
      align-items: center;
      background:
        linear-gradient(
          to bottom,
          ${bgColor}    0%,
          ${gradientLight} 18%,
          ${gradientMid}   48%,
          ${gradientEnd}   100%
        );
      background-attachment: fixed;
    }
    /* Gradient kaplar: ilk ~3 kart yüksekliği (~540px) */
    .gradient-top {
      width: 100%;
      height: 540px;
      flex-shrink: 0;
      background: linear-gradient(
        to bottom,
        ${bgColor}       0%,
        ${gradientLight} 30%,
        ${gradientMid}   65%,
        ${gradientEnd}   100%
      );
    }
    /* Geri kalan alan sabit koyu ton */
    .gradient-bottom {
      flex: 1;
      width: 100%;
      background: ${gradientEnd};
    }
    .loader {
      position: fixed;
      top: 50%;
      left: 50%;
      transform: translate(-50%, -50%);
      text-align: center;
    }
    .spinner {
      width: 40px; height: 40px;
      border: 3px solid rgba(255,255,255,0.35);
      border-top-color: #fff;
      border-radius: 50%;
      animation: spin 0.75s linear infinite;
      margin: 0 auto 14px;
    }
    @keyframes spin { to { transform: rotate(360deg); } }
    p {
      font-size: 14px;
      color: rgba(255,255,255,0.85);
      letter-spacing: 0.3px;
    }
  </style>
</head>
<body>
  <div class="gradient-top"></div>
  <div class="gradient-bottom"></div>
  <div class="loader">
    <div class="spinner"></div>
    <p>Y&#252;kleniyor...</p>
  </div>
</body>
</html>`;

  writeFile(htmlPath, html);
  console.log('  [OK] www/index.html');
}

// --- www/offline.html ---
// Capacitor'in yerlesik "server.errorPath" mekanizmasi sayesinde, ana sayfa
// yuklenemedigi zaman (internet yok, DNS hatasi vb.) native kod yazmadan
// otomatik olarak bu sayfa gosterilir (bkz. BridgeWebViewClient.onReceivedError).
function generateOfflineHtml(config) {
  const htmlPath = path.join(ROOT, 'www', 'offline.html');
  const bgColor = config.theme?.backgroundColor || '#FFFFFF';
  const primary = config.theme?.primaryColor || '#4A90D9';

  const html = `<!DOCTYPE html>
<html lang="tr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
  <title>${escapeXml(config.appName)}</title>
  <style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    html, body { height: 100%; min-height: 100dvh; }
    body {
      font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      text-align: center;
      background: ${bgColor};
      padding: 32px;
    }
    .icon {
      width: 72px;
      height: 72px;
      margin-bottom: 24px;
      opacity: 0.5;
    }
    h1 {
      font-size: 18px;
      color: #212121;
      margin-bottom: 8px;
    }
    p {
      font-size: 14px;
      color: #757575;
      margin-bottom: 24px;
      line-height: 1.5;
    }
    button {
      font-family: inherit;
      font-size: 15px;
      font-weight: 600;
      color: #FFFFFF;
      background: ${primary};
      border: none;
      border-radius: 24px;
      padding: 12px 32px;
      cursor: pointer;
    }
    button:active { opacity: 0.8; }
  </style>
</head>
<body>
  <svg class="icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
    <path d="M1 9L3 11C7.97 6.03 16.03 6.03 21 11L23 9C16.93 2.93 7.08 2.93 1 9Z" fill="#9E9E9E"/>
    <path d="M5 13L7 15C9.76 12.24 14.24 12.24 17 15L19 13C15.14 9.14 8.87 9.14 5 13Z" fill="#9E9E9E"/>
    <path d="M9 17L12 20L15 17C13.35 15.34 10.66 15.34 9 17Z" fill="#9E9E9E"/>
    <line x1="2" y1="2" x2="22" y2="22" stroke="#9E9E9E" stroke-width="2"/>
  </svg>
  <h1>Ba&#287;lant&#305; Yok</h1>
  <p>&#304;nternet ba&#287;lant&#305;n&#305;z&#305; kontrol edip tekrar deneyin.</p>
  <button onclick="location.href='${escapeXml(config.url)}'">Tekrar Dene</button>
</body>
</html>`;

  writeFile(htmlPath, html);
  console.log('  [OK] www/offline.html');
}

// --- iOS Onboarding ---
function configureOnboardingIOS(config, iosBase) {
  const slides = config.onboarding?.slides || [];
  const enabled = !!(config.onboarding?.enabled && slides.length > 0 && onboardingPlatformda(config, 'ios'));

  if (!enabled) return { enabled, slides: [] };

  const srcDir = path.join(ROOT, 'resources', 'common', 'onboarding');
  const assetsDir = path.join(iosBase, 'App', 'App', 'Assets.xcassets');
  const missingImages = [];

  slides.forEach((slide, i) => {
    const srcFile = path.join(srcDir, slide.image || `slide-${i + 1}.png`);
    const imagesetDir = path.join(assetsDir, `Onboarding${i + 1}.imageset`);
    if (!fs.existsSync(imagesetDir)) fs.mkdirSync(imagesetDir, { recursive: true });
    const destFile = path.join(imagesetDir, 'slide.png');
    if (fs.existsSync(srcFile)) {
      fs.copyFileSync(srcFile, destFile);
    } else {
      missingImages.push(srcFile);
    }
    writeFile(path.join(imagesetDir, 'Contents.json'), JSON.stringify({
      images: [
        { idiom: 'universal', filename: 'slide.png', scale: '1x' },
        { idiom: 'universal', filename: 'slide.png', scale: '2x' },
        { idiom: 'universal', filename: 'slide.png', scale: '3x' },
      ],
      info: { version: 1, author: 'xcode' },
    }, null, 2));
  });

  if (missingImages.length > 0) {
    console.warn('    [UYARI] Onboarding gorseli bulunamadi (build oncesi eklenmeli):');
    missingImages.forEach(f => console.warn(`      - ${path.relative(ROOT, f)}`));
  }
  console.log('    [OK] Onboarding gorselleri (Assets.xcassets)');

  return { enabled, slides };
}

function generateOnboardingViewControllerSwift(config, onboarding) {
  const primary = config.theme?.primaryColor || '#4A90D9';
  const hex = primary.replace('#', '');
  const r = parseInt(hex.substring(0, 2), 16);
  const g = parseInt(hex.substring(2, 4), 16);
  const b = parseInt(hex.substring(4, 6), 16);
  const nextText = swiftStringLiteral(config.onboarding?.nextButtonText || 'İleri');
  const startText = swiftStringLiteral(config.onboarding?.startButtonText || 'Başla');

  const slidesSwift = onboarding.slides.map((s, i) =>
    `        "Onboarding${i + 1}"`
  ).join(',\n');

  return `
class OnboardingViewController: UIViewController, UIScrollViewDelegate {

    var onFinish: (() -> Void)?

    private let slideImageNames: [String] = [
${slidesSwift}
    ]

    private let scrollView = UIScrollView()
    private let pageControl = UIPageControl()
    private let nextButton = UIButton(type: .system)
    private let bottomBar = UIView()
    private var pageContainers: [UIView] = []
    private var pageImageViews: [UIImageView] = []

    override func viewDidLoad() {
        super.viewDidLoad()
        view.backgroundColor = .white

        scrollView.isPagingEnabled = true
        scrollView.showsHorizontalScrollIndicator = false
        scrollView.delegate = self
        view.addSubview(scrollView)

        for imageName in slideImageNames {
            let container = UIView()
            container.clipsToBounds = true
            let imageView = UIImageView(image: UIImage(named: imageName))
            imageView.contentMode = .scaleAspectFill
            container.addSubview(imageView)
            scrollView.addSubview(container)
            pageContainers.append(container)
            pageImageViews.append(imageView)
        }

        bottomBar.backgroundColor = .white
        bottomBar.translatesAutoresizingMaskIntoConstraints = false
        view.addSubview(bottomBar)

        pageControl.numberOfPages = slideImageNames.count
        pageControl.currentPage = 0
        pageControl.currentPageIndicatorTintColor = UIColor(red: ${r}/255, green: ${g}/255, blue: ${b}/255, alpha: 1.0)
        pageControl.pageIndicatorTintColor = UIColor(white: 0.85, alpha: 1.0)
        pageControl.translatesAutoresizingMaskIntoConstraints = false
        bottomBar.addSubview(pageControl)

        nextButton.setTitle(${nextText}, for: .normal)
        nextButton.setTitleColor(.white, for: .normal)
        nextButton.backgroundColor = UIColor(red: ${r}/255, green: ${g}/255, blue: ${b}/255, alpha: 1.0)
        nextButton.layer.cornerRadius = 22
        if #available(iOS 15.0, *) {} else {
            nextButton.contentEdgeInsets = UIEdgeInsets(top: 10, left: 20, bottom: 10, right: 20)
        }
        nextButton.translatesAutoresizingMaskIntoConstraints = false
        nextButton.addTarget(self, action: #selector(nextTapped), for: .touchUpInside)
        bottomBar.addSubview(nextButton)

        NSLayoutConstraint.activate([
            bottomBar.leadingAnchor.constraint(equalTo: view.leadingAnchor),
            bottomBar.trailingAnchor.constraint(equalTo: view.trailingAnchor),
            bottomBar.bottomAnchor.constraint(equalTo: view.bottomAnchor),

            pageControl.leadingAnchor.constraint(equalTo: bottomBar.leadingAnchor, constant: 24),
            pageControl.centerYAnchor.constraint(equalTo: nextButton.centerYAnchor),

            nextButton.trailingAnchor.constraint(equalTo: bottomBar.trailingAnchor, constant: -24),
            nextButton.heightAnchor.constraint(equalToConstant: 44),
            nextButton.widthAnchor.constraint(greaterThanOrEqualToConstant: 110),
            nextButton.topAnchor.constraint(equalTo: bottomBar.topAnchor, constant: 16),
            nextButton.bottomAnchor.constraint(equalTo: bottomBar.safeAreaLayoutGuide.bottomAnchor, constant: -16)
        ])
    }

    override func viewDidLayoutSubviews() {
        super.viewDidLayoutSubviews()
        let width = view.bounds.width
        let bottomAreaTop = bottomBar.frame.minY > 0 ? bottomBar.frame.minY : view.bounds.height
        let scrollHeight = bottomAreaTop - view.safeAreaInsets.top
        scrollView.frame = CGRect(x: 0, y: view.safeAreaInsets.top, width: width, height: scrollHeight)
        scrollView.contentSize = CGSize(width: width * CGFloat(pageContainers.count), height: scrollHeight)
        for (index, container) in pageContainers.enumerated() {
            container.frame = CGRect(x: width * CGFloat(index), y: 0, width: width, height: scrollHeight)

            // "object-fit: cover; object-position: top" mantigi: genisligi/yuksekligi
            // doldurup ustten hizala, sadece alttan (gerekirse yanlardan) tasani kirp.
            let imageView = pageImageViews[index]
            if let image = imageView.image, image.size.width > 0, image.size.height > 0, width > 0, scrollHeight > 0 {
                let scale = max(width / image.size.width, scrollHeight / image.size.height)
                let scaledWidth = image.size.width * scale
                let scaledHeight = image.size.height * scale
                let dx = (width - scaledWidth) / 2
                imageView.frame = CGRect(x: dx, y: 0, width: scaledWidth, height: scaledHeight)
            } else {
                imageView.frame = container.bounds
            }
        }
    }

    @objc private func nextTapped() {
        let next = pageControl.currentPage + 1
        if next < slideImageNames.count {
            let offsetX = view.bounds.width * CGFloat(next)
            scrollView.setContentOffset(CGPoint(x: offsetX, y: 0), animated: true)
            pageControl.currentPage = next
            nextButton.setTitle(next == slideImageNames.count - 1 ? ${startText} : ${nextText}, for: .normal)
        } else {
            onFinish?()
        }
    }

    func scrollViewDidEndDecelerating(_ scrollView: UIScrollView) {
        let page = Int(round(scrollView.contentOffset.x / max(view.bounds.width, 1)))
        pageControl.currentPage = page
        nextButton.setTitle(page == slideImageNames.count - 1 ? ${startText} : ${nextText}, for: .normal)
    }
}
`;
}

// --- iOS AppDelegate fix ---
// --- iOS Billing (custom Capacitor plugin, StoreKit 2) ---
// Site tarafinin (JS) cagirdigi kontrat, Android AppBilling ile ayni:
//   Capacitor.Plugins.AppBilling.purchase({ productId }) -> Promise<{ purchaseToken, productId, platform }>
// StoreKit 2, iOS 15+ gerektirir (bkz. app.config.json > ios.deploymentTarget).
// purchaseToken alaninda transaction'in imzali JWS temsili donuyor - backend
// bunu Apple App Store Server API ile dogrulamak icin kullanmali (Google Play'in
// purchaseToken'inin tam karsiligi degil, ama ayni amaca hizmet ediyor).
function generateAppBillingSwift(config) {
  return `
@available(iOS 15.0, *)
@objc(AppBilling)
public class AppBilling: CAPPlugin, CAPBridgedPlugin {
    public let identifier = "AppBilling"
    public let jsName = "AppBilling"
    public let pluginMethods: [CAPPluginMethod] = [
        CAPPluginMethod(name: "purchase", returnType: CAPPluginReturnPromise)
    ]

    // Apple'in onerdigi sekilde: dogrudan purchase() akisinin disinda tamamlanan
    // islemleri (orn. Ask to Buy onayi sonradan gelirse, ya da satin alma
    // tamamlanip da finish() cagrilamadan uygulama kapanirsa) yakalamak icin
    // Transaction.updates'i dinliyoruz. Bu olmadan StoreKit "islemi kacirabilirsin"
    // uyarisi veriyor ve bitirilmemis islemler her baslatmada tekrar tekrar
    // teslim edilmeye calisilabiliyor.
    public override func load() {
        Task {
            for await verificationResult in Transaction.updates {
                if case .verified(let transaction) = verificationResult {
                    await transaction.finish()
                }
            }
        }
    }

    @objc func purchase(_ call: CAPPluginCall) {
        guard let productId = call.getString("productId"), !productId.isEmpty else {
            call.reject("productId zorunlu")
            return
        }

        Task {
            do {
                let products = try await Product.products(for: [productId])
                guard let product = products.first else {
                    call.reject("App Store'da bu ID ile bir ürün bulunamadı: \\(productId)", "PRODUCT_NOT_FOUND")
                    return
                }

                let result = try await product.purchase()

                switch result {
                case .success(let verification):
                    switch verification {
                    case .verified(let transaction):
                        await transaction.finish()
                        let jws = verification.jwsRepresentation
                        #if DEBUG
                        // Backend dogrulamasi icin gonderilen JWS'nin gecerli 3 parcali
                        // (header.payload.signature) formatta oldugunu kontrol etmek icin.
                        // Sadece debug build'lerde loglanir, release'te derlenmez.
                        print("[AppBilling] jwsRepresentation parca sayisi: \\(jws.split(separator: ".").count), uzunluk: \\(jws.count)")
                        #endif
                        call.resolve([
                            "purchaseToken": jws,
                            "productId": transaction.productID,
                            "platform": "ios"
                        ])
                    case .unverified:
                        call.reject("Satın alma doğrulanamadı", "VERIFICATION_FAILED")
                    }
                case .userCancelled:
                    call.reject("Kullanıcı satın almayı iptal etti", "USER_CANCELED")
                case .pending:
                    call.reject("Satın alma onay bekliyor (örn. ebeveyn izni)", "PENDING")
                @unknown default:
                    call.reject("Bilinmeyen satın alma sonucu", "UNKNOWN")
                }
            } catch {
                call.reject(error.localizedDescription, "PURCHASE_FAILED")
            }
        }
    }
}
`;
}

function fixAppDelegate(config, iosBase, onboarding) {
  const appDelegatePath = path.join(iosBase, 'App', 'App', 'AppDelegate.swift');
  if (!fs.existsSync(appDelegatePath)) {
    console.warn('    [UYARI] AppDelegate.swift bulunamadi');
    return;
  }
  if (elleYonetilir(appDelegatePath)) return;
  // Asagidaki sablon UIScene oncesi (window tabanli) AppDelegate uretir; Capacitor 8.5+
  // sahne tabanli projede AppDelegate.window bos kalir ve eklenti kaydi calismaz.
  if (fs.existsSync(path.join(iosBase, 'App', 'App', 'SceneDelegate.swift'))) {
    console.warn('    [UYARI] AppDelegate sablonu UIScene ile uyumsuz; atlandi. Ozel eklentileri (AppBilling)');
    console.warn('            MainViewController.capacitorDidLoad() icinde kaydedin (bkz. mevcut proje).');
    return;
  }

  const hex = (config.theme?.statusBarColor || config.theme?.primaryColor || '#000000').replace('#', '');
  const r = parseInt(hex.substring(0, 2), 16);
  const g = parseInt(hex.substring(2, 4), 16);
  const b = parseInt(hex.substring(4, 6), 16);

  const onboardingEnabled = !!(onboarding && onboarding.enabled);

  const didFinishLaunchingBody = onboardingEnabled
    ? `        clearWebViewCache()\n        showOnboardingIfNeeded()\n        return true`
    : `        clearWebViewCache()\n        registerCustomPlugins()\n        return true`;

  const onboardingHelperMethods = onboardingEnabled ? `
    private func showOnboardingIfNeeded() {
        if !UserDefaults.standard.bool(forKey: "onboarding_shown") {
            let onboardingVC = OnboardingViewController()
            onboardingVC.onFinish = { [weak self] in
                self?.showMainApp()
            }
            window?.rootViewController = onboardingVC
        } else {
            registerCustomPlugins()
        }
    }

    private func showMainApp() {
        UserDefaults.standard.set(true, forKey: "onboarding_shown")
        let storyboard = UIStoryboard(name: "Main", bundle: nil)
        if let mainVC = storyboard.instantiateInitialViewController() {
            window?.rootViewController = mainVC
        }
        registerCustomPlugins()
    }
` : '';

  const onboardingClass = onboardingEnabled ? generateOnboardingViewControllerSwift(config, onboarding) : '';
  const appBillingClass = generateAppBillingSwift(config);

  const content = `import UIKit
import Capacitor
import WebKit
import StoreKit

@UIApplicationMain
class AppDelegate: UIResponder, UIApplicationDelegate {

    var window: UIWindow?
    private var statusBarBackgroundView: UIView?

    func application(_ application: UIApplication, didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?) -> Bool {
${didFinishLaunchingBody}
    }

    // Her soguk baslangicta WKWebView'in yerel HTTP cache'ini temizle, eski site
    // icerigi cihazda takili kalmasin (cookie/localStorage'a dokunmaz, sadece
    // disk/memory cache silinir; sunucu/Cloudflare tarafindaki cache etkilenmez).
    private func clearWebViewCache() {
        let cacheTypes: Set<String> = [WKWebsiteDataTypeDiskCache, WKWebsiteDataTypeMemoryCache]
        WKWebsiteDataStore.default().removeData(ofTypes: cacheTypes, modifiedSince: Date(timeIntervalSince1970: 0)) {}
    }
${onboardingHelperMethods}
    // Custom native plugin'ler (npm ile yuklenmedigi icin bridge hazir olunca
    // elle kaydedilmeli). Bridge henuz olusmamissa bir sonraki run loop turunda
    // tekrar dener (rootViewController atamasi ile view yuklemesi es zamanli
    // olmayabilir).
    private func registerCustomPlugins() {
        adjustWebViewSafeAreaConstraints()
        if #available(iOS 15.0, *) {
            guard let bridgeVC = window?.rootViewController as? CAPBridgeViewController else { return }
            if let bridge = bridgeVC.bridge {
                bridge.registerPluginInstance(AppBilling())
            } else {
                DispatchQueue.main.async { [weak bridgeVC] in
                    bridgeVC?.bridge?.registerPluginInstance(AppBilling())
                }
            }
        }
    }

    func applicationDidBecomeActive(_ application: UIApplication) {
        addStatusBarBackground()
        adjustWebViewSafeAreaConstraints()
    }

    private func adjustWebViewSafeAreaConstraints() {
        guard let window = window,
              let bridgeVC = window.rootViewController as? CAPBridgeViewController,
              let webView = bridgeVC.webView else { return }
        
        bridgeVC.view.backgroundColor = .white
        window.backgroundColor = .white
        
        webView.translatesAutoresizingMaskIntoConstraints = false
        NSLayoutConstraint.activate([
            webView.topAnchor.constraint(equalTo: bridgeVC.view.topAnchor),
            webView.leadingAnchor.constraint(equalTo: bridgeVC.view.leadingAnchor),
            webView.trailingAnchor.constraint(equalTo: bridgeVC.view.trailingAnchor),
            webView.bottomAnchor.constraint(equalTo: bridgeVC.view.safeAreaLayoutGuide.bottomAnchor)
        ])
    }

    // Pins a solid-color view to the status bar area so WebView content
    // never bleeds under the clock/battery icons.
    private func addStatusBarBackground() {
        guard let window = window else { return }
        statusBarBackgroundView?.removeFromSuperview()

        let barView = UIView()
        barView.backgroundColor = UIColor(red: ${r}/255, green: ${g}/255, blue: ${b}/255, alpha: 1.0)
        barView.translatesAutoresizingMaskIntoConstraints = false
        window.addSubview(barView)
        NSLayoutConstraint.activate([
            barView.topAnchor.constraint(equalTo: window.topAnchor),
            barView.leadingAnchor.constraint(equalTo: window.leadingAnchor),
            barView.trailingAnchor.constraint(equalTo: window.trailingAnchor),
            barView.bottomAnchor.constraint(equalTo: window.safeAreaLayoutGuide.topAnchor)
        ])
        window.bringSubviewToFront(barView)
        statusBarBackgroundView = barView
    }

    func applicationWillResignActive(_ application: UIApplication) {}
    func applicationDidEnterBackground(_ application: UIApplication) {}
    func applicationWillEnterForeground(_ application: UIApplication) {}
    func applicationWillTerminate(_ application: UIApplication) {}

    func application(_ app: UIApplication, open url: URL, options: [UIApplication.OpenURLOptionsKey: Any] = [:]) -> Bool {
        return ApplicationDelegateProxy.shared.application(app, open: url, options: options)
    }

    func application(_ application: UIApplication, continue userActivity: NSUserActivity, restorationHandler: @escaping ([UIUserActivityRestoring]?) -> Void) -> Bool {
        return ApplicationDelegateProxy.shared.application(application, continue: userActivity, restorationHandler: restorationHandler)
    }
}
${onboardingClass}
${appBillingClass}`;
  fs.writeFileSync(appDelegatePath, content, 'utf-8');
  console.log('    [OK] AppDelegate.swift (status bar duzeltildi' + (onboardingEnabled ? ', onboarding eklendi' : '') + ', AppBilling eklendi)');
}

// Ilk kurulumdan sonra elle gelistirilen native dosyalar (or. SocialAuthPlugin, sayfa
// yuklemesi sonrasi koyu ikon duzeltmesi) dosyanin basindaki isaretle korunur; configure
// bunlari sablondan yeniden uretip elle yapilan duzeltmeleri silmez.
// Kodmob'da projenin elle yonettigi native dosyalari profilin mobile/native/ klasorundedir (kodmob.mjs kopyalar).
const ELLE_ISARET = 'km:elle-yonetilir';
const ELLE_ISARETLER = [ELLE_ISARET, 'tv:elle-yonetilir'];
function elleYonetilir(dosya) {
  const icerik = readFile(dosya);
  if (!ELLE_ISARETLER.some((i) => icerik.includes(i))) return false;
  console.log(`    [KORUNDU] ${path.relative(ROOT, dosya)} (${ELLE_ISARET}; sablondan uretilmedi)`);
  return true;
}

// --- Android MainActivity fix ---
function fixMainActivity(config, androidBase) {
  const packagePath = config.appId.replace(/\./g, '/');
  const mainActivityPath = path.join(androidBase, 'app', 'src', 'main', 'java', packagePath, 'MainActivity.java');
  if (!fs.existsSync(mainActivityPath)) {
    console.warn('    [UYARI] MainActivity.java bulunamadi:', mainActivityPath);
    return;
  }
  if (elleYonetilir(mainActivityPath)) return;

  const statusBarColor = config.theme?.statusBarColor || config.theme?.primaryColor || '#000000';
  const navBarColor = config.theme?.navigationBarColor || '#FFFFFF';
  const statusBarLightIcons = isLightColor(statusBarColor);
  const navBarLightIcons = isLightColor(navBarColor);
  // Bildirim izni artik acilista istenmiyor: site, kullanici giris yaptiktan sonra uygun anda
  // FirebaseMessaging.requestPermissions() ile ister (sitenin betigi). Ilk acilista
  // baglamsiz izin penceresi reddedilme oranini artiriyordu.
  const notificationsEnabled = false;

  const notificationImports = notificationsEnabled
    ? `import android.Manifest;
import android.content.pm.PackageManager;
import androidx.core.app.ActivityCompat;
import androidx.core.content.ContextCompat;
`
    : '';

  const notificationPermissionCall = notificationsEnabled ? '\n        requestNotificationPermissionIfNeeded();' : '';

  const notificationPermissionMethod = notificationsEnabled
    ? `
    // Android 13+ bildirim gostermek icin runtime izin gerektirir (manifest izni tek basina yeterli degil)
    private void requestNotificationPermissionIfNeeded() {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.TIRAMISU) return;
        if (ContextCompat.checkSelfPermission(this, Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
            ActivityCompat.requestPermissions(this, new String[] { Manifest.permission.POST_NOTIFICATIONS }, NOTIFICATION_PERMISSION_REQUEST_CODE);
        }
    }
`
    : '';

  const notificationConstant = notificationsEnabled ? '\n    private static final int NOTIFICATION_PERMISSION_REQUEST_CODE = 5002;' : '';

  const content = `package ${config.appId};

import android.content.Intent;
import android.content.IntentSender;
import android.graphics.Color;
import android.os.Build;
import android.os.Bundle;
import android.util.Log;
import android.view.View;
import android.view.ViewGroup;
import android.widget.Toast;
${notificationImports}import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowCompat;
import androidx.core.view.WindowInsetsCompat;
import androidx.core.view.WindowInsetsControllerCompat;
import com.getcapacitor.BridgeActivity;
import com.google.android.play.core.appupdate.AppUpdateManager;
import com.google.android.play.core.appupdate.AppUpdateManagerFactory;
import com.google.android.play.core.install.InstallState;
import com.google.android.play.core.install.InstallStateUpdatedListener;
import com.google.android.play.core.install.model.AppUpdateType;
import com.google.android.play.core.install.model.InstallStatus;
import com.google.android.play.core.install.model.UpdateAvailability;

public class MainActivity extends BridgeActivity {

    private static final String TAG = "AppUpdate";
    private static final int UPDATE_REQUEST_CODE = 5001;${notificationConstant}

    private AppUpdateManager appUpdateManager;
    private final InstallStateUpdatedListener installStateListener = state -> {
        if (state.installStatus() == InstallStatus.DOWNLOADED) {
            Toast.makeText(this, "Guncelleme indirildi, uygulama yeniden baslatiliyor...", Toast.LENGTH_LONG).show();
            appUpdateManager.completeUpdate();
        }
    };

    @Override
    public void onCreate(Bundle savedInstanceState) {
        // Custom native plugin (npm ile yuklenmedigi icin bridge olusmadan once elle kaydedilmeli)
        registerPlugin(AppBilling.class);
        super.onCreate(savedInstanceState);
        // targetSdk 36'da edge-to-edge zorunlu (opt-out artik gecersiz), bu yuzden tam manuel
        // yonetime geciyoruz: pencere arkaplanini beyaz yapip WebView'i gercek sistem bari/cutout
        // inset'lerine gore MARGIN ile kucultuyoruz (padding WebView icin guvenilir degil, cunku
        // Chromium bazi cihaz/OEM WebView surumlerinde View padding'ini render alanina yansitmayabiliyor).
        WindowCompat.setDecorFitsSystemWindows(getWindow(), false);
        getWindow().getDecorView().setBackgroundColor(Color.WHITE);
        WindowInsetsControllerCompat insetsController = WindowCompat.getInsetsController(getWindow(), getWindow().getDecorView());
        // API 35+'ta setStatusBarColor/setNavigationBarColor islevsiz, cubuklar seffaflasip beyaz
        // pencere arkaplani gorunur oldugundan koyu ikon gerekir; altindaki surumlerde ise cubuklar
        // hala yapilandirilan renkte render edildigi icin o rengin parlakligina gore karar veriyoruz.
        insetsController.setAppearanceLightStatusBars(Build.VERSION.SDK_INT >= 35 || ${statusBarLightIcons});
        insetsController.setAppearanceLightNavigationBars(Build.VERSION.SDK_INT >= 35 || ${navBarLightIcons});
        getWindow().setStatusBarColor(Color.parseColor("${statusBarColor}"));
        getWindow().setNavigationBarColor(Color.parseColor("${navBarColor}"));

        // Her soguk baslangicta WebView'in yerel HTTP cache'ini temizle, eski site
        // icerigi cihazda takili kalmasin (sunucu/Cloudflare tarafindaki cache bu
        // temizlikten etkilenmez, sadece cihazdaki eski kopya silinir).
        if (getBridge() != null && getBridge().getWebView() != null) {
            getBridge().getWebView().clearCache(true);
            applySafeAreaInsets(getBridge().getWebView());
        }

        checkForAppUpdate();${notificationPermissionCall}
    }

    // WebView'in gercek ekran sinirlarini (dolayisiyla tiklanabilir/render alanini) sistem cubuklari +
    // ekran centigi (cutout) kadar MARGIN ile kucultuyoruz. Padding yerine margin kullaniyoruz cunku
    // margin, View'in olcum/yerlesim asamasinda gercekten daha kucuk bir alan ayirir; WebView'in kendi
    // ic render/hit-test alanini View padding'ine gore tutarli sekilde kucultmesine guvenmiyoruz.
    private void applySafeAreaInsets(View webView) {
        ViewCompat.setOnApplyWindowInsetsListener(webView, (view, windowInsets) -> {
            Insets bars = windowInsets.getInsets(WindowInsetsCompat.Type.systemBars() | WindowInsetsCompat.Type.displayCutout());
            ViewGroup.LayoutParams lp = view.getLayoutParams();
            if (lp instanceof ViewGroup.MarginLayoutParams) {
                ViewGroup.MarginLayoutParams marginParams = (ViewGroup.MarginLayoutParams) lp;
                marginParams.topMargin = bars.top;
                marginParams.bottomMargin = bars.bottom;
                marginParams.leftMargin = bars.left;
                marginParams.rightMargin = bars.right;
                view.setLayoutParams(marginParams);
            }
            return WindowInsetsCompat.CONSUMED;
        });
        ViewCompat.requestApplyInsets(webView);
    }
${notificationPermissionMethod}

    // Play Store'dan yuklenmemis kurulumlarda (debug/sideload) sessizce
    // "guncelleme yok" doner; hicbir sekilde build/testi etkilemez.
    private void checkForAppUpdate() {
        try {
            appUpdateManager = AppUpdateManagerFactory.create(this);
            appUpdateManager.registerListener(installStateListener);
            appUpdateManager
                .getAppUpdateInfo()
                .addOnSuccessListener(info -> {
                    try {
                        if (
                            info.updateAvailability() == UpdateAvailability.UPDATE_AVAILABLE &&
                            info.isUpdateTypeAllowed(AppUpdateType.FLEXIBLE)
                        ) {
                            appUpdateManager.startUpdateFlowForResult(info, AppUpdateType.FLEXIBLE, this, UPDATE_REQUEST_CODE);
                        }
                    } catch (IntentSender.SendIntentException e) {
                        Log.w(TAG, "Guncelleme akisi baslatilamadi: " + e.getMessage());
                    }
                })
                .addOnFailureListener(e -> Log.w(TAG, "Guncelleme kontrolu basarisiz: " + e.getMessage()));
        } catch (Exception e) {
            Log.w(TAG, "Guncelleme kontrolu atlandi: " + e.getMessage());
        }
    }

    @Override
    public void onResume() {
        super.onResume();
        if (appUpdateManager == null) return;
        // Kullanici indirilen bir guncellemeyi tamamlamadan uygulamaya donduyse hatirlat
        appUpdateManager
            .getAppUpdateInfo()
            .addOnSuccessListener(info -> {
                if (info.installStatus() == InstallStatus.DOWNLOADED) {
                    appUpdateManager.completeUpdate();
                }
            });
    }

    @Override
    public void onDestroy() {
        super.onDestroy();
        if (appUpdateManager != null) {
            appUpdateManager.unregisterListener(installStateListener);
        }
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        if (requestCode == UPDATE_REQUEST_CODE && resultCode != RESULT_OK) {
            Log.w(TAG, "Guncelleme kullanici tarafindan iptal edildi veya basarisiz oldu (resultCode=" + resultCode + ")");
        }
    }
}
`;
  fs.writeFileSync(mainActivityPath, content, 'utf-8');
  console.log('    [OK] MainActivity.java (edge-to-edge duzeltildi)');
}

// --- Android Signing ---
function injectSigningIntoBuildGradle(buildGradlePath) {
  let content = readFile(buildGradlePath);
  if (!content) return;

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

  content = content.replace(
    /(buildTypes\s*\{\s*\n\s*release\s*\{)/,
    `$1\n            signingConfig signingConfigs.release`
  );

  fs.writeFileSync(buildGradlePath, content, 'utf-8');
}

// --- Helpers ---
// Manifest bloklari silinip yeniden eklenirken her calismada bos satir birikmesin
function bosSatirTopla(xml) {
  return xml.replace(/\n(?:[ \t]*\n){2,}/g, '\n\n');
}

function escapeXml(str) {
  return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

// Java kaynak dosyasinin encoding'i platforma gore degisebilecegi icin
// ASCII disi karakterleri \uXXXX olarak kacar (Turkce karakterler dahil).
function javaStringLiteral(str) {
  let out = '"';
  for (const ch of String(str)) {
    const code = ch.codePointAt(0);
    if (ch === '"') out += '\\"';
    else if (ch === '\\') out += '\\\\';
    else if (code > 0x7e) out += '\\u' + code.toString(16).padStart(4, '0');
    else out += ch;
  }
  out += '"';
  return out;
}

// Swift kaynaklari her zaman UTF-8 oldugu icin Turkce karakterler dogrudan yazilabilir.
function swiftStringLiteral(str) {
  const escaped = String(str).replace(/\\/g, '\\\\').replace(/"/g, '\\"').replace(/\n/g, '\\n');
  return `"${escaped}"`;
}

function blendHexColors(hex1, hex2, t) {
  const parse = (h) => {
    h = h.replace('#', '');
    return [parseInt(h.substring(0,2),16), parseInt(h.substring(2,4),16), parseInt(h.substring(4,6),16)];
  };
  const [r1,g1,b1] = parse(hex1);
  const [r2,g2,b2] = parse(hex2);
  const r = Math.round(r1 + (r2-r1)*t);
  const g = Math.round(g1 + (g2-g1)*t);
  const b = Math.round(b1 + (b2-b1)*t);
  return `#${r.toString(16).padStart(2,'0')}${g.toString(16).padStart(2,'0')}${b.toString(16).padStart(2,'0')}`;
}

// Status/navigation bar ikonlarinin (saat, pil, geri/ana ekran) o rengin uzerinde
// gorunur kalmasi icin acik mi koyu mu renk oldugunu belirler (WCAG luminance formulu).
function isLightColor(hex) {
  hex = hex.replace('#', '');
  const r = parseInt(hex.substring(0, 2), 16) / 255;
  const g = parseInt(hex.substring(2, 4), 16) / 255;
  const b = parseInt(hex.substring(4, 6), 16) / 255;
  const luminance = 0.2126 * r + 0.7152 * g + 0.0722 * b;
  return luminance > 0.5;
}

function darkenColor(hex, percent) {
  hex = hex.replace('#', '');
  const num = parseInt(hex, 16);
  const r = Math.max(0, ((num >> 16) & 0xFF) - Math.round(255 * percent / 100));
  const g = Math.max(0, ((num >> 8) & 0xFF) - Math.round(255 * percent / 100));
  const b = Math.max(0, (num & 0xFF) - Math.round(255 * percent / 100));
  return `#${((r << 16) | (g << 8) | b).toString(16).padStart(6, '0').toUpperCase()}`;
}

// --- Main ---
function configure(config) {
  if (!config) config = loadConfig();
  console.log(`\n[YAPILANDIRMA] ${config.appName} (${config.appId})\n`);

  generateCapacitorConfig(config);
  configureAndroid(config);
  configureIOS(config);
  generateIndexHtml(config);
  generateOfflineHtml(config);

  console.log('\n  cap sync calistiriliyor...');
  try {
    execSync('npx cap sync', { cwd: ROOT, stdio: 'inherit' });
  } catch (e) {
    console.warn('  [UYARI] cap sync basarisiz - platformlar henuz eklenmemis olabilir');
  }

  console.log('\n[TAMAM] Yapilandirma tamamlandi.\n');
}

if (require.main === module) {
  configure();
}

module.exports = { configure, loadConfig, generateCapacitorConfig, generateIndexHtml, generateOfflineHtml };
