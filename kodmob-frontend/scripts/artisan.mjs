/**
 * `php artisan …` doğru PHP ile (npm run artisan -- <komut>; npm run check): PATH'teki php eski olabilir.
 * PHP: KM_PHP (varsayılan C:/MAMP/bin/php/php8.4.1/php.exe, yoksa PATH'teki php).
 *
 *   npm run artisan -- kodmob:module courses --label=Kurslar --singular=Kurs
 *   node scripts/artisan.mjs test && node scripts/artisan.mjs kodmob:health
 */
import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const CORE = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..', 'kodmob-core');
const MAMP_PHP = 'C:/MAMP/bin/php/php8.4.1/php.exe';
const PHP = process.env.KM_PHP || (fs.existsSync(MAMP_PHP) ? MAMP_PHP : 'php');
const r = spawnSync(PHP, ['artisan', ...process.argv.slice(2)], { cwd: CORE, stdio: 'inherit' });
if (r.error) console.error(`PHP çalışmadı (${PHP}): ${r.error.message}. KM_PHP ile PHP 8.4'ün yolunu verin.`);
process.exit(r.status ?? 1);
