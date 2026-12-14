---
layout: home

hero:
  name: Kodmob
  text: Kurumsal site ve modern yönetim paneli, tek çatıda
  tagline: Kimlik, roller, çok dil, SEO, yedek, görevler ve sistem sağlığı hazır; siz yalnızca projenize özgü kodu yazın. Paylaşımlı hostinge sunucuda derleme gerekmeden kurulur. Açık kaynak (AGPL-3.0).
  actions:
    - theme: brand
      text: 15 dakikada ilk proje
      link: /rehber/ilk-proje
    - theme: alt
      text: Ne yapmak istiyorsun?
      link: /rehber/
    - theme: alt
      text: "Keşfet: modüller ve bloklar"
      link: https://kodmob.github.io/kodmob-explore/
    - theme: alt
      text: GitHub
      link: https://github.com/kodmob/kodmob

features:
  - icon: { src: /ikon/panel.svg, width: 26, height: 26 }
    title: Modern panel
    details: Uygulama başlatıcı menü, açık ve koyu tema, Ctrl K ile her şeyi arama, Hızlı işlem, kişinin düzenlediği Genel bakış kartları; telefonda yüzen alt menü ve PWA.
  - icon: { src: /ikon/altyapi.svg, width: 26, height: 26 }
    title: Hazır altyapı
    details: Kullanıcılar, roller ve yetkiler, iki adımlı doğrulama, işlem geçmişi, otomatik ve şifreli uzak yedek, e-posta ve SMS, arka plan işleri, Sistem Sağlığı.
  - icon: { src: /ikon/dil.svg, width: 26, height: 26 }
    title: Çok dilli site ve SEO
    details: Dile göre adresler ve çeviriler, 301 adres geçmişi, site haritası, yapısal veri, llms.txt, yapay zekâ botları için görünürlük raporu.
  - icon: { src: /ikon/kayit.svg, width: 26, height: 26 }
    title: Kayıt tabanlı mimari
    details: Yeni özellik çoğunlukla bir kayda bir satırdır (modül kancası, yetki, ayar, içerik türü). Çatı projenin koduna bağlanmaz; güncelleme projenin dosyalarına dokunmaz.
  - icon: { src: /ikon/duzenleyici.svg, width: 26, height: 26 }
    title: Sayfa düzenleyici ve bloklar
    details: Panelden sürükle-bırak bloklar, yerinde yazma, taslak ve yayın geçmişi. Blok yazmak bir block.json ve bir şablondur.
  - icon: { src: /ikon/araclar.svg, width: 26, height: 26 }
    title: İsteğe bağlı araçlar
    details: Görevler, Harita, Mağaza (Stripe, PayTR), Rezervasyon, Bülten, Mesajlar, Kurumlar, Google / Apple / telefonla giriş, Jarvis asistanı, çok proje. Keşfet'ten kurulur, Araç Pazarı'ndan proje başına açılıp kapanır.
  - icon: { src: /ikon/yapay.svg, width: 26, height: 26 }
    title: Yapay zekâ ile geliştirmeye hazır
    details: Asistan rehberi (CLAUDE.md / AGENTS.md), koddan üretilen sözleşme ve OpenAPI, niyet dosyasından içerik türü, WebMCP ile sitenin araçları ajanlara açık.
---

## Hızlı başlangıç

Node.js 20+, PHP 8.4 (pdo_sqlite) ve Composer yeterli; yerelde veritabanı SQLite dosyasıdır.

```bash
git clone https://github.com/kodmob/kodmob.git benim-projem && cd benim-projem/kodmob-frontend
npm run new        # sihirbaz: nerede çalışacak, mobil uygulama, ne tür uygulama; gerisini kurar
npm run start      # site http://127.0.0.1:8090/  ·  yönetim /yonetim/ (İngilizce sitede /manage/)
```

Aynı komut kurulu projede menü açar: mobil uygulama ya da masaüstü programı eklemek, sıradaki adımlar. Adım adım:
[İlk proje](rehber/ilk-proje.md) · bütün işler: [Ne yapmak istiyorsun?](rehber/index.md). Laravel 12 API, Vite 7,
Alpine 3, Tailwind 4 ve Nunjucks; SQLite, MySQL / MariaDB ve PostgreSQL; tek kurulumdan çok proje.

::: info In English
Kodmob is an open source (AGPL-3.0) starter framework for company websites with a multi-user admin panel (Laravel 12 API,
Vite + Alpine.js + Tailwind front end). It installs on shared hosting without a server-side build and ships users,
roles, two-factor sign-in, an activity log, content types, multilingual URLs, SEO, backups, mail and SMS, background
jobs, a page builder and optional tools (shop, bookings, newsletter, AI assistant). The panel and these docs are in
Turkish for now; English issues and pull requests are welcome.
:::
