/**
 * Panelin metin kataloğu (çok dilli panel; kodmob-core Modules\System\PanelLanguage): ortak kabuğun anahtarlı
 * sözlüğünün (src/shell/lang/tr.json, en.json; 6.0 K24) her yaprağı, Türkçesi ve İngilizcesiyle. Derlemede
 * `km-panel-strings.json` olarak yazılır; içe aktarılan dilin dosyası (frontend-lang.json) bu listeden üretilir,
 * çevirisi ön yüzde çatının sözlüğünün üstüne yazılır (src/shell/i18n.js). Çoğul biçimli metin (`{ one, other }`)
 * nesne olarak gider.
 */
import fs from 'node:fs';
import path from 'node:path';
import { leaves } from './ui-dictionary.js';

/** Dosyanın biçimi (sunucu eski listeyi, 6.0 öncesinin Türkçe metinlerini, saymaz). */
export const FORMAT = 2;

/** Katalog: anahtar → { tr, en }, anahtara göre sıralı. `langDir`: src/shell/lang. */
export function collectPanelStrings(langDir) {
    const read = (code) => leaves(JSON.parse(fs.readFileSync(path.join(langDir, `${code}.json`), 'utf-8')));
    const tr = read('tr');
    const en = read('en');
    const strings = {};
    for (const key of [...tr.keys()].sort()) strings[key] = { tr: tr.get(key), en: en.get(key) ?? tr.get(key) };
    return strings;
}

/** Vite eklentisi: derlemede km-panel-strings.json. */
export function panelStrings({ langDir }) {
    return {
        name: 'km-panel-strings',
        apply: 'build',
        generateBundle() {
            this.emitFile({ type: 'asset', fileName: 'km-panel-strings.json', source: JSON.stringify({ format: FORMAT, strings: collectPanelStrings(langDir) }) });
        },
    };
}
