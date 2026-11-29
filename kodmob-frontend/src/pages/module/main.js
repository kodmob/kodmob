import { startPage } from '@/app.js';

/**
 * Modülün site sayfası (pages/module/index.njk): modülün betiği (`site/<sayfa>.js`) bundan önce çalışıp Alpine
 * bileşenlerini site SDK'sına (/sdk/site.js `component()`) bırakır; sayfa onlarla başlar (app.js installSiteSdk).
 */
startPage();
