/**
 * Topluluk paketlerinin testleri çatıyla birlikte (her paketin `tests/`'i, çatının mimari testi paketler yüklüyken).
 *
 *   node explore/test.mjs                 hepsi
 *   node explore/test.mjs kodmob-stripe-integration
 *
 * Paketler geçici bir klasöre anahtarlarının adıyla kopyalanır (kurulu paket gibi: extensions/<anahtar>) ve
 * KODMOB_EXTENSIONS onu gösterir; çatının kendi kurulu paketlerine dokunulmaz.
 */
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const CORE = path.resolve(HERE, '..', 'kodmob-core');
const MAMP_PHP = 'C:/MAMP/bin/php/php8.4.1/php.exe';
const PHP = process.env.KM_PHP || (fs.existsSync(MAMP_PHP) ? MAMP_PHP : 'php');
const only = process.argv.slice(2);

const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'km-explore-'));
const tests = [];
try {
    for (const name of fs.readdirSync(HERE).sort()) {
        const dir = path.join(HERE, name);
        if (!fs.existsSync(path.join(dir, 'kodmob-tool.json')) || (only.length && !only.includes(name))) continue;
        const { key } = JSON.parse(fs.readFileSync(path.join(dir, 'kodmob-tool.json'), 'utf-8'));
        fs.cpSync(dir, path.join(temp, key), { recursive: true });
        if (fs.existsSync(path.join(dir, 'tests'))) tests.push(path.join(temp, key, 'tests'));
    }
    const env = { ...process.env, KODMOB_EXTENSIONS: temp };
    for (const dir of tests) {
        console.log(`[explore] ${path.basename(path.dirname(dir))}`);
        execFileSync(PHP, ['artisan', 'test', dir], { cwd: CORE, env, stdio: 'inherit' });
    }
    console.log('[explore] mimari testi (paketler yüklü)');
    execFileSync(PHP, ['artisan', 'test', '--filter=ArchitectureTest'], { cwd: CORE, env, stdio: 'inherit' });
} finally {
    fs.rmSync(temp, { recursive: true, force: true });
}
