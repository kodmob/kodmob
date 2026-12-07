# 04 Sayfalar

## Site sayfası

Projenin sitesi profil klasöründedir (`kodmob-frontend/src/profiles/<ad>/`; etkin profil `kodmob-frontend/profile.js`, ortamda `KM_PROFILE`):

```
site.config.js      adres, açık modüller ve içerik türleri (profile), kurum bilgisi, sözlükler
routes.config.js    sayfa listesi (tek kaynak)
locales.js          diller, önekler, varsayılan dil
i18n/<dil>.json     metinler · i18n/url-history.json (derleme yazar; adres değişince 301)
pages/<ad>/         index.njk (şablon) + main.js (giriş betiği)
shell/              üst bar, alt bilgi
panel.js            projenin panel türleri ve sayfaları
```

**Yeni sayfa** üç adım:

1. `routes.config.js`'e satır:
   ```js
   { name: 'pricing', paths: { tr: '/fiyatlar/', en: '/pricing/' }, ...page('pricing'),
     titleKey: 'pricing.meta.title', descriptionKey: 'pricing.meta.description' },
   ```
   Alanlar: `paths` (dil → yol; olmayan dilde üretilmez), `dynamic: '<kayıt adı>'` (kayıt sayfası, `:slug`),
   `needs` (sayfaya gelen içerik: `['posts', 'courses']`), `module` (modül kapalıyken 404), `sitemap: false`,
   `noindex: true`, `data(locale)` (şablona ek veri).
2. `pages/pricing/index.njk` + `main.js` (`import { startPage } from '@/app.js'; startPage();`).
3. Metinler `i18n/tr.json`, `i18n/en.json`.

**Şablonda:** `url('blog')` adres; `t('anahtar')` derlemede sabit metin; `tx('anahtar')` panelden değişebilen metin
(Sayfalar ve Diller > Metinler). Çatının bileşenleri `kodmob-frontend/src/ui/` (ör. sayfalama `ui/pager/pager.njk`). Paketin bileşeni (ör. Talepler'in
iletişim formu) sayfaya yuvayla gelir: `<!--km:slot contact.form-->`; paket kapalıyken yuva boş kalır. Çatının ön yüzü
paket adı bilmez (`tests/framework-layers.test.mjs`).
CSP satır içi stil ve betiğe kapalıdır: stil Tailwind sınıfı ya da belirteç (`theme.css` renkleri), betik `main.js`.

**İçerik:** kabuk derlemede üretilir, içeriği (kayıtlar, listeler, SEO, yapısal veri) sunucu doldurur; JavaScript
olmadan da okunur. Önbellek yolu `render.php`'de Laravel'siz çalışır; içerik değişince önbellek temizlenir.

**Yazı tipi.** Tema kendi yazı tipini kullanıyorsa `site.config.js`'te `fonts: { preload: ['/tema/fonts/x.woff2'] }`:
<head>'de çatının yazı tipi yerine bunlar önceden yüklenir (kök-göreli `.woff2`, derlemede denetlenir; `[]` hiçbiri).
Panel her zaman çatının yazı tipiyle. `public/` altındaki hash'siz görsel ve yazı tipleri canlıda 30 gün önbellekte
(`.htaccess`); dosya değişince adını değiştirin.

**Kullanıcı menüsü ve mobil alt menü.** Site üyeliği (`members`) profilde açıksa üst bar sağ üstte üye menüsü,
mobilde altta yüzen sekme çubuğu gösterebilir. Şablon üst barda `{% include "ui/site/user-menu.njk" %}`, kabukta
(ör. `shell/contact-dock.njk`) `{% include "ui/site/bottom-nav.njk" %}`; ayar `site.config.js`'te:

```js
userMenu: {
  register: false,                         // "Kayıt ol" gösterilmez (varsayılan true: /hesap/?kip=kayit)
  quick: ['messages', 'profile', 'orgs'],  // hızlı kutular: Hesabım sayfa anahtarları, en çok 3
  links: [{ label: 'Yönetim', href: '/admin/', icon: 'clipboard' }],
},
bottomNav: [                               // en çok 5 öğe; ≥1024 px'te gizli
  { route: 'home', label: '@nav.home', icon: 'home' },             // profilin rotası ya da modülün site sayfası
  { href: '/ilan-ver/', label: 'İlan ver', icon: 'plus', fab: true },
  { account: 'messages', label: 'Mesajlar', icon: 'chat', badge: 'messages' }, // /hesap/?sayfa=messages
  { account: true, label: 'Hesabım' },                             // üyenin avatarı ya da baş harfleri
],
```

Etiket metin, `{ tr, en }` ya da `@sözlük.anahtarı`; `badge`: `messages` | `notifications`. Ayar derlemede çözülür
(`vite/site-nav.js`), geçersizse derleme durur; üyelik kapalıysa menü çizilmez ve `account` öğeleri çıkar. Sayfa
herkese aynıdır: üyeye özel kısım (ad, avatar, menüdeki Hesabım sayfaları, rozetler) `km_member_hint` çerezi varsa
tarayıcıda gelir (`$store.member`, `ui/site/member.js`). Görünüm Kodmob belirteçleriyle (`ui/site/site-nav.css`);
profil `site.css`'te ezer.

Çatının rotaları (panel, bileşen vitrini) `kodmob-frontend/vite/framework-routes.js`; çatı sözlüğü `kodmob-frontend/src/i18n/` (profilinki
üstüne yazar). Alt projenin kendi şablon katmanı `kodmob-frontend/sites/<anahtar>/`.

## Panel sayfası (projenin)

Çatıya dokunmadan profilin `panel.js` `PAGES`'ine yazılır (biçim `kodmob-frontend/src/panel/extension.js`):

```js
export const PAGES = [{
    key: 'reports', path: 'raporlar/:tab?', label: 'Raporlar', icon: 'chart', group: 'project',
    can: 'km_view_reports',                        // projenin modülü verir: ProvidesCapabilities
    guide: 'Turdaki kısa tanıtım.',
    load: () => import('./panel/reports.js'),      // export function kmReports() { return { … } }
    template: 'panel/_reports.njk',                // profil klasöründe: <div x-data="kmReports">…</div>
}];
```

Menü (başlatıcının bölümünde döşeme: `section`, varsayılan `content` İçerik; `inbox`, `growth`, `settings`; bölüm sekme şeridi isteğe bağlı: `MENU.tabs: true`), Tüm İşlemler ("Siteye özel" kartı), panel araması, Kullanım Kılavuzu turu, adres tablosu
(sunucu `PanelUrl` dahil) ve tembel yükleme kendiliğinden. Anahtar küçük harf ve tire; çatının sayfalarıyla
çakışamaz. Uçları çağırmak: `import { http } from '@/services/http.js'` (`http.get('/raporlar')` → `/api/v1/raporlar`).
Tablolar için dfGrid (`kodmob-frontend/src/ui/grid`), bildirim için `toast` (`kodmob-frontend/src/ui/toast.js`).

**Panelin yoğunluğu.** Masaüstü programı gibi kullanılan projede profilin `site.config.js`'ine `panel: { density:
'compact' }`: sık görünüm (`kodmob-frontend/src/styles/panel/compact.css`; küçük satır ve alanlar, tam genişlik, sistem yazı
tipi). Kişi kullanıcı menüsünden değiştirir. Sık görünüm kök yazı boyutunu ve Tailwind'in `--spacing` birimini küçültür:
sayfalar ayrıca bir şey yazmaz; `px`'le verilen sabit ölçü küçülmez (ölçüyü `rem` ya da Tailwind sınıfıyla verin).
`compact.css` katmansızdır (sınıfların üstüne yazar): sayfaların sınıfla ayarladığı alan ve düğmelere iç boşluk
(`padding`) yazılmaz, yoksa `pl-10` gibi sınıflar ezilir (arama simgesi yazının üstüne biner).

İçerik türünün panel tanımı (`TYPES`) `kodmob:module` ile yazılır; alanları (`label`, `singular`, `icon`, `slug`,
`record`, `can`, `orderable`, `featured`, `site`, `guide`) dosyanın başında açıklanır.
