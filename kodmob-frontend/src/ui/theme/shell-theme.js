/**
 * Kabuk teması (tema motoru, T1): yönetimin ve app'in düzeni, menü zemini, vurgu rengi ve görünümü. Projenin
 * varsayılanı derlemede `<html data-layout data-nav data-accent data-style>`'e yazılır (profilin site.config.js `panel.theme`;
 * vite/i18n-pages.js `shellThemeOf` doğrular). Stiller styles/panel/theme.css.
 *
 *   layout  'launcher' (üst bardaki düğmeyle açılan yüzen menü) | 'sidebar' (genişte sabit sol menü)
 *   nav     'light' | 'navy' (menünün zemini)
 *   accent  hazır renk adı (ACCENTS) ya da '#rrggbb'
 *   style   'default' | 'clean' (Sade: başlık şeritli düz kartlar, tam boy menü satırları, düz sayfa başlığı)
 *
 * Hazır renkler CSS'te tanımlı. Özel renk (`#rrggbb`) CSP satır içi stile kapalı olduğu için betikle (CSSOM)
 * uygulanır: `applyShellTheme()` yüzeyin giriş dosyasında, ilk çizime en yakın anda.
 * Vitrin (/_ui/app/) `setShellTheme()` ile canlı değiştirir.
 */
export const LAYOUTS = ['launcher', 'sidebar'];
export const NAVS = ['light', 'navy'];
export const STYLES = ['default', 'clean'];
export const ACCENTS = {
    blue: '#2563EB',
    orange: '#EA580C',
    teal: '#0D9488',
    violet: '#7C3AED',
    rose: '#E11D48',
    green: '#16A34A',
};
export const DEFAULT_THEME = { layout: 'launcher', nav: 'light', accent: 'blue', style: 'default' };

const HEX = /^#[0-9a-f]{6}$/i;

/** Değeri doğrular: geçersiz alan hata metni döndürür (derleme durur), geçerliyse null. */
export function themeError(theme = {}) {
    if (theme.layout !== undefined && !LAYOUTS.includes(theme.layout)) return `panel.theme.layout ${LAYOUTS.join(' ya da ')} olmalı: ${theme.layout}`;
    if (theme.nav !== undefined && !NAVS.includes(theme.nav)) return `panel.theme.nav ${NAVS.join(' ya da ')} olmalı: ${theme.nav}`;
    if (theme.style !== undefined && !STYLES.includes(theme.style)) return `panel.theme.style ${STYLES.join(' ya da ')} olmalı: ${theme.style}`;
    if (theme.accent !== undefined && !ACCENTS[theme.accent] && !HEX.test(String(theme.accent))) {
        return `panel.theme.accent ${Object.keys(ACCENTS).join(', ')} ya da #rrggbb olmalı: ${theme.accent}`;
    }
    return null;
}

/** Varsayılanlarla birleşmiş tema (derleme ve vitrin). */
export const resolveTheme = (theme = {}) => ({ ...DEFAULT_THEME, ...Object.fromEntries(Object.entries(theme || {}).filter(([, v]) => v !== undefined)) });

/** `<html>`'deki tema; özel renk varsa `--km-accent`'e yazılır. */
export function applyShellTheme(root = document.documentElement) {
    const accent = root.dataset.accent || '';
    if (HEX.test(accent)) {
        root.dataset.accentCustom = '';
        root.style.setProperty('--km-accent', accent);
    } else {
        delete root.dataset.accentCustom;
        root.style.removeProperty('--km-accent');
    }
}

/** Temayı canlı değiştirir (vitrin): verilen alanlar `<html>`'e yazılır. */
export function setShellTheme(patch = {}, root = document.documentElement) {
    const next = resolveTheme({ layout: root.dataset.layout, nav: root.dataset.nav, accent: root.dataset.accent, style: root.dataset.style, ...patch });
    root.dataset.layout = next.layout;
    root.dataset.nav = next.nav;
    root.dataset.accent = next.accent;
    root.dataset.style = next.style;
    applyShellTheme(root);
    return next;
}
