/**
 * Site SDK'sının haritası (1.6): `await map(el, { center, zoom, points })`. Leaflet, stili ve altlık ayarı ilk çağrıda
 * iner (sitenin açılışına yük bindirmez). Altlık adresi ve CSP izni Harita paketinden (ui/map/config.js; panelin
 * kmMap'iyle aynı); paket kurulu değilse söz hatayla döner, blok haritasız kalır.
 *
 *   const harita = await map(el, { center: [37.87, 32.48], zoom: 12, points: [
 *     { lat, lng, title: 'Ad', text: 'Adres', url: 'tel:…', link: 'Ara', icon: 'hospital', color: '#E34948' },
 *   ] });
 *   harita.setPoints([…]); harita.fit(); harita.destroy();
 *
 * Nokta `icon` verirse ikon setinden damla pin (pin.js), yoksa yuvarlak nokta. Açılır penceredeki metin DOM ile kurulur
 * (HTML dizesi yok); bağlantı yalnızca http(s), tel: ve mailto:. Geçersiz koordinatlı nokta düşer.
 */
import { mapConfig } from '../ui/map/config.js';
import { pinMarker, pinSpec } from '../ui/map/pin.js';

const COLOR = /^#[0-9a-f]{3,8}$/i;
const LINK = /^(https?:\/\/|tel:|mailto:|\/)/i;
const DEFAULT_COLOR = '#2a78d6';

/** Geçerli noktalar (sayı koordinat, aralıkta); metinler dizeye, renk ve bağlantı doğrulanır. */
export function cleanPoints(points) {
    const out = [];
    for (const p of Array.isArray(points) ? points : []) {
        const lat = Number(p?.lat);
        const lng = Number(p?.lng);
        if (!Number.isFinite(lat) || !Number.isFinite(lng) || Math.abs(lat) > 90 || Math.abs(lng) > 180) continue;
        if (p?.lat === null || p?.lng === null || p?.lat === '' || p?.lng === '') continue;
        const url = typeof p.url === 'string' && LINK.test(p.url) ? p.url : '';
        out.push({
            lat, lng,
            title: String(p.title ?? ''),
            text: String(p.text ?? ''),
            url,
            link: url ? String(p.link ?? '') || url : '',
            icon: typeof p.icon === 'string' ? p.icon : null,
            color: typeof p.color === 'string' && COLOR.test(p.color) ? p.color : DEFAULT_COLOR,
        });
    }
    return out;
}

let leafletLoader = null;
function leaflet() {
    leafletLoader ??= Promise.all([import('leaflet'), import('leaflet/dist/leaflet.css'), import('./site-map.css')]).then(([m]) => m.default || m);
    return leafletLoader;
}

function popup(point) {
    const box = document.createElement('div');
    box.className = 'km-site-map-popup';
    if (point.title) {
        const title = document.createElement('strong');
        title.textContent = point.title;
        box.append(title);
    }
    if (point.text) {
        const text = document.createElement('p');
        text.textContent = point.text;
        box.append(text);
    }
    if (point.url) {
        const a = document.createElement('a');
        a.href = point.url;
        a.textContent = point.link;
        if (/^https?:/i.test(point.url)) {
            a.target = '_blank';
            a.rel = 'noopener';
        }
        box.append(a);
    }
    return box;
}

/** Haritayı `el`'e kurar; `{ setPoints, fit, destroy }`. */
export async function mountMap(el, { center = null, zoom = null, points = [] } = {}) {
    if (!(el instanceof HTMLElement)) throw new TypeError('map(öğe, seçenekler)');
    const [L, cfg] = await Promise.all([leaflet(), mapConfig()]);
    el.classList.add('km-site-map');
    const map = L.map(el, { zoomControl: true, attributionControl: true, scrollWheelZoom: false })
        .setView(center || cfg.center || [39, 35], zoom ?? cfg.zoom ?? 6);
    const base = (cfg.bases || [])[0];
    if (base) L.tileLayer(base.url, { maxZoom: base.max_zoom || 19, attribution: base.attribution || '' }).addTo(map);
    const group = L.featureGroup().addTo(map);
    const observer = new ResizeObserver(() => map.invalidateSize());
    observer.observe(el);

    const api = {
        setPoints(list) {
            group.clearLayers();
            for (const p of cleanPoints(list)) {
                const spec = pinSpec({ _icon: p.icon, _color: p.color }, { color: p.color });
                const marker = spec
                    ? pinMarker(L, [p.lat, p.lng], spec, p.title)
                    : L.circleMarker([p.lat, p.lng], { radius: 7, color: '#fff', weight: 2, fillColor: p.color, fillOpacity: 1 });
                if (p.title || p.text || p.url) marker.bindPopup(popup(p));
                marker.addTo(group);
            }
            return api;
        },
        fit() {
            const bounds = group.getBounds();
            if (bounds.isValid()) map.fitBounds(bounds, { padding: [32, 32], maxZoom: 15 });
            return api;
        },
        destroy() {
            observer.disconnect();
            map.remove();
        },
    };
    api.setPoints(points);
    if (!center && points.length) api.fit();
    return api;
}
