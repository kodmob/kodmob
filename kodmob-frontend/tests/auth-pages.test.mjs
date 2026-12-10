/**
 * Giriş sayfaları (6.0 aşama 3e; src/auth): adresler, rotalar ve girişten sonraki yönlendirme (flow.js).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { AUTH_PAGES, AUTH_ROUTE_NAMES, AUTH_SEGMENTS, authPath } from '../src/auth/paths.js';
import { destination, inManage, loginUrl, pageUrl, safeNext } from '../src/auth/flow.js';
import { authRoutes, frameworkRoutes } from '../vite/framework-routes.js';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const routes = { home: '/', app: '/app/', authLogin: '/giris/', authRegister: '/kayit-ol/', authVerify: '/e-posta-dogrula/' };
const opts = { routes, base: '/yonetim/' };

test('adresler: Türkçe ve İngilizce, öbür diller İngilizcesi; kök adları', () => {
    assert.equal(authPath('authLogin', 'tr'), '/giris/');
    assert.equal(authPath('authLogin', 'en'), '/login/');
    assert.equal(authPath('authReset', 'de'), '/reset-password/');
    assert.ok(AUTH_SEGMENTS.includes('kayit-ol') && AUTH_SEGMENTS.includes('verify-email'));
    for (const name of AUTH_ROUTE_NAMES) assert.ok(AUTH_PAGES[name].tr && AUTH_PAGES[name].en, name);
});

test('rotalar: her dilde, dizinlenmez, dil seçici karşılığına, çatının rotalarında', () => {
    const list = authRoutes(['tr', 'en', 'de'], 'en');
    assert.deepEqual(list.map((r) => r.name), AUTH_ROUTE_NAMES);
    const login = list[0];
    assert.deepEqual(login.paths, { tr: '/giris/', en: '/login/', de: '/login/' });
    assert.equal(login.noindex, true);
    assert.equal(login.sitemap, false);
    assert.equal(login.langSwitch, true);
    assert.equal(login.template, 'pages/auth/index.njk');
    assert.deepEqual(login.data(), { manageBase: '/manage/' });
    assert.ok(frameworkRoutes(['tr', 'en']).some((r) => r.name === 'authVerify'));
    // Her rotanın kartı ve başlığı var (kart rotanın adından: pages/auth/index.njk).
    const tr = JSON.parse(fs.readFileSync(path.join(root, 'src/i18n/tr.json'), 'utf8'));
    for (const name of AUTH_ROUTE_NAMES) {
        assert.ok(fs.existsSync(path.join(root, `src/auth/cards/${name}.njk`)), `${name} kartı`);
        assert.ok(tr.auth[name]?.title, `${name} başlığı`);
    }
});

test('kartların metin alanları x-model.fill: betik gelmeden yazılan ya da doldurulan değer silinmez', () => {
    // Kart sunucudan görünür gelir; düz x-model Alpine başlarken alanı verinin boş değerine yazar.
    const dir = path.join(root, 'src/auth/cards');
    for (const file of fs.readdirSync(dir)) {
        const html = fs.readFileSync(path.join(dir, file), 'utf8');
        for (const input of html.match(/<input\b[^>]*\bx-model[^>]*>/g) || []) {
            if (/type="(checkbox|radio)"/.test(input)) continue;
            assert.match(input, /x-model\.fill=/, `${file}: ${input.slice(0, 80)}`);
        }
    }
});

test('sözlük: dört dilde aynı anahtarlar', () => {
    const keys = (node, prefix = '') => Object.entries(node).flatMap(([k, v]) => (v && typeof v === 'object' ? keys(v, `${prefix}${k}.`) : [`${prefix}${k}`])).sort();
    const read = (code) => JSON.parse(fs.readFileSync(path.join(root, `src/i18n/${code}.json`), 'utf8'));
    const tr = read('tr');
    for (const code of ['en', 'de', 'ar']) {
        const dict = read(code);
        assert.deepEqual(keys(dict.auth), keys(tr.auth), `${code}: auth`);
        assert.deepEqual(keys(dict.client.auth), keys(tr.client.auth), `${code}: client.auth`);
    }
});

test('next: yalnızca bu sitenin yolu', () => {
    assert.equal(safeNext('/yonetim/sayfalar'), '/yonetim/sayfalar');
    assert.equal(safeNext('/blog/?a=1'), '/blog/?a=1');
    for (const bad of ['https://kotu.example/', '//kotu.example/', '/\\kotu.example', 'yonetim', '', null, '/a\nb']) assert.equal(safeNext(bad), '', String(bad));
    assert.equal(inManage('/yonetim', '/yonetim/'), true);
    assert.equal(inManage('/yonetimx/', '/yonetim/'), false);
});

test('sayfa adresi ve sorgusu (boş değer yazılmaz)', () => {
    assert.equal(pageUrl('authLogin', { next: '/yonetim/', reset: 1, empty: '' }, routes), '/giris/?next=%2Fyonetim%2F&reset=1');
    assert.equal(pageUrl('authLogin', {}, routes), '/giris/');
    assert.equal(pageUrl('yok', {}, routes), '/');
});

test('yönetimden giriş sayfasına: dönülecek yol ve açıklama; rota yoksa boş (çağıranın yedeği)', () => {
    assert.equal(loginUrl('/yonetim/sayfalar?q=1', {}, routes), '/giris/?next=%2Fyonetim%2Fsayfalar%3Fq%3D1');
    assert.equal(loginUrl('/yonetim/', { denied: 1 }, routes), '/giris/?next=%2Fyonetim%2F&denied=1');
    assert.equal(loginUrl('//kotu.example/', {}, routes), '/giris/', 'başka siteye dönülmez');
    assert.equal(loginUrl('/yonetim/', {}, {}), '');
});

test('girişten sonra: doğrulama, yönetim, site', () => {
    // E-postası doğrulanmamış üye: doğrulama sayfası, istenen adres taşınır.
    assert.equal(destination({ next: 'verify', can_manage: false }, { ...opts, next: '/blog/', sent: true }), '/e-posta-dogrula/?next=%2Fblog%2F&sent=1');
    // Yönetebilen kişi doğrulamayı beklemez (6.0 öncesi panel gibi; yönetimin ve komut satırının açtığı hesaplar).
    assert.equal(destination({ next: 'verify', can_manage: true }, { ...opts, next: '/yonetim/sayfalar' }), '/yonetim/sayfalar');
    // Yönetime girebilen: istenen sayfa ya da yönetim (iki adımlı doğrulama zorunluysa yönetim kendisi ister).
    assert.equal(destination({ next: 'manage', can_manage: true }, { ...opts, next: '' }), '/yonetim/');
    assert.equal(destination({ next: 'two_factor', can_manage: true }, { ...opts, next: '/yonetim/seo' }), '/yonetim/seo');
    assert.equal(destination({ next: 'manage', can_manage: true }, { ...opts, next: '/blog/' }), '/blog/');
    // Üye: yönetime gönderilmez; istenen sayfa (sitenin ya da app'in) ya da app (3f; bu dilde). App yoksa ana sayfa.
    assert.equal(destination({ next: 'app', can_manage: false }, { ...opts, next: '/yonetim/' }), '/app/');
    assert.equal(destination({ next: 'app', can_manage: false }, { ...opts, next: '/blog/x/' }), '/blog/x/');
    assert.equal(destination({ next: 'app', can_manage: false }, { ...opts, next: '/app/hesabim' }), '/app/hesabim');
    assert.equal(destination({ next: 'app', can_manage: false }, { ...opts, next: '', routes: { ...routes, app: undefined } }), '/');
    // Giriş sayfasına geri dönülmez.
    assert.equal(destination({ next: 'manage', can_manage: true }, { ...opts, next: '/giris/?next=/x' }), '/yonetim/');
    assert.equal(destination({ next: 'app', can_manage: false }, { ...opts, next: '/kayit-ol/' }), '/app/');
});
