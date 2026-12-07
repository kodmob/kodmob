/**
 * Projenin panel uzantısı (profilin panel.js'i; tarayıcıda `@profile/panel.js`, Node testlerinde
 * tests/profile-hook.mjs) ve modüllerin sayfaları ve içerik türleri (runtime-pages.js; panel açılırken sunucudan,
 * derlemesiz).
 * Yüklenince içerik türleri ve özel sayfalar adres tablosuna (routes.js) verilir; panelin giriş dosyası onu
 * erkenden yükler. Biçim: extension.js.
 */
import * as panel from '@profile/panel.js';
import { panelTypes, projectPages } from './extension.js';
import { usePages, useTypes } from './routes.js';
import { runtimePages, runtimeTypes } from './runtime-pages.js';

/** Panelin bütün içerik türleri: projeninkiler + paketlerinki + blog ve blok sayfaları. */
export const TYPES = panelTypes(panel.TYPES, runtimeTypes(new Set(Object.keys(panelTypes(panel.TYPES)))));

/** Projenin ve modüllerin özel sayfaları (menü, Tüm İşlemler, tur, arama, tembel yükleme). */
const BUILT = projectPages(panel.PAGES);
export const PROJECT_PAGES = [...BUILT, ...runtimePages(new Set(BUILT.map((p) => p.key)))];

/**
 * Menünün projeye göre sadeleşmesi (profilin panel.js `MENU`, isteğe bağlı): `hide` → yan menüye girmeyen sayfa
 * anahtarları (Tüm İşlemler'de, aramada ve adresinde kalır; ör. bir kez doldurulan ayarlar), `tabs: true` → bölümün
 * sayfaları üst barın altında sekme şeridi olur. Varsayılan kapalı (4.4): sayfalar başlatıcı menüde ve Ctrl K'da,
 * içerik alanı sade kalır.
 */
const extra = { ...panel };
export const MENU = { hide: new Set(Array.isArray(extra.MENU?.hide) ? extra.MENU.hide : []), tabs: extra.MENU?.tabs === true };

useTypes(TYPES);
usePages(PROJECT_PAGES);
