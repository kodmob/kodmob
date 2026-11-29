/**
 * Node testleri için (`npm test`: node --import): `@profile/…` test profiline (tests/fixtures/profile) çözülür
 * (kodmob-frontend/profile.js; tarayıcıda Vite takma adı) ve panelin içerik türleri adres tablosuna verilir. Çatının testleri
 * sitenin etkin profiline bağlı değildir; profilin kendi testleri `src/profiles/<ad>/tests/`'te.
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { register } from 'node:module';

// Çözümleme kancası ayrı iş parçacığında açılır ve ortamın o anki kopyasını alır: önce ayarlanır.
process.env.KM_PROFILE_DIR ||= path.join(path.dirname(fileURLToPath(import.meta.url)), 'fixtures', 'profile');
register('./profile-resolve.mjs', import.meta.url);

// Resmî modüllerin panel sayfaları (kodmob-core/modules/<anahtar>/kodmob-tool.json `panel`): tarayıcıda sunucu verir
// (GET /api/v1/extensions), testte tanımdan; panel adres tablosu, menü ve kataloglar gerçek hâliyle.
const { useRuntimePages } = await import('../src/panel/runtime-pages.js');
const modules = path.join(path.dirname(fileURLToPath(import.meta.url)), '..', '..', 'kodmob-core', 'modules');
useRuntimePages(fs.readdirSync(modules).flatMap((key) => {
    const file = path.join(modules, key, 'kodmob-tool.json');
    if (!fs.existsSync(file)) return [];
    return (JSON.parse(fs.readFileSync(file, 'utf8')).panel || []).map((p) => ({ ...p, tool: key, script: '', template: '' }));
}));
await import('../src/panel/types.js');
// Projenin ve modüllerin sayfaları adres tablosunda (tarayıcıda panelin giriş dosyası yükler).
await import('../src/panel/project.js');
