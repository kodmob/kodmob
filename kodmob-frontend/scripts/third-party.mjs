#!/usr/bin/env node
/**
 * Üçüncü taraf lisans dökümü: dağıtılan her parçanın (site, API, mobil uygulama, masaüstü programı) bağımlılıkları ve
 * lisansları → depo kökündeki THIRD-PARTY-NOTICES.md. Geliştirme araçları (test, derleyici) dağıtılmadığı için girmez.
 *
 *   npm run licenses               dosyayı yeniden yazar (bağımlılık ekleyince / güncelleyince)
 *   npm run licenses -- --check    yalnızca denetim: dosya güncel değilse ya da izin listesi dışında lisans varsa 1
 *
 * Kaynak kilit dosyalarıdır (package-lock.json, kodmob-core/vendor/composer/installed.json): node_modules gerekmez,
 * composer install yapılmış olmalı. İzin listesi dışında bir lisans (ör. GPL-2.0-only, SSPL, lisanssız) çıkarsa AGPL çatıyla,
 * MIT mobil kabukla ya da kapalı kaynak ticari modülle dağıtımı etkileyebilir: önce bakılır, sonra bilerek kabul edilir.
 *
 * Projenin bilerek kabul ettiği paketler depo kökündeki third-party.json'dadır (projenin dosyası; güncelleme dokunmaz):
 *   { "accepted": { "<paket>": "lisansın ne olduğu ve neden uygun olduğu" } }
 * Kabul edilen paket sorun sayılmaz; dökümde gerekçesiyle dipnot olarak görünür.
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
const OUT = path.join(ROOT, 'THIRD-PARTY-NOTICES.md');
const CHECK = process.argv.includes('--check');

/** AGPL-3.0 çatıyla, MIT mobil kabukla ve kapalı kaynak ticari modülle birlikte dağıtılabilen lisanslar. */
const ALLOWED = new Set(['MIT', 'ISC', '0BSD', 'BSD-2-Clause', 'BSD-3-Clause', 'Apache-2.0', 'Unlicense', 'CC0-1.0', 'BlueOak-1.0.0', 'Python-2.0', 'Zlib']);
/** Kütüphane olarak değiştirmeden kullanıldığında uygun (LGPL: kaynak açık kalır, değiştirilebilir); ayrıca belirtilir. */
const WEAK_COPYLEFT = new Set(['LGPL-2.1', 'LGPL-2.1-only', 'LGPL-2.1-or-later', 'LGPL-3.0', 'LGPL-3.0-only', 'LGPL-3.0-or-later', 'MPL-2.0']);

const ACCEPTED_FILE = path.join(ROOT, 'third-party.json');
/** @type {Record<string, string>} */
const ACCEPTED = fs.existsSync(ACCEPTED_FILE) ? JSON.parse(fs.readFileSync(ACCEPTED_FILE, 'utf-8')).accepted || {} : {};

function npm(dir, extraDev = []) {
    const file = path.join(ROOT, dir, 'package-lock.json');
    if (!fs.existsSync(file)) return [];
    const lock = JSON.parse(fs.readFileSync(file, 'utf-8'));
    const rows = [];
    for (const [key, p] of Object.entries(lock.packages || {})) {
        if (!key || p.link) continue;
        const name = key.split('node_modules/').pop();
        if (p.dev && !extraDev.includes(name)) continue;
        rows.push({ name, version: p.version || '', license: p.license || 'BELİRTİLMEMİŞ' });
    }
    return rows;
}

function composer() {
    const file = path.join(ROOT, 'kodmob-core', 'vendor', 'composer', 'installed.json');
    if (!fs.existsSync(file)) {
        console.error('[lisanslar] kodmob-core/vendor yok: önce composer install.');
        process.exit(1);
    }
    const data = JSON.parse(fs.readFileSync(file, 'utf-8'));
    const dev = new Set(data['dev-package-names'] || []);
    return (data.packages || data)
        .filter((p) => !dev.has(p.name))
        .map((p) => ({ name: p.name, version: String(p.version || '').replace(/^v/, ''), license: (p.license || ['BELİRTİLMEMİŞ']).join(' OR ') }));
}

/**
 * SPDX ifadesinin değerlendirmesi: `A OR B` en uygun seçenek, `A AND B` ikisi birden (en kısıtlayıcısı), parantez
 * gruplar. status 2 izinli, 1 zayıf copyleft, 0 değil; label dökümdeki grup adı. Çözülemeyen metin (ör. "SEE LICENSE IN
 * README") olduğu gibi döner, izinli sayılmaz.
 * @returns {{ status: 0|1|2, label: string }}
 */
export function judge(license) {
    const tokens = license.match(/\(|\)|[^\s()]+/g) || [];
    let i = 0;
    const atom = () => {
        if (tokens[i] === '(') {
            i++;
            const inner = any();
            if (tokens[i++] !== ')') throw new Error('parantez');
            return inner;
        }
        let id = tokens[i++];
        if (!id || /^(AND|OR|WITH|\))$/i.test(id)) throw new Error('kimlik');
        if (/^WITH$/i.test(tokens[i] || '')) id += ` WITH ${tokens[(i += 2) - 1]}`;
        return { status: ALLOWED.has(id) ? 2 : WEAK_COPYLEFT.has(id) ? 1 : 0, label: id };
    };
    const all = () => {
        const parts = [atom()];
        while (/^AND$/i.test(tokens[i] || '')) (i++, parts.push(atom()));
        return { status: Math.min(...parts.map((p) => p.status)), label: parts.map((p) => p.label).join(' AND ') };
    };
    const any = () => {
        const options = [all()];
        while (/^OR$/i.test(tokens[i] || '')) (i++, options.push(all()));
        return options.reduce((best, o) => (o.status > best.status ? o : best));
    };
    try {
        const result = any();
        if (i === tokens.length) return result;
    } catch {
        /* SPDX değil */
    }
    return { status: 0, label: license };
}

function main() {
    const PARTS = [
        { key: 'Site ve panel (tarayıcıya giden kod)', rows: npm('kodmob-frontend') },
        { key: 'API (kodmob-core, PHP)', rows: composer() },
        { key: 'Mobil uygulama (mobile/, JavaScript)', rows: npm('mobile') },
        // Electron geliştirme bağımlılığı olarak kurulur ama programın kendisiyle dağıtılır.
        { key: 'Masaüstü programı (desktop/)', rows: npm('desktop', ['electron']).filter((r) => r.name === 'electron') },
    ];
    
    const problems = [];
    const acceptedUsed = new Set();
    const lines = [
        '# Üçüncü taraf yazılımlar ve lisansları',
        '',
        'Kodmob [GNU AGPL-3.0](LICENSE) ([ek izinler](LICENSE-EXCEPTION.md); mobil kabuk MIT) lisanslıdır ve aşağıdaki açık kaynak yazılımları kullanır; her biri kendi lisansıyla gelir.',
        'Lisans metinlerinin tamamı paketlerin kendi klasörlerindedir (`node_modules/<paket>/LICENSE`,',
        '`kodmob-core/vendor/<paket>/LICENSE`). Bu dosya `npm run licenses` ile üretilir (`kodmob-frontend/scripts/third-party.mjs`);',
        'elle düzenlemeyin.',
        '',
        '*Third-party software used by Kodmob and its licenses. Generated by `npm run licenses`.*',
        '',
    ];
    for (const part of PARTS) {
        const rows = [...new Map(part.rows.map((r) => [`${r.name}@${r.version}`, r])).values()].sort((a, b) => a.name.localeCompare(b.name));
        const by = {};
        for (const r of rows) {
            const { status, label } = judge(r.license);
            (by[label] ||= []).push(r);
            if (status === 0 && ACCEPTED[r.name]) acceptedUsed.add(r.name);
            else if (status === 0) problems.push(`${part.key}: ${r.name}@${r.version} (${r.license})`);
        }
        lines.push(`## ${part.key}`, '', `${rows.length} paket: ${Object.entries(by).sort((a, b) => b[1].length - a[1].length).map(([l, r]) => `${l} ${r.length}`).join(', ')}.`, '');
        lines.push('| Paket | Sürüm | Lisans |', '|---|---|---|');
        for (const r of rows) {
            const { status } = judge(r.license);
            lines.push(`| ${r.name} | ${r.version} | ${r.license}${status === 1 ? ' ¹' : status === 0 && ACCEPTED[r.name] ? ' ²' : ''} |`);
        }
        lines.push('');
    }
    lines.push(
        '¹ Zayıf copyleft (LGPL / MPL): kütüphane değiştirilmeden, ayrı bir bileşen olarak kullanılır; kaynağı açıktır ve',
        'değiştirilebilir. Kütüphanenin kendisi değiştirilirse değişiklik aynı lisansla paylaşılmalıdır.',
        '',
    );
    if (acceptedUsed.size) {
        lines.push('² Proje bilerek kabul etti (`third-party.json`):', '');
        for (const name of [...acceptedUsed].sort()) lines.push(`- ${name}: ${ACCEPTED[name]}`);
        lines.push('');
    }
    lines.push(
        '## Paketle gelen diğer parçalar',
        '',
        '| Parça | Nerede | Lisans |',
        '|---|---|---|',
        '| Google Sans Flex yazı tipi | `kodmob-frontend/public/assets/fonts/`, `docs/public/fonts/` (belgeler sitesi) | SIL Open Font License 1.1 (`OFL.txt`) |',
        '| IBM Plex Sans Arabic yazı tipi (Arapça harfler) | `kodmob-frontend/public/assets/fonts/` | SIL Open Font License 1.1 (`OFL-IBMPlexSansArabic.txt`) |',
        '| Lucide tabanlı simgeler | `kodmob-frontend/src/shell/icons.html` | ISC |',
        '| Harita verisi (varsayılan altlık) | OpenStreetMap | ODbL 1.0: haritada "© OpenStreetMap katkıcıları" atfı görünür kalmalı |',
        '| PHP 8.4 (masaüstü programında, taşınabilir) | `desktop/build/php/` (derlemede windows.php.net\'ten) | PHP License 3.01 (`license.txt` pakette) ve PHP\'nin içerdiği kütüphanelerin lisansları |',
        '| Chromium ve Node.js (Electron\'un içinde) | masaüstü programı | BSD-3-Clause, MIT ve diğerleri: Electron paketteki `LICENSES.chromium.html` dosyasını ekler |',
        '| Android ve iOS yerel kütüphaneleri (Gradle / CocoaPods) | mobil uygulama | AndroidX, Capacitor, Firebase SDK: Apache-2.0; Google Mobile Ads SDK: Google\'ın kendi koşulları. Mağazadaki uygulamada açık kaynak lisansları ekranı önerilir |',
        '',
    );
    const text = lines.join('\n');
    const allowedList = [...ALLOWED, ...WEAK_COPYLEFT].join(', ');
    
    if (problems.length) {
        console.error(`[lisanslar] izin listesi dışında lisans (${allowedList} dışı):\n  ${problems.join('\n  ')}`);
    }
    if (CHECK) {
        const current = fs.existsSync(OUT) ? fs.readFileSync(OUT, 'utf-8').replace(/\r\n/g, '\n') : '';
        if (current !== text) console.error('[lisanslar] THIRD-PARTY-NOTICES.md güncel değil: npm run licenses');
        process.exit(current !== text || problems.length ? 1 : 0);
    }
    fs.writeFileSync(OUT, text);
    console.log(`[lisanslar] THIRD-PARTY-NOTICES.md: ${PARTS.map((p) => `${p.key.split(' (')[0]} ${p.rows.length}`).join(', ')}${problems.length ? ` · ${problems.length} sorun` : ''}`);
    process.exit(problems.length ? 1 : 0);
}

// Doğrudan çalıştırıldığında (npm run licenses); testler judge()'u içe aktarır.
if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) main();
