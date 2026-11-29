/**
 * Sitenin /.well-known/ doğrulama dosyaları: uygulama, sitenin bağlantılarını tarayıcı yerine kendisi açabilsin
 * (Android App Links, iOS Universal Links). İki taraf da gerekir: uygulamadaki bildirim (manifest intent-filter,
 * iOS associated-domains; configure.js) ve sitedeki dosya (buradan).
 *
 *   assetlinks.json               Android: paket adı + imza sertifikalarının SHA-256 parmak izleri
 *   apple-app-site-association    iOS: <ekip kimliği>.<uygulama kimliği> + tarayıcıda açılacak adresler (uzantısız, JSON)
 *
 * Kullananlar: configure.js (mobile/dist/'e kopya) ve Kodmob'un site derlemesi (kodmob-frontend/vite/well-known.js;
 * dosyalar dist/.well-known/'a, yani sitenin kendisine). Parmak izleri app.config.json `android.certFingerprints`:
 * yükleme anahtarınınki (npm run mobile:sign sonrası kendiliğinden eklenir) ve Play App Signing kullanılıyorsa
 * Google'ın uygulama imzalama anahtarınınki (Play Console › Uygulama bütünlüğü › Uygulama imzalama › SHA-256).
 */
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

const DEFAULT_APPLINK_EXCLUDE = ['/panel/*', '/wp-admin/*', '/wp-login.php', '/wp-json/*', '/wp-content/*', '/api/*', '/sitemap*', '/feed/*', '/.well-known/*'];
const FINGERPRINT = /^([0-9A-F]{2}:){31}[0-9A-F]{2}$/;

/** Uygulamanın açtığı alan adları (joker hariç). */
function domains(config) {
  return (config.navigation?.allowedDomains || []).filter((d) => d && d !== '*');
}

/** "aa:bb…" ya da "AABB…" → "AA:BB:…" (geçersizse null). */
function normalizeFingerprint(value) {
  const hex = String(value || '').replace(/[^0-9a-f]/gi, '').toUpperCase();
  if (hex.length !== 64) return null;
  const out = hex.match(/.{2}/g).join(':');
  return FINGERPRINT.test(out) ? out : null;
}

/** app.config.json'daki parmak izleri (+ ekler), tekrarsız; geçersizler `invalid`'de. */
function fingerprints(config, extra = []) {
  const valid = [];
  const invalid = [];
  for (const raw of [...(config.android?.certFingerprints || []), ...extra]) {
    const fp = normalizeFingerprint(raw);
    if (!fp) invalid.push(String(raw));
    else if (!valid.includes(fp)) valid.push(fp);
  }
  return { valid, invalid };
}

/** assetlinks.json içeriği (parmak izi yoksa null). */
function assetLinks(config, extra = []) {
  const { valid } = fingerprints(config, extra);
  if (!config.appId || valid.length === 0 || domains(config).length === 0) return null;
  return [
    {
      relation: ['delegate_permission/common.handle_all_urls'],
      target: { namespace: 'android_app', package_name: config.appId, sha256_cert_fingerprints: valid },
    },
  ];
}

/** apple-app-site-association içeriği (ios.teamId yoksa null). Yönetim, API ve dosya adresleri tarayıcıda açılır. */
function appleAppSiteAssociation(config) {
  const teamId = String(config.ios?.teamId || '').trim();
  if (!teamId || !config.appId || domains(config).length === 0) return null;
  const haric = config.navigation?.appLinkExclude || DEFAULT_APPLINK_EXCLUDE;
  return {
    applinks: {
      details: [
        {
          appIDs: [`${teamId}.${config.appId}`],
          components: [...haric.map((p) => ({ '/': p, exclude: true, comment: 'tarayicida ac' })), { '/': '*' }],
        },
      ],
    },
  };
}

/**
 * Yükleme anahtarının SHA-256 parmak izi (android/keystore.properties + keytool; yoksa null). Parmak izi gizli
 * değildir (sertifikanın kendisi herkese açık); şifreler yalnızca keytool'a geçer.
 */
function uploadKeyFingerprint(androidBase) {
  const propsPath = path.join(androidBase, 'keystore.properties');
  if (!fs.existsSync(propsPath)) return null;
  const props = fs.readFileSync(propsPath, 'utf-8');
  const get = (key) => (props.match(new RegExp(`^${key}=(.+)$`, 'm')) || [])[1]?.trim();
  const storeFile = get('storeFile'), storePassword = get('storePassword'), keyAlias = get('keyAlias');
  if (!storeFile || !storePassword || !keyAlias) return null;
  // storeFile yolu android/app/build.gradle'a göre (sign.js).
  const keystore = path.resolve(path.join(androidBase, 'app'), storeFile);
  if (!fs.existsSync(keystore)) return null;
  // keytool PATH'te değilse JDK'nınki (JAVA_HOME).
  const tools = ['keytool', ...(process.env.JAVA_HOME ? [path.join(process.env.JAVA_HOME, 'bin', process.platform === 'win32' ? 'keytool.exe' : 'keytool')] : [])];
  for (const tool of tools) {
    try {
      const out = execFileSync(tool, ['-list', '-v', '-keystore', keystore, '-alias', keyAlias, '-storepass', storePassword], {
        encoding: 'utf-8',
        stdio: ['ignore', 'pipe', 'ignore'],
      });
      const m = out.match(/SHA256:\s*([0-9A-Fa-f:]+)/);
      return m ? normalizeFingerprint(m[1]) : null;
    } catch {}
  }
  return null;
}

module.exports = { DEFAULT_APPLINK_EXCLUDE, domains, normalizeFingerprint, fingerprints, assetLinks, appleAppSiteAssociation, uploadKeyFingerprint };
