/**
 * Kodmob'un tek girişi (`npm run new`, kök dizinde `new.cmd`).
 *
 * Yeni klasörde: gereksinimleri denetler, uygulamanın nerede çalışacağını ve türünü (başlangıç tarifi:
 * kodmob-core/resources/recipes/*.json) sorar, sonra kurar: composer install → php artisan kodmob:install
 * --profile --recipe --target --name → npm ci → deploy:local.
 *
 * Kurulu projede (etkin profil başlangıç profili değil, kodmob-core/.env var): durumu gösterir (masaüstü, mobil) ve
 * menü açar: mobil uygulama ekle, masaüstü programı ekle (php artisan kodmob:target), sıradaki adımlar, yerel site,
 * yeni proje. Terminal değilse yalnızca durumu yazar; eklemek için --add.
 * Bağımlılığı yoktur (npm ci'den önce çalışır).
 *
 *   npm run new                       yeni klasörde sihirbaz, kurulu projede menü
 *   npm run new -- --add=mobile --name="Mağazam"     kurulu projeye mobil uygulama (soru sormadan)
 *   npm run new -- --add=desktop                     kurulu projeye masaüstü programı
 *   npm run new -- --new              kurulu projede de yeni proje sihirbazı
 *   npm run new -- --profile=benim-ofisim --recipe=office --target=masaustu --name="Benim Ofisim" --yes
 *   npm run new -- --profile=magazam --recipe=ecommerce --target=web --mobile --name="Mağazam" --yes
 *   npm run new -- --recipes          tarifleri listeler
 *
 * Seçenekler: --profile, --name, --target (web | masaustu | ikisi), --mobile (Android + iOS uygulaması; web hedefiyle), --recipe, --admin, --email, --password (kodmob:install'a
 * geçer), --yes (onay sorma), --start (sonunda yerel sunucuyu aç). Soru sorulmaması için hepsini verin.
 * PHP: KM_PHP (varsayılan C:/MAMP/bin/php/php8.4.1/php.exe, yoksa PATH'teki php). Composer: KM_COMPOSER.
 */
import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import readline from 'node:readline';
import { fileURLToPath } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const FRONT = path.resolve(HERE, '..');
const ROOT = path.resolve(FRONT, '..');
const CORE = path.join(ROOT, 'kodmob-core');
const RECIPES = path.join(CORE, 'resources', 'recipes');
const MAMP_PHP = 'C:/MAMP/bin/php/php8.4.1/php.exe';
const PHP = process.env.KM_PHP || (fs.existsSync(MAMP_PHP) ? MAMP_PHP : 'php');
const COMPOSER_PHAR = 'C:/ProgramData/ComposerSetup/bin/composer.phar';
const WIN = process.platform === 'win32';

const c = (code) => (s) => (process.stdout.isTTY ? `\x1b[${code}m${s}\x1b[0m` : String(s));
const bold = c('1'), dim = c('2'), green = c('32'), red = c('31'), cyan = c('36'), yellow = c('33');
const say = (s = '') => console.log(s);
const fail = (m) => {
    say(red(`\n✗ ${m}`));
    process.exit(1);
};

// ------------------------------------------------------------------ seçenekler
const opts = {};
for (const a of process.argv.slice(2)) {
    const m = a.match(/^--([a-z-]+)(?:=(.*))?$/i);
    if (m) opts[m[1]] = m[2] ?? true;
}
const TARGETS = [
    { key: 'web', label: 'Web', description: 'Hostingde çalışan site ve panel (paylaşımlı hosting, VPS, bulut).' },
    { key: 'desktop', label: 'Masaüstü (çevrim dışı)', description: 'Windows\'a kurulan, internetsiz çalışan program: kendi penceresi, SQLite, otomatik yedek. Kurulum.exe üretilir.' },
    { key: 'both', label: 'İkisi de', description: 'Aynı proje hem hostingde hem masaüstü programı olarak.' },
];

function recipes() {
    if (!fs.existsSync(RECIPES)) fail(`Tarif klasörü yok: ${path.relative(ROOT, RECIPES)}`);
    return fs.readdirSync(RECIPES).filter((f) => f.endsWith('.json'))
        .map((f) => JSON.parse(fs.readFileSync(path.join(RECIPES, f), 'utf-8')))
        .sort((a, b) => (a.order ?? 99) - (b.order ?? 99) || a.key.localeCompare(b.key));
}

if (opts.recipes) {
    for (const r of recipes()) say(`${bold(r.key.padEnd(12))} ${r.label}\n${' '.repeat(13)}${dim(r.description)}\n${' '.repeat(13)}modüller: ${(r.modules || []).join(', ') || '—'}`);
    process.exit(0);
}

// ------------------------------------------------------------------ sorular (ok tuşlarıyla seçim; terminal değilse numara)
const interactive = process.stdin.isTTY && process.stdout.isTTY;

function ask(question, def = '') {
    if (!interactive) return Promise.resolve(def);
    const rl = readline.createInterface({ input: process.stdin, output: process.stdout });
    return new Promise((resolve) => rl.question(`${cyan('?')} ${bold(question)}${def ? dim(` (${def})`) : ''} `, (answer) => {
        rl.close();
        resolve(answer.trim() || def);
    }));
}

/** Listeden bir seçim: ↑ ↓ ve Enter (ya da rakam). */
function choose(question, items, defKey) {
    let i = Math.max(0, items.findIndex((x) => x.key === defKey));
    if (!interactive) return Promise.resolve(items[i]);
    return new Promise((resolve) => {
        const out = process.stdout;
        let drawn = 0;
        const draw = () => {
            if (drawn) out.write(`\x1b[${drawn}A\x1b[0J`);
            const lines = [`${cyan('?')} ${bold(question)} ${dim('↑ ↓ ile seçin, Enter')}`];
            items.forEach((x, k) => {
                const on = k === i;
                lines.push(`${on ? cyan('❯') : ' '} ${on ? bold(`${k + 1}. ${x.label}`) : `${k + 1}. ${x.label}`}`);
                if (on && x.description) for (const l of wrap(x.description, Math.min(96, (out.columns || 100) - 6))) lines.push(`     ${dim(l)}`);
            });
            out.write(`${lines.join('\n')}\n`);
            drawn = lines.length;
        };
        readline.emitKeypressEvents(process.stdin);
        process.stdin.setRawMode(true);
        process.stdin.resume();
        const done = (value) => {
            process.stdin.setRawMode(false);
            process.stdin.pause();
            process.stdin.off('keypress', onKey);
            out.write(`\x1b[${drawn}A\x1b[0J${green('✔')} ${bold(question)} ${cyan(value.label)}\n`);
            resolve(value);
        };
        const onKey = (str, key) => {
            if (key?.ctrl && key.name === 'c') {
                process.stdin.setRawMode(false);
                say('\nVazgeçildi.');
                process.exit(130);
            }
            if (key?.name === 'up') i = (i - 1 + items.length) % items.length;
            else if (key?.name === 'down') i = (i + 1) % items.length;
            else if (key?.name === 'return') return done(items[i]);
            else if (/^[1-9]$/.test(str || '') && Number(str) <= items.length) i = Number(str) - 1;
            else return;
            draw();
        };
        process.stdin.on('keypress', onKey);
        draw();
    });
}

function wrap(text, width) {
    const lines = [];
    let line = '';
    for (const w of String(text).split(/\s+/)) {
        if (line && (line + ' ' + w).length > width) {
            lines.push(line);
            line = w;
        } else line = line ? `${line} ${w}` : w;
    }
    if (line) lines.push(line);
    return lines;
}

// ------------------------------------------------------------------ gereksinimler
function run(cmd, args, { cwd = ROOT, inherit = false, shell = false } = {}) {
    const r = spawnSync(cmd, args, { cwd, stdio: inherit ? 'inherit' : 'pipe', encoding: 'utf-8', shell, windowsHide: true });
    return { ok: r.status === 0, out: `${r.stdout || ''}${r.stderr || ''}`.trim(), status: r.status, error: r.error };
}

function composerCommand() {
    if (process.env.KM_COMPOSER) return { cmd: process.env.KM_COMPOSER, args: [], shell: true };
    if (fs.existsSync(COMPOSER_PHAR)) return { cmd: PHP, args: [COMPOSER_PHAR] };
    return { cmd: WIN ? 'composer.bat' : 'composer', args: [], shell: WIN };
}

function checkRequirements() {
    say(bold('\nGereksinimler'));
    const problems = [];
    const node = Number(process.versions.node.split('.')[0]);
    if (node >= 20) say(`  ${green('✔')} Node.js ${process.versions.node}`);
    else problems.push(`Node.js 20+ gerekli (şu an ${process.versions.node}).`);

    const v = run(PHP, ['-r', 'echo PHP_VERSION, "|", implode(",", get_loaded_extensions());']);
    if (!v.ok) problems.push(`PHP çalışmadı (${PHP}). PHP 8.4 kurun ya da KM_PHP ile yolunu verin.`);
    else {
        const [version, ext] = v.out.split('|');
        const [maj, min] = version.split('.').map(Number);
        if (maj < 8 || (maj === 8 && min < 4)) problems.push(`PHP 8.4 gerekli (şu an ${version}, ${PHP}). KM_PHP ile 8.4'ü gösterin.`);
        else say(`  ${green('✔')} PHP ${version} ${dim(PHP)}`);
        const have = new Set(ext.toLowerCase().split(','));
        const missing = ['pdo_sqlite', 'mbstring', 'openssl', 'zip', 'gd'].filter((e) => !have.has(e));
        if (missing.length) problems.push(`PHP eklentileri eksik: ${missing.join(', ')} (php.ini'de açın).`);
    }
    const comp = composerCommand();
    const cv = run(comp.cmd, [...comp.args, '--version', '--no-ansi'], { shell: comp.shell });
    if (cv.ok) say(`  ${green('✔')} ${cv.out.split('\n')[0].replace(/\s+\d{4}-\d\d-\d\d.*$/, '')}`);
    else problems.push('Composer bulunamadı: getcomposer.org (ya da KM_COMPOSER).');
    if (problems.length) fail(`Eksikler:\n  - ${problems.join('\n  - ')}`);
    return comp;
}

// ------------------------------------------------------------------ var olan proje: durum ve ekleme menüsü
/** Kurulu proje: etkin profil başlangıç profili değil, klasörü ve kodmob-core/.env var. */
function existingProject() {
    const m = fs.existsSync(path.join(FRONT, 'profile.js')) && fs.readFileSync(path.join(FRONT, 'profile.js'), 'utf-8').match(/KM_PROFILE \|\| '([a-z0-9_-]+)'/);
    if (!m || m[1] === 'starter') return null;
    const dir = path.join(FRONT, 'src', 'profiles', m[1]);
    if (!fs.existsSync(dir) || !fs.existsSync(path.join(CORE, '.env'))) return null;
    const config = fs.existsSync(path.join(dir, 'site.config.js')) ? fs.readFileSync(path.join(dir, 'site.config.js'), 'utf-8') : '';
    const desktop = config.match(/^\s*desktop:\s*\{[^}]*name:\s*'((?:[^'\\]|\\.)*)'/m);
    const version = (() => { try { return JSON.parse(fs.readFileSync(path.join(ROOT, 'kodmob.json'), 'utf-8')).version; } catch { return ''; } })();
    return { profile: m[1], dir, version, desktop: desktop ? desktop[1].replace(/\\'/g, "'") : null, mobile: fs.existsSync(path.join(dir, 'mobile', 'app.config.json')) };
}

/** Mobil derlemenin gereksinimleri: eksik olan neyin kurulacağıyla. */
function mobileRequirements() {
    const rows = [];
    const node = Number(process.versions.node.split('.')[0]);
    rows.push([node >= 22, `Node.js 22+ ${dim(`(şu an ${process.versions.node})`)}`, 'nodejs.org\'dan 22 LTS']);
    const java = run('java', ['-version']);
    const jv = Number((java.out.match(/version "(\d+)/) || [])[1] || 0);
    rows.push([jv >= 21, `Java 21 ${dim(jv ? `(şu an ${jv})` : '(yok)')}`, 'Android Studio ile gelir; JAVA_HOME onun jbr klasörünü göstermeli']);
    const sdk = process.env.ANDROID_HOME || process.env.ANDROID_SDK_ROOT || (WIN && process.env.LOCALAPPDATA ? path.join(process.env.LOCALAPPDATA, 'Android', 'Sdk') : path.join(process.env.HOME || '', 'Library', 'Android', 'sdk'));
    rows.push([fs.existsSync(sdk), `Android SDK ${dim(sdk)}`, 'Android Studio › SDK Manager; başka yerdeyse ANDROID_HOME']);
    if (process.platform === 'darwin') rows.push([run('xcodebuild', ['-version']).ok, 'Xcode (iOS)', 'App Store\'dan Xcode; sonra sudo gem install cocoapods']);
    else rows.push([null, `iOS ${dim('yalnızca macOS + Xcode ile derlenir')}`, '']);
    say(bold('\nMobil için gerekenler'));
    for (const [ok, label, fix] of rows) say(`  ${ok === null ? dim('–') : ok ? green('✔') : red('✗')} ${label}${ok === false ? `\n      ${yellow('→')} ${fix}` : ''}`);
    return rows.every(([ok]) => ok !== false);
}

const npmRun = (script) => run(WIN ? 'npm.cmd' : 'npm', ['run', script], { cwd: FRONT, inherit: true, shell: WIN });

async function existingMenu(p) {
    say(bold(cyan(`\nKodmob ${p.version} · ${p.profile}`)));
    say(`  ${green('✔')} Web sitesi ve panel   ${dim('npm run start → http://127.0.0.1:8090/panel/')}`);
    say(`  ${p.desktop ? green('✔') : dim('○')} Masaüstü programı     ${p.desktop ? p.desktop : dim('eklenmedi')}`);
    say(`  ${p.mobile ? green('✔') : dim('○')} Mobil uygulama        ${p.mobile ? `src/profiles/${p.profile}/mobile/app.config.json` : dim('eklenmedi')}`);
    const items = [
        p.mobile
            ? { key: 'mobile-help', label: 'Mobil uygulama: sıradaki adımlar', description: 'Gereksinimleri denetler ve derleme komutlarını gösterir.' }
            : { key: 'mobile', label: 'Mobil uygulama ekle (Android + iOS)', description: 'Canlı siteyi açan mağaza uygulaması: simge, açılış ekranı, bildirim, paylaşım. Profilde mobile/app.config.json ve logo oluşur; derleme bu bilgisayarda.' },
        p.desktop
            ? { key: 'desktop-help', label: 'Masaüstü programı: sıradaki adımlar', description: 'Pencerede deneme ve Kurulum.exe komutları.' }
            : { key: 'desktop', label: 'Masaüstü programı ekle (Windows, çevrim dışı)', description: 'İnternetsiz çalışan program: kendi penceresi, SQLite, otomatik yedek. Profile desktop ayarı ve simge yazılır, panel sık görünüme geçer.' },
        { key: 'start', label: 'Yerel siteyi aç', description: 'npm run start: derler ve http://127.0.0.1:8090/ adresinde açar.' },
        { key: 'new', label: 'Yeni bir proje başlat', description: 'Bu klasörde yeni profil (tarif sorulur); var olan profil yerinde kalır.' },
        { key: 'quit', label: 'Çık' },
    ];
    const add = opts.add ? items.find((x) => x.key === opts.add) : null;
    if (opts.add && !add) fail(`--add mobile ya da desktop olmalı (verilen: ${opts.add}; zaten ekliyse menüde "sıradaki adımlar" var).`);
    // Terminal değilse (betik, CI) yalnızca durum: kendiliğinden bir şey eklenmez.
    if (!add && !interactive) {
        say(dim('\nEklemek için: npm run new -- --add=mobile | --add=desktop [--name="…"]'));
        process.exit(0);
    }
    const pick = add || await choose('Ne yapmak istiyorsun?', items, items[0].key);
    if (pick.key === 'quit') process.exit(0);
    if (pick.key === 'new') return false;
    if (pick.key === 'start') {
        npmRun('start');
        process.exit(0);
    }
    if (pick.key === 'mobile' || pick.key === 'desktop') {
        const appName = String(opts.name || await ask('Uygulamanın görünen adı', p.desktop || p.profile.split('-').map((w) => w[0].toLocaleUpperCase('tr') + w.slice(1)).join(' ')));
        const r = run(PHP, ['artisan', 'kodmob:target', pick.key, `--name=${appName}`], { cwd: CORE, inherit: true });
        if (!r.ok) fail(`kodmob:target ${pick.key} başarısız (yukarıdaki iletiye bakın).`);
    }
    if (pick.key.startsWith('mobile')) {
        const ready = mobileRequirements();
        say(bold('\nSıradaki adımlar'));
        say(`  1. Ayarı doldur     ${bold(`src/profiles/${p.profile}/mobile/app.config.json`)} ${dim('(url: canlı adres, renkler, sürüm)')}`);
        say(`  2. İlk kurulum      ${bold('npm run mobile')} ${dim('(Android ve iOS projeleri, simge, açılış)')}`);
        say(`  3. Telefonda dene   ${bold('npm run mobile:android')} ${dim('→ mobile/dist/*.apk')}`);
        say(`  4. Mağaza           ${bold('npm run mobile:sign')} ${dim('(bir kez; anahtarı yedekleyin)')} · ${bold('npm run mobile:android:pack')}`);
        say(dim(`  Rehber: docs/rehber/mobil-uygulama.md${ready ? '' : ' · önce eksikleri kurun'}`));
    } else if (pick.key.startsWith('desktop')) {
        say(bold('\nSıradaki adımlar'));
        say(`  1. Pencerede dene   ${bold('npm run desktop')} ${dim('(ilk seferde taşınabilir PHP indirilir)')}`);
        say(`  2. Kurulum dosyası  ${bold('npm run desktop:pack')} ${dim('→ desktop/dist/<ad>-kurulum-<sürüm>.exe')}`);
        say(dim('  Rehber: docs/rehber/masaustu-programi.md'));
    }
    process.exit(0);
}

// ------------------------------------------------------------------ akış
const existing = opts.profile || opts.new ? null : existingProject();
if (existing && !(await existingMenu(existing))) opts.new = true;
if (opts.add && !existing) fail('--add var olan projede çalışır (etkin profil ve kodmob-core/.env yok). Önce: npm run new');
say(bold(cyan('\nKodmob · yeni proje')));
say(dim('Uygulamanın nerede çalışacağını ve türünü seçin; seçilen tarif yeni profile yazılır, sonrası projenin dosyasıdır.'));
const comp = checkRequirements();

const all = recipes();
say('');
const folder = path.basename(ROOT).toLowerCase().replace(/[^a-z0-9-]+/g, '-').replace(/^-+|-+$/g, '');
const defProfile = /^[a-z][a-z0-9-]{1,30}$/.test(folder) && !['kodmob', 'starter'].includes(folder) ? folder : 'benim-projem';
const profile = String(opts.profile || await ask('Profil adı (klasör; küçük harf, rakam, tire)', defProfile));
if (!/^[a-z][a-z0-9-]{1,30}$/.test(profile)) fail('Profil adı küçük harf, rakam ve tireden oluşmalı (ör. benim-ofisim).');
if (fs.existsSync(path.join(FRONT, 'src', 'profiles', profile))) fail(`Profil zaten var: kodmob-frontend/src/profiles/${profile}. Tarif yalnızca yeni profile uygulanır; başka ad seçin.`);
const name = String(opts.name || await ask('Uygulamanın görünen adı', profile.split('-').map((w) => w[0].toLocaleUpperCase('tr') + w.slice(1)).join(' ')));

const target = opts.target ? TARGETS.find((t) => t.key === opts.target) : await choose('Nerede çalışacak?', TARGETS, 'web');
if (!target) fail(`Hedef web, desktop ya da both olmalı (verilen: ${opts.target}).`);
// Mobil uygulama canlı siteyi açar: yalnızca web hedefiyle.
const MOBILE = [
    { key: 'no', label: 'Hayır' },
    { key: 'yes', label: 'Evet: Android ve iOS uygulaması', description: 'Canlı siteyi açan mağaza uygulaması (Capacitor): simge, açılış ekranı, bildirim, paylaşım. Kurulum: npm run mobile; Android için Java 21 ve Android SDK, iOS için macOS + Xcode.' },
];
let mobile = false;
if (target.key !== 'desktop') mobile = opts.mobile ? true : opts.target ? false : (await choose('Mobil uygulama da olsun mu?', MOBILE, 'no')).key === 'yes';
else if (opts.mobile) fail('Mobil uygulama canlı siteyi açar: hedef web ya da ikisi olmalı.');
const recipe = opts.recipe ? all.find((r) => r.key === opts.recipe) : await choose('Ne tür bir uygulama?', all, 'corporate');
if (!recipe) fail(`Tarif yok: ${opts.recipe}. Tarifler: ${all.map((r) => r.key).join(', ')}`);

say(bold('\nÖzet'));
say(`  profil     ${profile}  ${dim(`(kodmob-frontend/src/profiles/${profile})`)}`);
say(`  ad         ${name}`);
say(`  hedef      ${target.label}`);
say(`  tarif      ${recipe.label}  ${dim(`modüller: ${(recipe.modules || []).join(', ') || '—'}`)}`);
if (mobile) say(`  mobil      Android + iOS  ${dim('(profilin mobile/app.config.json; kurulum: npm run mobile)')}`);
if (target.key !== 'web') {
    say(`  masaüstü   ${dim('panel sık görünüm, simge desktop/icon.svg; Kurulum.exe: npm run desktop:pack')}`);
    if (recipe.desktop_note) say(`  ${yellow('not')}        ${recipe.desktop_note}`);
}
if (!opts.yes && interactive) {
    const ok = await ask('Kurulsun mu? (E/h)', 'E');
    if (!/^(e|evet|y|yes)$/i.test(ok)) fail('Vazgeçildi; hiçbir şey değişmedi.');
}

// 1. Composer
if (!fs.existsSync(path.join(CORE, 'vendor', 'autoload.php'))) {
    say(bold('\n1/4 composer install'));
    if (!run(comp.cmd, [...comp.args, 'install', '--no-interaction'], { cwd: CORE, inherit: true, shell: comp.shell }).ok) fail('composer install başarısız.');
} else say(`\n${green('✔')} 1/4 composer: vendor var`);

// 2. Kurulum (.env, anahtarlar, SQLite, tablolar, ilk yönetici, profil + tarif)
say(bold('\n2/4 php artisan kodmob:install'));
const pass = ['admin', 'email', 'password'].filter((k) => opts[k]).map((k) => `--${k}=${opts[k]}`);
const install = run(PHP, ['artisan', 'kodmob:install', `--profile=${profile}`, `--recipe=${recipe.key}`, `--target=${target.key}`, `--name=${name}`, ...(mobile ? ['--mobile'] : []), ...pass, ...(interactive ? [] : ['--no-interaction'])], { cwd: CORE, inherit: true });
if (!install.ok) fail('kodmob:install başarısız (yukarıdaki iletiye bakın).');

// 3. Ön yüz bağımlılıkları
if (!fs.existsSync(path.join(FRONT, 'node_modules', 'vite'))) {
    say(bold('\n3/4 npm ci'));
    if (!run(WIN ? 'npm.cmd' : 'npm', ['ci', '--no-audit', '--no-fund'], { cwd: FRONT, inherit: true, shell: WIN }).ok) fail('npm ci başarısız.');
} else say(`\n${green('✔')} 3/4 npm: node_modules var`);

// 4. Yerel derleme
say(bold('\n4/4 npm run deploy:local'));
if (!run(WIN ? 'npm.cmd' : 'npm', ['run', 'deploy:local'], { cwd: FRONT, inherit: true, shell: WIN }).ok) fail('deploy:local başarısız.');

say(green(bold(`\n✔ ${name} hazır.`)));
say(`  Başlat:      ${bold('cd kodmob-frontend && npm run start')}   ${dim('site http://127.0.0.1:8090/ · panel /panel/')}`);
if (target.key !== 'web') say(`  Masaüstü:    ${bold('npm run desktop')} ${dim('(pencerede dene)')} · ${bold('npm run desktop:pack')} ${dim('(Kurulum.exe)')}`);
if (mobile) say(`  Mobil:       ${bold('npm run mobile')} ${dim('(ilk kurulum)')} · ${bold('npm run mobile:android')} ${dim('(APK)')} · ayar: src/profiles/${profile}/mobile/app.config.json`);
say(`  Profil:      kodmob-frontend/src/profiles/${profile}/site.config.js ${dim('(modüller, panel, masaüstü)')}`);
say(`  Sonrası:     ${dim('php artisan kodmob:module … (içerik türü) · Araç Pazarı\'ndan modül aç/kapat')}`);
if (opts.start) run(WIN ? 'npm.cmd' : 'npm', ['run', 'serve:local'], { cwd: FRONT, inherit: true, shell: WIN });
