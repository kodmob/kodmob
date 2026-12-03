/**
 * Uçtan uca testler (Playwright). Çalıştırma: `npm run e2e` (derler, .e2e'ye dağıtır, test eder).
 * Ortam ve güvenlik: e2e/env.js; kurulum: e2e/setup.js; senaryolar: e2e/specs/ (çatı) ve etkin profilin e2e/ klasörü
 * (projenin senaryoları: src/profiles/<ad>/e2e/*.spec.js; çatı güncellemesi dokunmaz).
 *
 * Tarayıcı: kurulu Chrome (`channel: 'chrome'`; indirme gerekmez). CI'da E2E_CHANNEL boş
 * bırakılırsa Playwright'ın Chromium'u kullanılır (`npx playwright install chromium`).
 * Yerel PHP sunucusu tek iş parçacıklıdır: testler sırayla çalışır.
 */
import path from 'node:path';
import { defineConfig } from '@playwright/test';
import { BASE, ROOT, TV } from './env.js';
import { PROFILE_DIR } from '../profile.js';

const channel = process.env.E2E_CHANNEL ?? 'chrome';
const profileSpecs = `${path.relative(TV, PROFILE_DIR).split(path.sep).join('/')}/e2e/**/*.spec.js`;

export default defineConfig({
    testDir: TV,
    // E2E_SPECS (run.mjs, projede iki geçiş): framework → yalnızca çatının, profile → yalnızca profilin senaryoları.
    testMatch: process.env.E2E_SPECS === 'framework' ? ['e2e/specs/**/*.spec.js'] : process.env.E2E_SPECS === 'profile' ? [profileSpecs] : ['e2e/specs/**/*.spec.js', profileSpecs],
    testIgnore: ['**/node_modules/**'],
    globalSetup: './setup.js',
    outputDir: path.join(ROOT, 'results'),
    workers: 1,
    fullyParallel: false,
    timeout: 90_000,
    expect: { timeout: 15_000 },
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['list'], ['html', { open: 'never', outputFolder: path.join(ROOT, 'report') }]] : 'list',
    use: {
        baseURL: BASE,
        ...(channel ? { channel } : {}),
        viewport: { width: 1360, height: 1000 },
        locale: 'tr-TR',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
});
