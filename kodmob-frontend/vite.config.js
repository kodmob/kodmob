import { defineConfig, loadEnv } from 'vite';
import fs from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
import * as profileModule from './profile.js'; // LOCAL_PORT eski profilde yok: ad alanıyla okunur
import { PROFILE, PROFILE_DIR } from './profile.js';
import { frameworkRoutes } from './vite/framework-routes.js';
import { readLegal } from './vite/legal.js';
import { i18nPages } from './vite/i18n-pages.js';
import { htmlMinifier, iconSprite } from './vite/plugins.js';
import { panelStrings } from './vite/panel-strings.js';
import { wellKnown } from './vite/well-known.js';
import { panelTypes, projectPages } from './src/panel/extension.js';
import { usePages, useTypes } from './src/panel/routes.js';
import { normalizePortalConfig, portalProjectPages } from './src/portal/extension.js';

const SRC = resolve(__dirname, 'src');
// Profilin site stili (varsa src/profiles/<ad>/site.css): renk / yazı belirteçlerini ezer, profil bloklarının stili.
// styles/app.css en sonda içe aktarır (`@profile-style`); yoksa boş dosya.
const PROFILE_STYLE = fs.existsSync(resolve(PROFILE_DIR, 'site.css')) ? resolve(PROFILE_DIR, 'site.css') : resolve(SRC, 'styles', 'profile-none.css');

/** Sitenin profilinden (profile.js): rotalar, site bilgileri, diller. Çatının rotaları sona eklenir. */
const LOCAL_SITE_PORT = process.env.KM_PORT || profileModule.LOCAL_PORT || 8090;
const fromProfile = async (file) => import(pathToFileURL(resolve(PROFILE_DIR, file)).href);
const { ROUTES: SITE_ROUTES } = await fromProfile('routes.config.js');
const { SITE: MAIN_SITE } = await fromProfile('site.config.js');
const { LOCALES, DEFAULT_LOCALE, LANG_COOKIE } = await fromProfile('locales.js');
// Yasal belgeler (vite/legal.js): çatınınkiler, profil aynı adla değiştirir ya da yenisini ekler.
const LEGAL = readLegal([{ dir: resolve(SRC, 'legal'), source: 'framework' }, { dir: resolve(PROFILE_DIR, 'legal'), source: 'profile' }]);
// 3. Arayüz Portalı (isteğe bağlı: `site.config.js` `portal` açıkken `/app/` derlenir; `profiles/<ad>/portal.js` özel sayfaları).
const PORTAL_FILE = resolve(PROFILE_DIR, 'portal.js');
const PROFILE_PORTAL = fs.existsSync(PORTAL_FILE) ? PORTAL_FILE : resolve(SRC, 'portal', 'profile-none.js');
const PORTAL_MOD = fs.existsSync(PORTAL_FILE) ? await import(pathToFileURL(PORTAL_FILE).href) : {};
const PORTAL_CONFIG = normalizePortalConfig(MAIN_SITE.portal, PORTAL_MOD.PORTAL);
const PORTAL_PAGES = portalProjectPages(PORTAL_MOD.PAGES || []);
// Çatının araç sayfaları (Mağaza, Rezervasyon, Oteller, Bülten) profil yazmadıysa kapalı olarak girer (toolPages: false almaz).
const ROUTES = [...SITE_ROUTES, ...frameworkRoutes(Object.keys(LOCALES), SITE_ROUTES, { tools: MAIN_SITE.toolPages !== false, legal: LEGAL, portal: PORTAL_CONFIG })];
// Projenin panel uzantısı (profilin panel.js'i): içerik türleri ve özel sayfalar km-manifest `panel`'e (kodmob-core
// PanelUrl); özel sayfaların şablonları panelin kabuğuna (i18n-pages `panelPages`). Modüllerin panel sayfaları
// derlemeye girmez: panel açılırken sunucudan gelir (src/panel/runtime-pages.js).
const PANEL = await fromProfile('panel.js');
const PANEL_PAGES = projectPages(PANEL.PAGES);
useTypes(panelTypes(PANEL.TYPES));
usePages(PANEL_PAGES);

/**
 * Çok site: KM_SITE=<anahtar> alt sitenin kendi derlemesini üretir (scripts/build-sites.mjs çağırır):
 * katman kodmob-frontend/sites/<anahtar>/ (site.config.js, i18n/, templates/; bkz. vite/i18n-pages.js), çıktı
 * dist-sites/<anahtar>; betik sayfaları dist/_sites/<anahtar>/'a, varlıkları dist/assets/'a taşır.
 */
const SITE_KEY = process.env.KM_SITE || '';
const OVERLAY = SITE_KEY ? resolve(__dirname, 'sites', SITE_KEY) : null;
if (OVERLAY && !fs.existsSync(OVERLAY)) throw new Error(`KM_SITE=${SITE_KEY}: ${OVERLAY} yok.`);

async function siteProfile() {
    const file = OVERLAY && resolve(OVERLAY, 'site.config.js');
    if (!file || !fs.existsSync(file)) return MAIN_SITE;
    const { SITE: own = {} } = await import(pathToFileURL(file).href);
    return { ...MAIN_SITE, ...own, organization: { ...MAIN_SITE.organization, ...own.organization } };
}

export default defineConfig(async ({ command, mode }) => {
    const env = loadEnv(mode, __dirname, '');
    const SITE = await siteProfile();
    // Alt sitenin adresi kendi profilinden (sunucu yine kayıttaki adresi kullanır: Router).
    const siteUrl = ((OVERLAY ? SITE.url : env.SITE_URL) || (command === 'serve' ? 'http://localhost:5173' : SITE.url)).replace(/\/$/, '');

    return {
        // Sayfalar src altında sanal HTML olarak üretilir: src/tr/index.html → dist/tr/index.html.
        root: SRC,
        envDir: __dirname,
        // Alt sitenin derlemesinde de (yazı tipleri çözülsün); build-sites.mjs yalnızca sayfaları ve assets'i alır.
        publicDir: resolve(__dirname, 'public'),
        base: '/',

        server: {
            host: true,
            port: 5173,
            strictPort: true,
            // /api/… ve /media/… yerel siteye gider (npm start; port KM_PORT, profile.js LOCAL_PORT, 8090:
            // LOCAL_SITE_PORT); canlıdaki gibi aynı adres. Başka yer için API_PROXY.
            proxy: {
                '/api': { target: env.API_PROXY || `http://127.0.0.1:${LOCAL_SITE_PORT}`, changeOrigin: true },
                '/media': { target: env.API_PROXY || `http://127.0.0.1:${LOCAL_SITE_PORT}`, changeOrigin: true },
            },
        },

        plugins: [
            i18nPages({
                srcDir: SRC,
                routes: ROUTES,
                site: SITE,
                locales: LOCALES,
                defaultLocale: DEFAULT_LOCALE,
                cookie: LANG_COOKIE,
                siteUrl,
                // Yayına çıkarken .env.production'da SITE_INDEXABLE=true yapılır.
                indexable: env.SITE_INDEXABLE === 'true',
                overlay: OVERLAY,
                profile: PROFILE,
                profileDir: PROFILE_DIR,
                panelPages: PANEL_PAGES.map((p) => ({ key: p.key, template: p.template })),
                portalConfig: PORTAL_CONFIG,
                portalPages: PORTAL_PAGES.map((p) => ({ key: p.key, template: p.template })),
                // Sayfa düzenleyicinin blokları (vite/blocks.js): çatınınkiler ve profilinkiler. Modüllerinki derlemeye girmez,
                // sunucu çalışma anında ekler (kodmob-core Site\Blocks\ModuleBlocks).
                blockSources: [
                    { dir: resolve(SRC, 'blocks'), source: 'framework' },
                    { dir: resolve(PROFILE_DIR, 'blocks'), source: 'profile' },
                ],
                iconsFile: resolve(SRC, 'shell/icons.html'),
                legal: LEGAL,
            }),
            iconSprite({ file: resolve(SRC, 'shell/icons.html') }),
            // Çok dilli panel: panelin metin kataloğu (km-panel-strings.json; frontend-lang.json bundan).
            panelStrings({ dirs: ['pages/panel', 'panel', 'ui/grid', 'ui/confirm', 'ui/toast', 'ui/records'].map((d) => resolve(SRC, d)) }),
            htmlMinifier(),
            // Mobil uygulamanın doğrulama dosyaları (profilin mobile/app.config.json'u varsa): dist/.well-known/.
            // Alt sitelerin derlemesinde yok (build-sites.mjs yalnızca sayfaları ve assets'i alır).
            ...(OVERLAY ? [] : [wellKnown({ profileDir: PROFILE_DIR, repoRoot: resolve(__dirname, '..'), siteUrl })]),
        ],

        build: {
            outDir: OVERLAY ? resolve(__dirname, 'dist-sites', SITE_KEY) : resolve(__dirname, 'dist'),
            emptyOutDir: true,
            assetsDir: 'assets',
            rollupOptions: {
                output: {
                    entryFileNames: 'assets/js/[name]-[hash].js',
                    chunkFileNames: 'assets/js/[name]-[hash].js',
                    assetFileNames: (asset) => {
                        const name = asset.names?.[0] || asset.name || '';
                        if (/\.css$/i.test(name)) return 'assets/css/[name]-[hash][extname]';
                        if (/\.(woff2?|ttf|otf)$/i.test(name)) return 'assets/fonts/[name]-[hash][extname]';
                        if (/\.(png|jpe?g|gif|svg|webp|avif|ico)$/i.test(name)) return 'assets/img/[name]-[hash][extname]';
                        return 'assets/[name]-[hash][extname]';
                    },
                },
            },
        },

        resolve: {
            // @profile: etkin site profili (tarayıcı kodu dilleri buradan alır: @profile/locales.js).
            // @profile-style: profilin site.css'i (yoksa boş; styles/app.css).
            // @profile-portal: profilin portal.js'i (yoksa boş; portal/profile-none.js).
            alias: { '@': SRC, '@profile': PROFILE_DIR, '@profile-style': PROFILE_STYLE, '@profile-portal': PROFILE_PORTAL },
        },
    };
});
