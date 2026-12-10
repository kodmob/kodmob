/**
 * İş yönetimi (Kodmob paketi `tasks`) ve yeni Genel bakış: sayı kartları, Görevlerim'de işaretleme, yaklaşan teslimler,
 * onay kartı; Görevler (liste, pano, çekmece), Takvim, Onaylar. Görüntüler .e2e/shots/ altına (açık ve koyu tema).
 */
import { test, expect } from '@playwright/test';
import { apiClient, consoleErrors, login, requires, stamp } from '../helpers.js';

const day = (offset) => {
    const d = new Date();
    d.setDate(d.getDate() + offset);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

const shot = (page, name) => page.screenshot({ path: `../.e2e/shots/${name}.png`, fullPage: true });

test('görevler: genel bakış kartları, liste, pano, takvim, onay', async ({ page, request }) => {
    await requires(request, { modules: ['tasks'] });
    const errors = consoleErrors(page);
    const api = await apiClient(request);
    const tag = stamp();
    const created = [];
    for (const [title, offset, extra] of [
        [`Ana sayfa görsellerini güncelle ${tag}`, 0, { label: 'İçerik', priority: 'high' }],
        [`Blog içerik planını hazırla ${tag}`, 1, { label: 'Blog' }],
        [`Hizmetler sayfası revizyonu ${tag}`, 3, { label: 'Tasarım', approval: true }],
        [`Teklif hesaplayıcı testleri ${tag}`, 6, { label: 'Geliştirme' }],
    ]) {
        const res = await api.post('/admin/tasks', { title, due_at: day(offset), ...extra });
        expect(res.status, title).toBe(201);
        created.push(res.json);
    }
    // Onay isteyen görev bitince Onaylar'a düşer.
    expect((await api.post(`/admin/tasks/${created[2].id}/status`, { status: 'done' })).json.status).toBe('review');

    await page.setViewportSize({ width: 1440, height: 1000 });
    await login(page);
    // İş kartları app'in Genel bakış'ında (4e, K87; yönetiminki sistemin özeti).
    await expect(page.locator('[data-widget=my-tasks]')).toHaveCount(0);
    await page.goto('/app/');
    await expect(page.locator('[data-testid=kpis] [data-widget=tasks-active]')).toBeVisible();
    await expect(page.locator('[data-widget=my-tasks]')).toContainText(created[0].title);
    await expect(page.locator('[data-widget=task-deadlines]')).toContainText(created[1].title);
    await expect(page.locator('[data-widget=task-approvals]')).toContainText(created[2].title);
    await expect(page.locator('[data-widget=content-status] svg.km-chart-svg')).toBeVisible();
    await shot(page, 'overview-light');

    // Görevlerim: işaretleyince tamamlanır.
    const item = page.locator('[data-widget=my-tasks] li', { hasText: created[1].title });
    await item.locator('input[type=checkbox]').check();
    await expect(item).toHaveClass(/is-done/);
    expect((await api.get(`/admin/tasks/${created[1].id}`)).json.status).toBe('done');

    // Görevler app'te (4d2, 4e: yönetimin menüsünde yok).
    await page.goto('/app/gorevler');
    await expect(page.locator('[data-testid=tasks-grid]')).toContainText(created[0].title);
    await shot(page, 'tasks-list');
    await page.locator('[data-testid=tasks-board-toggle]').click();
    await expect(page.locator('[data-testid=tasks-board] [data-status=review]')).toContainText(created[2].title);
    await shot(page, 'tasks-board');

    // Çekmece: yeni görev.
    await page.locator('[data-testid=task-new]').click();
    await page.locator('[data-testid=task-title]').fill(`Yeni çekmece görevi ${tag}`);
    await page.locator('[data-testid=task-save]').click();
    await expect(page.locator('[data-testid=task-drawer]')).toContainText('Yorumlar');
    await shot(page, 'tasks-drawer');
    // Modül şablonunun ikonları çizilir (ikon dosyasına çevrildi; runtime-pages.js withIcons).
    expect(await page.locator('[data-testid=task-drawer] .pn-drawer-head svg use').first().evaluate((u) => u.getBBox().width)).toBeGreaterThan(0);
    await page.keyboard.press('Escape');

    await page.goto('/app/takvim');
    await expect(page.locator('[data-testid=calendar]')).toContainText(created[0].title.slice(0, 20));
    await shot(page, 'tasks-calendar');

    await page.goto('/app/onaylar');
    const row = page.locator('[data-testid=approvals] li', { hasText: created[2].title });
    await shot(page, 'tasks-approvals');
    await row.locator('[data-testid=approve]').click();
    await expect(row).toHaveCount(0);
    expect((await api.get(`/admin/tasks/${created[2].id}`)).json.status).toBe('done');

    // Koyu tema ve dar ekran.
    await page.emulateMedia({ colorScheme: 'dark' });
    await page.goto('/app/');
    await expect(page.locator('[data-testid=kpis]')).toBeVisible();
    await shot(page, 'overview-dark');
    await page.emulateMedia({ colorScheme: 'light' });
    await page.setViewportSize({ width: 390, height: 844 });
    await shot(page, 'overview-mobile');

    for (const t of created) await api.del(`/admin/tasks/${t.id}`);
    expect(errors()).toEqual([]);
});

test('Görevler app\'te de (6.0 aşama 4d2, K81): liste, görevin adresi, takvim ve onay İş bölümünde', async ({ page, request }) => {
    await requires(request, { modules: ['tasks'] });
    const errors = consoleErrors(page);
    const api = await apiClient(request);
    const tag = stamp();
    const task = (await api.post('/admin/tasks', { title: `App görevi ${tag}`, due_at: day(0) })).json;
    const review = (await api.post('/admin/tasks', { title: `App onayı ${tag}`, due_at: day(1), approval: true })).json;
    expect((await api.post(`/admin/tasks/${review.id}/status`, { status: 'done' })).json.status).toBe('review');

    await login(page);
    await page.goto('/app/gorevler');
    await expect(page.locator('[data-testid=tasks-grid]')).toContainText(task.title, { timeout: 20000 });
    await expect(page.locator('aside nav a[data-section=work]').first()).toBeAttached();
    await page.goto(`/app/gorevler/${task.id}`);
    await expect(page.locator('[data-testid=task-title]')).toHaveValue(task.title, { timeout: 20000 });
    await page.goto('/app/takvim');
    await expect(page.locator('[data-testid=calendar]')).toContainText(task.title.slice(0, 20), { timeout: 20000 });
    await page.goto('/app/onaylar');
    const row = page.locator('[data-testid=approvals] li', { hasText: review.title });
    await row.locator('[data-testid=approve]').click();
    await expect(row).toHaveCount(0);
    expect(errors()).toEqual([]);
});
