/**
 * Harita araçları (Kodmob paketi `maps`) ve görev ekleri: NCN dosyası aç (TM33), noktalar tablosu ve dönüşüm, koordinat
 * sorgusu, haritaya tıklama; göreve ölçüm dosyası ekle → Haritada göster. Altlık döşemeleri ağdan istenmez (CSP ve
 * çevrimdışı CI): istekler boş görselle karşılanır. Görüntüler .e2e/shots/.
 */
import { test, expect } from '@playwright/test';
import { apiClient, consoleErrors, login, openMenu, requires, stamp } from '../helpers.js';

const NCN = '1 500000.000 4317000.000 900.00\n2 500100.000 4317000.000 901.00\n3 500100.000 4317050.000 902.00\n4 500000.000 4317050.000 903.00\n';
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMB/6XqQ9QAAAAASUVORK5CYII=', 'base64');

test('harita araçları: dosya, dönüşüm, koordinat; görev eki haritada', async ({ page, request }) => {
    await requires(request, { modules: ['maps', 'tasks'] });
    await page.route(/tile\.openstreetmap\.org/, (route) => route.fulfill({ status: 200, contentType: 'image/png', body: PNG }));
    const errors = consoleErrors(page);
    const api = await apiClient(request);
    await page.setViewportSize({ width: 1440, height: 1000 });
    await login(page);

    await openMenu(page);
    await page.locator('aside nav a[data-nav=maps]').first().click();
    await expect(page.locator('[data-testid=map] .leaflet-container, [data-testid=map].leaflet-container')).toHaveCount(1);
    await page.locator('#maps-source').selectOption('tm33');
    await page.locator('[data-testid=maps-file]').setInputFiles({ name: 'parsel.ncn', mimeType: 'text/plain', buffer: Buffer.from(NCN) });
    const table = page.locator('[data-testid=maps-points]');
    await expect(table).toContainText('5.000,00 m²');
    await expect(table.locator('tbody tr')).toHaveCount(4);
    // WGS84'te ilk nokta orta meridyende (33°).
    await expect(table.locator('tbody tr').first()).toContainText('33,0000000');
    await expect(page.locator('[data-testid=map] .leaflet-interactive')).toHaveCount(4);
    await page.screenshot({ path: '../.e2e/shots/maps-file.png' });

    // Koordinat sorgusu: TM33'te değer → WGS84 ve UTM karşılığı.
    await page.getByRole('tab', { name: 'Koordinat' }).click();
    await page.locator('#maps-qcrs').selectOption('tm33');
    await page.locator('[data-testid=maps-qe]').fill('500000');
    await page.locator('[data-testid=maps-qn]').fill('4317000');
    await page.getByRole('button', { name: 'Haritada göster' }).click();
    await expect(page.locator('[data-testid=maps-result]').first()).toContainText('33,0000000°');
    await page.screenshot({ path: '../.e2e/shots/maps-query.png' });

    // Görev eki: ölçüm dosyası → Haritada göster (Harita araçları eki okur).
    const task = (await api.post('/admin/tasks', { title: `Aplikasyon ${stamp()}` })).json;
    await page.goto(`/yonetim/gorevler/${task.id}`);
    const files = page.locator('[data-testid=task-files]');
    await files.locator('[data-testid=attachments-input]').setInputFiles({ name: 'olcum.ncn', mimeType: 'text/plain', buffer: Buffer.from(NCN) });
    await expect(files).toContainText('olcum.ncn');
    await page.screenshot({ path: '../.e2e/shots/task-files.png' });
    await files.locator('[data-testid=attachment-map]').click();
    await expect(page.locator('[data-testid=maps-points] tbody tr')).toHaveCount(4);

    await api.del(`/admin/tasks/${task.id}`);
    expect(errors()).toEqual([]);
});
