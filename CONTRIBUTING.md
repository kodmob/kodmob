# Katkı

Kodmob'a katkınız için teşekkürler. Hata bildirimi, belge düzeltmesi, yeni blok ya da araç paketi, çatıya özellik:
hepsi değerli.

## Başlamadan

- **Hata:** konu (issue) açın; sürüm, adımlar, beklenen ve görülen sonuç. Güvenlik açığıysa konu açmayın:
  [SECURITY.md](SECURITY.md).
- **Özellik:** önce konu açıp kısaca anlatın; büyük değişiklikte birlikte karar verelim (çatıya mı, araç paketine mi).
  Çatıya girecek iş için etki analizi şablonu: [docs/sablonlar/etki-analizi.md](docs/sablonlar/etki-analizi.md).
- **Kendi aracınız:** çoğu zaman çatıya değil araç paketine yazılır ([docs/arac-paketi.md](docs/arac-paketi.md)).

## Geliştirme ortamı

Node.js 20+, PHP 8.4 (pdo_sqlite), Composer. Ayrıntı: [docs/gelistirici/01-kurulum.md](docs/gelistirici/01-kurulum.md).

```bash
cd kodmob-core && composer install && php artisan kodmob:install
cd ../kodmob-frontend && npm ci && npm run deploy:local && npm run serve:local   # http://127.0.0.1:8090
```

## Kurallar

Mimarinin kuralları [CLAUDE.md](CLAUDE.md)'de (yapay zekâ araçları da onu okur); kısaca:

- Çatı (`app/Core`, `app/Modules`, `kodmob-frontend/src`) projenin koduna bağlanmaz; yeni şey çoğunlukla bir **kayda** bir satırdır
  (modül kancası, yetki, ayar tanımı, içerik türü). `ArchitectureTest` denetler.
- Testler kodla birlikte; hata düzeltmesinde önce hatayı yakalayan test. SQLite, MySQL ve PostgreSQL'de geçmeli.
- Arayüz metinleri, yorumlar ve belgeler **Türkçe**; arayüzde teknik jargon yerine kullanıcının dili. Commit
  mesajları Türkçe, kısa başlık + gerekirse madde madde ayrıntı.
- Gizli değer (`.env`, anahtar, şifre) koda, teste ya da belgeye girmez.

## Göndermeden önce

```bash
cd kodmob-core && vendor/bin/pint && vendor/bin/phpstan analyse --memory-limit=1G && php artisan test
cd kodmob-frontend && npm test && npm run lint && npm run e2e
```

Değişiklik kullanıcıya görünüyorsa `CHANGELOG.md`'nin **Yayımlanmadı** bölümüne bir satır, geliştiriciyi
ilgilendiriyorsa `docs/gelistirici/`'ye not ekleyin. Çekme isteği (pull request) küçük ve tek konulu olsun.

## Katkının hukuki durumu

Her katkı [Katkıcı Lisans Sözleşmesi](CLA.md) (CLA) ile kabul edilir. Sözleşme herkes için aynıdır:

- **Katkı karşılıksızdır.** Katkıcıya ücret, telif, gelir ya da patent payı, ortaklık verilmez; katkı ileride böyle
  bir hak doğurmaz.
- **Herkes eşittir.** Katkıcı Kodmob'u herkes gibi AGPL-3.0 koşullarıyla kullanır; özel lisans, öncelik ya da
  indirim yoktur.
- **Proje Sahibi'ne lisans:** katkı Kodmob'un lisansıyla (AGPL-3.0, [ek izinler](LICENSE-EXCEPTION.md)) yayımlanır. Ayrıca Proje Sahibi katkıyı başka lisanslarla da (ticari
  dahil) yayımlayabilir; böylece projenin lisansı ileride tek elden yönetilebilir. Katkınızın sahibi siz kalırsınız.
- **Ücretli iş ayrıdır.** Ücretli geliştirme, ortaklık ya da başka bir ticari ilişki yalnızca ayrıca yapılan yazılı
  sözleşmeyle kurulur.

Kabul: çekme isteği şablonundaki CLA kutusunu işaretleyin ya da commit'lerinizi `git commit -s` ile imzalayın.

---

**English:** issues and pull requests are welcome. Please open an issue before large changes, keep pull requests
small, add tests (they must pass on SQLite, MySQL and PostgreSQL) and run `pint`, `phpstan`, `php artisan test`,
`npm test`, `npm run lint` and `npm run e2e` before submitting. UI texts, comments and docs are in Turkish; English issues are fine.
Security issues: see [SECURITY.md](SECURITY.md). Every contribution is accepted under the
[Contributor License Agreement](CLA.md): contributions are unpaid and create no royalty, revenue or patent share;
contributors use Kodmob under the same AGPL-3.0 terms as everyone; the copyright holder may also release contributions
under other licenses; paid work needs a separate written agreement. Accept it by ticking the box in the pull request
template or signing off your commits (`git commit -s`).
