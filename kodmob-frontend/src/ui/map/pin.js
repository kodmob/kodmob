/**
 * Haritanın pin işaretçisi (kmMap): nokta nesnesi `_icon` (ikon setindeki ad, ör. `hospital`) verirse ya da katman
 * `icon` seçeneğiyle eklendiyse yuvarlak nokta yerine damla biçimli pin çizilir; rengi `_color`'dan (yoksa katmanın).
 * İşaret DOM ile kurulur (HTML dizesi yok: ad ve renk doğrulanır, CSP'nin satır içi stil yasağına takılmaz).
 */
import { iconHref } from '../icon.js';

const ICON = /^[a-z0-9-]{1,40}$/;
const COLOR = /^#[0-9a-f]{3,8}$/i;

/**
 * Noktanın pini: `{ icon, color }` ya da pin değilse `null`. Geçersiz ikon adı pini düşürür (nokta çizilir), geçersiz
 * renk katmanın rengine döner.
 *
 * @param {Record<string, unknown>|null|undefined} props nesnenin özellikleri
 * @param {{ icon?: string|null, color: string }} layer katmanın ikonu ve rengi
 */
export function pinSpec(props, { icon = null, color }) {
    const name = props?._icon ?? icon;
    if (typeof name !== 'string' || !ICON.test(name)) return null;
    const own = typeof props?._color === 'string' && COLOR.test(props._color) ? props._color : null;
    return { icon: name, color: own || color };
}

/** Pinin öğesi (Leaflet `divIcon`'un `html`'i). */
export function pinElement({ icon, color }) {
    const body = document.createElement('span');
    body.className = 'km-map-pin-body';
    body.style.setProperty('--pin', color);
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('class', 'icon km-map-pin-icon');
    svg.setAttribute('aria-hidden', 'true');
    const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
    use.setAttribute('href', iconHref(icon));
    svg.append(use);
    body.append(svg);
    return body;
}

/** Leaflet işaretçisi: ucu noktada (30 px gövde, 45° döndürülmüş damla). */
export function pinMarker(L, latlng, spec, title = '') {
    const icon = L.divIcon({ className: 'km-map-pin', html: pinElement(spec), iconSize: [30, 30], iconAnchor: [15, 36], popupAnchor: [0, -32], tooltipAnchor: [0, -30] });
    return L.marker(latlng, { icon, title: String(title ?? ''), riseOnHover: true });
}
