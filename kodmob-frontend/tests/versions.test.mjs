/**
 * Sürüm tek: package.json, package-lock.json (iki alan), kodmob-core/config/kodmob.php ve kökteki kodmob.json aynı.
 * Kilit eskide kalırsa projede `npm install` onu değiştirir ve çatı koruması o commit'i durdurur (4.9.1).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const TV = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (f) => fs.readFileSync(path.resolve(TV, f), 'utf8');

test('package.json, package-lock.json, kodmob.php ve kodmob.json aynı sürümde', () => {
    const version = JSON.parse(read('package.json')).version;
    const lock = JSON.parse(read('package-lock.json'));
    assert.equal(lock.version, version, 'package-lock.json version');
    assert.equal(lock.packages[''].version, version, 'package-lock.json packages[""].version');
    assert.equal(read('../kodmob-core/config/kodmob.php').match(/'version'\s*=>\s*'([^']+)'/)[1], version, 'kodmob.php');
    const manifest = path.resolve(TV, '../kodmob.json');
    if (fs.existsSync(manifest)) assert.equal(JSON.parse(fs.readFileSync(manifest, 'utf8')).version, version, 'kodmob.json');
});

test('nextVersion: major, minor, patch ve açık sürüm', async () => {
    const { nextVersion } = await import('../scripts/version.mjs');
    assert.equal(nextVersion('4.9.1', 'patch'), '4.9.2');
    assert.equal(nextVersion('4.9.1', 'minor'), '4.10.0');
    assert.equal(nextVersion('4.9.1', 'major'), '5.0.0');
    assert.equal(nextVersion('4.9.1', '4.12.3'), '4.12.3');
    assert.throws(() => nextVersion('4.9.1', 'büyük'));
});
