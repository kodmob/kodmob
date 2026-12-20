/**
 * Harita (kmMap): Leaflet, ilk açılışta yüklenir (panelin açılışına yük bindirmez). Altlık adresleri ve CSP izni
 * Harita modülünden (`GET /api/v1/maps/config`; kodmob-core modules/maps). Modül sayfasında
 * `<div x-data="kmMap({ … })"><div x-ref="map" class="km-map"></div></div>`.
 *
 *   kmMap({
 *     center: [39, 35], zoom: 6,
 *     pick: true,                      // tıklayınca `map-pick` olayı { lat, lng }
 *     onReady: (api) => …,             // harita hazır: api bu bileşen (sayfa yöntemleri çağırır)
 *     onPick: ({ lat, lng }) => …, onMeasure: ({ kind, value, points }) => …,
 *   })
 *
 * Yöntemler (Alpine kapsamında): `addGeoJSON(fc, { name, color, fit, radius, icon })` → katman anahtarı (nesnenin
 * özelliğinde `_color` kendi rengi, `_icon` ikon setinden pin işaretçisi, ör. `hospital` (1.5; katmanın `icon`'u
 * hepsine), `_url` panel içi "Aç" bağlantısı; `_` ile başlayanlar tabloda görünmez), `removeLayer(key)`,
 * `fit(key?)`, `marker(lat, lng, label)`, `measure('line' | 'area' | null)` (ölçüm: `map-measure` olayı { kind, value,
 * points }), `setBase(key)`. Katmanlar `layers` listesinde (görünür / gizli). Metinler kaçışlı (açılır pencere XSS'siz).
 */
import { geodesicArea, geodesicDistance, formatArea, formatLength } from '../../domain/geo.js';
import { t } from '../../shell/i18n.js';
import { pinMarker, pinSpec } from './pin.js';
import { mapConfig } from './config.js';

let leafletLoader = null;
async function leaflet() {
    leafletLoader ??= Promise.all([import('leaflet'), import('leaflet/dist/leaflet.css')]).then(([m]) => m.default || m);
    return leafletLoader;
}

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

/** Katman renkleri: grafik paletinin sırası (kimlik; ilk 3 yan yana ayırt edilir). */
const COLORS = ['#2a78d6', '#eb6834', '#1baf7a', '#eda100', '#e87ba4', '#008300', '#6250d6', '#e34948'];

export function kmMap(options = {}) {
    // Leaflet nesneleri Alpine'ın reaktif vekiline girmesin (yavaşlar, bozulur): kapanışta tutulur.
    let L = null;
    let map = null;
    const handles = new Map();
    let measureLayer = null;
    let measureHandler = null;
    let bases = {};
    let current = null;

    return {
        ready: false,
        error: '',
        layers: [],
        baseKeys: [],
        base: '',
        measuring: null,
        measureText: '',
        cursor: null,

        async init() {
            try {
                const [lib, cfg] = await Promise.all([leaflet(), mapConfig(t('map.settingsError'))]);
                L = lib;
                const el = this.$refs.map || this.$el;
                map = L.map(el, { zoomControl: true, attributionControl: true }).setView(options.center || cfg.center || [39, 35], options.zoom ?? cfg.zoom ?? 6);
                bases = {};
                for (const b of cfg.bases || []) {
                    bases[b.key] = { label: b.label, layer: L.tileLayer(b.url, { maxZoom: b.max_zoom || 19, attribution: b.attribution || '' }) };
                }
                this.baseKeys = Object.entries(bases).map(([key, b]) => ({ key, label: b.label }));
                this.setBase(this.baseKeys[0]?.key);
                map.on('mousemove', (e) => {
                    this.cursor = { lat: e.latlng.lat, lng: e.latlng.lng };
                });
                map.on('click', (e) => {
                    if (this.measuring) return;
                    if (!options.pick) return;
                    const at = { lat: e.latlng.lat, lng: e.latlng.lng };
                    options.onPick?.(at);
                    this.$dispatch('map-pick', at);
                });
                this.ready = true;
                options.onReady?.(this);
                this.$dispatch('map-ready');
                // Konteynerin boyutu sonradan değişirse (çekmece, sekme) harita yeniden ölçer.
                this.observer = new ResizeObserver(() => map?.invalidateSize());
                this.observer.observe(el);
            } catch (error) {
                this.error = error.message || String(error);
            }
        },

        destroy() {
            this.observer?.disconnect();
            map?.remove();
            map = null;
            handles.clear();
        },

        setBase(key) {
            if (!map || !bases[key]) return;
            if (current) map.removeLayer(current);
            current = bases[key].layer.addTo(map);
            this.base = key;
        },

        /** GeoJSON katmanı ekler (coğrafi). @returns {string} katman anahtarı */
        addGeoJSON(fc, { name = t('map.layer'), color = null, fit = true, labels = true, radius = null, icon = null } = {}) {
            if (!map) return '';
            const tone = (f) => (/^#[0-9a-f]{3,8}$/i.test(f?.properties?._color || '') ? f.properties._color : null);
            const pointStyle = (f) => ({ radius: radius ?? 5, color: '#fff', weight: 2, fillColor: tone(f) || stroke, fillOpacity: 1 });
            const key = `k${Date.now().toString(36)}${Math.random().toString(36).slice(2, 5)}`;
            const stroke = color || COLORS[this.layers.length % COLORS.length];
            const layer = L.geoJSON(fc, {
                // Leaflet `style`'ı noktaya (circleMarker) da uygular: nokta kendi stilini korur (dolu, beyaz kenar).
                style: (f) => (/Point$/.test(f?.geometry?.type || '') ? pointStyle(f) : { color: tone(f) || stroke, weight: 2, fillOpacity: 0.12 }),
                // `_icon` (ya da katmanın `icon`'u) pin işaretçisi; yoksa yuvarlak nokta.
                pointToLayer: (f, latlng) => {
                    const pin = pinSpec(f.properties, { icon, color: stroke });
                    return pin ? pinMarker(L, latlng, pin, f.properties?.name ?? f.properties?.ad ?? '') : L.circleMarker(latlng, pointStyle(f));
                },
                onEachFeature: (f, l) => {
                    const p = f.properties || {};
                    const title = p.name ?? p.ad ?? p.no ?? '';
                    if (labels && title !== '' && f.geometry?.type === 'Point') l.bindTooltip(esc(title), { permanent: false, direction: 'top' });
                    // `_` ile başlayan özellikler gösterilmez: `_color` (nesnenin rengi), `_url` (panel içi bağlantı, "Aç").
                    const rows = Object.entries(p).filter(([k, v]) => !k.startsWith('_') && v !== null && v !== '' && typeof v !== 'object').slice(0, 12)
                        .map(([k, v]) => `<tr><th>${esc(k)}</th><td>${esc(v)}</td></tr>`).join('');
                    const link = typeof p._url === 'string' && p._url.startsWith('/') && !p._url.startsWith('//') ? `<a class="km-map-link" href="${esc(p._url)}">${esc(p._link || t('ui.open'))}</a>` : '';
                    if (rows || link) l.bindPopup(`${rows ? `<table class="km-map-props">${rows}</table>` : ''}${link}`);
                },
            }).addTo(map);
            handles.set(key, layer);
            const count = (fc.features || []).length;
            this.layers.push({ key, name, color: stroke, icon: pinSpec(null, { icon, color: stroke })?.icon ?? null, visible: true, count });
            if (fit) this.fit(key);
            return key;
        },

        toggle(key) {
            const layer = handles.get(key);
            const item = this.layers.find((l) => l.key === key);
            if (!layer || !item) return;
            item.visible = !item.visible;
            if (item.visible) layer.addTo(map);
            else map.removeLayer(layer);
        },

        removeLayer(key) {
            const layer = handles.get(key);
            if (layer) map.removeLayer(layer);
            handles.delete(key);
            this.layers = this.layers.filter((l) => l.key !== key);
        },

        fit(key = null) {
            if (!map) return;
            const group = key ? handles.get(key) : L.featureGroup([...handles.values()]);
            const bounds = group?.getBounds?.();
            if (bounds?.isValid()) map.fitBounds(bounds.pad(0.15), { maxZoom: 18 });
        },

        marker(lat, lng, label = '') {
            if (!map) return '';
            return this.addGeoJSON({ type: 'FeatureCollection', features: [{ type: 'Feature', properties: { name: label }, geometry: { type: 'Point', coordinates: [lng, lat] } }] }, { name: label || t('map.point'), fit: false });
        },

        flyTo(lat, lng, zoom = 17) {
            map?.flyTo([lat, lng], zoom);
        },

        /** Ölçüm: tıklanan noktalarla uzunluk ya da alan (geodezik); çift tık ya da tekrar düğme bitirir. */
        measure(kind) {
            if (!map) return;
            if (measureHandler) {
                map.off('click', measureHandler);
                map.doubleClickZoom.enable();
            }
            if (measureLayer) map.removeLayer(measureLayer);
            measureLayer = null;
            measureHandler = null;
            this.measureText = '';
            if (!kind || this.measuring === kind) {
                this.measuring = null;
                map.getContainer().classList.remove('is-measuring');
                return;
            }
            this.measuring = kind;
            // Ölçerken katmanların nesneleri (parsel, nokta) tıklamayı haritaya geçirir: üstlerinde de nokta konur.
            map.getContainer().classList.add('is-measuring');
            const pts = [];
            measureLayer = L.layerGroup().addTo(map);
            map.doubleClickZoom.disable();
            measureHandler = (e) => {
                pts.push({ lat: e.latlng.lat, lng: e.latlng.lng });
                measureLayer.clearLayers();
                const ll = pts.map((p) => [p.lat, p.lng]);
                if (kind === 'area' && pts.length > 2) L.polygon(ll, { color: '#e34948', weight: 2, fillOpacity: 0.15 }).addTo(measureLayer);
                else if (pts.length > 1) L.polyline(ll, { color: '#e34948', weight: 2 }).addTo(measureLayer);
                for (const p of ll) L.circleMarker(p, { radius: 4, color: '#fff', weight: 2, fillColor: '#e34948', fillOpacity: 1 }).addTo(measureLayer);
                let value = 0;
                if (kind === 'line') {
                    for (let i = 1; i < pts.length; i++) value += geodesicDistance(pts[i - 1], pts[i]);
                    this.measureText = formatLength(value);
                } else {
                    value = geodesicArea(pts);
                    this.measureText = pts.length > 2 ? formatArea(value) : t('map.minPoints');
                }
                options.onMeasure?.({ kind, value, text: this.measureText, points: [...pts] });
                this.$dispatch('map-measure', { kind, value, points: [...pts] });
            };
            map.on('click', measureHandler);
        },
    };
}
