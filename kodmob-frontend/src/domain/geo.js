/**
 * Konum ve ölçüm yardımcıları (panel SDK'sında `geo`; modüller `import { geo } from 'kodmob'`). Tarayıcıda çalışır:
 * paylaşımlı hostingte sunucu yorulmaz, dosya sunucuya gitmeden okunur.
 *
 * - Okuma: `parse(text, name)` → `{ points: [{ name, e, n, z }], features: GeoJSON, kind }`; NCN / CSV / TXT (nokta adı,
 *   Y (sağa), X (yukarı), Z), GeoJSON, KML, GPX. Ölçüm dosyası projeksiyonlu (metre), KML / GPX / GeoJSON coğrafi (derece).
 * - Hesap: `distance` (düzlem, metre), `geodesicDistance` (WGS84 küre yaklaşımı), `area` (düzlem, Gauss alanı),
 *   `geodesicArea` (küresel, m²), `perimeter`; `formatArea` (m², dönüm, hektar).
 * - Koordinat sistemleri: `CRS` (WGS84, TUREF/ITRF96 3° TM 27…45, WGS84 UTM 35…38, ED50 UTM ve 3° TM), `transform(points,
 *   from, to)` (proj4, ilk kullanımda yüklenir), `defineCrs(key, label, proj4)` (projeye özgü; ör. TKGM'nin 7
 *   parametresi), `tmZone(lon)` (en yakın 3° dilim).
 *
 * ED50 dönüşümü genel parametrelerle yapılır (birkaç metre hassasiyet); kadastro işinde idarenin verdiği parametreyle
 * `defineCrs` kullanın. TUREF ile ITRF96 arasındaki fark bu ölçekte yok sayılır.
 */

// ------------------------------------------------------------ koordinat sistemleri
const TUREF = (lon) => `+proj=tmerc +lat_0=0 +lon_0=${lon} +k=1 +x_0=500000 +y_0=0 +ellps=GRS80 +towgs84=0,0,0,0,0,0,0 +units=m +no_defs`;
const ED50_TM = (lon) => `+proj=tmerc +lat_0=0 +lon_0=${lon} +k=1 +x_0=500000 +y_0=0 +ellps=intl +towgs84=-87,-98,-121,0,0,0,0 +units=m +no_defs`;
const ED50_UTM = (zone) => `+proj=utm +zone=${zone} +ellps=intl +towgs84=-87,-98,-121,0,0,0,0 +units=m +no_defs`;
const WGS_UTM = (zone) => `+proj=utm +zone=${zone} +datum=WGS84 +units=m +no_defs`;

export const CRS = {
    wgs84: { label: 'WGS84 (enlem, boylam)', proj: '+proj=longlat +datum=WGS84 +no_defs', geographic: true },
};
for (const lon of [27, 30, 33, 36, 39, 42, 45]) CRS[`tm${lon}`] = { label: `TUREF / ITRF96 TM${lon} (3°)`, proj: TUREF(lon) };
for (const zone of [35, 36, 37, 38]) CRS[`utm${zone}`] = { label: `WGS84 UTM ${zone}N (6°)`, proj: WGS_UTM(zone) };
for (const zone of [35, 36, 37, 38]) CRS[`ed50utm${zone}`] = { label: `ED50 UTM ${zone}N (6°, yaklaşık)`, proj: ED50_UTM(zone) };
for (const lon of [27, 30, 33, 36, 39, 42, 45]) CRS[`ed50tm${lon}`] = { label: `ED50 TM${lon} (3°, yaklaşık)`, proj: ED50_TM(lon) };

/** Projeye özgü koordinat sistemi (ör. idarenin dönüşüm parametreleriyle ED50). */
export function defineCrs(key, label, proj) {
    if (!/^[a-z0-9_-]{2,40}$/.test(key) || typeof proj !== 'string' || !proj.startsWith('+proj=')) throw new Error('Geçersiz koordinat sistemi tanımı.');
    CRS[key] = { label, proj, geographic: /\+proj=longlat/.test(proj) };
}

export const crsOptions = () => Object.entries(CRS).map(([value, c]) => ({ value, label: c.label }));

/** Boylama en yakın 3° TM dilimi (Türkiye: 27…45). */
export function tmZone(lon) {
    const cm = Math.round(Number(lon) / 3) * 3;
    return `tm${Math.min(45, Math.max(27, cm))}`;
}

let proj4Loader = null;
async function proj4() {
    proj4Loader ??= import('proj4').then((m) => m.default || m);
    return proj4Loader;
}

/**
 * Noktaları dönüştürür. Nokta `{ e, n }` (projeksiyonlu: doğu / kuzey, metre) ya da coğrafi CRS'de `{ e: boylam, n: enlem }`.
 * @returns {Promise<Array>} aynı noktalar, `e`, `n` yeni sistemde
 */
export async function transform(points, from, to) {
    if (!CRS[from] || !CRS[to]) throw new Error('Bilinmeyen koordinat sistemi.');
    if (from === to) return points.map((p) => ({ ...p }));
    const p4 = await proj4();
    const conv = p4(CRS[from].proj, CRS[to].proj);
    return points.map((p) => {
        const [e, n] = conv.forward([Number(p.e), Number(p.n)]);
        return { ...p, e, n };
    });
}

/** Coğrafiye (WGS84): harita için `{ lat, lng }`. */
export async function toLatLng(points, from) {
    return (await transform(points, from, 'wgs84')).map((p) => ({ ...p, lat: p.n, lng: p.e }));
}

// ------------------------------------------------------------ hesap
export const distance = (a, b) => Math.hypot(Number(b.e) - Number(a.e), Number(b.n) - Number(a.n));

const R = 6371008.8;
const rad = (d) => (Number(d) * Math.PI) / 180;

/** İki coğrafi nokta arası (metre; küre yaklaşımı, ölçüm işi için projeksiyonlu `distance` kullanın). */
export function geodesicDistance(a, b) {
    const dLat = rad(b.lat - a.lat);
    const dLng = rad(b.lng - a.lng);
    const h = Math.sin(dLat / 2) ** 2 + Math.cos(rad(a.lat)) * Math.cos(rad(b.lat)) * Math.sin(dLng / 2) ** 2;
    return 2 * R * Math.asin(Math.min(1, Math.sqrt(h)));
}

/** Düzlem alanı (Gauss / ayakkabı bağı; projeksiyonlu noktalar, m²; yön önemsiz). */
export function area(points) {
    let sum = 0;
    for (let i = 0; i < points.length; i++) {
        const a = points[i];
        const b = points[(i + 1) % points.length];
        sum += Number(a.e) * Number(b.n) - Number(b.e) * Number(a.n);
    }
    return Math.abs(sum) / 2;
}

/** Küresel alan (coğrafi noktalar, m²): küçük ve orta parsellerde metrekarenin altında hata. */
export function geodesicArea(latlngs) {
    if (latlngs.length < 3) return 0;
    let sum = 0;
    for (let i = 0; i < latlngs.length; i++) {
        const a = latlngs[i];
        const b = latlngs[(i + 1) % latlngs.length];
        sum += rad(b.lng - a.lng) * (2 + Math.sin(rad(a.lat)) + Math.sin(rad(b.lat)));
    }
    return Math.abs((sum * R * R) / 2);
}

export function perimeter(points, closed = true) {
    let sum = 0;
    for (let i = 1; i < points.length; i++) sum += distance(points[i - 1], points[i]);
    return closed && points.length > 2 ? sum + distance(points.at(-1), points[0]) : sum;
}

const nf = (digits) => new Intl.NumberFormat('tr-TR', { maximumFractionDigits: digits, minimumFractionDigits: digits });

export function formatLength(m) {
    return m >= 1000 ? `${nf(3).format(m / 1000)} km` : `${nf(2).format(m)} m`;
}

/** Alan: m², dönüm (1.000 m²), hektar (10.000 m²). */
export function formatArea(m2) {
    return `${nf(2).format(m2)} m² · ${nf(3).format(m2 / 1000)} dönüm · ${nf(4).format(m2 / 10000)} ha`;
}

// ------------------------------------------------------------ okuma
const num = (s) => {
    const t = String(s ?? '').trim().replace(/\s/g, '');
    // 1.234,56 ya da 1234,56 → 1234.56; 1234.56 olduğu gibi.
    const v = /,\d+$/.test(t) && !/\.\d+,/.test(t) ? t.replace(/\./g, '').replace(',', '.') : t.replace(/,/g, '');
    return v !== '' && Number.isFinite(Number(v)) ? Number(v) : null;
};

const HEAD = {
    name: /^(ad|adi|adı|no|nokta|name|id|point|pt)$/i,
    e: /^(y|e|easting|sağa|saga|east|lon|lng|long|boylam|x_east)$/i,
    n: /^(x|n|northing|yukarı|yukari|north|lat|enlem|y_north)$/i,
    z: /^(z|h|kot|yükseklik|yukseklik|elev|elevation|alt)$/i,
};

/**
 * Ölçüm noktaları (NCN, CSV, TXT): satır başına ad + 2–3 sayı. Başlık satırı varsa sütunlar ondan (Y/E/boylam doğu,
 * X/N/enlem kuzey); yoksa Türkiye alışkanlığı: ad, Y (sağa), X (yukarı), Z. Değerler yer değiştirmişse (kuzey 1.000.000'dan
 * büyük, doğu küçük olmalı) düzeltilir.
 */
export function parsePoints(text) {
    const lines = String(text).replace(/^\uFEFF/, '').split(/\r?\n/).map((l) => l.trim()).filter((l) => l && !l.startsWith('#'));
    if (!lines.length) return [];
    // Ayırıcı: noktalı virgül, sekme, boşluk (en az üç alan), yoksa virgül ("ad,y,x,z"). Ondalık virgül boşluklu satırda kalır.
    const split = (l) => {
        if (l.includes(';')) return l.split(';').map((c) => c.trim());
        if (l.includes('\t')) return l.split('\t').map((c) => c.trim());
        const ws = l.split(/\s+/);
        return ws.length >= 3 ? ws : l.split(',').map((c) => c.trim());
    };
    let cols = null;
    const first = split(lines[0]);
    if (first.some((c) => HEAD.e.test(c)) && first.some((c) => HEAD.n.test(c))) {
        cols = Object.fromEntries(Object.entries(HEAD).map(([k, re]) => [k, first.findIndex((c) => re.test(c))]));
        lines.shift();
    }
    const out = [];
    lines.forEach((line, i) => {
        const c = split(line);
        let p;
        if (cols) {
            p = { name: cols.name >= 0 ? c[cols.name] : String(i + 1), e: num(c[cols.e]), n: num(c[cols.n]), z: cols.z >= 0 ? num(c[cols.z]) : null };
        } else {
            const nums = c.map(num);
            const nameFirst = nums[0] === null || (c.length >= 3 && nums.filter((v) => v !== null).length >= 3);
            const vals = nameFirst ? nums.slice(1) : nums;
            p = { name: nameFirst ? c[0] : String(i + 1), e: vals[0], n: vals[1], z: vals[2] ?? null };
        }
        if (p.e === null || p.n === null || p.e === undefined || p.n === undefined) return;
        // Projeksiyonlu Türkiye verisinde kuzey (X) ~4.000.000, doğu (Y) ~500.000: yer değişmişse düzelt.
        if (Math.abs(p.e) > 1e6 && Math.abs(p.n) < 1e6) [p.e, p.n] = [p.n, p.e];
        out.push(p);
    });
    return out;
}

/** KML: Placemark'ların Point / LineString / Polygon geometrisi (coğrafi). */
export function parseKml(text) {
    const doc = new DOMParser().parseFromString(text, 'application/xml');
    const coords = (el) => String(el?.textContent || '').trim().split(/\s+/).filter(Boolean).map((t) => t.split(',').map(Number).slice(0, 2));
    const features = [];
    for (const pm of doc.getElementsByTagName('Placemark')) {
        const name = pm.getElementsByTagName('name')[0]?.textContent?.trim() || '';
        const point = pm.getElementsByTagName('Point')[0];
        const line = pm.getElementsByTagName('LineString')[0];
        const poly = pm.getElementsByTagName('Polygon')[0];
        let geometry = null;
        if (point) geometry = { type: 'Point', coordinates: coords(point.getElementsByTagName('coordinates')[0])[0] };
        else if (line) geometry = { type: 'LineString', coordinates: coords(line.getElementsByTagName('coordinates')[0]) };
        else if (poly) geometry = { type: 'Polygon', coordinates: [...poly.getElementsByTagName('LinearRing')].map((r) => coords(r.getElementsByTagName('coordinates')[0])) };
        if (geometry) features.push({ type: 'Feature', properties: { name }, geometry });
    }
    return { type: 'FeatureCollection', features };
}

/** GPX: noktalar (wpt) ve izler (trk / rte). */
export function parseGpx(text) {
    const doc = new DOMParser().parseFromString(text, 'application/xml');
    const ll = (el) => [Number(el.getAttribute('lon')), Number(el.getAttribute('lat'))];
    const features = [...doc.getElementsByTagName('wpt')].map((w) => ({ type: 'Feature', properties: { name: w.getElementsByTagName('name')[0]?.textContent || '' }, geometry: { type: 'Point', coordinates: ll(w) } }));
    for (const tag of ['trkseg', 'rte']) {
        for (const seg of doc.getElementsByTagName(tag)) {
            const pts = [...seg.getElementsByTagName(tag === 'rte' ? 'rtept' : 'trkpt')].map(ll);
            if (pts.length > 1) features.push({ type: 'Feature', properties: {}, geometry: { type: 'LineString', coordinates: pts } });
        }
    }
    return { type: 'FeatureCollection', features };
}

/** Noktalar → GeoJSON (coğrafi `lat`, `lng` gerekir). */
export function pointsToGeoJSON(points) {
    return { type: 'FeatureCollection', features: points.map((p) => ({ type: 'Feature', properties: { name: p.name, z: p.z }, geometry: { type: 'Point', coordinates: [p.lng, p.lat] } })) };
}

/**
 * Dosyayı türüne göre okur. `kind`: 'points' (projeksiyonlu ölçüm noktaları; CRS seçilerek haritaya), 'geo' (coğrafi).
 * @returns {{ kind: 'points' | 'geo', points?: Array, features?: object }}
 */
export function parse(text, name = '') {
    const ext = String(name).split('.').pop().toLowerCase();
    const trimmed = String(text).trim();
    if (ext === 'kml' || trimmed.startsWith('<?xml') && trimmed.includes('<kml')) return { kind: 'geo', features: parseKml(text) };
    if (ext === 'gpx' || trimmed.includes('<gpx')) return { kind: 'geo', features: parseGpx(text) };
    if (ext === 'geojson' || (ext === 'json' && trimmed.startsWith('{'))) {
        const json = JSON.parse(trimmed);
        return { kind: 'geo', features: json.type === 'FeatureCollection' ? json : { type: 'FeatureCollection', features: json.type === 'Feature' ? [json] : [{ type: 'Feature', properties: {}, geometry: json }] } };
    }
    const points = parsePoints(text);
    // Derece aralığındaki noktalar coğrafi sayılır (CSV'de enlem / boylam).
    const geographic = points.length > 0 && points.every((p) => Math.abs(p.e) <= 180 && Math.abs(p.n) <= 90);
    return { kind: geographic ? 'geo' : 'points', points, features: geographic ? pointsToGeoJSON(points.map((p) => ({ ...p, lat: p.n, lng: p.e }))) : null };
}

/** Noktaları dışa ver: NCN (ad Y X Z) ya da CSV (başlıklı, noktalı virgül). */
export function exportPoints(points, format = 'ncn', digits = 3) {
    const f = (v) => (v === null || v === undefined || v === '' ? '' : Number(v).toFixed(digits));
    if (format === 'csv') return ['ad;y;x;z', ...points.map((p) => [p.name, f(p.e), f(p.n), f(p.z)].join(';'))].join('\r\n');
    return points.map((p) => [p.name, f(p.e), f(p.n), f(p.z)].join(' ').trim()).join('\r\n');
}

export const geo = { CRS, defineCrs, crsOptions, tmZone, transform, toLatLng, distance, geodesicDistance, area, geodesicArea, perimeter, formatLength, formatArea, parse, parsePoints, parseKml, parseGpx, pointsToGeoJSON, exportPoints };
