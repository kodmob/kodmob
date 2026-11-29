/**
 * Mobil uygulamanın site tarafı doğrulama dosyaları (Android App Links, iOS Universal Links): profilin
 * mobile/app.config.json'u varsa derleme dist/.well-known/'a yazar, site yüklenince kendiliğinden yayımlanır.
 *
 *   .well-known/assetlinks.json               android.certFingerprints doluysa (npm run mobile:sign ekler; Play App
 *                                             Signing'in SHA-256'sı Play Console'dan elle eklenir)
 *   .well-known/apple-app-site-association    ios.teamId doluysa (uzantısız; .htaccess ve dev/router.php JSON verir)
 *
 * İçerik mobil kabuğun mobile/scripts/well-known.js'inden (uygulamanın kendi derlemesiyle aynı kurallar). Profil kendi
 * dosyasını koymak isterse: mobile/well-known/<ad> (olduğu gibi kopyalanır, üretileni ezer).
 */
import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';

export function wellKnown({ profileDir, repoRoot, siteUrl = '' }) {
    const configFile = path.join(profileDir, 'mobile', 'app.config.json');
    const helper = path.join(repoRoot, 'mobile', 'scripts', 'well-known.js');

    return {
        name: 'kodmob-well-known',
        apply: 'build',
        generateBundle() {
            if (!fs.existsSync(configFile)) return;
            if (!fs.existsSync(helper)) {
                this.warn('mobile/scripts/well-known.js yok: .well-known dosyaları üretilmedi.');
                return;
            }
            const wk = createRequire(import.meta.url)(helper);
            const config = JSON.parse(fs.readFileSync(configFile, 'utf-8'));
            const files = {};
            const notes = [];

            const { invalid } = wk.fingerprints(config);
            if (invalid.length) this.warn(`mobile/app.config.json android.certFingerprints: geçersiz parmak izi (64 onaltılık hane): ${invalid.join(', ')}`);
            const links = wk.assetLinks(config);
            if (links) files['assetlinks.json'] = JSON.stringify(links, null, 2) + '\n';
            else notes.push('assetlinks.json yok (android.certFingerprints boş: npm run mobile:sign)');
            const aasa = wk.appleAppSiteAssociation(config);
            if (aasa) files['apple-app-site-association'] = JSON.stringify(aasa, null, 2) + '\n';
            else notes.push('apple-app-site-association yok (ios.teamId boş)');

            const own = path.join(profileDir, 'mobile', 'well-known');
            if (fs.existsSync(own)) {
                for (const name of fs.readdirSync(own)) {
                    if (fs.statSync(path.join(own, name)).isFile()) files[name] = fs.readFileSync(path.join(own, name));
                }
            }
            for (const [name, source] of Object.entries(files)) {
                this.emitFile({ type: 'asset', fileName: `.well-known/${name}`, source });
            }

            let host = '';
            try {
                host = new URL(siteUrl).hostname;
            } catch {}
            if (host && !/^(localhost|127\.)/.test(host) && !wk.domains(config).includes(host)) {
                this.warn(`mobil uygulama ${host} adresini açmıyor: mobile/app.config.json navigation.allowedDomains'e ekleyin.`);
            }
            const names = Object.keys(files);
            console.log(`[well-known] ${config.appId}: ${names.length ? names.join(', ') : 'dosya yok'}${notes.length ? ` · ${notes.join(' · ')}` : ''}`);
        },
    };
}
