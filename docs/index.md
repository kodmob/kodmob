---
layout: home
description: Kodmob, yapay zekâ ile konuşabilen kurumsal siteler ve yönetim paneli için açık kaynak çatı (AGPL-3.0). Laravel 12, Vite, Alpine, Tailwind.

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
    details: Mağaza (Stripe, PayTR), Rezervasyon, Bülten, Mesajlar, Kurumlar, Görevler, Harita, Google / Apple / SMS ile giriş, çok proje. Keşfet'ten kurulur, proje başına açılıp kapanır.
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
jobs, a page builder and optional tools (shop, bookings, newsletter, messaging). It is built for systems that talk with
AI: sites describe themselves to agents (WebMCP, llms.txt), the panel ships Jarvis, an assistant that works through
approval cards, and every project carries an assistant guide (AGENTS.md) and a generated OpenAPI contract. The panel and these docs are in
Turkish for now; English issues and pull requests are welcome.
:::
