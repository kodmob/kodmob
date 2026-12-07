/**
 * `npm run e2e` → derler, .e2e'ye dağıtır, bütün senaryoları çalıştırır.
 *
 *   npm run e2e -- --no-build          eldeki dist ile (hızlı)
 *   npm run e2e -- --no-build grid     yalnızca adı "grid" geçen senaryo dosyaları
 *   npm run e2e -- --headed            tarayıcıyı görerek
 *   npm run e2e -- --starter           başlangıç profiliyle (KM_PROFILE=starter) derleyip yalnızca starter senaryosu
 *   npm run e2e -- --shop              başlangıç profili + Mağaza, Rezervasyon, Oteller paketleri açık (KODMOB_MODULES) → yalnızca shop senaryosu
 *   npm run e2e -- --tools             başlangıç profili + Jarvis, Domain arama, SMS, Siteler, Üyelik, Mesajlar, Sosyal, Harita açık → bu araçların senaryoları
 *                                      (açık depoda başlangıç profilinin atladıkları; CI ayrı adımda koşar)
 *
 * Çatının senaryoları deneme profiliyle koşar (e2e/portfoy-profil.mjs: başlangıç profili + deneme türlerinin
 * sayfaları; sunucuda deneme türleri, KODMOB_E2E_TYPES): içerik türüne dayanan senaryolar projenin türlerine bağlı değil.
 *
 * Paketler: `.e2e/extensions` (kurulu paketlerden Kodmob'un ücretsiz olanları; tam derlemede örnek paket `merhaba` da;
 * e2eExtensions). Profilin modül listesinde olmayanlar kapalı başlar; kurulu olmayan paketin senaryosu atlanır.
 *
 * Projede (profil başlangıç profili değilse) iki geçiş, PHP testlerindeki yalıtımın karşılığı:
 *   1. çatı     e2e/specs/ başvuru kurulumunda: deneme profili, çatının modülleri, projenin yapılandırması ve uçları
 *               yok (KODMOB_E2E_REFERENCE; açık depodaki kurulumun aynısı). Projenin özelleştirmesi çatının senaryosunu düşürmez.
 *   2. proje    src/profiles/<ad>/e2e/ projenin kendi derlemesi ve paketleriyle (senaryosu varsa).
 * --starter / --shop / --tools projede de başvuru kurulumunda koşar.
 *
 * Diğer argümanlar Playwright'a geçer. Başarısız testin izi: .e2e/results/<test>/trace.zip
 * (`npx playwright show-trace <dosya>`); istek günlüğü: .e2e/requests.log.
 */
import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
import { API, ROOT, TV } from './env.js';
import { PORTFOY, portfoyProfil } from './portfoy-profil.mjs';
import { TYPES as PORTFOY_TYPES } from './portfoy/ek.js';
import { scenarioKeys } from './scenario-keys.mjs';

const args = process.argv.slice(2);
const base = { ...process.env };
if (args.includes('--no-build')) base.E2E_BUILD = '0';
// Başlangıç profili: projede de site o profille derlenir ve yalnızca starter senaryosu koşar.
const starter = args.includes('--starter');
// Mağaza: başlangıç profili; Mağaza, Rezervasyon ve Oteller paketleri (sayfaları paketin) ortamdan açık; yalnızca shop
// senaryosu.
const shop = args.includes('--shop');
// Araçlar: başlangıç profilinde kapalı isteğe bağlı araçlar ortamdan açık; yalnızca onların senaryoları.
const tools = args.includes('--tools');
const TOOL_SPECS = ['ai.spec', 'jarvis-operator.spec', 'messages.spec', 'member-messages.spec', 'member-orgs.spec', 'social.spec', 'other.spec', 'site-wizard.spec', 'sites.spec', 'tools.spec', 'members.spec', 'maps.spec', 'phone-signup.spec'];
const rest = args.filter((a) => !['--no-build', '--starter', '--shop', '--tools'].includes(a));
const filtered = rest.some((a) => !a.startsWith('-'));

const { PROFILE, PROFILE_DIR } = await import('../profile.js');
const project = PROFILE !== 'starter';
const INSTALLED = path.join(API, 'extensions');
const FIXTURE_EXTENSIONS = path.join(API, 'tests', 'fixtures', 'extensions');

const manifest = (dir) => {
    const file = path.join(dir, 'kodmob-tool.json');
    return fs.existsSync(file) ? JSON.parse(fs.readFileSync(file, 'utf-8')) : null;
};
const packagesIn = (dir) => (fs.existsSync(dir) ? fs.readdirSync(dir).filter((name) => manifest(path.join(dir, name))) : []);

/**
 * Senaryoların paket klasörü (`.e2e/extensions`, her çalıştırmada yeniden): kurulu paketlerden Kodmob'un ücretsiz
 * olanlarından senaryoların andıkları (Talepler, Bülten, Üyelik…: `scenarioKeys`), tam derlemede örnek paket de
 * (`merhaba`; extensions.spec). Projenin ya da topluluğun paketi, ücretli paket ve senaryosu olmayan paket (Stripe,
 * PayTR: Mağaza'ya bağlı, ortamı değiştirir) girmez. Paketi olmayan kurulumda (açık depo) o paketin senaryosu atlanır
 * (helpers.js `requires({ packages })`). Döner: klasör ve Kodmob'un paketleri.
 * Kopya, bağlantıyı değil içeriği alır (çatının deposunda kurulu paket kaynağa bağlantıdır; senaryo kaynağa yazmasın).
 * Örnek paket yalnızca fikstürden gelir (kaynağı da kuruluysa o atlanır).
 */
function e2eExtensions({ fixture }) {
    const dir = path.join(ROOT, 'extensions');
    fs.rmSync(dir, { recursive: true, force: true });
    fs.mkdirSync(dir, { recursive: true });
    const kodmob = [];
    const examples = new Set(packagesIn(FIXTURE_EXTENSIONS));
    const used = scenarioKeys([path.join(TV, 'e2e', 'specs'), path.join(PROFILE_DIR, 'e2e')]);
    for (const name of packagesIn(INSTALLED)) {
        const tool = manifest(path.join(INSTALLED, name));
        if (tool.author !== 'Kodmob' || tool.commercial || examples.has(name) || !used.has(tool.key)) continue;
        fs.cpSync(path.join(INSTALLED, name), path.join(dir, name), { recursive: true, dereference: true });
        kodmob.push(tool.key);
    }
    if (fixture) for (const name of examples) fs.cpSync(path.join(FIXTURE_EXTENSIONS, name), path.join(dir, name), { recursive: true });
    return { dir, kodmob };
}

const cli = createRequire(path.join(TV, 'package.json')).resolve('@playwright/test/cli');
function playwright(env, extra = []) {
    const r = spawnSync(process.execPath, [cli, 'test', '-c', path.join(TV, 'e2e', 'playwright.config.js'), ...rest, ...extra], { cwd: TV, env, stdio: 'inherit' });
    return r.status ?? 1;
}

// Çatının senaryoları.
const env = { ...base };
if (starter || shop || tools) {
    env.KM_PROFILE = 'starter';
    env.E2E_MODE = starter ? 'starter' : shop ? 'shop' : 'tools';
} else {
    // Çatının senaryoları: deneme profili ve deneme türleri (çatının deposunda da, projede de).
    env.KM_PROFILE = PORTFOY;
    env.KM_PROFILE_DIR = portfoyProfil();
    env.KODMOB_E2E_TYPES = PORTFOY_TYPES.join(',');
    if (project) env.E2E_MODE = 'reference';
}
// Kodmob'un ücretsiz paketleri (tam derlemede örnek paket de: kodmob:tool new çıktısı; extensions.spec) derlemeye ve
// sunucuya girer.
const extensions = e2eExtensions({ fixture: !(starter || shop || tools) });
env.KODMOB_EXTENSIONS = extensions.dir;
if (project) {
    env.KODMOB_E2E_REFERENCE = '1';
    env.E2E_SPECS = 'framework';
}
if (shop) {
    env.KODMOB_MODULES = 'blog,briefs,commerce,booking,hotels';
    env.E2E_SHOP = '1';
}
if (tools) env.KODMOB_MODULES = 'blog,briefs,tasks,maps,jarvis,domains,sms,sites,members,messages,social';
// Kurulu paketler (senaryolar paketi yoksa atlanır: helpers.js `requires({ packages })`).
env.E2E_PACKAGES = packagesIn(env.KODMOB_EXTENSIONS).join(',');
// Kurulu paket açık gelir; Kodmob'un paketlerinden profilin (ya da KODMOB_MODULES'un) listesinde olmayanlar kapalı
// başlar (kodmob:e2e-reset --off; Bülten, Kim burada… senaryoları kendisi açar): Üyelik, Sosyal gibi siteyi değiştiren
// paketler başka senaryoların ortamını değiştirmesin.
const profileDir = env.KM_PROFILE_DIR || (env.KM_PROFILE ? path.join(TV, 'src', 'profiles', env.KM_PROFILE) : PROFILE_DIR);
const wanted = env.KODMOB_MODULES
    ? env.KODMOB_MODULES.split(',')
    : (await import(pathToFileURL(path.join(profileDir, 'site.config.js')).href)).SITE?.profile?.modules || [];
env.E2E_OFF = extensions.kodmob.filter((key) => !wanted.includes(key)).join(',');
const extra = [];
if (!filtered) {
    if (tools) extra.push(...TOOL_SPECS);
    else if (starter || shop) extra.push(shop ? 'shop' : 'starter');
}
if (project && filtered) extra.push('--pass-with-no-tests');
if (project && !(starter || shop || tools)) console.log(`[e2e] 1/2 çatının senaryoları (başvuru kurulumu: deneme profili, proje yapılandırması yok)`);
let code = playwright(env, extra);

// Projenin senaryoları (src/profiles/<ad>/e2e), projenin kendi derlemesi ve paketleriyle.
const own = path.join(PROFILE_DIR, 'e2e');
const hasOwn = fs.existsSync(own) && fs.readdirSync(own, { recursive: true }).some((f) => String(f).endsWith('.spec.js'));
if (project && !(starter || shop || tools) && hasOwn) {
    console.log(`[e2e] 2/2 projenin senaryoları (${PROFILE} profili)`);
    const mine = { ...base, E2E_SPECS: 'profile' };
    code = playwright(mine, filtered ? ['--pass-with-no-tests'] : []) || code;
}
process.exit(code);
