/**
 * Blokların küçük resimleri (Araç Pazarı › Sayfa blokları ve sayfa düzenleyici › Ekle): her bloğun varsayılan
 * içerikle sitedeki gerçek görünümünün ekran görüntüsü → `<blok klasörü>/preview.webp` (640×360; içerik 16:9 çerçeveye yakınlaştırılır).
 *
 *     npm run deploy:local && npm run serve:local      # yerel site açık olmalı
 *     npm run blocks:previews                          # elle çizilmiş preview.svg'si olanlar hariç hepsi
 *     npm run blocks:previews -- hero faq              # yalnızca bunlar
 *     npm run blocks:previews -- --url=http://127.0.0.1:8090
 *
 * Yöntem: sitenin ana sayfası alınır, `<main>`'in içi tek blokla değiştirilir (şablon km-blocks.json'dan, derlemeyle
 * aynı çizici: vite/blocks.js `renderInstance`); sitenin CSS'i, ikonları, Alpine'ı ve blok betikleri çalışır. Listeden
 * beslenen bloklar (son yazılar, ürünler, turlar) ve kayıt sayfası blokları için sayfa verisinde yoksa örnek veri
 * eklenir. Üst / alt bilgi gizlenir, blok dikeyde ortalanır. Çatının blokları `src/blocks/`, profilinkiler profilin
 * `blocks/` klasörüne yazılır; paketlerin blokları paketin kendi işidir.
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';
import { renderInstance } from '../vite/blocks.js';
import { PROFILE_DIR } from '../profile.js';

const TV = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const args = process.argv.slice(2);
const URL_BASE = (args.find((a) => a.startsWith('--url='))?.slice(6) || `http://127.0.0.1:${process.env.KM_PORT || 8090}`).replace(/\/$/, '');
const ONLY = args.filter((a) => !a.startsWith('--'));
const WIDTH = 1280;
const HEIGHT = 720;

const manifestFile = path.join(TV, 'dist', 'km-blocks.json');
if (!fs.existsSync(manifestFile)) {
    console.error('[önizleme] dist/km-blocks.json yok; önce: npm run deploy:local');
    process.exit(1);
}
const { blocks } = JSON.parse(fs.readFileSync(manifestFile, 'utf-8'));
const DIRS = { framework: path.join(TV, 'src', 'blocks'), profile: path.join(PROFILE_DIR, 'blocks') };

/** Örnek görsel: yumuşak geçişli düz renk (CSP data: görsele açık). */
const picture = (from, to) => {
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 500"><defs><linearGradient id="g" x2="1" y2="1"><stop offset="0" stop-color="${from}"/><stop offset="1" stop-color="${to}"/></linearGradient></defs><rect width="800" height="500" fill="url(#g)"/><circle cx="600" cy="140" r="60" fill="#fff" fill-opacity=".35"/><path d="M0 500 260 250l160 150 120-90 260 190Z" fill="#fff" fill-opacity=".25"/></svg>`;
    return { src: `data:image/svg+xml;base64,${Buffer.from(svg).toString('base64')}`, alt: '', width: 800, height: 500 };
};
const COVERS = [picture('#6366f1', '#22d3ee'), picture('#f59e0b', '#ef4444'), picture('#10b981', '#3b82f6')];
const titles = ['Kapadokya’da balon turu', 'Ege kıyısında üç gün', 'Karadeniz yaylaları'];

/** Sayfa verisinde yoksa eklenen örnekler (yalnızca ekran görüntüsü için). */
const SAMPLES = {
    posts: titles.map((title, i) => ({ id: i + 1, title, url: '#', category: 'Rehber', date: '2026-10-1' + i, minutes: 4 + i, cover: COVERS[i] })),
    products: titles.map((title, i) => ({ id: i + 1, title: ['Seramik kupa', 'Keten çanta', 'Zeytinyağı sabunu'][i], url: '#', summary: 'El yapımı, sınırlı sayıda', priceText: ['₺320', '₺540', '₺95'][i], comparePrice: i === 1 ? 690 : 0, comparePriceText: i === 1 ? '₺690' : '', inStock: true, cover: COVERS[i] })),
    tours: titles.map((title, i) => ({ id: i + 1, title, url: '#', summary: 'Rehberli, küçük grup', duration: ['1 gün', '3 gün', '2 gün'][i], priceAdultText: ['₺2.400', '₺7.900', '₺4.200'][i], booking: { fromText: ['₺2.400', '₺7.900', '₺4.200'][i] }, cover: COVERS[i] })),
    entry: {
        location: 'Göreme, Nevşehir', duration: '3 saat', meeting: 'Otel lobisi', guideLanguages: ['Türkçe', 'English'], booking: { checkIn: '05:30', checkOut: '09:00' },
        amenities: ['Otelden alış', 'Kahvaltı', 'Uçuş sertifikası', 'Sigorta'],
        highlights: ['Gün doğumunda peribacaları', 'Deneyimli pilotlar', 'Küçük sepet, en çok 16 kişi'],
        includes: ['Transfer', 'Kahvaltı', 'Şampanya ikramı'], excludes: ['Fotoğraf paketi', 'Bahşiş'],
        itinerary: [{ title: 'Otelden alış', text: 'Sabah 05:30’da otelinizden alınırsınız.' }, { title: 'Kalkış alanı', text: 'Kahvaltı ve uçuş bilgilendirmesi.' }, { title: 'Uçuş', text: 'Yaklaşık bir saatlik uçuş.' }],
        faq: [{ q: 'Hava kötü olursa?', a: 'Uçuş ertelenir ya da ücret iade edilir.' }, { q: 'Çocuklar katılabilir mi?', a: '6 yaş ve üstü katılabilir.' }],
    },
};

const STYLE = `<style>
  .site-header, .site-footer, [data-cookie-banner], .km-cookie, .lang-banner, .km-lang-banner, .wa-float, .back-to-top { display: none !important; }
  main#main { min-height: ${HEIGHT}px; display: flex; flex-direction: column; justify-content: center; }
  .reveal { opacity: 1 !important; transform: none !important; transition: none !important; }
  .km-entry-wrap { width: 100%; max-width: 46rem; margin: 0 auto; padding: 2rem 1.5rem; }
</style>`;

function pageFor(home, name, block) {
    const instance = { type: name, id: 'preview', hidden: false, data: block.defaults?.data || {}, i18n: block.defaults?.i18n || {} };
    let html = renderInstance({ def: { fields: block.fields }, template: block.template }, instance, 'tr', () => '#');
    if (block.category === 'entry') html = `<div class="km-entry-wrap">${html}</div>`;
    // Derleme ikonları sayfaya gömmez, ayrı sprite dosyasına bağlar (vite/plugins.js); blok da aynı dosyayı kullansın.
    const sprite = home.match(/href="(\/assets\/[^"#]*icons[^"#]*\.svg)#i-/)?.[1];
    if (sprite) html = html.replace(/href="#i-/g, `href="${sprite}#i-`);
    const data = home.match(/<script type="application\/json" id="km-data">([\s\S]*?)<\/script>/);
    let out = home.replace(/<main id="main">[\s\S]*?<\/main>/, () => `<main id="main">${html}</main>`);
    if (data) {
        const store = JSON.parse(data[1]);
        for (const key of [...(block.needs || []), ...(block.category === 'entry' ? ['entry'] : [])]) {
            if (!(Array.isArray(store[key]) ? store[key].length : store[key]) && SAMPLES[key]) store[key] = SAMPLES[key];
        }
        out = out.replace(data[0], () => `<script type="application/json" id="km-data">${JSON.stringify(store).replace(/</g, '\\u003c')}</script>`);
    }
    // Sunucunun CSP'si satır içi stile kapalı; önizleme sayfası yalnızca bu tarayıcıda (başlıksız) açılır.
    return out.replace('</head>', () => `${STYLE}</head>`);
}

const home = await fetch(`${URL_BASE}/`).then((r) => {
    if (!r.ok) throw new Error(`${URL_BASE}/ → ${r.status}`);
    return r.text();
}).catch((error) => {
    console.error(`[önizleme] yerel site açılamadı (${error.message}); önce: npm run serve:local`);
    process.exit(1);
});

const browser = await chromium.launch();
// Sitenin service worker'ı gezinmeyi karşılamasın (yoksa önizleme sayfası araya giremez).
const page = await browser.newPage({ serviceWorkers: 'block', viewport: { width: WIDTH, height: HEIGHT }, reducedMotion: 'reduce', locale: 'tr-TR' });
// Kişisel / dil uyarıları açılmasın.
await page.context().addCookies([{ name: 'km_consent', value: 'necessary', url: URL_BASE }]);
/** Küçük resmi üreten boş sayfa (tarayıcının tuvali: ek paket gerekmez). */
const thumbs = await browser.newPage();

/**
 * Bloğun içeriğinin kutusu (görünen metin, görsel, ikon, düğme ve kartların birleşimi), çevresinde boşlukla 16:9'a
 * genişletilmiş: kısa bloklar (rakamlar, bilgiler) küçük resimde okunur, uzunlar üstten kırpılır.
 */
function contentBox({ width, height }) {
    const root = document.querySelector('[data-km-block]');
    // Metinler (yazının kendi kutusu: blok öğenin genişliği değil), görseller, alanlar, düğmeler ve kartlar.
    const rects = [...root.querySelectorAll('img,svg,input,button,.btn,.card,details,.badge')].map((el) => el.getBoundingClientRect());
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    for (let node = walker.nextNode(); node; node = walker.nextNode()) {
        if (!node.textContent.trim()) continue;
        const range = document.createRange();
        range.selectNodeContents(node);
        rects.push(range.getBoundingClientRect());
    }
    const leaves = rects.filter((r) => r.width > 2 && r.height > 2 && r.bottom > 0);
    if (!leaves.length) return { x: 0, y: 0, width, height };
    let x1 = Math.min(...leaves.map((r) => r.left));
    let y1 = Math.min(...leaves.map((r) => r.top)) + window.scrollY;
    let x2 = Math.max(...leaves.map((r) => r.right));
    let y2 = Math.max(...leaves.map((r) => r.bottom)) + window.scrollY;
    const pad = 48;
    x1 -= pad; y1 -= pad; x2 += pad; y2 += pad;
    let w = Math.max(x2 - x1, 560);
    let h = y2 - y1;
    if (w / h < 16 / 9) w = Math.min(width, (h * 16) / 9);
    h = (w * 9) / 16;
    const cx = (x1 + x2) / 2;
    const top = (y2 - y1) > h ? y1 : (y1 + y2) / 2 - h / 2;
    const x = Math.max(0, Math.min(width - w, cx - w / 2));
    return { x, y: Math.max(0, top), width: w, height: h };
}

/** PNG → 640×360 WebP. */
async function toThumb(png) {
    const url = await thumbs.evaluate(async (src) => {
        const img = new Image();
        img.src = src;
        await img.decode();
        const canvas = Object.assign(document.createElement('canvas'), { width: 640, height: 360 });
        const ctx = canvas.getContext('2d');
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(img, 0, 0, 640, 360);
        return canvas.toDataURL('image/webp', 0.82);
    }, `data:image/png;base64,${png.toString('base64')}`);
    return Buffer.from(url.split(',')[1], 'base64');
}

let made = 0;
for (const [name, block] of Object.entries(blocks)) {
    const dir = DIRS[block.source] && path.join(DIRS[block.source], name);
    if (ONLY.length ? !ONLY.includes(name) : (!dir || fs.existsSync(path.join(dir, 'preview.svg')))) continue;
    if (!dir || !fs.existsSync(dir)) {
        console.warn(`[önizleme] ${name}: klasörü bulunamadı (${block.source}); atlandı`);
        continue;
    }
    const html = pageFor(home, name, block);
    await page.route(`${URL_BASE}/__block-preview`, (route) => route.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: html }));
    await page.goto(`${URL_BASE}/__block-preview`, { waitUntil: 'networkidle' });
    await page.unroute(`${URL_BASE}/__block-preview`);
    await page.evaluate(() => document.fonts.ready);
    await page.waitForTimeout(1200);
    const file = path.join(dir, 'preview.webp');
    const shot = await page.screenshot({ type: 'png', clip: await page.evaluate(contentBox, { width: WIDTH, height: HEIGHT }) });
    fs.writeFileSync(file, await toThumb(shot));
    for (const old of ['preview.jpg', 'preview.png']) fs.rmSync(path.join(dir, old), { force: true });
    made++;
    console.log(`[önizleme] ${name} → ${path.relative(TV, file)} (${Math.round(fs.statSync(file).size / 1024)} KB)`);
}
await browser.close();
console.log(`[önizleme] ${made} blok.`);
