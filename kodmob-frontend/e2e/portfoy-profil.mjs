/**
 * Uçtan uca testlerin deneme profili: başlangıç profilinin kopyası + e2e/portfoy/ ekleri → e2e/.e2e/profil (git dışı;
 * çatı güncellemesi `.e2e` klasörlerini taramaz). Çatının senaryoları bununla koşar (run.mjs): içerik türüne dayanan
 * senaryolar (düzenleyici, ızgara, arama, kayıt sayfası, 404, 301) projenin türlerine bağlı kalmaz.
 *
 * Klasör başlangıç profiliyle aynı derinlikte (kodmob-frontend altında üç düzey): profilin göreli içe aktarımları
 * (`../../../vite/…`) olduğu gibi çalışır.
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const E2E = path.dirname(fileURLToPath(import.meta.url));
const TV = path.resolve(E2E, '..');
const STARTER = path.join(TV, 'src', 'profiles', 'starter');
const EK = path.join(E2E, 'portfoy');
export const PORTFOY_DIR = path.join(E2E, '.e2e', 'profil');
export const PORTFOY = 'portfoy';

/** Nesneleri derin birleştirir (dizi ve düz değer: üstteki kazanır). */
export function deepMerge(base, over) {
    if (!over || typeof over !== 'object' || Array.isArray(over)) return over;
    const out = { ...(base && typeof base === 'object' && !Array.isArray(base) ? base : {}) };
    for (const [key, value] of Object.entries(over)) out[key] = deepMerge(out[key], value);
    return out;
}

/** Profili (yeniden) üretir; klasörü döndürür. `dir` testte başka yere yazmak için. */
export function portfoyProfil({ dir = PORTFOY_DIR, starter = STARTER, ek = EK } = {}) {
    fs.rmSync(dir, { recursive: true, force: true });
    fs.cpSync(starter, dir, { recursive: true });
    // Başlangıç profilinin kendi birim testleri deneme profiline girmez.
    fs.rmSync(path.join(dir, 'tests'), { recursive: true, force: true });

    // Rotalar ve site: başlangıç profilininkiler yerinde kalır (adı değişir), üstüne ekler.
    fs.renameSync(path.join(dir, 'routes.config.js'), path.join(dir, 'routes.starter.js'));
    fs.renameSync(path.join(dir, 'site.config.js'), path.join(dir, 'site.starter.js'));
    fs.cpSync(path.join(ek, 'ek.js'), path.join(dir, 'ek.js'));
    fs.writeFileSync(
        path.join(dir, 'routes.config.js'),
        [
            '// Üretildi (e2e/portfoy-profil.mjs): başlangıç profilinin rotaları + deneme türlerinin sayfaları, 404\'ün önünde.',
            "import { ROUTES as STARTER } from './routes.starter.js';",
            "import { ROUTES as EK } from './ek.js';",
            '',
            "const at = STARTER.findIndex((r) => r.name === 'notFound');",
            'export const ROUTES = at < 0 ? [...STARTER, ...EK] : [...STARTER.slice(0, at), ...EK, ...STARTER.slice(at)];',
            '',
        ].join('\n'),
    );
    fs.writeFileSync(
        path.join(dir, 'site.config.js'),
        [
            '// Üretildi (e2e/portfoy-profil.mjs): başlangıç profilinin sitesi + deneme türleri ve sözlükleri.',
            "import { SITE as STARTER } from './site.starter.js';",
            "import { SITE as EK } from './ek.js';",
            '',
            'export const SITE = {',
            '    ...STARTER,',
            '    profile: { ...STARTER.profile, contentTypes: [...(STARTER.profile?.contentTypes || []), ...EK.contentTypes] },',
            '    vocab: { ...STARTER.vocab, ...EK.vocab },',
            '};',
            '',
        ].join('\n'),
    );

    // Sayfalar ve panel: eklerdeki aynı yoldaki dosyanın yerine.
    fs.cpSync(path.join(ek, 'pages'), path.join(dir, 'pages'), { recursive: true });
    fs.cpSync(path.join(ek, 'panel.js'), path.join(dir, 'panel.js'));

    // Sözlük: eklerdeki anahtarlar derin birleşir.
    for (const file of fs.readdirSync(path.join(ek, 'i18n'))) {
        const target = path.join(dir, 'i18n', file);
        const base = fs.existsSync(target) ? JSON.parse(fs.readFileSync(target, 'utf8')) : {};
        const over = JSON.parse(fs.readFileSync(path.join(ek, 'i18n', file), 'utf8'));
        fs.writeFileSync(target, `${JSON.stringify(deepMerge(base, over), null, 4)}\n`);
    }
    return dir;
}
