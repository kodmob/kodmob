/**
 * Talepler: talebin yolu (yeni → okundu → yanıtlandı). Açınca okundu sayılır, "Yanıtladım" ilerletir, arşivden geri
 * alınınca okundu olur.
 */
import { test, expect } from '@playwright/test';
import { apiClient, consoleErrors, login, requires, stamp } from '../helpers.js';

test('talebin yolu: açınca okundu, Yanıtladım, arşiv ve geri', async ({ page, request }) => {
    await requires(request, { packages: ['briefs'], modules: ['briefs'] });
    const errors = consoleErrors(page);
    const api = await apiClient(request);
    const created = await request.post('/api/v1/briefs', {
        data: { name: `E2E Akış ${stamp()}`, email: 'e2e@example.com', services: ['web'], message: 'Uçtan uca test talebi, lütfen dikkate almayın.', consent: true, locale: 'tr', started_at: Date.now() - 60000 },
    });
    expect(created.status()).toBe(201);
    const { id } = await created.json();

    await login(page);
    await page.goto(`/yonetim/talepler/${id}`);
    const flow = page.locator('[data-testid=brief-flow]');
    await expect(flow.locator('[data-flow=read][aria-current=step]')).toBeVisible();
    await expect(flow.locator('[data-flow=new]')).toHaveClass(/is-done/);

    await page.locator('[data-testid=brief-replied]').click();
    await expect(flow.locator('[data-flow=replied][aria-current=step]')).toBeVisible();
    await expect(page.locator('[data-testid=brief-replied]')).toBeHidden();
    expect((await api.get(`/admin/briefs/${id}`)).json.status).toBe('replied');

    await page.getByRole('button', { name: 'Arşive al' }).click();
    await expect(flow).toBeHidden();
    await page.getByRole('button', { name: 'Arşivden çıkar' }).click();
    await expect(flow.locator('[data-flow=read][aria-current=step]')).toBeVisible();
    expect(errors()).toEqual([]);
});

test('Talepler app\'te de (6.0 aşama 4d, K81): aynı sayfa /app/talepler, Gelenler bölümünde; talep adresinden açılır', async ({ page, request }) => {
    await requires(request, { packages: ['briefs'], modules: ['briefs'] });
    const errors = consoleErrors(page);
    const name = `E2E App ${stamp()}`;
    const created = await request.post('/api/v1/briefs', {
        data: { name, email: 'e2e@example.com', services: ['web'], message: 'Uçtan uca test talebi, lütfen dikkate almayın.', consent: true, locale: 'tr', started_at: Date.now() - 60000 },
    });
    expect(created.status()).toBe(201);
    const { id } = await created.json();

    await login(page);
    await page.goto(`/app/talepler/${id}`);
    const flow = page.locator('[data-testid=brief-flow]');
    await expect(flow.locator('[data-flow=read][aria-current=step]')).toBeVisible({ timeout: 20000 });
    await expect(page.locator('aside nav a[data-section=inbox]').first()).toBeAttached();
    await page.locator('[data-testid=brief-replied]').click();
    await expect(flow.locator('[data-flow=replied][aria-current=step]')).toBeVisible();

    // Liste: tablo app'te; satır talebi açar, adres talebinkine döner.
    await page.goto('/app/talepler?status=replied');
    const row = page.locator('tr', { hasText: name }).first();
    await expect(row).toBeVisible({ timeout: 20000 });
    expect(errors()).toEqual([]);
});
