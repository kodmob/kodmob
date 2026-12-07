/**
 * Senaryoların andığı modül ve paket anahtarları: `requires(request, { modules: […], packages: […] })`. Uçtan uca
 * ortamı (run.mjs) Kodmob'un paketlerinden yalnızca bunları kurar: senaryosu olmayan paket (ör. Mağaza'ya bağlı ödeme
 * paketleri) ortamı değiştirmesin.
 */
import fs from 'node:fs';
import path from 'node:path';

/** @param {string[]} dirs senaryo klasörleri (alt klasörler dahil `*.spec.js`) */
export function scenarioKeys(dirs) {
    const keys = new Set();
    for (const dir of dirs.filter((d) => fs.existsSync(d))) {
        for (const file of fs.readdirSync(dir, { recursive: true }).map(String).filter((f) => f.endsWith('.spec.js'))) {
            for (const call of fs.readFileSync(path.join(dir, file), 'utf-8').matchAll(/requires\(\s*\w+\s*,\s*\{([^}]*)\}\s*\)/g)) {
                for (const list of call[1].matchAll(/(?:modules|packages)\s*:\s*\[([^\]]*)\]/g)) {
                    for (const key of list[1].matchAll(/['"]([a-z][a-z0-9-]*)['"]/g)) keys.add(key[1]);
                }
            }
        }
    }
    return keys;
}
