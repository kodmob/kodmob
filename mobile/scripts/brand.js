#!/usr/bin/env node
// Marka kaynaklarindan (resources/common/marka) ikon ve splash PNG'lerini uretir.
// Logo degisince: marka/logo.png ve marka/logo-yazi.png'yi degistir, sonra
//   npm run brand   -> resources/{common,android}/*.png yeniden uretilir
//   npm run icons   -> android/ ve ios/ native kaynaklari yeniden uretilir
//
// Uretilenler:
//   common/icon-only.png        1024  beyaz zemin, alfasiz (iOS + Android eski ikon)
//   common/splash.png           2732  beyaz zemin, logo + yazi
//   common/splash-dark.png      2732  koyu zemin, beyaz kart icinde logo + acik yazi
//   android/icon-foreground.png 1024  seffaf, logo 66dp guvenli alanda (adaptive)
//   android/icon-background.png 1024  duz beyaz (adaptive)
//   android/splash-icon.png     1152  seffaf, Android 12+ acilis ikonu (daire maske icinde)
//   ios/launch-logo.png          360  seffaf, site yuklenirken gosterilen kaplama logosu
//   android/bildirim-ikonu.png    96  seffaf zeminde beyaz logo silueti (bildirim cubugu ikonu;
//                                     Android renkli ikonu beyaz kareye cevirir, yalniz alfa kullanilir)

const fs = require('fs');
const path = require('path');

let sharp;
try {
  sharp = require('sharp');
} catch {
  console.error('[HATA] sharp yuklu degil. Once: npm ci (sharp, @capacitor/assets ile gelir)');
  process.exit(1);
}

const ROOT = path.resolve(__dirname, '..');
const RES = path.join(ROOT, 'resources');
const MARKA = path.join(RES, 'common', 'marka');

// Koyu splash zemini: app.config.json > theme.darkBackgroundColor (scripts/assets.js de ayni rengi kullanir).
const KOYU_ZEMIN = (() => {
  try {
    return JSON.parse(fs.readFileSync(path.join(__dirname, '..', 'app.config.json'), 'utf-8')).theme?.darkBackgroundColor || '#0f172a';
  } catch {
    return '#0f172a';
  }
})();
const BEYAZ = '#ffffff';

async function kirp(dosya, { alfaEsik = 0 } = {}) {
  const { data, info } = await sharp(dosya).ensureAlpha().raw().toBuffer({ resolveWithObject: true });
  // Neredeyse saydam gurultuyu (yapay zeka ciktilarindaki serpinti) temizle
  if (alfaEsik) for (let i = 3; i < data.length; i += 4) if (data[i] < alfaEsik) data[i] = 0;
  return sharp(data, { raw: info }).trim({ threshold: 1 }).png().toBuffer();
}

// Gorseli w x h kutusuna sigdir (orani koru)
const sigdir = (buf, w, h) => sharp(buf).resize(w, h, { fit: 'inside' }).png().toBuffer();

async function boyut(buf) {
  const m = await sharp(buf).metadata();
  return { w: m.width, h: m.height };
}

function tuval(w, h, renk) {
  return sharp({ create: { width: w, height: h, channels: 4, background: renk || { r: 0, g: 0, b: 0, alpha: 0 } } });
}

async function ortala(kenar, katman, renk) {
  const { w, h } = await boyut(katman);
  return tuval(kenar, kenar, renk)
    .composite([{ input: katman, left: Math.round((kenar - w) / 2), top: Math.round((kenar - h) / 2) }])
    .png();
}

// Koyu yesil pikselleri beyaza cevir (koyu zeminde okunurluk icin), acik yesil kalir
async function koyuyuAc(buf) {
  const { data, info } = await sharp(buf).raw().toBuffer({ resolveWithObject: true });
  for (let i = 0; i < data.length; i += 4) {
    const [r, g, b] = [data[i], data[i + 1], data[i + 2]];
    if (g < 120 && r < 60 && b < 90) data[i] = data[i + 1] = data[i + 2] = 255;
  }
  return sharp(data, { raw: info }).png().toBuffer();
}

// Bildirim cubugu ikonu: renkleri at, alfayi koru (beyaz siluet). Parcalar arasindaki
// saydam bosluklar siluette de kalir; logo 24dp'lik ikonun 20dp'sine sigar.
async function siluet(buf) {
  const { data, info } = await sharp(buf).ensureAlpha().raw().toBuffer({ resolveWithObject: true });
  for (let i = 0; i < data.length; i += 4) {
    data[i] = data[i + 1] = data[i + 2] = 255;
    if (data[i + 3] < 100) data[i + 3] = 0; // kenar yumusatmasindan kalan gri hale
  }
  return sharp(data, { raw: info }).png().toBuffer();
}

async function splash(logo, yazi, koyu) {
  const K = 2732;
  // iPhone dikeyde 2732'lik karenin ortadaki ~1260 px'i gorunur; blok ~900 px'te kalir.
  const logoBuf = await sigdir(logo, 620, 620);
  const yaziBuf = await sigdir(koyu ? await koyuyuAc(yazi) : yazi, 900, 400);
  const lb = await boyut(logoBuf);
  const yb = await boyut(yaziBuf);
  const bosluk = 70;
  const katmanlar = [];
  let ust;
  if (koyu) {
    const kart = 820;
    const kartSvg = Buffer.from(`<svg width="${kart}" height="${kart}"><rect width="${kart}" height="${kart}" rx="${kart * 0.22}" fill="#fff"/></svg>`);
    const blokH = kart + bosluk + yb.h;
    ust = Math.round((K - blokH) / 2);
    katmanlar.push({ input: kartSvg, left: Math.round((K - kart) / 2), top: ust });
    katmanlar.push({ input: logoBuf, left: Math.round((K - lb.w) / 2), top: ust + Math.round((kart - lb.h) / 2) });
    katmanlar.push({ input: yaziBuf, left: Math.round((K - yb.w) / 2), top: ust + kart + bosluk });
  } else {
    const blokH = lb.h + bosluk + yb.h;
    ust = Math.round((K - blokH) / 2);
    katmanlar.push({ input: logoBuf, left: Math.round((K - lb.w) / 2), top: ust });
    katmanlar.push({ input: yaziBuf, left: Math.round((K - yb.w) / 2), top: ust + lb.h + bosluk });
  }
  return tuval(K, K, koyu ? KOYU_ZEMIN : BEYAZ).composite(katmanlar).flatten({ background: koyu ? KOYU_ZEMIN : BEYAZ }).png();
}

async function main() {
  const logoYol = path.join(MARKA, 'logo.png');
  const yaziYol = path.join(MARKA, 'logo-yazi.png');
  for (const f of [logoYol, yaziYol]) {
    if (!fs.existsSync(f)) {
      console.error(`[HATA] ${path.relative(ROOT, f)} bulunamadi`);
      process.exit(1);
    }
  }
  const logo = await kirp(logoYol);
  const yazi = await kirp(yaziYol, { alfaEsik: 40 });

  const cikti = [
    ['common/icon-only.png', async () => (await ortala(1024, await sigdir(logo, 760, 760), BEYAZ)).flatten({ background: BEYAZ }).removeAlpha()],
    // Adaptive ikon: 108dp tuvalde 72dp gorunur, 66dp guvenli -> 1024'te ~626 px; logo koseleri daire maskeye takilmasin diye 540
    ['android/icon-foreground.png', async () => ortala(1024, await sigdir(logo, 540, 540))],
    ['android/icon-background.png', async () => tuval(1024, 1024, BEYAZ).flatten({ background: BEYAZ }).removeAlpha().png()],
    // Android 12+: ikon zeminsiz 288dp, ortadaki 192dp (2/3) daire gorunur -> 1152'de 768 px cap
    ['android/splash-icon.png', async () => ortala(1152, await sigdir(logo, 600, 600))],
    // iOS: site yuklenirken MainViewController'daki native kaplamada 120pt logo (@3x = 360)
    ['ios/launch-logo.png', async () => ortala(360, await sigdir(logo, 360, 360))],
    ['android/bildirim-ikonu.png', async () => ortala(96, await siluet(await sigdir(logo, 80, 80)))],
    ['common/splash.png', async () => splash(logo, yazi, false)],
    ['common/splash-dark.png', async () => splash(logo, yazi, true)],
  ];

  for (const [hedef, uret] of cikti) {
    const yol = path.join(RES, hedef);
    fs.mkdirSync(path.dirname(yol), { recursive: true });
    const img = await uret();
    await img.png({ compressionLevel: 9, palette: false }).toFile(yol);
    const m = await sharp(yol).metadata();
    console.log(`  [OK] resources/${hedef}  ${m.width}x${m.height}  ${(fs.statSync(yol).size / 1024).toFixed(0)} KB`);
  }
  console.log('\nSonraki adim: npm run icons');
}

main().catch((e) => {
  console.error(e);
  process.exit(1);
});
