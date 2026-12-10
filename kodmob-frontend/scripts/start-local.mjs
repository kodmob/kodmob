/**
 * Yerel siteyi tek komutla açar: `npm start` (kodmob-frontend). Sırayla:
 *
 *   1. kodmob-frontend/node_modules yoksa `npm install`
 *   2. kodmob-core/vendor yoksa `composer install` (PHP: KM_PHP ya da MAMP; composer: KM_COMPOSER, yoksa
 *      Composer'ın kurulumundaki composer.phar o PHP ile, yoksa PATH'teki composer)
 *   3. kodmob-core/.env yoksa durur: yerel kurulum bir kez `php artisan kodmob:install` ile yapılır
 *   4. Port (local-port.mjs: KM_PORT, profile.js LOCAL_PORT, 8090) doluysa: bu projenin sitesi zaten açıksa adresi
 *      yazar ve çıkar; başka bir şeyse durur
 *   5. `deploy:local` (derler ve .local/'e dağıtır), sonra `serve:local`
 *
 * Argümanlar deploy:local'e geçer: `npm start -- --no-build` (derlemeden, eldeki dist ile).
 */
import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import net from 'node:net';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { localPort } from './local-port.mjs';

const TV = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const PROJECT = path.resolve(TV, '..');
const CORE = path.join(PROJECT, 'kodmob-core');
const SITE = path.resolve(process.env.LOCAL_ROOT || path.join(PROJECT, '.local'), 'public_html');
const MAMP_PHP = 'C:/MAMP/bin/php/php8.4.1/php.exe';
const PHP = process.env.KM_PHP || (fs.existsSync(MAMP_PHP) ? MAMP_PHP : 'php');
const COMPOSER_PHAR = 'C:/ProgramData/ComposerSetup/bin/composer.phar';
const log = (message) => console.log(`[start] ${message}`);

function fail(message) {
    console.error(`[start] DURDU: ${message}`);
    process.exit(1);
}

function run(command, args, cwd, env = {}) {
    // Windows'ta PATH'teki npm / composer .cmd'dir (kabuk ister); tam yol (node, PHP) kabuksuz: boşluklu yol bozulmasın.
    const shell = process.platform === 'win32' && !path.isAbsolute(command);
    const r = spawnSync(command, args, { cwd, stdio: 'inherit', shell, env: { ...process.env, ...env } });
    if (r.status !== 0) fail(`${command} ${args.join(' ')} başarısız (çıkış ${r.status}).`);
}

function portFree(port, host) {
    return new Promise((resolve) => {
        const server = net.createServer();
        server.once('error', () => resolve(false));
        server.once('listening', () => server.close(() => resolve(true)));
        server.listen(Number(port), host);
    });
}

/**
 * Porttaki site bu projenin mi: dağıtılmış derlemenin içerik özetli adı olan bir dosyasını (assets/js/*-<özet>.js)
 * ister; başka projenin sunucusunda o ad yoktur, varsa içerik de karşılaştırılır.
 */
async function servesThisProject(port) {
    const dir = path.join(SITE, 'assets', 'js');
    const file = fs.existsSync(dir) ? fs.readdirSync(dir).find((f) => /-[\w-]{8,}\.js$/.test(f)) : null;
    if (!file) return false;
    try {
        const res = await fetch(`http://127.0.0.1:${port}/assets/js/${file}`, { signal: AbortSignal.timeout(3000) });
        return res.ok && (await res.text()) === fs.readFileSync(path.join(dir, file), 'utf8');
    } catch {
        return false;
    }
}

const port = await localPort();
const host = process.env.KM_HOST || '127.0.0.1';

if (!(await portFree(port, host))) {
    if (await servesThisProject(port)) {
        log(`Zaten açık: http://127.0.0.1:${port}/  (yönetim /yonetim/ ya da /manage/)`);
        process.exit(0);
    }
    fail(`Port ${port} başka bir süreçte (başka bir proje olabilir). O süreci kapatın ya da başka port: KM_PORT=<port> npm start. `
        + 'Projenin kalıcı portu: kodmob-frontend/profile.js → export const LOCAL_PORT = <port>.');
}

if (!fs.existsSync(path.join(TV, 'node_modules'))) {
    log('Ön yüz bağımlılıkları yok: npm install');
    run('npm', ['install', '--no-audit', '--no-fund'], TV);
}

if (!fs.existsSync(path.join(CORE, 'vendor', 'autoload.php'))) {
    log('Arka uç bağımlılıkları yok: composer install');
    if (process.env.KM_COMPOSER) run(process.env.KM_COMPOSER, ['install'], CORE);
    else if (fs.existsSync(COMPOSER_PHAR) && PHP !== 'php') run(PHP, [COMPOSER_PHAR, 'install'], CORE);
    else run('composer', ['install'], CORE);
}

if (!fs.existsSync(path.join(CORE, '.env'))) {
    fail('kodmob-core/.env yok: yerel kurulum bir kez yapılır → cd kodmob-core && php artisan kodmob:install --profile=<ad>');
}

// Sunucu veritabanı (MySQL / PostgreSQL) kapalıysa derlemeden önce dur: deploy:local tabloları günceller.
const env = Object.fromEntries(fs.readFileSync(path.join(CORE, '.env'), 'utf8').split(/\r?\n/)
    .map((line) => line.match(/^\s*([A-Z0-9_]+)\s*=\s*"?([^"#\r\n]*)"?/)).filter(Boolean).map((m) => [m[1], m[2].trim()]));
const dbPorts = { mysql: '3306', mariadb: '3306', pgsql: '5432' };
if (dbPorts[env.DB_CONNECTION] && process.env.KM_SKIP_MIGRATE !== '1') {
    const dbHost = env.DB_HOST || '127.0.0.1';
    const dbPort = env.DB_PORT || dbPorts[env.DB_CONNECTION];
    const reachable = await new Promise((resolve) => {
        const socket = net.connect({ host: dbHost, port: Number(dbPort), timeout: 2000 });
        socket.once('connect', () => { socket.destroy(); resolve(true); });
        socket.once('error', () => resolve(false));
        socket.once('timeout', () => { socket.destroy(); resolve(false); });
    });
    if (!reachable) {
        fail(`Veritabanı kapalı (${env.DB_CONNECTION} ${dbHost}:${dbPort}, kodmob-core/.env). MAMP › Start Servers ya da veritabanı `
            + 'sunucusunu açın, sonra yeniden npm start.');
    }
}

run(process.execPath, [path.join(TV, 'scripts', 'deploy-local.mjs'), ...process.argv.slice(2)], TV);
run(process.execPath, [path.join(TV, 'scripts', 'serve-local.mjs')], TV, { KM_PORT: port });
