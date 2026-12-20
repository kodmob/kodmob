/**
 * Adres seçici (1.7; sunucu Modules\Addresses): il › ilçe › mahalle › cadde / sokak (+ bina no). Panelde ve app'te
 * paketin SDK'sında (`import { address } from 'kodmob'`), sitede `/sdk/site.js`'in `address`'i. Yalnızca herkese açık
 * listeleri okur (`GET /api/v1/addresses/…`; tarayıcı önbelleğe alır, burada da sayfa boyunca saklanır).
 *
 *     const secici = address.mount(öğe, {
 *         value: { province: 34, district: 1103, neighborhood: 'Maden', street: '', number: '' },
 *         levels: 'street',            // ne kadar insin: province | district | neighborhood | street
 *         fixed: ['province', 'district'], // değiştirilemeyen düzeyler (ör. odanın ilçesi)
 *         number: true,                // bina no kutusu
 *         onChange: (v) => …,          // { province, district, neighborhood, street, number, provinceName, districtName, text }
 *     });
 *     secici.value; secici.set({...}); secici.destroy();
 *
 * İl ve ilçe açılır liste; mahalle ve sokak önerili metin (listede olmayan yazılabilir). İlçe seçilince mahalle
 * **Merkez**, mahalle seçilince sokak **Merkez Caddesi** gelir (sunucunun `default`'u). Öğeye `km-address-change`
 * olayı da gider (`detail` değer). İşaretleme panelin ve sitenin form sınıflarıyla (`input`, `field-label`).
 *
 * Şablonda (panel ve app; Alpine): `<div x-data="kmAddress({ value: { district: form.ilce }, levels: 'street',
 * onChange: (v) => Object.assign(form, …) })"></div>`: değer açılışta bir kez okunur, öğe kalkınca seçici kapanır.
 */
import './address.css';
import { clean, formatAddress } from './format.js';

export { formatAddress };

const API = '/api/v1/addresses';
const LEVELS = ['province', 'district', 'neighborhood', 'street'];
const cache = new Map();
const items = (path) => get(path).then((body) => body.items);

const WORDS = {
    tr: { province: 'İl', district: 'İlçe', neighborhood: 'Mahalle', street: 'Cadde / sokak', number: 'No', choose: 'Seçin', loading: 'Yükleniyor…', error: 'Adres listesi alınamadı.' },
    en: { province: 'Province', district: 'District', neighborhood: 'Neighbourhood', street: 'Street', number: 'No.', choose: 'Choose', loading: 'Loading…', error: 'The address list could not be loaded.' },
};

function get(path) {
    if (!cache.has(path)) {
        cache.set(path, fetch(API + path, { headers: { Accept: 'application/json' } })
            .then((r) => (r.ok ? r.json() : Promise.reject(new Error(`${r.status}`))))
            .then((body) => ({ ...body, items: Array.isArray(body?.items) ? body.items : [] }))
            .catch((error) => {
                cache.delete(path);
                throw error;
            }));
    }
    return cache.get(path);
}

/** Listeler (sözle): iller, ilçeler, mahalleler, sokaklar; ilçenin ili. `forget()` yönetimde ekleme sonrası. */
export const addresses = Object.freeze({
    provinces: () => items('/provinces'),
    districts: (province) => items(`/provinces/${Number(province)}/districts`),
    neighborhoods: (district) => items(`/districts/${Number(district)}/neighborhoods`),
    streets: (district, neighborhood) => items(`/districts/${Number(district)}/streets?neighborhood=${encodeURIComponent(String(neighborhood || ''))}`),
    /** İlçenin kendisi: `{ id, name, province }` (mahalle listesiyle aynı istek). */
    district: (district) => get(`/districts/${Number(district)}/neighborhoods`).then((body) => body.district || null),
    forget: () => cache.clear(),
});

let uid = 0;

/** Seçiciyi öğenin içine kurar (öğenin içeriği değişir). */
export function mountAddress(element, options = {}) {
    const words = { ...(WORDS[(document.documentElement.lang || 'tr').slice(0, 2)] || WORDS.tr), ...(options.labels || {}) };
    const depth = Math.max(0, LEVELS.indexOf(options.levels || 'street'));
    const fixed = new Set(options.fixed || []);
    const id = `km-address-${++uid}`;
    const state = { province: null, district: null, neighborhood: '', street: '', number: '' };
    const names = { province: '', district: '' };
    let alive = true;
    let seq = 0;

    element.classList.add('km-address');
    element.replaceChildren();
    const status = document.createElement('p');
    status.className = 'km-address-status';
    status.setAttribute('role', 'status');

    const field = (level, control) => {
        const wrap = document.createElement('div');
        wrap.className = `km-address-field km-address-${level}`;
        const label = document.createElement('label');
        label.className = 'field-label';
        label.htmlFor = `${id}-${level}`;
        label.textContent = words[level];
        control.id = `${id}-${level}`;
        control.classList.add('input');
        control.dataset.level = level;
        wrap.append(label, control);
        element.append(wrap);
        return control;
    };
    const select = (level) => {
        const el = field(level, document.createElement('select'));
        el.disabled = true;
        return el;
    };
    const text = (level, max) => {
        const el = field(level, document.createElement('input'));
        el.type = 'text';
        el.maxLength = max;
        el.autocomplete = 'off';
        if (level !== 'number') {
            const list = document.createElement('datalist');
            list.id = `${id}-${level}-list`;
            el.setAttribute('list', list.id);
            el.after(list);
        }
        return el;
    };

    const controls = {
        province: select('province'),
        district: depth >= 1 ? select('district') : null,
        neighborhood: depth >= 2 ? text('neighborhood', 150) : null,
        street: depth >= 3 ? text('street', 150) : null,
        number: depth >= 3 && options.number !== false ? text('number', 20) : null,
    };
    element.append(status);

    const fill = (el, items, value, key = 'id') => {
        const first = new Option(words.choose, '');
        el.replaceChildren(first, ...items.map((i) => new Option(i.name, String(i[key]))));
        el.value = value == null ? '' : String(value);
    };
    const suggest = (el, items) => {
        const list = el && document.getElementById(el.getAttribute('list'));
        if (list) list.replaceChildren(...items.map((i) => new Option(i.name)));
    };
    const defaultOf = (items) => (items.find((i) => i.default) || {}).name || '';

    const value = () => {
        const v = { ...state, province: state.province, district: state.district };
        return { ...v, provinceName: names.province, districtName: names.district, text: formatAddress(v, { districtName: names.district, provinceName: names.province }) };
    };
    const emit = () => {
        if (!alive) return;
        const v = value();
        options.onChange?.(v);
        element.dispatchEvent(new CustomEvent('km-address-change', { detail: v, bubbles: true }));
    };
    const fail = () => {
        status.textContent = words.error;
    };

    async function loadStreets(defaultIfEmpty) {
        if (!controls.street || !state.district || !state.neighborhood) return suggest(controls.street, []);
        const ticket = ++seq;
        try {
            const items = await addresses.streets(state.district, state.neighborhood);
            if (ticket !== seq || !alive) return;
            suggest(controls.street, items);
            if (defaultIfEmpty && !state.street) controls.street.value = state.street = defaultOf(items);
        } catch {
            fail();
        }
    }

    async function loadNeighborhoods(defaultIfEmpty) {
        if (!controls.neighborhood) return;
        suggest(controls.neighborhood, []);
        if (!state.district) return;
        try {
            const items = await addresses.neighborhoods(state.district);
            if (!alive) return;
            suggest(controls.neighborhood, items);
            if (defaultIfEmpty && !state.neighborhood) controls.neighborhood.value = state.neighborhood = defaultOf(items);
        } catch {
            fail();
        }
    }

    async function loadDistricts() {
        if (!controls.district) return;
        controls.district.disabled = true;
        if (!state.province) return fill(controls.district, [], '');
        try {
            const items = await addresses.districts(state.province);
            if (!alive) return;
            fill(controls.district, items, state.district);
            if (state.district && !items.some((d) => d.id === state.district)) state.district = null;
            names.district = items.find((d) => d.id === state.district)?.name || '';
            controls.district.disabled = fixed.has('district');
        } catch {
            fail();
        }
    }

    /** Değeri kurar: listeler sırayla iner, boş mahalle ve sokak varsayılanla dolar. */
    async function set(next = {}) {
        state.province = Number(next.province) || null;
        state.district = Number(next.district) || null;
        state.neighborhood = clean(next.neighborhood);
        state.street = clean(next.street);
        state.number = clean(next.number);
        if (controls.neighborhood) controls.neighborhood.value = state.neighborhood;
        if (controls.street) controls.street.value = state.street;
        if (controls.number) controls.number.value = state.number;
        status.textContent = words.loading;
        try {
            const provinces = await addresses.provinces();
            if (!alive) return;
            // İlçe verilip il verilmediyse ilçenin ili sunucudan.
            if (state.district && !state.province) state.province = (await addresses.district(state.district))?.province || null;
            fill(controls.province, provinces, state.province);
            names.province = provinces.find((p) => p.id === state.province)?.name || '';
            controls.province.disabled = fixed.has('province');
            await loadDistricts();
            await loadNeighborhoods(true);
            await loadStreets(true);
            if (status.textContent === words.loading) status.textContent = '';
        } catch {
            fail();
        }
        emit();
    }

    const on = (el, type, fn) => el && el.addEventListener(type, fn);
    on(controls.province, 'change', async () => {
        state.province = Number(controls.province.value) || null;
        names.province = controls.province.selectedOptions[0]?.value ? controls.province.selectedOptions[0].text : '';
        Object.assign(state, { district: null, neighborhood: '', street: '' });
        names.district = '';
        if (controls.neighborhood) controls.neighborhood.value = '';
        if (controls.street) controls.street.value = '';
        await loadDistricts();
        emit();
    });
    on(controls.district, 'change', async () => {
        state.district = Number(controls.district.value) || null;
        names.district = state.district ? controls.district.selectedOptions[0].text : '';
        Object.assign(state, { neighborhood: '', street: '' });
        if (controls.neighborhood) controls.neighborhood.value = '';
        if (controls.street) controls.street.value = '';
        await loadNeighborhoods(true);
        await loadStreets(true);
        emit();
    });
    on(controls.neighborhood, 'change', async () => {
        state.neighborhood = clean(controls.neighborhood.value);
        state.street = '';
        controls.street && (controls.street.value = '');
        await loadStreets(true);
        emit();
    });
    on(controls.street, 'change', () => {
        state.street = clean(controls.street.value);
        emit();
    });
    on(controls.number, 'input', () => {
        state.number = clean(controls.number.value);
        emit();
    });

    const ready = set(options.value || {});
    return {
        get value() {
            return value();
        },
        set,
        ready,
        destroy() {
            alive = false;
            element.replaceChildren();
            element.classList.remove('km-address');
        },
    };
}

/** Alpine bileşeni (panelde ve app'te `kmAddress`): seçiciyi bileşenin öğesine kurar. */
export function kmAddress(options = {}) {
    let picker = null;
    return {
        init() {
            picker = mountAddress(this.$el, options);
        },
        destroy() {
            picker?.destroy();
        },
    };
}
