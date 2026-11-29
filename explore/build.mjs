/**
 * Topluluk paketlerinin zip'leri ve kataloğu (github.com/kodmob/kodmob-explore biçimi; docs/arac-paketi.md §5).
 *
 *   node explore/build.mjs          her paketi explore/dist/<anahtar>-<sürüm>.zip yapar, explore/catalog.json'u yazar
 *
 * Paket klasörü `explore/<depo-adı>/` (kodmob-tool.json kökte); depo adı GitHub'daki deponun adıdır, indirme adresi
 * oradaki sürümün (release) dosyası. Zip `php artisan kodmob:tool pack` ile (aynı kaynaktan aynı zip ve özet).
 * Zip'ler Araç Pazarı › Keşfet › Zip'ten yükle ile de kurulur.
 */
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const CORE = path.resolve(HERE, '..', 'kodmob-core');
const MAMP_PHP = 'C:/MAMP/bin/php/php8.4.1/php.exe';
const PHP = process.env.KM_PHP || (fs.existsSync(MAMP_PHP) ? MAMP_PHP : 'php');
const OWNER = process.env.EXPLORE_OWNER || 'kodmob';

const tools = [];
for (const name of fs.readdirSync(HERE).sort()) {
    const dir = path.join(HERE, name);
    if (!fs.existsSync(path.join(dir, 'kodmob-tool.json'))) continue;
    const out = execFileSync(PHP, ['artisan', 'kodmob:tool', 'pack', dir, `--out=${path.join(HERE, 'dist')}`, '--json'], { cwd: CORE, encoding: 'utf-8' });
    const tool = JSON.parse(out.trim().split('\n').pop());
    const file = path.basename(tool.file);
    tools.push({
        key: tool.key, label: tool.label, description: tool.description, author: tool.author, license: tool.license,
        version: tool.version, kodmob: tool.kodmob,
        repository: tool.homepage || `https://github.com/${OWNER}/${name}`,
        download: `https://github.com/${OWNER}/${name}/releases/download/v${tool.version}/${file}`,
        sha256: tool.sha256, verified: tool.author === 'Kodmob',
    });
    console.log(`[explore] ${tool.key} ${tool.version} → dist/${file}`);
}
fs.writeFileSync(path.join(HERE, 'catalog.json'), `${JSON.stringify({ tools }, null, 4)}\n`);
console.log(`[explore] catalog.json: ${tools.length} paket`);
