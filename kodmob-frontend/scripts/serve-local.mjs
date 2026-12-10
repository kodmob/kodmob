/**
 * Yerel test sitesini çalıştırır: http://127.0.0.1:<port>/ (önce `npm run deploy:local`; ikisi birden: `npm start`).
 * Apache gerekmez; .htaccess kuralları kodmob-core/dev/router.php'dedir.
 *
 * Önde Node vekil, arkada KM_WORKERS (varsayılan 4) `php -S` süreci (scripts/php-pool.mjs):
 * PHP'nin yerleşik sunucusu Windows'ta tek iş parçacıklıdır ve Chrome'un boş bağlantılarında
 * takılır; havuzla panel paralel ve takılmadan yüklenir. KM_WORKERS=1: eskisi gibi tek süreç.
 *
 * PHP: KM_PHP (varsayılan C:/MAMP/bin/php/php8.4.1/php.exe, yoksa PATH'teki php).
 * Kök: LOCAL_ROOT (varsayılan <proje>/.local). Port: KM_PORT, yoksa profile.js LOCAL_PORT, yoksa 8090 (local-port.mjs).
 * Adres: KM_HOST (varsayılan 127.0.0.1: yalnızca bu bilgisayar). `KM_HOST=0.0.0.0` aynı ağdaki cihazlara açar (telefon,
 * tablet; adresler başlangıçta yazılır). Yalnızca önteki vekil açılır, PHP süreçleri 127.0.0.1'de kalır. Ağdaki
 * herkes paneli görür, bağlantı şifresizdir (HTTP): yalnızca güvenilen ağda; geçiş anahtarı IP adresinde çalışmaz.
 */
import { spawn } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { localPort } from './local-port.mjs';
import { opcacheArgs, startPool } from './php-pool.mjs';

const TV = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const PROJECT = path.resolve(TV, '..');
const ROOT = path.resolve(process.env.LOCAL_ROOT || path.join(PROJECT, '.local'));
const SITE = path.join(ROOT, 'public_html');
const ROUTER = path.join(PROJECT, 'kodmob-core', 'dev', 'router.php');
const MAMP_PHP = 'C:/MAMP/bin/php/php8.4.1/php.exe';
const PHP = process.env.KM_PHP || (fs.existsSync(MAMP_PHP) ? MAMP_PHP : 'php');
const PORT = await localPort();
const HOST = process.env.KM_HOST || '127.0.0.1';
const WORKERS = Math.max(1, Number(process.env.KM_WORKERS || 4));

if (!fs.existsSync(path.join(SITE, 'api', 'index.php'))) {
    console.error(`[serve] ${SITE} hazır değil; önce: npm run deploy:local`);
    process.exit(1);
}

if (WORKERS === 1) {
    console.log(`[serve] http://127.0.0.1:${PORT}/  (kök: ${SITE}, tek süreç)`);
    lanAddresses();
    const child = spawn(PHP, [...opcacheArgs(PHP), '-S', `${HOST}:${PORT}`, '-t', SITE, ROUTER], { stdio: 'inherit' });
    child.on('exit', (code) => process.exit(code ?? 0));
} else {
    const pool = await startPool({ php: PHP, port: PORT, host: HOST, root: SITE, router: ROUTER, workers: WORKERS, stdio: 'inherit' });
    console.log(`[serve] http://127.0.0.1:${PORT}/  (kök: ${SITE}, ${WORKERS} PHP süreci)`);
    lanAddresses();
    const stop = () => {
        pool.close();
        process.exit(0);
    };
    process.on('SIGINT', stop);
    process.on('SIGTERM', stop);
}

/** Ağa açıkken (KM_HOST=0.0.0.0) aynı ağdaki cihazların kullanacağı adresler. */
function lanAddresses() {
    if (HOST === '127.0.0.1' || HOST === 'localhost') return;
    const ips = Object.values(os.networkInterfaces()).flat().filter((a) => a && a.family === 'IPv4' && !a.internal).map((a) => a.address);
    for (const ip of HOST === '0.0.0.0' ? ips : [HOST]) console.log(`[serve] ağdan: http://${ip}:${PORT}/  (yönetim: /yonetim/ ya da /manage/)`);
}
