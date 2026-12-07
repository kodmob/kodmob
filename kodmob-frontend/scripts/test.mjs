/**
 * Ön yüz birim testleri (`npm test`): çatının (`tests/`), profillerin (`src/profiles/<ad>/tests/`) ve kurulu paketlerin
 * (`../kodmob-core/extensions/<anahtar>/tests/`) `*.test.mjs` dosyaları, tek `node --test` ile.
 *
 * Dosyaları bu betik bulur: Node'un kendi glob'u bağlantı klasörüne (çatının deposunda paketler `paketler/`'e junction ya
 * da symlink) inmez. `--preserve-symlinks`: paketin testi göreli yollarını kurulu yerinden (`extensions/<anahtar>/tests`)
 * çözer, kaynağın gerçek yerinden değil. Ek bağımsız değişkenler `node --test`'e geçer (ör. `npm test -- --test-only`).
 */
import fs from 'node:fs';
import path from 'node:path';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const files = [];
const collect = (dir) => {
    if (!fs.existsSync(dir)) return;
    for (const name of fs.readdirSync(dir).sort()) {
        if (name.endsWith('.test.mjs')) files.push(path.relative(root, path.join(dir, name)));
    }
};
const each = (dir, fn) => (fs.existsSync(dir) ? fs.readdirSync(dir).sort().forEach((name) => fn(path.join(dir, name))) : null);

collect(path.join(root, 'tests'));
each(path.join(root, 'src/profiles'), (dir) => collect(path.join(dir, 'tests')));
each(path.join(root, '../kodmob-core/extensions'), (dir) => collect(path.join(dir, 'tests')));

const result = spawnSync(process.execPath, ['--preserve-symlinks', '--preserve-symlinks-main', '--import', './tests/profile-hook.mjs', '--test', ...process.argv.slice(2), ...files], { cwd: root, stdio: 'inherit' });
process.exit(result.status ?? 1);
