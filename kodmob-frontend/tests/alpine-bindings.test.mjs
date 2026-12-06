/**
 * Açık / kapalı özniteliğe (disabled, required, checked…) bağlanan Alpine ifadesi `undefined` dönmemeli.
 *
 * Alpine 3 `x-bind`'ı, içinde nokta olan ifade `undefined` dönünce değeri boş metne çevirir (`""`); boş metin "yok"
 * sayılmaz, öznitelik konur: `:disabled="readonly || user.is_self"` yeni kayıtta (`is_self` yok) alanı kapatır,
 * `:required="a.required"` zorunlu olmayan alanı zorunlu yapar. Kural: ifadenin son parçası çıplak özellik okuması
 * (`a.b`, `a?.b`) ise başına `!!` yazılır.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const CORE_MODULES = path.resolve(ROOT, '../kodmob-core/extensions');
const BOOLEAN = ['disabled', 'required', 'readonly', 'checked', 'selected', 'hidden', 'multiple', 'open', 'inert', 'autofocus'];
const BINDING = new RegExp(`(?:\\s:|\\sx-bind:)(${BOOLEAN.join('|')})="([^"]*)"`, 'g');
const MEMBER = /^[\w$]+(?:\??\.[\w$]+)+$/;

function files(dir, out = []) {
    if (!fs.existsSync(dir)) return out;
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
        const full = path.join(dir, entry.name);
        if (entry.isDirectory()) {
            if (!['node_modules', 'dist'].includes(entry.name)) files(full, out);
        } else if (/\.(njk|html)$/.test(entry.name)) out.push(full);
    }
    return out;
}

/** Üst düzeydeki `||` / `&&` parçaları (parantez ve köşeli parantez içi bölünmez). */
function operands(expr) {
    const parts = [];
    let depth = 0;
    let start = 0;
    for (let i = 0; i < expr.length; i++) {
        const ch = expr[i];
        if ('([{'.includes(ch)) depth++;
        else if (')]}'.includes(ch)) depth--;
        else if (depth === 0 && (expr.startsWith('||', i) || expr.startsWith('&&', i))) {
            parts.push(expr.slice(start, i));
            start = i + 2;
            i++;
        }
    }
    parts.push(expr.slice(start));
    return parts.map((p) => p.trim());
}

/** Son parça çıplak özellik okumasıysa (`!`, karşılaştırma, çağrı yoksa) ifade `undefined` dönebilir. */
export function mayBeUndefined(expr) {
    const value = expr.replace(/&amp;/g, '&').trim();
    if (/[?:]/.test(value.replace(/\?\./g, '')) || /[=<>]/.test(value)) return false;
    return MEMBER.test(operands(value).at(-1));
}

test('kural: çıplak özellik okuması yakalanır, boolean üreten ifade geçer', () => {
    assert.equal(mayBeUndefined('readonly || user.is_self'), true);
    assert.equal(mayBeUndefined('a.required'), true);
    assert.equal(mayBeUndefined('role?.locked || c.locked'), true);
    assert.equal(mayBeUndefined('readonly || !!user.is_self'), false);
    assert.equal(mayBeUndefined('!!a.required'), false);
    assert.equal(mayBeUndefined('busy || !form.url'), false);
    assert.equal(mayBeUndefined("r.value === 'admin' &amp;&amp; !$store.session.isAdmin"), false);
    assert.equal(mayBeUndefined('saving'), false);
    assert.equal(mayBeUndefined('items.length'), true);
});

test('şablonlarda açık / kapalı özniteliğe undefined dönebilen ifade bağlanmaz', () => {
    const sources = [...files(path.join(ROOT, 'src')), ...files(CORE_MODULES)];
    const found = [];
    for (const file of sources) {
        const text = fs.readFileSync(file, 'utf8');
        for (const m of text.matchAll(BINDING)) {
            if (!mayBeUndefined(m[2])) continue;
            const line = text.slice(0, m.index).split('\n').length;
            found.push(`${path.relative(ROOT, file)}:${line} :${m[1]}="${m[2]}"`);
        }
    }
    assert.deepEqual(found, [], `Başına !! yazın (Alpine undefined'ı "" yapar, öznitelik konur):\n${found.join('\n')}`);
});
