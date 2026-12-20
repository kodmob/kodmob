/**
 * Haritanın altlık ayarı (panelin kmMap'i ve site SDK'sının map'i ortak): altlık adresleri, atıf, merkez Harita
 * paketinin herkese açık ucundan (`GET /api/v1/maps/config`; CSP izni de paketten). Bir kez iner; hata olursa bir
 * sonraki çağrı yeniden dener. Paket kurulu değilse söz `message` ile hata verir.
 */
let loader = null;

export function mapConfig(message = 'maps/config') {
    loader ??= fetch('/api/v1/maps/config', { headers: { Accept: 'application/json' } })
        .then((r) => (r.ok ? r.json() : Promise.reject(new Error(message))))
        .catch((error) => {
            loader = null;
            throw error;
        });
    return loader;
}
