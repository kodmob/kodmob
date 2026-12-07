/**
 * 5.0 geçiş aracı (scripts/hook-interfaces.mjs): eşleme çatının `Module::HOOKS`'undan okunur, 4.x modül sınıfına
 * eksik arayüzler ve içe aktarımları pint sırasıyla eklenir.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { convert, hooks } from '../scripts/hook-interfaces.mjs';

const HOOKS_DIR = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..', 'kodmob-core', 'app', 'Core', 'Hooks');

test('eşleme Module::HOOKS: her kancanın arayüz dosyası var', () => {
    const map = hooks();
    assert.equal(map.settings, 'ProvidesSettings');
    assert.equal(map.boot, 'Boots');
    assert.equal(map.schedule, 'Schedules');
    const files = fs.readdirSync(HOOKS_DIR).map((f) => f.replace(/\.php$/, '')).sort();
    assert.deepEqual(Object.values(map).sort(), files);
});

const OLD = [
    '<?php',
    '',
    'namespace App\\Project\\Reports;',
    '',
    'use App\\Core\\Content\\ContentType;',
    'use App\\Core\\Module;',
    'use Illuminate\\Console\\Scheduling\\Schedule;',
    '',
    'final class ReportsModule extends Module',
    '{',
    '    public function settings(): array { return []; }',
    '    public function boot(): void {}',
    '    public function schedule(Schedule $schedule): void {}',
    '    private function health(): array { return []; }',
    '}',
    '',
].join('\n');

test('4.x sınıfı: açık kanca yöntemlerinin arayüzü ve içe aktarımı eklenir', () => {
    const result = convert(OLD);
    assert.equal(result.changed, true);
    assert.deepEqual(result.added, ['Boots', 'ProvidesSettings', 'Schedules']);
    assert.match(result.source, /^final class ReportsModule extends Module implements Boots, ProvidesSettings, Schedules$/m);
    const uses = result.source.split('\n').filter((l) => l.startsWith('use '));
    assert.deepEqual(uses, [
        'use App\\Core\\Content\\ContentType;',
        'use App\\Core\\Hooks\\Boots;',
        'use App\\Core\\Hooks\\ProvidesSettings;',
        'use App\\Core\\Hooks\\Schedules;',
        'use App\\Core\\Module;',
        'use Illuminate\\Console\\Scheduling\\Schedule;',
    ]);
    assert.equal(convert(result.source).changed, false, 'ikinci çalıştırma değiştirmez');
});

test('birden çok sınıflı dosyaya dokunmaz', () => {
    const result = convert(`${OLD}\nclass Baska {}\n`);
    assert.equal(result.changed, false);
    assert.equal(result.skipped, 'dosyada birden çok sınıf');
});
