/**
 * Projenin kendi bağımlılıkları: çatının bağımlılık dosyaları (kodmob-frontend/package.json, desktop/package.json,
 * kodmob-core/composer.json ve kilitleri) çatıya aittir; proje bunlara kendi paketini eklemek isterse paketi kökteki
 * `kodmob.project.json`'da (projenin dosyası; güncelleme dokunmaz) bildirir:
 *
 *   {
 *     "npm":      { "dependencies": { "pdf-lib": "1.17.1" }, "devDependencies": {} },
 *     "desktop":  { "dependencies": {} },
 *     "composer": { "require": { "vendor/paket": "^1.0" }, "require-dev": {} }
 *   }
 *
 *   node kodmob-frontend/scripts/project-deps.mjs          bildirilenler ve dosyalarda olup olmadıkları
 *   node kodmob-frontend/scripts/project-deps.mjs apply    çatının dosyasına projenin paketlerini ekler (güncellemeden
 *                                                          sonra: `.kodmob-new` varsa çatının yeni dosyası esas alınır),
 *                                                          kilidi yeniler (npm --package-lock-only, composer update
 *                                                          --no-install; --no-lock ile atlanır)
 *   --root=<klasör>   deponun kökü (boşsa bu betiğin iki üstü)
 *
 * Çatı koruması (framework-check.mjs) bağımlılık dosyasını, bildirilen paketleri çıkarıp kilitteki özetiyle karşılaştırır;
 * projenin paketi olan kilit dosyası (package-lock.json, composer.lock) denetlenmez. Kural: proje çatının zaten
 * kullandığı bir paketin sürümünü değiştiremez (sürümü çatı belirler); gerekirse çatıya istek yazılır.
 */
import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

export const PROJECT_DEPS = 'kodmob.project.json';

export const TARGETS = {
    npm: { manifest: 'kodmob-frontend/package.json', lock: 'kodmob-frontend/package-lock.json', indent: 2, sections: ['dependencies', 'devDependencies'] },
    desktop: { manifest: 'desktop/package.json', lock: 'desktop/package-lock.json', indent: 2, sections: ['dependencies', 'devDependencies'] },
    composer: { manifest: 'kodmob-core/composer.json', lock: 'kodmob-core/composer.lock', indent: 4, sections: ['require', 'require-dev'] },
};

/** Bildirilen paketler: { hedef: { bölüm: { ad: sürüm } } }; dosya yoksa ya da bozuksa {}. */
export function parseProjectDeps(buffer) {
    if (!buffer) return {};
    let data;
    try {
        data = JSON.parse(buffer.toString('utf8'));
    } catch {
        throw new Error(`${PROJECT_DEPS} geçerli JSON değil.`);
    }
    const out = {};
    for (const [target, spec] of Object.entries(TARGETS)) {
        for (const section of spec.sections) {
            const pkgs = data?.[target]?.[section];
            if (pkgs && typeof pkgs === 'object' && Object.keys(pkgs).length) {
                out[target] ??= {};
                out[target][section] = pkgs;
            }
        }
    }
    return out;
}

const serialize = (obj, indent) => JSON.stringify(obj, null, indent) + '\n';

/** Dosya yolunun bağımlılık rolü: { target, kind: 'manifest' | 'lock' } ya da null. */
export function roleOf(file) {
    for (const [target, spec] of Object.entries(TARGETS)) {
        if (file === spec.manifest) return { target, kind: 'manifest' };
        if (file === spec.lock) return { target, kind: 'lock' };
    }
    return null;
}

/** Projenin paketleri çıkarılmış hali (çatının dosyası); JSON değilse dokunulmadan döner. */
export function stripExtras(buffer, target, deps) {
    const extras = deps[target];
    if (!extras) return buffer;
    let obj;
    try {
        obj = JSON.parse(buffer.toString('utf8'));
    } catch {
        return buffer;
    }
    for (const [section, pkgs] of Object.entries(extras)) {
        if (!obj[section]) continue;
        for (const name of Object.keys(pkgs)) delete obj[section][name];
    }
    return Buffer.from(serialize(obj, TARGETS[target].indent));
}

/** Çatının dosyasına projenin paketleri (bölüm içinde ada göre sıralı). Çatıda zaten olan paket hata. */
export function addExtras(frameworkText, target, deps) {
    const obj = JSON.parse(frameworkText);
    const clashes = [];
    for (const [section, pkgs] of Object.entries(deps[target] ?? {})) {
        const current = obj[section] ?? {};
        for (const name of Object.keys(pkgs)) if (name in current) clashes.push(`${section}.${name}`);
        obj[section] = Object.fromEntries(Object.entries({ ...current, ...pkgs }).sort(([a], [b]) => a.localeCompare(b)));
    }
    if (clashes.length) throw new Error(`${TARGETS[target].manifest}: çatıda zaten var (sürümü çatı belirler): ${clashes.join(', ')}`);
    return serialize(obj, TARGETS[target].indent);
}

function phpBinary() {
    const mamp = 'C:/MAMP/bin/php/php8.4.1/php.exe';
    return process.env.KM_PHP || (fs.existsSync(mamp) ? mamp : 'php');
}

function run(command, args, cwd) {
    const shell = process.platform === 'win32' && !path.isAbsolute(command);
    const r = spawnSync(command, args, { cwd, stdio: 'inherit', shell });
    if (r.status !== 0) throw new Error(`${command} ${args.join(' ')} başarısız (çıkış ${r.status}).`);
}

/** Güncellemeden sonra (ya da paket ekleyince): çatının dosyası + projenin paketleri, kilit yenilenir. */
export function apply(root, { lock = true } = {}) {
    const file = path.join(root, PROJECT_DEPS);
    const deps = parseProjectDeps(fs.existsSync(file) ? fs.readFileSync(file) : null);
    const done = [];
    for (const [target, spec] of Object.entries(TARGETS)) {
        const manifest = path.join(root, spec.manifest);
        const fresh = manifest + '.kodmob-new';
        const lockFile = path.join(root, spec.lock);
        if (!deps[target]) continue;
        if (!fs.existsSync(manifest) && !fs.existsSync(fresh)) continue;
        const base = fs.existsSync(fresh)
            ? fs.readFileSync(fresh, 'utf8')
            : stripExtras(fs.readFileSync(manifest), target, deps).toString('utf8');
        fs.writeFileSync(manifest, addExtras(base, target, deps));
        if (fs.existsSync(fresh)) fs.unlinkSync(fresh);
        if (fs.existsSync(lockFile + '.kodmob-new')) fs.renameSync(lockFile + '.kodmob-new', lockFile);
        if (lock) {
            const dir = path.dirname(manifest);
            if (target === 'composer') {
                const names = Object.values(deps.composer).flatMap((p) => Object.keys(p));
                const phar = 'C:/ProgramData/ComposerSetup/bin/composer.phar';
                const php = phpBinary();
                if (process.env.KM_COMPOSER) run(process.env.KM_COMPOSER, ['update', ...names, '--no-install', '--no-interaction'], dir);
                else if (fs.existsSync(phar) && php !== 'php') run(php, [phar, 'update', ...names, '--no-install', '--no-interaction'], dir);
                else run('composer', ['update', ...names, '--no-install', '--no-interaction'], dir);
            } else {
                run('npm', ['install', '--package-lock-only', '--no-audit', '--no-fund', '--ignore-scripts'], dir);
            }
        }
        done.push(spec.manifest);
    }
    return done;
}

function main() {
    const args = process.argv.slice(2);
    const rootArg = args.find((a) => a.startsWith('--root='));
    const root = path.resolve(rootArg ? rootArg.slice(7) : path.join(path.dirname(fileURLToPath(import.meta.url)), '..', '..'));
    try {
        if (args.includes('apply')) {
            const done = apply(root, { lock: !args.includes('--no-lock') });
            console.log(done.length ? `[project-deps] Projenin paketleri eklendi: ${done.join(', ')}` : `[project-deps] ${PROJECT_DEPS}'da paket yok.`);
            return;
        }
        const file = path.join(root, PROJECT_DEPS);
        const deps = parseProjectDeps(fs.existsSync(file) ? fs.readFileSync(file) : null);
        if (!Object.keys(deps).length) {
            console.log(`[project-deps] Projenin kendi paketi yok (${PROJECT_DEPS}).`);
            return;
        }
        for (const [target, sections] of Object.entries(deps)) {
            const manifest = path.join(root, TARGETS[target].manifest);
            const current = fs.existsSync(manifest) ? JSON.parse(fs.readFileSync(manifest, 'utf8')) : {};
            for (const [section, pkgs] of Object.entries(sections)) {
                for (const [name, version] of Object.entries(pkgs)) {
                    const have = current[section]?.[name];
                    console.log(`  ${TARGETS[target].manifest} ${section} ${name} ${version}${have === version ? '' : have ? ` (dosyada ${have})` : ' (dosyada yok: apply)'}`);
                }
            }
        }
    } catch (error) {
        console.error(`[project-deps] ${error.message}`);
        process.exitCode = 1;
    }
}

if (process.argv[1] && import.meta.url === pathToFileURL(path.resolve(process.argv[1])).href) main();
