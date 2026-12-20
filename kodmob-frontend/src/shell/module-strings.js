/**
 * Paket sayfasının istemci metinleri (SDK `t`, 1.5): derleyici (scripts/module-build.mjs) paketin app şablonuna
 * sözlüğün `client` dalını o dilde gömer (`<script type="application/json" data-km-strings="<paket>">`; sitede sunucu
 * ekler, sdk/site-queue.js). `t('a.b', { ad })` önce sayfadaki bloklara, sonra çatının metinlerine bakar; hiçbirinde
 * yoksa anahtarı döndürür. Şablon sayfaya girince metinler hazırdır: betiğin üst düzeyinde değil bileşenin içinde
 * (init, yöntem, getter) çağrılır. Sayfa değişince bloklar da değişir: okunanlar düğüme göre saklanır.
 */
import { t as shellT } from './i18n.js';

const SELECTOR = 'script[type="application/json"][data-km-strings]';
const parsed = new WeakMap();
let seen = [];
let merged = {};

function merge(target, source) {
    for (const [key, value] of Object.entries(source || {})) {
        if (value && typeof value === 'object' && !Array.isArray(value)) merge((target[key] ||= {}), value);
        else target[key] = value;
    }
    return target;
}

function read(node) {
    if (!parsed.has(node)) {
        let value = {};
        try {
            value = JSON.parse(node.textContent || '{}');
        } catch {
            // Bozuk blok: o paketin metni yok sayılır (anahtar ya da çatının metni görünür).
        }
        parsed.set(node, value);
    }
    return parsed.get(node);
}

/** Sayfadaki paketlerin metinleri (birleşik; bloklar değişmedikçe aynı nesne). */
function strings() {
    if (typeof document === 'undefined') return merged;
    const nodes = [...document.querySelectorAll(SELECTOR)];
    if (nodes.length !== seen.length || nodes.some((node, i) => node !== seen[i])) {
        seen = nodes;
        merged = nodes.reduce((all, node) => merge(all, read(node)), {});
    }
    return merged;
}

/** Metin: paketin sözlüğünde, yoksa çatınınkinde; `{ad}` yer tutucuları, `count` ile çoğul (`{ one, other }`). */
export function t(key, params = {}) {
    let value = String(key).split('.').reduce((node, part) => (node == null ? undefined : node[part]), strings());
    if (value && typeof value === 'object' && typeof value.other === 'string') {
        const count = Number(params.count ?? 0);
        value = value[count === 1 ? 'one' : 'other'] ?? value.other;
    }
    if (typeof value !== 'string') return shellT(key, params);
    return value.replace(/\{(\w+)\}/g, (match, name) => (params[name] ?? match));
}
