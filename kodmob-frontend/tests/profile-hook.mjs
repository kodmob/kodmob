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

// Arayüz sözlüğü (6.0, K24): panelin adları (menü, sayfalar) Türkçe sözlükten; tarayıcıda pages/panel/main.js yükler.
const { useDictionary } = await import('../src/shell/i18n.js');
useDictionary('tr', JSON.parse(fs.readFileSync(new URL('../src/shell/lang/tr.json', import.meta.url), 'utf8')));

// Paketlerin panel sayfaları (kodmob-core/extensions/<anahtar>/kodmob-tool.json `panel`) tarayıcıda sunucudan gelir
// (GET /api/v1/extensions). Çatının testleri kurulu paketlere bağlı değildir: adres tablosu yalnızca çatınınkidir.
await import('../src/panel/types.js');
// Projenin ve modüllerin sayfaları adres tablosunda (tarayıcıda panelin giriş dosyası yükler).
await import('../src/panel/project.js');
