/**
 * `npm run e2e` → derler, .e2e'ye dağıtır, bütün senaryoları çalıştırır.
 *
 *   npm run e2e -- --no-build          eldeki dist ile (hızlı)
 *   npm run e2e -- --no-build grid     yalnızca adı "grid" geçen senaryo dosyaları
 *   npm run e2e -- --headed            tarayıcıyı görerek
 *   npm run e2e -- --starter           başlangıç profiliyle (KM_PROFILE=starter) derleyip yalnızca starter senaryosu
 *   npm run e2e -- --shop              başlangıç profili + Mağaza, Rezervasyon, Oteller açık (KODMOB_MODULES) → yalnızca shop senaryosu
 *   npm run e2e -- --tools             başlangıç profili + Jarvis, Domain, SMS, Siteler, Üyelik, Mesajlar, Sosyal, Harita açık → bu araçların senaryoları
 *                                      (açık depoda başlangıç profilinin atladıkları; CI ayrı adımda koşar)
 *
 * Araç paketleri: kodmob-core/extensions yerine örnek paket (kodmob-core/tests/fixtures/extensions; extensions.spec).
 *
 * Projede (profil çatınınki değil: ne `starter` ne `kodmob`) iki geçiş, PHP testlerindeki yalıtımın karşılığı:
 *   1. çatı     e2e/specs/ başvuru kurulumunda: başlangıç profili, çatının modülleri, projenin yapılandırması ve uçları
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
import { TV } from './env.js';

const args = process.argv.slice(2);
const base = { ...process.env };
if (args.includes('--no-build')) base.E2E_BUILD = '0';
// Başlangıç profili: site o profille derlenir; kodmob.com senaryoları ona göre değil, yalnızca starter koşar.
const starter = args.includes('--starter');
// Mağaza: başlangıç profili (Mağaza rotaları onda) ve modül ortamdan açık; yalnızca shop senaryosu.
const shop = args.includes('--shop');
// Araçlar: başlangıç profilinde kapalı isteğe bağlı araçlar ortamdan açık; yalnızca onların senaryoları.
const tools = args.includes('--tools');
const TOOL_SPECS = ['ai.spec', 'jarvis-operator.spec', 'messages.spec', 'member-messages.spec', 'member-orgs.spec', 'social.spec', 'other.spec', 'site-wizard.spec', 'sites.spec', 'tools.spec', 'members.spec', 'maps.spec', 'phone-signup.spec'];
const rest = args.filter((a) => !['--no-build', '--starter', '--shop', '--tools'].includes(a));
const filtered = rest.some((a) => !a.startsWith('-'));

const { PROFILE, PROFILE_DIR } = await import('../profile.js');
const project = !['starter', 'kodmob'].includes(PROFILE);
const FIXTURE_EXTENSIONS = path.join(TV, '..', 'kodmob-core', 'tests', 'fixtures', 'extensions');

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
    // Araç paketi: örnek paket (kodmob:tool new çıktısı) derlemeye ve sunucuya girer (extensions.spec).
    env.KM_EXTENSIONS = env.KODMOB_EXTENSIONS = FIXTURE_EXTENSIONS;
    if (project) {
        env.KM_PROFILE = 'starter';
        env.E2E_MODE = 'reference';
    }
}
if (project) {
    env.KODMOB_E2E_REFERENCE = '1';
    env.E2E_SPECS = 'framework';
}
if (shop) {
    env.KODMOB_MODULES = 'blog,briefs,commerce,booking,hotels';
    env.E2E_SHOP = '1';
}
if (tools) env.KODMOB_MODULES = 'blog,briefs,tasks,maps,jarvis,domains,sms,sites,members,messages,social';
const extra = [];
if (!filtered) {
    if (tools) extra.push(...TOOL_SPECS);
    else if (starter || shop) extra.push(shop ? 'shop' : 'starter');
}
if (project && filtered) extra.push('--pass-with-no-tests');
if (project && !(starter || shop || tools)) console.log(`[e2e] 1/2 çatının senaryoları (başvuru kurulumu: başlangıç profili, proje yapılandırması yok)`);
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
