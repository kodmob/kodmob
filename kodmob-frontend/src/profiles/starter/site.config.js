/**
 * Site profili: yeni projede ilk düzenlenen dosya (Kodmob başlangıç profili). Siteye özgü olup dile bağlı
 * olmayanlar burada; metinler i18n/<dil>.json, adres yapısı routes.config.js ve locales.js (hepsi bu klasörde;
 * sayfalar pages/, üst bar ve alt bilgi shell/). Derleme bunları km-manifest.json'a yazar.
 *
 * - `url`: canlı adres (.env SITE_URL yoksa).
 * - `organization`: yapısal veri (schema.org) kurum bilgisi; panelde SEO > Ayarlar'dakiler bunun yerine geçer.
 * - `vocab`: sunucunun da bildiği sözlükler: ad → sözlükteki yer (blog kategorileri gibi).
 * - `searchPages`: site içi aramada sayfa olarak çıkan rotalar.
 * - `profile`: açık isteğe bağlı modüller ve içerik türleri. Modüller: blog, jarvis, sms, sites ve kurulu
 *   paketler (briefs: talepler / iletişim formu, estimate: teklif hesaplayıcı…). İçerik türü yoksa boş liste; yenisi
 *   `php artisan kodmob:module` ile eklenir (buraya da yazar).
 * - `zones`: sayfa düzenleyicinin bölgelerindeki ilk bloklar (`{ type, data }`; `@anahtar` sözlükten). Panelde
 *   yayınlanan düzen bunların yerine geçer (vite/blocks.js, docs/done-onyuz-raporu.md).
 * - `userMenu`, `bottomNav`: sağ üstteki kullanıcı menüsü ve mobil alt menü (bağlantılar app'e; biçim
 *   kodmob-frontend/vite/site-nav.js), ör. `userMenu: { quick: ['notifications', 'messages'] }`,
 *   `bottomNav: [{ route: 'home', label: '@nav.home', icon: 'home' }, { account: true, label: 'Hesabım' }]`.
 * - `builtWith`: alt bilgideki "Bu proje Kodmob Core ile geliştirildi" rozeti (varsayılan açık; `false` kapatır).
 * - `fonts.preload`: <head>'de önceden yüklenen yazı tipleri (kök-göreli .woff2; ör. temanın `public/tema/fonts/…`).
 *   Verilmezse çatının yazı tipi; kendi yazı tipi olan temada çatınınki boşuna inmesin. Panel her zaman çatınınki.
 * - `panel`: yönetim panelinin görünümü: `density: 'compact'` sık (masaüstü programı ölçüsü: küçük satır ve alanlar,
 *   tam genişlik, sistem yazı tipi), varsayılan `comfortable`; kişi kullanıcı menüsünden değiştirebilir.
 */
export const SITE = {
    url: 'https://ornek.com',
    profile: {
        modules: ['blog', 'briefs', 'tasks'],
        contentTypes: [
            // kodmob:module
        ],
    },
    organization: {
        type: 'Organization',
    },
    vocab: {
        blogCategories: 'blog.categories',
    },
    searchPages: ['home', 'blog', 'contact'],
    zones: {
        'home.main': [
            { type: 'hero', data: { eyebrow: '@home.hero.eyebrow', title: '@home.hero.title', titleAccent: '@home.hero.titleAccent', lead: '@home.hero.lead', primary: '@home.hero.ctaPrimary', secondary: '@home.hero.ctaSecondary' } },
            { type: 'features', data: { eyebrow: '@home.features.eyebrow', title: '@home.features.title', titleAccent: '@home.features.titleAccent', items: '@home.features.items' } },
            { type: 'steps', data: { eyebrow: '@home.process.eyebrow', title: '@home.process.title', titleAccent: '@home.process.titleAccent', steps: '@home.process.steps' } },
            { type: 'posts', data: { eyebrow: '@home.blog.eyebrow', title: '@home.blog.title', cta: '@home.blog.cta' } },
            { type: 'cta', data: { title: '@home.cta.title', titleAccent: '@home.cta.titleAccent', lead: '@home.cta.lead', button: '@home.cta.primary' } },
        ],
        'contact.main': [
            { type: 'contact', data: { eyebrow: '@contact.hero.eyebrow', title: '@contact.hero.title', titleAccent: '@contact.hero.titleAccent', lead: '@contact.hero.lead', infoTitle: '@contact.info.title', emailLabel: '@contact.info.email', phoneLabel: '@contact.info.phone', addressLabel: '@contact.info.address' } },
        ],
        'blog.main': [
            { type: 'hero', data: { compact: true, align: 'start', eyebrow: '@blog.hero.eyebrow', title: '@blog.hero.title', titleAccent: '@blog.hero.titleAccent', lead: '@blog.hero.lead', primary: '', secondary: '' } },
            { type: 'post-list', data: { all: '@blog.all', filterLabel: '@blog.filterLabel', empty: '@blog.empty', rss: '@blog.rss' } },
        ],
    },
};
