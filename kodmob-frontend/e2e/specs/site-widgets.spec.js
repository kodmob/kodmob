/**
 * Sitede panelin bileşenleri (Hesabım'ın yönetici sayfaları gibi modül parçaları; docs/arac-paketi.md "Hesabım'da tablo,
 * takvim, grafik"): site SDK'sının mount'u `<!--km:grid-->`, `<!--km:calendar-->` ve `kmChart(…)` işaretlerini açar.
 * Kod ve stil yalnızca işaret olan parça yerleşince iner; sitenin sayfası onlarsız açılır.
 */
import { test, expect } from '@playwright/test';
import { consoleErrors } from '../helpers.js';

const widgetFiles = (page) => page.evaluate(() => performance.getEntriesByType('resource').map((e) => e.name).filter((n) => /site-widgets/.test(n)));

test('Hesabım parçasında tablo, takvim ve grafik: işaret varsa iner, paneldeki ayarla çalışır', async ({ page }) => {
    const errors = consoleErrors(page);
    await page.goto('/');
    await page.waitForFunction(() => typeof window.kodmobSite?.mount === 'function');
    expect(await widgetFiles(page), 'sitenin sayfası tembel parçasız').toEqual([]);

    // İşaretsiz parça: yine inmez.
    await page.evaluate(async () => {
        const box = document.createElement('div');
        box.id = 'duz';
        document.body.append(box);
        await window.kodmobSite.mount(box, { html: '<p data-testid="duz">düz parça</p>' });
    });
    await expect(page.getByTestId('duz')).toHaveText('düz parça');
    expect(await widgetFiles(page)).toEqual([]);

    await page.evaluate(async () => {
        const today = new Date();
        const day = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
        window.e2eWidgets = {
            grid: {
                id: 'e2e-site-grid',
                source: window.kodmobSite.localSource([{ id: 1, ad: 'Ayşe Yılmaz', daire: 'A-3' }, { id: 2, ad: 'Mehmet Kaya', daire: 'B-7' }], { search: ['ad', 'daire'] }),
                columns: [{ key: 'ad', label: 'Ad', card: 'title' }, { key: 'daire', label: 'Daire' }],
            },
            calendar: { source: async () => [{ id: 1, date: `${day} 10:00`, title: 'Asansör bakımı' }] },
            chart: { type: 'bar', items: [{ label: 'Ödendi', value: 12 }, { label: 'Bekliyor', value: 4 }], unit: 'daire' },
        };
        const box = document.createElement('div');
        box.id = 'bilesenler';
        document.body.append(box);
        await window.kodmobSite.mount(box, {
            html: `<section data-testid="site-widgets">
              <div x-data="kmGrid(e2eWidgets.grid)" data-testid="w-grid"><!--km:grid--></div>
              <div x-data="kmCalendar(e2eWidgets.calendar)" data-testid="w-calendar"><!--km:calendar--></div>
              <div x-data="kmChart(e2eWidgets.chart)" data-testid="w-chart"></div>
            </section>`,
        });
    });

    await expect(page.getByTestId('w-grid')).toContainText('Ayşe Yılmaz');
    await expect(page.getByTestId('w-grid')).toContainText('B-7');
    await expect(page.getByTestId('w-calendar')).toContainText('Asansör bakımı');
    await expect(page.getByTestId('w-chart').locator('svg')).toBeVisible();
    // Kod ve stil indi; stil sitenin ana stiline eklenmiş değil, ayrı dosya.
    const files = await widgetFiles(page);
    expect(files.some((f) => f.endsWith('.js'))).toBe(true);
    expect(files.some((f) => f.endsWith('.css'))).toBe(true);
    // Takvim stili geldi (ızgara 7 sütun).
    expect(await page.locator('.km-cal-grid').evaluate((el) => getComputedStyle(el).display)).toBe('grid');
    expect(errors()).toEqual([]);
});
