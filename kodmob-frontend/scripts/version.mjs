/**
 * Çatının sürümü dört yerde aynıdır: kodmob-frontend/package.json, package-lock.json (en üstte ve packages[""]),
 * kodmob-core/config/kodmob.php ve kökteki kodmob.json (varsa). build.mjs --bump ve çatının sürüm aracı bunu kullanır;
 * tests/versions.test.mjs dördünün aynı olduğunu denetler.
 */
import fs from 'node:fs';
import path from 'node:path';

const files = (root) => ({
    pkg: path.join(root, 'kodmob-frontend', 'package.json'),
    lock: path.join(root, 'kodmob-frontend', 'package-lock.json'),
    config: path.join(root, 'kodmob-core', 'config', 'kodmob.php'),
    framework: path.join(root, 'kodmob.json'),
});

/** @returns {{tv:string, api:?string, framework:?string}} */
export function readVersions(root) {
    const f = files(root);
    return {
        tv: JSON.parse(fs.readFileSync(f.pkg, 'utf-8')).version,
        api: (fs.readFileSync(f.config, 'utf-8').match(/'version'\s*=>\s*'([^']+)'/) || [])[1] ?? null,
        // Çatının tanımı (kodmob:pack / kodmob:upgrade); yoksa denetlenmez.
        framework: fs.existsSync(f.framework) ? JSON.parse(fs.readFileSync(f.framework, 'utf-8')).version : null,
    };
}

/** "4.9.1" + "minor" → "4.10.0"; açık bir sürüm (x.y.z) olduğu gibi döner. */
export function nextVersion(current, part) {
    if (/^\d+\.\d+\.\d+$/.test(part)) return part;
    const index = { major: 0, minor: 1, patch: 2 }[part];
    if (index === undefined) throw new Error('sürüm için major, minor, patch ya da x.y.z yazın');
    const parts = String(current).split('.').map(Number);
    parts[index]++;
    parts.fill(0, index + 1);
    return parts.join('.');
}

/** Sürümü dört yere birden yazar (dosyaların geri kalanına dokunmaz). */
export function writeVersion(root, next) {
    const f = files(root);
    const replace = (file, re) => fs.writeFileSync(file, fs.readFileSync(file, 'utf-8').replace(re, `$1${next}$2`));
    replace(f.pkg, /("version":\s*")[^"]+(")/);
    replace(f.config, /('version'\s*=>\s*')[^']+(')/);
    if (fs.existsSync(f.framework)) replace(f.framework, /("version":\s*")[^"]+(")/);
    // package-lock.json'da kökün sürümü iki yerde: eskide kalırsa projede npm install kilidi değiştirir ve çatı koruması
    // o commit'i durdurur (4.9.1).
    if (fs.existsSync(f.lock)) {
        const lock = JSON.parse(fs.readFileSync(f.lock, 'utf-8'));
        lock.version = next;
        if (lock.packages?.['']) lock.packages[''].version = next;
        fs.writeFileSync(f.lock, JSON.stringify(lock, null, 2) + '\n');
    }
}
