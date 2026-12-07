# Dikkat Edilecekler

"Yapıldı, **ama**…" listesi. Her madde: durum → risk → ne yapmalı.
Çatının bilinen sınırları; projenin kendi "yapıldı, ama…" notları da buraya yazılır.

## Lisans kilidi (4.11'den beri paket)

- **Lisans kilidi çatıda değil:** ücretli paket `license-lock` (Keşfet; satın alınca anahtarla kurulur). Bilinen
  sınırları paketin README'sinde (yedekten dönen lisans deposu, saat geri alma, ayrı lisanslı modülün site sayfaları).
- **ContractsTest, ArchitectureTest'le aynı süreçte koşunca düşer** ("Bu adda bir rol var"); temiz HEAD'de de böyle,
  lisans işinden önce var. Tam takımda sıra bunu tetiklemiyor.

## httpSMS ve yedek SMS sağlayıcısı (7 Aralık, 5.0)

- **httpSMS gerçek hesapla denenmedi.** İstek biçimi httpSMS'in açık kaynak deposundaki API tanımından
  (`/v1/messages/send`, `/v1/messages/bulk-send`, `/v1/phones`, `x-api-Key` başlığı); testlerde sahte yanıtla sınandı.
  Canlıda: Sistem Ayarları › SMS › httpSMS, API anahtarı ve telefonun numarası → "Bağlantıyı dene" (hesaptaki
  telefonları getirir, SMS göndermez) → "Deneme gönder".
- **httpSMS SMS'i bir Android telefonun hattından gönderir; telefon kapalıysa kod gecikir.** httpSMS isteği kabul eder
  ("bekliyor"), telefon çevrimdışıysa göndermez; bu yanıtta görünmez, ilk kodda yedeğe geçilmez. Ziyaretçi "Kodu yeniden
  gönder" deyince kod yedekten (ör. NetGSM) gider; yedek yoksa yine httpSMS'ten. → Telefonu prizde ve Wi-Fi'de tutun,
  uygulamanın pil kısıtlamasını kapatın; yedek sağlayıcı ayarlayın. "Yeniden istendi" bilgisi önbellekte (hız sınırı
  sayacı) durur: önbellek temizlenirse yeniden istenen kod da birincilden gider.
- **httpSMS'te gönderici bir telefon numarasıdır, başlık ve İYS denetimi yok.** Ticari ileti (kampanya, duyuru)
  httpSMS'ten gönderilmemeli; operatör kişisel hattan çok sayıda SMS'i sınırlayabilir ya da hattı kapatabilir. httpSMS
  doğrulama kodu ve kişisel bildirim içindir; toplu gönderim için NetGSM birincil olsun.
- **Kod ve numara httpSMS'in bulut hizmetinden geçer** (yurt dışına aktarım sayılabilir); httpSMS'in uçtan uca
  şifrelemesi kullanılmıyor. → Aydınlatma metnine yazın, ya da httpSMS'in kendi sunucunuza kurulan sürümünü kullanın
  (ayardaki "Sunucu adresi" alanı).
- **İki sağlayıcı da gönderemezse** panel ve üye aynı hatayı görür (iki nedenle birlikte); üye formu e-posta ve şifreye
  geçer. E-postasız (yalnızca telefonla üye olmuş) üye o sırada giremez.

## Telefonla üyelik ve Hesabım'da tablo / takvim / grafik (2 Aralık, 4.5)

- **Telefonla üyelik varsayılan açık (5.0'dan beri), ama SMS ayarlı değilse görünmez; SMS ücretli olabilir.** Ayar
  Proje Ayarları › Üyelik › "Telefonla üyelik"; SMS aracı açık ve sağlayıcı ayarlı olmalı. Her giriş kodu bir SMS: numara başına saatte 3, bir IP'den saatte
  30 kod (apartman gibi tek ağdan girenlere yetsin diye geniş). SMS'le başkasına masraf çıkarılması bu sınırlarla
  frenlenir, tamamen önlenmez → sağlayıcıda harcama sınırı koyun.
- **E-postası olmayan üye olabilir; e-posta isteyen işler ona kapalı.** Doğrulama e-postası, e-postayla şifre yenileme,
  Siparişlerim (siparişler e-postayla eşleşir) ve üyenin kurum açması (doğrulanmış e-posta ister) e-postasız üyede
  yok; şifre yenileme SMS'le olur. Hesabım'da e-posta sonradan eklenemiyor (profilde e-posta alanı yok) → e-posta
  isteyen proje kayıtta e-postayı alsın (isteğe bağlı alan).
- **E-postasız üyede telefon numarası değiştirilemiyor** (tek giriş kimliği; değişirse giremez). Numarası değişen
  kişiyi yönetim siler, kişi yeni numarayla yeniden üye olur. Numara taşıma akışı (yeni numarayı kodla doğrulayıp
  değiştirme) yok.
- **Başka hesapta doğrulanmamış duran numara, kodla kanıtlayana geçer.** Profilinde bir numara yazıp doğrulamamış
  kişinin numarası, o numarayla telefondan üye olan kişiye geçer (eski hesaptan düşer). Sahibi kodla kanıtladığı için
  doğru davranış; eski hesabın sahibi uyarılmaz.
- **Telefonla üyelik senaryosu (`phone-signup.spec`) `npm run e2e -- --tools` tam koşusunda ara sıra 90 saniyede zaman aşımına
  düşüyor, ama tek başına ve yeniden koşuda geçiyor** (6 Aralık: üç koşudan birinde). Diğer araç senaryolarıyla bir
  etkileşim; nedeni bulunmadı. CI'de düşerse önce yeniden koşun; tekrarlarsa iz dosyası (`.e2e/results/…/trace.zip`).
  Tam koşuda başka bir senaryo da ara sıra `read ECONNRESET` ile düşebiliyor (7 Aralık: `builder.spec`, yerel PHP
  sunucusu isteği kesti; tek başına geçti): aynı yol.
- **Telefonla kurum daveti SMS'le gider; SMS aracı kapalıysa gitmez ama davet durur.** Kişi o numarayı doğrulamış
  olarak girince Kurumlarım'da görür. Yönetici "SMS gitmedi" uyarısı görmez (gönderim günlüğe düşer).
- **Sitede tablo stili artık ana stilde değil.** Hesabım parçasında işaret varsa tembel iner. Profilin site sayfasında
  `kmGrid`'i doğrudan kullanan proje sayfa betiğine `import '@/ui/site-widgets.css'` eklemeli (yoksa tablo stilsiz).

## Eski MySQL / MariaDB'de 3.6 tabloları (2 Aralık)

- **Düzeltildi, ama 3.6–4.3 ile kurulmuş MySQL / MariaDB sitelerinde tablolar eksik olabilir.** `user_tokens` ve
  `user_passkeys` migration'ı `explicit_defaults_for_timestamp=0` ve katı kipteki sunucularda (MAMP'ın MySQL 5.7'si,
  bazı paylaşımlı hostingler) "1067 Invalid default value for 'expires_at'" ile düşüyordu; kurulum adresi ya da
  `deploy:local` uyarı verip geçiyordu. Belirti: şifremi unuttum ve geçiş anahtarıyla giriş "veritabanı hatası (DB-…)".
  → Düzeltmeli sürüme yükseltip kurulum adresini bir kez açın (yerelde `php artisan migrate`); Panel › Sistem
  Sağlığı "tablo güncellemesi bekliyor" demiyorsa tamam. SQLite ve PostgreSQL etkilenmez.

## Açık depo CI (1 Aralık)

- **Uçtan uca `collab.spec.js` ("kim burada") GitHub'ın makinesinde kararsız.** 4.2.0 ve 4.3.0 etiketlerinin koşusunda
  iki denemede de düştü (`toBeHidden`: öteki kişinin işareti beklenen sürede kalkmıyor), aynı commit `main`'de ve
  yeniden çalıştırınca geçti. Nabız aralığına bağlı bir bekleme; kod hatası değil.
  → Düşerse `gh run rerun <id> --failed`. Kalıcı çözüm: testte sabit süre yerine nabız aralığını kısaltan ayar.

## Projeleri 4.1.0'a yükseltirken çıkanlar (1 Aralık)

Dört proje (3.4 / 3.6 / 3.7 → 4.1.0) yükseltilirken bulunan üç çatı hatası düzeltildi; sonraki sürümle projelere gelir.

- **`.gitignore` dosyaları artık güncellemeyle gelir, ama yalnızca 4.1.0'dan sonraki paketle.** `kodmob.json` `merge`:
  çatının eksik satırları bölümüyle projenin dosyasının sonuna eklenir, projenin satırları kalır (`Upgrader::mergeLines`).
  4.1.0 ve öncesi paketle yükseltilen projede masaüstü / mobil kuralları (imza anahtarı, `google-services.json`) ve
  `storage/framework` çalışma anı dosyaları (`csp.json`, `module-routes.json`, `edge.json`) eksik kalmış olabilir.
  → 4.1.0'a elle yükseltilmiş projelerde satırlar elle eklendi.
  Kural silinmez: çatıdan kalkan satır projede kalır.
- **Sözleşmede (docs/contracts) rol listesi yalnızca hazır roller.** Önceden `kodmob:contracts` yerel veritabanındaki
  özel rolleri de yazıyordu, `ContractsTest` boş veritabanıyla ürettiği için düşüyordu (panelden
  rol eklenmiş projede). Seçeneği veriden gelen alan sözleşmeye `Field::enum(…)->documented(…)` ile ne yazılacağını söyler;
  doğrulama yine bütün rolleri kabul eder. Projenin kendi şemasında veriden gelen başka seçenek varsa aynısı gerekir.
- **Tarif, CRLF satır sonlu `site.config.js`'e de yazar.** Windows'ta git dosyayı CRLF'ye çevirmişse
  (`core.autocrlf=true`) tarif notu, masaüstü ve panel ayarı sessizce yazılmıyordu; artık dosyanın satır sonuyla
  eklenir. Başka yerde `"\n"` arayan metin değiştirici de aynı tuzağa düşer.
- **Araç paketlerinin uyum aralığı sürümle birlikte güncellenmeli.** `"kodmob": ">=3.7 <4"` yazan paket 4.x'te sessizce
  yüklenmez (Araç Pazarı'nda "uyumsuz"); testleri "sınıf bulunamadı" ile düşer. 5.0'da Kodmob'un paketleri `>=5.0 <6`
  (yeni ana sürümleriyle); projelerin kendi paketleri geçişte aynı aralığa çekilir ([4.x'ten 5.0'a](rehber/gecis-5.md)).

## Güvenlik sıkılaştırması (26 Kasım)

- **2000'den fazla farklı 404 adresi önbelleğe girmez:** sınırdan sonra bulunamayan adres her seferinde üretilir
  (sayfa yine 404 döner). İçerik değişince ve günlük temizlikte sayaç sıfırlanır; temizlik zamanlanmış görevle
  (cron) çalışır, cron yoksa dosyalar bir sonraki içerik değişikliğine kadar kalır.
- **Ayar yetkili özel rol artık paket kuramaz, güncelleyemez, kaldıramaz:** Araç Pazarı'nda araçları açıp kapatmaya
  devam eder; Keşfet'te "Yönetici kurar" yazar.
- **Kullanıcı yöneten Yönetici olmayan kişi** yalnızca yetkileri kendi yetkilerinin içinde kalan rolleri verir ve
  yalnızca böyle kullanıcıları düzenler. Daha önce verilmiş roller değişmez.
- **Adresten görsel en çok 3 yönlendirme izler;** alan adının herhangi bir kaydı (IPv6 dahil) iç ağdaysa indirilmez.

## Canlıya çıkış

- **Her sürüm geçişinde yeni tablolar gelebilir, ama sunucuda kendiliğinden oluşmaz.**
  → Zip'leri açtıktan sonra kurulum adresini (`/api/v1/setup?token=…`) bir kez açın. Bitince `.env`'deki `SETUP_TOKEN` satırını boşaltın.
- **Arama motorlarına açıklık tek anahtara bağlı: `kodmob-frontend/.env.production` `SITE_INDEXABLE` (şu an `true`).** Sayfaların noindex başlığını ve robots.txt'yi belirler. Bir deneme alanına paket yüklenecekse önce `false` yapıp yeniden build alın. Panel her zaman noindex.
- **Güncellemede zip'ler üzerine açılıyor, ama bazı klasörler silinirse veri gider.** `kodmob-core/.env`, `kodmob-core/storage/` ve `public_html/media/` korunmalı.
- **Zamanlanmış işler ve e-posta kuyruğu var, ama cron kurulmazsa eksik çalışırlar.** Cron yokken e-postalar yanıttan sonra aynı istekte gider (kaybolmaz ama başarısız olursa yeniden denenmez); Jarvis taramaları yalnızca panel açıkken ilerler; eski kayıtların silinmesi ve 404 kayıtlarının içeri alınması hiç çalışmaz. Durum: Ayarlar > Arka plan (son cron, bekleyen ve başarısız işler).
  → Hostinger > Cron Jobs: her dakika `schedule:run` (OKUBENI 9. adım). Kurduktan bir dakika sonra Ayarlar > Arka plan "Çalışıyor" demeli.
- **E-posta "sendmail" ile gidiyor, ama Hostinger'da çalışacağı denenmedi.** Panelde Ayarlar > E-posta > "Deneme gönder" sonucu ve hatası gösterir; gelmezse aynı sayfada SMTP girilir (smtp.hostinger.com, 465, SSL). Yerelde yalnızca "log" ve ulaşılamayan sunucuyla denendi.
- **Yapay zekâ OpenAI ve Gemini ile gerçek anahtarla hiç denenmedi; Claude yolu önceki koddan aynen taşındı.** İstek biçimleri sağlayıcıların resmî belgelerine göre (OpenAI Responses API, Gemini generateContent) ve testlerde sahte yanıtlarla sınandı. Önerilen model adları 18 Ekim 2026 tarihli; eskirse Ayarlar > Yapay zekâ'da "Modelleri getir" güncel listeyi çeker ya da model elle yazılır. Eski Jarvis Claude anahtarı yeni yapıya kendiliğinden taşınır.
- **SMS (NetGSM) gerçek hesapla hiç denenmedi.** İstek biçimi NetGSM'in resmi SDK'sıyla aynı (`/sms/rest/v2/send`, `/msgheader`, Basic auth) ve testlerde sahte yanıtla sınandı. Canlıda: Ayarlar > SMS'te kullanıcı adı, API şifresi, onaylı başlık → "Bağlantıyı dene" (kredi harcamaz) → "Deneme gönder". NetGSM panelinde IP kısıtlaması açıksa Hostinger sunucusunun IP'si izinli olmalı (yoksa hata kodu 30). SMS kapalıyken Kullanıcılar'da SMS düğmesi görünmez. Gönderim yetkisi yeni: **"Kullanıcılara SMS ve e-posta gönderme"** (`km_message_users`); Yönetici'de var, diğer rollere Roller ve İzinler'den verilir.
- **SMS metninde emoji ve GSM dışı karakter gönderilmez** (panel yazarken uyarır, sunucu reddeder); Türkçe harfli mesajda boy 155, birleşik mesajda 150 karakter. Boy sayısı operatöre göre değişebilir; panel "yaklaşık" gösterir. Mesaj metni ve numaranın tamamı hiçbir yerde saklanmaz (kayıtta `532*****67`).
  → Canlıda ilk iş deneme e-postası; ardından sitede bir deneme talebi gönderip Son gönderimler'de iki satır (bildirim, yanıt) görün.

## Çok site (ana site + alt siteler)

- **Alt siteler panelden (Yönetim > Siteler) ya da `php artisan kodmob:site create …` ile kuruluyor, ama alan adı yönlendirmesi elle.** Kurulumdan sonra alan adı sunucuda ana siteyle aynı klasöre bakmalı (Hostinger: alt alan adı → `public_html`; başka alan adı nameserver'ı Hostinger'a çevrilip ana siteye takma ad olarak eklenir). Yönlendirilmeden önce alan adı açılmaz; yönlendirildikten sonra kayıtta yoksa ana siteyi açar. Ayrıntı: [06 Yayın](gelistirici/06-yayin.md).
- **Yeni sürüm yüklenince alt sitelerin tabloları da güncellenmeli.** Ana sitenin kurulum adresi (`/api/v1/setup?token=…`) bunu kendisi yapar ve sonucu site site gösterir; panelde Siteler'de "Tümünü güncelle" ya da `php artisan kodmob:site migrate`.
- **"Kayıttan çıkar" veriyi silmez.** Alt sitenin veritabanı `kodmob-core/storage/sites/<anahtar>/` (SQLite) ya da kendi veritabanında, görselleri `public_html/media/<anahtar>/`'da kalır; tamamen silmek elle. Aynı anahtarla yeniden kurulunca site verisiyle geri gelir (ilk yöneticinin şifresi formdakiyle değişir).
- **Alt sitenin MySQL/PostgreSQL şifresi `APP_KEY` ile şifreli saklanıyor** (`storage/sites.json`). `APP_KEY` değişirse alt sitelerin veritabanı bağlantısı kopar; SQLite alt siteler etkilenmez.
- **Site Sihirbazı (Siteler > Yeni site) yapay zekâyla hiç denenmedi; testler sahte motorla.** Ayarlar > Yapay zekâ'da anahtar girilince ilk önerinin metinleri gözden geçirilmeli. Sihirbaz rakam, yıl, müşteri adı uydurmamak üzere yönlendiriliyor, ama yapay zekâ yine de hata yapabilir: kurulumdan sonra yeni sitenin panelinde Çoklu Dil > Metinler'den kontrol edin (özellikle ana sayfadaki istatistik kutuları). Hizmetler taslak olarak eklenir; yayınlanmaları gerekir.
- **Sihirbazın yapay zekâ maliyeti:** öneri başına bir büyük çağrı (148 metin) + seçilen her ek dil için bir çeviri çağrısı. Anahtar ana sitenin (alt projeler de ana projenin yapay zekâ ayarını kullanır).
- **Alt site varsayılan olarak ana sitenin derlemesini kullanıyor (ortak tema): adresleri kendisinin; site adı, logo (yazı ya da görsel), ana renk ve koyu bant rengi alt sitenin panelinde Ayarlar > Kimlik'ten verilmeli, verilmezse ana sitenin adı ve rengi görünür.** Sayfa metinleri (ana sayfa başlıkları vb.) alt sitenin panelinde Çoklu Dil > Metinler'den değişir. Şablon ve yerleşim farkı için alt sitenin kendi derlemesi: `kodmob-frontend/sites/<anahtar>/` (bkz. `kodmob-frontend/sites/README.md`), sonra build + yükleme.
- **Renkler `theme.css` ile geliyor (`/api/v1/theme.css?v=…`), ama yalnızca belirteçlere bağlı yerlerde.** Ana renkten açık/koyu tonlar tarayıcıda türetilir (color-mix: 2023 sonrası tarayıcılar). WhatsApp düğmesi, cihaz çizimleri ve panelin kendi renkleri değişmez. Çok açık bir ana renk seçilirse düğmedeki beyaz yazı okunmaz; panel uyarmıyor.
- **Kimlik ayarı derlemedeki adı kabukta metin olarak arayıp değiştiriyor.** Sayfa metinlerinde markanın adı geçiyorsa (ör. "Kodmob Yazılım'ın …") o da değişir. Ad kısa ve yaygın bir kelimeyse (ör. "Site") beklenmedik yerler de değişebilir; derlemedeki ad markaya özgü olmalı.
- **Alt projeler e-posta, SMS ve yapay zekâ ayarını ana projeden alıyor, ama kendi ayrı ayarları olamıyor** (Sistem Ayarları'nda bu sekmeler yalnızca ana projede). Alt projenin veritabanında bu özellikten önce girilmiş değer varsa yok sayılır, silinmez. Gönderen adı ve adresi de ortak: alt projenin e-postaları ana projenin göndereniyle çıkar. `kodmob:site export` ile ayrı kuruluma taşınan proje bu ayarları götürmez; yeni kurulumda yeniden girilmeli. Arka plan ve Yedekleme proje başına.
- **Kayıtlı olmayan alan adı ana siteyi açar** (bugünkü davranış). Bir alt sitenin alan adı `sites.json`'da yanlış yazılırsa o adreste ana site görünür; veri karışmaz.
- **`php artisan config:cache` çok siteyle kullanılmamalı.** Önbelleklenmiş yapılandırmada günlük, görünüm ve önbellek yolları ana sitenin depolamasında kalır (veritabanı ve site kökü yine doğru seçilir). Paket bunu zaten çalıştırmıyor.
- **Tek cron bütün siteleri çalıştırıyor, ama sırayla ve aynı süreçte.** Ana sitenin `schedule:run`'ı her dakika alt siteleri dolaşır (`sites:schedule`): her birinin nabzı, kuyruğu (e-postalar), otomatik yedeği ve günlük temizlikleri kendi veritabanında. Çok sayıda alt site ya da uzun kuyruklarda bir tur bir dakikayı geçebilir (üst üste binmez, bir sonraki dakikaya kalır). Cron kurulmadıysa hiçbir sitede çalışmaz (alt sitelerde de Ayarlar > Arka plan "Hiç çalışmadı" der).
- **Alt site ayrı kuruluma taşınabiliyor: `php artisan kodmob:site export <anahtar> --to=<klasör>`** (SQLite dosyası, depolama, görseller ve adımlar; MySQL/PostgreSQL alt site için `--db="…"` hedefi). Yalnızca komut satırından; panelde düğmesi yok. Yeni kurulumda `MEDIA_URL=/media/<anahtar>` yazılmazsa içerikteki görseller kırılır (OKUBENI.txt'te).

## Yapay zekâ görünürlüğü (SEO > Yapay zekâ)

- **Yapay zekâ botlarının ziyaretleri sayılıyor, ama yalnızca kimlik bilgisine (User-Agent) göre.** Kendini "GPTBot" diye tanıtan sahte bir tarayıcı da sayılır; botların IP aralıklarıyla doğrulama yapılmıyor. Sayılar yön gösterir, kesin değildir.
- **Google'ın Gemini'si ve yapay zekâ özetleri ayrı görünmüyor.** Bunlar Googlebot'la gelir; tabloda "Arama motoru" satırında. Apple Intelligence da Applebot'la.
- **Kayıt 2.4 ile başladı; geçmiş yok.** Ham kayıt `kodmob-core/storage/framework/seo/ai.log` (5 MB'ta durur), saatlik cron ya da panel açılınca özet tabloya alınır; 180 günden eskisi silinir. Cron yoksa ve panel uzun süre açılmazsa dosya 5 MB'ı doldurup yeni ziyaretleri kaçırabilir.
- **Kayıt için SEO açık ve "Yapay zekâ görünürlüğü" alt modülü açık olmalı** (SEO > Genel bakış; varsayılan açık). Güncellemeden sonra kayıt, ilk sayfa üretiminde (ya da kurulum adresiyle) kendiliğinden başlar.
- **İçerik hazırlık puanı kural tabanlı** (özet, içerik uzunluğu, ara başlıklar, güncellik, görsel açıklamaları, noindex); yapay zekâya sorulmuyor, ücretsiz. "Yapay zekâ bu sayfayı kaynak gösterir" garantisi değildir.

## Kod kalitesi

- **Mimari kurallar otomatik denetleniyor (`tests/Feature/ArchitectureTest.php`), ama izin listeleriyle.** Yetkisiz uç, tanımsız yetki, işlem geçmişinde başlığı olmayan rota, çekirdekten modüle yeni bağımlılık, site değişiminde sıfırlanmayan statik önbellek, `Core\Database` dışında sürüme özgü SQL testi düşürür. Bugünkü istisnalar listede gerekçesiyle duruyor; liste büyümemeli.
- **Statik analiz (Larastan seviye 5) CI'da, ama 44 eski uyarı `phpstan-baseline.neon`'da donduruldu** (çoğu tür açıklaması eksikliği; 6'sı çatının deposundaki paketlerde). Yeni kod uyarısız olmalı; eskiler düzeltildikçe baseline yeniden üretilir ve `StaticAnalysisTest`'teki sınır indirilir (büyüyemez). Analiz `app/`, `routes/` ve kurulu paketleri (`extensions/`) tarar.
- **`phpstan-baseline.neon` çatının dosyası: projenin kendi eski uyarıları (`app/Project`, projenin kendi paketi) `kodmob-core/phpstan-project.neon`'a alınır** (projenin dosyası, güncelleme dokunmaz; üretme komutu `phpstan-project.php`'de). Yeni kodda uyarı baseline'a değil, düzeltmeye gider. `--generate-baseline`'ı dosya adı vermeden çalıştırmayın: çatının baseline'ını ezer, commit kancası durdurur.
- **Ön yüzün katmanları da denetleniyor (`kodmob-frontend/tests/framework-layers.test.mjs`), ama izin listesiyle ve yalnızca çatının deposunda.** Çatının `src/`'si bugün şu paketleri adıyla biliyor: panelin Talepler kısayolları ve rehberi, Genel bakış'ta "Yeni görev", üye arayüzü (portal) ile sitenin üye bileşeni ve alt menüsü (Üyelik, Mesajlar), harita bileşeni (Harita). Liste büyümez; paket kendini yuvayla ya da kancayla katınca satır silinir.
- **Uçtan uca testler Kodmob'un paketlerini sınar, ama yalnızca kurulu olanları (6 Aralık):** `e2e/run.mjs` `.e2e/extensions`'a kurulu paketlerden Kodmob'un ücretsiz olanlarını (tam derlemede örnek paketi de) kopyalar; profilin modül listesinde olmayanlar kapalı başlar (`kodmob:e2e-reset --off`), senaryosu kendisi açar. Açık depoda Kodmob'un paketleri yok (Keşfet'ten kurulur): Talepler, Bülten, Kim burada… senaryoları orada atlanır (`requires({ packages })`), CI'de görünmez. Ücretli paket (lisans kilidi) ve topluluk paketleri uçtan uca sınanmaz. Ne yapmalı: paketi değiştiren iş bu depoda `npm run e2e` ile doğrulanmalı.
- **Yapay zekâ araçları için kurallar kökte `CLAUDE.md`'de** (diğer araçlar `AGENTS.md` üzerinden). Mimari değişince bu dosya da güncellenmeli; yoksa yapay zekâ eski kurala göre çalışır.

## Build ve sürüm

- **Sürüm üç yerde (kodmob-frontend/package.json, kodmob-core/config/kodmob.php, kökteki kodmob.json), ama `node build.mjs --bump` üçünü birlikte yükseltir.** Elle değiştirilirse paket "sürümler farklı" diye durur.
- **Çatı güncellemesi (`kodmob:upgrade`) var, ama yalnızca kilidi olan projede.** Kilit (`kodmob.lock.json`) kurulu sürümü ve dosya özetlerini tutar; yoksa güncelleme durur. Bu depo çatının kendisidir, kilidi yoktur; `kodmob:pack` paketi buradan üretir. Güncelleme çatı dosyalarının tamamını değil, projede değişmemiş olanları yeniler; değişmiş olanın yenisi `*.kodmob-new` olarak yanına gelir.
  → Güncellemeden önce commit; sonra `composer install`, `php artisan migrate`, `npm ci`, `npm run build`, testler.
- **`--bump` sürümü yükseltiyor, ama bunu testlerden önce yapıyor.** Testler geçmezse sürüm yükseltilmiş kalır.
  → Testleri geçemeyen build'den sonra sürümü elle geri alın ya da tekrar build alın.
- **Paket yerel içeriği de alıyor, ama yerel MySQL kapalıysa yalnızca uyarı verip içeriksiz paket üretiyor.**
  → İlk kurulum paketi alırken çıktıda `ilk içerik: …` satırını kontrol edin.
- **Sürüm iki dosyada tutuluyor (`kodmob-frontend/package.json` ve `kodmob-core/config/kodmob.php`).** Paketleme betiği ikisini karşılaştırıyor, ama elle düzenlenirse ikisi birlikte değiştirilmeli.
- **Panel görünümleri ilk açıldıklarında iniyor (ilk yük gzip ile 37 KB), ama yeni görünüm `src/panel/views.js`'e eklenmezse açılmaz.** Kabuk yalnızca giriş, menü, bildirimler ve medya penceresini taşır; zengin metin düzenleyici (TipTap, ~390 KB) yalnızca düzenleyicide iner, boşta önceden indirilir. Yeni sürüm yüklendiğinde eski dosya bulunamazsa panel sayfayı bir kez yeniler.
  → Yeni ekran: `views.js`'e yükleyici (şablondaki x-data adlarıyla) ve `index.njk`'ye x-if.
- **İkon seti ayrı dosyada (`assets/img/icons-<hash>.svg`, sayfalar ~16 KB küçüldü), ama JS'te üretilen ikon başvurusu `iconHref()` ile yazılmalı.** Şablonlardaki `#i-…` yazımlarını build kendisi çevirir; JS'te elle `'#i-ad'` yazılırsa canlıda ikon görünmez (geliştirmede görünür, çünkü orada set sayfaya gömülü). İlk ziyarette ikonlar dosya inene kadar bir an boş kalabilir.

## Yedekleme

- **Otomatik yedek var (Ayarlar > Yedekleme), ama kapalı gelir ve cron ister.** Açılınca her gün ya da haftada bir içerik + görsellerin asılları tek zip'te `kodmob-core/storage/app/backups/auto/`'da tutulur (son N); zip panelden indirilir ya da geri yüklenir (görseller de gelir). Sunucu kaybolursa sunucudaki yedek de gider.
  → Açın ve "Uzak depoya da gönder" ile S3 uyumlu bir depo bağlayın (Cloudflare R2 ücretsiz katmanı yeterli: uç adresi, kova, erişim ve gizli anahtar; "Bağlantıyı dene"). Gizli anahtar APP_KEY ile şifreli; APP_KEY değişirse yeniden girilmeli. Gerçek bir depoyla henüz denenmedi (imza AWS'nin resmi örneğiyle doğrulandı).
- **Uzak depoya giden yedek yedek şifresiyle şifreli; şifre kaybolursa uzak yedek açılamaz.** Şifre sunucuda mühürlü
  (APP_KEY ile) durur ve panele geri gelmez: bir parola yöneticisinde saklayın. Sunucudaki zip şifresiz (sunucu
  veritabanıyla aynı güven düzeyinde). Şifreli kopya panelden yüklenir; barındırmanın yükleme sınırını aşan büyük yedek
  (görsellerle) dosya yöneticisiyle `kodmob-core/storage/app/backups/auto/`'ya konup listeden geri yüklenir.
- **Yedekte kişisel kayıtlar (siparişler, talepler, aboneler) var.** Otomatik ve anlık yedekte hep; elle indirilen
  yedekte yalnızca "Kişisel kayıtları da ekle" işaretliyse. Geri yüklemede kutu işaretsiz gelir: işaretlenirse
  sitedeki siparişler yedektekilerle **değişir** (yedekten sonra gelen siparişler gider; öncesi anlık yedekte).
  Talep ekleri ve sipariş e-postaları yedekte yok.
- **Elle "Yedeği indir" JSON'u görselleri içermiyor.** Yalnızca adresleri ve alt metinleri tutar; başka siteye taşırken görseller adreslerinden indirilir. Görselli yedek için otomatik yedeğin zip'ini kullanın.

## Panel ve hesaplar

- **Şifremi unuttum çalışıyor, ama yerelde e-posta gitmez** (`MAIL_MAILER=log`: bağlantı e-posta günlüğüne,
  `storage/logs/laravel.log`'a düşer; güvenlik için ekranda gösterilmez). SMS sağlayıcısı ayarlıysa kod yerelde de
  gider; SMS aracı kapatılmış olsa da sağlayıcı ayarlı kaldıkça sıfırlama kodu gönderilir (kişinin isteğiyle, saatte en
  çok 3). Telefonu doğrulanmış sayılmaz: panel kullanıcısının telefonunu kendisi ya da yönetici girer. Doğrulayıcı kodu
  ya da yedek kodla yenileme telefona sahip olmakla eşdeğer (SMS gibi); kişiye "şifreniz değiştirildi" e-postası gider.
- **Geçiş anahtarı yalnızca alan adında ve güvenli bağlantıda çalışır:** HTTPS ya da `http://localhost`; IP adresinde
  (`http://127.0.0.1:8090`) tarayıcı izin vermez, giriş ekranı nedenini ve localhost adresini yazar. Anahtar alan adına
  bağlıdır: site başka alan adına taşınırsa (ya da localhost'ta eklenen anahtar canlıda) yeniden eklenmeli. Kullanıcılar
  yedeğe girmediği gibi geçiş anahtarları da girmez.

- **Menü proje odaklı yeniden düzenlendi (Temel / Proje modülleri / Proje Ayarları / altta Sistem), ama panelden kendi menüsü kaydedilmiş roller eski gruplarını görür.** Kaydedilmiş rol menüsü değişmez (bilinçli); eski "Ayarlar" öğesi Proje Ayarları'nı açar. Yeni düzen için Roller ve İzinler › Yan Menü'de "Varsayılana dön".
- **Ayarlar ikiye ayrıldı; alt projede E-posta, SMS ve Yapay zekâ ana projeden geliyor, ama Arka plan ve Yedekleme proje başına.** Ayrıntı: Çok site bölümü.
- **Proje seçiciden alt projeye yeniden giriş yapmadan geçiliyor, ama yalnızca orada aynı e-postalı etkin bir yönetici varsa.** Her projenin kullanıcıları ayrı; eşleşme e-postayla ve yöneticiler arasında. Eşleşme yoksa uyarı çıkar ve o projenin giriş ekranı açılır. Geçiş anahtarı tek kullanımlık ve 60 sn; hedefin iki adımlı doğrulaması sorulmaz (ana projenin projeleri yöneten kişisi alt projeyi zaten yönetebiliyor). Yeni tablo `handoff_tokens` (yeni göç): canlıda kurulum adresi (`/api/v1/setup`) alt projelerin tablolarını da günceller.
- **Araç Pazarı'nda çatının araçları panelden ekleniyor ve kapatılıyor (çalışma anında, proje başına), ama bilgi projenin depolamasında, yedekte değil.** Keşfet › Projeye ekle derleme gerektirmez; eklenen ve kapatılan araçlar `storage/framework/modules.json`'da (`added`, `disabled`). Yedekten yeni kuruluma dönülünce panelden eklenen araçlar yeniden eklenir (içerik türlerinin kayıtları, ör. ürünler, yedekte; siparişler, rezervasyonlar ve bülten aboneleri yedeğe girmez). Profilde (`profile.modules`) yazılı araç panelden çıkarılmaz, yalnızca kapatılır. Topluluk paketleri hâlâ komutla kurulur (aşağıda).
- **Araçların site adresleri her projede ayrılmış:** `/magaza/`, `/sepet/`, `/odeme/`, `/siparis/`, `/satis-sozlesmesi/`, `/turlar/`, `/oteller/` (ve dillerdeki karşılıkları) araç kapalıyken 404 döner; aynı adresle blok sayfası açılamaz (sitenin sayfası önce gelir). Profil bu rotaları kendisi yazarsa onunkiler geçer; hiç istemeyen profil `site.config.js`'te `toolPages: false` (o zaman panelden eklenen aracın site sayfası olmaz).
- **Topluluk araçları paket olarak kuruluyor (`kodmob:add`, `kodmob-core/extensions/<anahtar>/`), ama yalnızca geliştirme bilgisayarında, komutla.** Paket sunucuda çatıyla aynı yetkiyle çalışır (veritabanı, dosyalar): yalnızca güvendiğiniz paketi kurun; "Doğrulanmış" yalnızca incelenen sürüm içindir. Kurulan paket bütün projelerde açık başlar (her projede Araç Pazarı'ndan kapatılır). Panel sayfası olan paket için `tv`'de yeniden derleme, tablosu olan için `migrate` (canlıda kurulum adresi) gerekir. Ayrıntı: [arac-paketi.md](arac-paketi.md).
- **Paket kaldırmak elle:** Araç Pazarı'nda kapatıp klasörü silin, derleyin. Tabloları ve verisi kalır. Çatı sürümü yükselince paketin uyumu (`kodmob` alanı) tutmazsa paket yüklenmez; Araç Pazarı nedenini yazar.
- **Topluluk kataloğu (`kodmob-core/resources/marketplace/catalog.json`) şimdilik boş.** Açık depo yayına girince araçlar çekme isteğiyle eklenecek. Paketten içerik türü, site sayfası ve Composer bağımlılığı henüz desteklenmiyor. Paketin panel şablonundaki Tailwind sınıfları yalnızca `kodmob-core/extensions` taranarak üretilir (`KM_EXTENSIONS` ile başka klasör kullanılırsa çatıda olmayan sınıf çıkmaz).

- **Çok kullanıcılı rol sistemi var, ama Yönetici rolü kilitli ve son yönetici pasife alınamıyor.** Bu bilinçli bir tercih: tek yönetici hesabının şifresini kaybederseniz yalnızca SSH ya da veritabanı ile girebilirsiniz.
  → Canlıda en az iki yönetici hesabı açın.
- **`kodmob:admin` komutuyla şifre sıfırlanabiliyor, ama Windows konsolunda Türkçe harfli şifre bozuluyordu.** Komut artık bu durumda uyarıp duruyor. Türkçe harfli şifreyi panelde Profilim'den belirleyin.
- **Hatalı girişler korumalı, ama kendi kendinizi de kilitleyebilirsiniz.** 5 hatalı denemede kullanıcı adı ve IP 15 dakika kilitleniyor.
  → Kilit Güvenlik sayfasından açılabilir.
- **Panel adresleri yol tabanlı (`/panel/ayarlar/yedekleme`), ama sunucu kuralına bağlı.** `public_html/.htaccess`'teki panel kuralı yüklenmezse derin bir adreste sayfa yenilemek 404 verir (paketle gelir; elle düzenlenirken silinmemeli). Rota tablosu `kodmob-frontend/src/panel/routes.js`; yeni sayfa eklenirken `kodmob-core/tests/fixtures/panel-urls.json`'a örnek eklenmeli (`npm test` denetler).
- **Eski `/panel/#/…` bağlantılar çalışıyor, ama yalnızca uyumluluk katmanı sayesinde.** Gönderilmiş talep e-postaları ve eski Jarvis mesajları bunlara dayanıyor; `routes.js` `fromLegacyHash()` ve `PanelUrl::fromLegacyHash()` silinmemeli.
- **Tablolarda canlı şerit var ("1 yeni kayıt · 1 güncelleme"), ama yalnızca nabız dosyası okunabiliyorsa ve olay defterinde kayıt varsa.** Değişiklikler İşlem Geçmişi kayıtlarından okunur; eski kayıtlar saklama süresiyle silinince uzun süre açık kalan tablo "Liste uzun süredir güncellenmedi" der ve tıklayınca yenilenir.
- **Projeler, Hizmetler ve Referanslar sürükle-bırakla sıralanıyor, ama yalnızca arama/süzgeç yokken, "Sıra"ya göre sıralıyken ve bütün kayıtlar tek sayfadayken.** Değilse tablonun üstünde ipucu ve "Sıraya göre göster" çıkar. Liste satırları artık bağlantı değil; kayıt "Düzenle" ile açılır (orta tıkla yeni sekme yok).
- **Tablo gruplaması (blogda dil grupları) sayfadaki satırları bir araya alıyor, ama sunucu kaynaklı tablolarda grup sayfa sınırında bölünebilir.** Bellek içi kaynakta (`localSource({ group })`) bölünmez.
- **Süzgeçler adreste duruyor, ama yalnızca tek tablolu sayfalarda** (içerik listeleri, Talepler, İşlem Geçmişi, Kullanıcılar). SEO ve Güvenlik sekmelerindeki tablolarda henüz yok.
- **Oturum jetonları kalıcı depoda değil, ama CSP'de Alpine için `'unsafe-eval'` hâlâ açık.** Yenileme jetonu HttpOnly `km_refresh` çerezinde (JavaScript okuyamaz), erişim jetonu (≤1 sa) sekmenin sessionStorage'ında; sekmeler arası yenileme kilitli, döndürmede 60 sn ödünç süresi var. `@alpinejs/csp` denendi: ifade ayrıştırıcısı ok fonksiyonlarını ve `?.`'yı desteklemiyor, panelde yüzlerce ifade yeniden yazılmadan geçilemez. Koruyanlar: betik yalnızca kendi alan adından, içerikteki `x-*`/`@` öznitelikleri HtmlSanitizer'da atılır.
  → Açık bir panel sekmesi güncellemeden sonra bir kez çıkış-giriş isteyebilir (eski sürümün depodaki jetonu bir kez kabul edilip silinir).
- **İki adımlı doğrulama var (Profilim), ama zorunlu değil.** Güvenlik denetimi kapalı olan yöneticileri uyarır. Telefonunu kaybeden kullanıcı yedek koduyla girer ya da yönetici Kullanıcılar'dan sıfırlar (oturumları da kapanır). Yedek kodla giriş Güvenlik kayıtlarına düşer.
  → Canlıda bütün yöneticilerde açın.
- **Kullanım Kılavuzu var (Diğer İşlemler ve hesap menüsü › Kullanım Kılavuzu; tur + rehberler), ama rehber metinleri elle yazıldı.** Tur kişinin menüsünden kendiliğinden kurulur; menüye yeni sayfa eklenince tur metni gerekir (`npm test` yakalar). Rehberler (`kodmob-frontend/src/panel/guides/*.html`: başlangıç, site, talepler, yönetim) ekranlar değişince kendiliğinden güncellenmez; rehberdeki bağlantıların geçerliliği test edilir, metnin doğruluğu edilmez. Tur sayfa her açıldığında başlar (paylaşılan `?rehber=` bağlantısıyla gelince başlamaz).
  → Ekranı değişen bir işten sonra ilgili rehberi de güncelleyin.
- **Sistem Sağlığı var (Yönetim › Sistem Sağlığı), ama yalnızca anlık okur: geçmiş tutmaz, kendiliğinden uyarmaz.** Aylık rapor kapalı gelir; rapor alıcısı yazılmadıkça Bildir çalışmaz. Paylaşımlı hostingde "Disk boş / toplam" sunucunun diskidir, hesabın kotası değil. Hata kodu (`DB-…`, `ERR-…`) yalnızca beklenmeyen hatada (500) üretilir; son 50 kayıt sitenin depolamasında dosyada tutulur, SQL parametreleri yazılmaz. Gizli bir aylık e-posta kanalı bilinçli olarak yok: alıcı ve aylık gönderim Ayarlar › Sistem sağlığı'nda görünür ve kapatılabilir.
  → Canlıda rapor alıcısını yazın; müşteri kurulumunda `.env` `HEALTH_REPORT_TO` ile önceden verilebilir.
- **Jarvis sohbeti çalışıyor, ama bilinen son durumda (11 Ekim) yalnızca sahte bağlantıyla denendi.**
  → Gerçek API anahtarıyla bir kez uçtan uca deneyin. Talep sahiplerinin kişisel verileri yapay zekâ sağlayıcısına gönderilmez; bu kural korunmalı.
- **Çakışma koruması yalnızca içerik düzenleyicisinde** (sayfalar, blog, içerik türleri). Görev, kullanıcı ve projenin
  kendi kart formları henüz korumasız: aynı anda kaydedilirse son kaydeden geçerli. Sürüm saniye duyarlı: aynı saniyede
  iki kayıt ayırt edilmez. "Yine de kaydet" ötekinin değişikliğini siler (alan alan birleştirme yok).
  → Diğer formlara `EditGuard::assertFresh` + `If-Match` eklenmeli (docs/birlikte-calisma-raporu.md).
- **Birlikte çalışma (modül `collab`) personelin hangi ekranda ve alanda olduğunu gösterir: bir tür izleme.** Kayıt
  tutulmaz, ama açmadan önce personel bilgilendirilmeli (KVKK). Oda adını bilen panel kullanıcısı, yetkisi olmayan bir
  kaydı açanların adını görebilir (kaydın içeriğini değil). Sekme kapanınca çıkış `keepalive` ile gider; gidemezse kişi
  en çok iki denetim aralığı + 15 sn "burada" görünür.
  → Yalnızca güvenilen ekipte açın; aralıklar Sistem Ayarları › Birlikte çalışma.
- **Sık görünüm (`panel.density: 'compact'`) iş ekranlarında (liste, detay, pencere, rapor, genel bakış) denendi, ama
  sayfa düzenleyici, medya kitaplığı, ayar sayfaları ve Jarvis gözle denetlenmedi.** Ölçüleri `rem` / sınıfla verilen
  her şey orantılı küçülür; `px`'le sabit verilmiş yerde hizasızlık olabilir. Hedefler fare için küçük (28px düğme ve
  alan): dokunmatik ekranda "rahat" seçilmeli.
  → Kişi kullanıcı menüsünden "Görünüm: rahat"a döner; görülen sorun `styles/panel/compact.css`'te düzeltilir.
- **Tabloda sağ tık satırın işlemlerini açar, tarayıcının menüsünü değil** (işlemi olan satırda). Hücredeki metin yine
  seçilip Ctrl+C ile kopyalanır; bağlantı ve alanlarda tarayıcının menüsü kalır.
- **"Zayıf şifreye izin ver" kuralları kapatır** (yalnızca 4 karakter aranır): çevrim dışı kurulum için. İnternete açık
  kurulumda kullanılmamalı; işlem geçmişinde "zayıf şifreye izinle" diye görünür. Kişinin kendi şifresini Profilim'den
  değiştirmesi yine tam kurala bağlı.
- **`kodmob:login` şifresiz giriş bağlantısı üretir; canlıda (`APP_ENV=production`) kapalı.** Yerel `.env`'i canlıya
  kopyalanan (APP_ENV=local kalmış) kurulumda komut satırına erişen herkes panele girebilir.
  → Canlıda `APP_ENV=production` olduğunu Sistem Sağlığı'ndan denetleyin.

## Modüller ve profil (20 Ekim, açık kaynak 1. aşama)

- **Açık modüller ve içerik türleri artık sitenin profilinde (`kodmob-frontend/src/profiles/<ad>/site.config.js` `profile`), ama profil derlemeyle gelir.** Canlıda `.env` değişikliği gerekmez; kodmob.com'un profili bütün modülleri açar. Profil yoksa (eski derleme) hepsi açık kalır: yeni çekirdek, yeni derlemeden önce yüklense de bir şey kaybolmaz. `KODMOB_MODULES` yazılırsa profilin üstüne geçer.
  → Paketi yüklerken `public_html` ve `kodmob-core`'u birlikte yükleyin.
- **SMS ayrı yetki aldı (`km_manage_sms`), ama panelden değiştirilmiş özel roller bunu kendiliğinden almaz.** Yönetici etkilenmez. Önceden "Site ayarlarını değiştirme" yetkisiyle SMS sekmesini gören özel rol artık görmez.
  → Gerekirse Roller ve İzinler'den "SMS ayarları" yetkisini verin.
- **Varsayılan yan menü sadeleşti, ama kaydedilmiş rol menüleri değişmez.** Seyrek sayfalar (İşlem Geçmişi, Roller, Güvenlik, Siteler) Diğer İşlemler'de; Asistan üst bardaki Jarvis düğmesinde.
- **Profilde kapalı içerik türüne bağlı çekirdek yerleri türü atlıyor, ama profilin site sayfaları (ör. bir proje sayfası) türü varsayar.** Türü kapatmak sayfaları da kaldırmayı gerektirir; türsüz sade site için `profiles/starter`.
- **Başlangıç profili (`profiles/starter`) derleniyor ve sınanıyor, ama yasal metinleri (gizlilik, çerezler, KVKK) şablon.** Başlarındaki ŞABLON notu yeni projede kaldırılmadan önce metinler işletmeye göre doldurulmalı ve hukuken gözden geçirilmeli.
  → Deneme: `cd kodmob-frontend && npm run e2e -- --starter` (yalnızca başlangıç senaryosu; `kodmob-frontend/dist` son e2e derlemesiyle kalır: ardından `--no-build` kullanmadan derleyin).
- **İletişim formu talep olarak düşüyor ve hizmet seçimi istemiyor (`source: contact`), ama Talepler'de proje brifleriyle aynı listede.** Kaynak süzgeci "İletişim" ile ayrılır.
- **Her sayfada gelen hizmet listesi (alt bilgi) artık profilin `needs`'inden, ama yalnızca yeni derlemeyle.** Profilsiz eski derlemede hizmetler eskisi gibi her sayfada gelir; profil olup `needs` yazılmamışsa gelmez.

## Mağaza (commerce)

- **Mağaza isteğe bağlı ve kapalı başlar; açmak için Araç Pazarı › Keşfet › Projeye ekle** (ya da profilin `profile.modules` listesine `'commerce'`). Site sayfaları her derlemede hazır (araç kapalıyken 404); profil adreslerini değiştirmek isterse rotalarına `...commerceRoutes()` yazar (başlangıç profilinde böyle). kodmob.com'un profilinde Mağaza yok; Keşfet'te ilk kart olarak görünür.
- **Stripe ve PayTR artık çatıda değil, topluluk paketi** (K10; testleri paketin içinde). Keşfet'ten kurulur (Araç Pazarı › Keşfet ya da `php artisan kodmob:add stripe`). Ayar anahtarları aynı: önceden girilmiş anahtarlar paket kurulunca geri gelir. Yasal metinlerdeki paragrafları paketin kendisinde (`legal/`: KVKK, gizlilik ve müşteri aydınlatma metninde ödeme kuruluşu maddesi); paket kuruluyken gelir.
- **Stripe ve PayTR yazıldı ve testlerde sahte yanıtla doğrulandı, ama gerçek hesapla hiç denenmedi.** Canlıya almadan önce sağlayıcının deneme kipiyle (Stripe: sk_test_…, PayTR: Deneme kipi açık) baştan sona bir sipariş verin. Bildirim adresleri sağlayıcının panelinde elle tanımlanır: Stripe `https://<site>/api/v1/shop/payments/stripe` (olay `checkout.session.completed`, imza anahtarı whsec_… Proje Ayarları'na), PayTR `https://<site>/api/v1/shop/payments/paytr`. Bildirim gelmezse sipariş "Ödeme bekliyor"da kalır; panelden "Ödendi" yapılabilir.
- **Ödeme bildirimi tutar denetimli:** gelen tutar siparişten azsa sipariş ödendi sayılmaz (Sistem Sağlığı'nda hata kaydı). PayTR'de taksit farkı tutarı büyütebilir; büyük tutar kabul edilir.
- **API anahtarları (Stripe, PayTR) "gizli ayar":** mühürlü saklanır, panele, işlem geçmişine ve yedeğe girmez. Yedekten geri yüklenen ya da `APP_KEY`'i değişen kurulumda yeniden girilir. Panelden silinemez (yenisi yazılır; sağlayıcıyı kapatmak için Araç Pazarı).
- **Stok yarışı:** MySQL ve PostgreSQL'de sipariş verilirken ürün satırı kilitlenir; SQLite'ta kilit yok (yazma zaten tek sıra), çok yoğun eşzamanlı siparişte stok eksiye düşebilir.
- **Kargo tek ücret** (ücretsiz kargo alt sınırıyla); bölgeye / ağırlığa göre kargo, kargo firması tümleştirmesi, fatura PDF'i, e-fatura ve pazaryerleri yok (raporda sonraki aşamalar). Para birimi satış başladıktan sonra değiştirilmemeli (siparişler kendi para birimini saklar, ürün fiyatları dönüştürülmez).
- **Genel bakış'ta satış özeti yok** (siparişler Mağaza › Siparişler'de). Mesafeli satış sözleşmesi şablon metindir: yayından önce hukukçuya kontrol ettirin (Yasal belgeler).

## Sayfa düzenleyici ve bloklar (20 Ekim)

- **Canlıya yüklerken site kökündeki `.htaccess` de güncellenmeli.** Önizleme isteği (`?km-preview=`) güvenlik başlıklarını render.php'den alır (panelin çerçevesine izin); `km-blocks.json` dışarıya kapalıdır. Eski `.htaccess` kalırsa düzenleyicinin önizlemesi "çerçeveye izin yok" ile boş görünür.
- **Başlangıç profilinin ve kodmob.com'un ana sayfası artık bloklardan.** Ana sayfa metinleri Sayfalar ve Diller > Metinler'de görünmez; Sayfa düzenleyici'den değişir. kodmob.com'un bölümleri: Görselli karşılama, Referans logoları, Öne çıkan projeler, Hizmet kartları, Neden biz (profilin blokları) ve Süreç adımları, Son yazılar, Çağrı bandı.
- **Metinler'de daha önce değiştirilmiş ana sayfa metinleri kaybolmaz**: bölge hiç düzenlenmemişse sitede ve düzenleyicide o metinler görünür (bloğun ilk halinde metnin sözlük anahtarı var). Bölge düzenleyicide bir kez yayınlanınca metinler bloklardadır; Metinler'deki eski kayıt artık kullanılmaz.
- **Görselli karşılama ve Neden biz'de görsel seçilmezse sitenin kendi fotoğrafları** (proje ekranı, ofis) görünür; düzenleyicide seçilen görsel onların yerine geçer. Karşılamadaki yüzen kartlar ve kart yığını öne çıkan projelerden (Projeler'de "Öne çıkan"; yoksa bütün projeler).
- **Kayıt sayfası şablonu (ör. blog yazısı) o dilde yayında bir kayıt varken düzenlenir**; yoksa düzenleyici bunu söyler. Şablonun bölgeleri bütün kayıtlarda ortaktır.
- **Önizleme anahtarı 2 saat geçerli**; düzenleyici yenisini kendisi alır, uzun süre açık kalan sekmede sayfa değiştirmek yeterli.
- **Yapay zekâ (Jarvis):** yalnızca bloğun metinleri, sitenin adı / tanımı ve isteğiniz gider. Sonuç taslaktır; Ctrl+Z geri alır. Anahtar yoksa düğmeler görünmez.
- **Yerel test notu:** testler artık uygulama açılırken geçici depolamada (`LARAVEL_STORAGE_PATH`); yerel sitede Araç Pazarı'ndan kapatılan araç (storage/framework/modules.json) testleri etkilemez.
- **Blok sayfaları kökte (`/kampanya/`), sitenin sayfalarından sonra eşlenir.** Derlemeye sonradan aynı adla bir sayfa (rota) eklenirse blok sayfası açılmaz olur (sitenin sayfası kazanır); panel adres verilirken çakışmayı denetler, sonradan eklenen rotayı göremez. Dil önekleri ve sitenin klasörleri (panel, api, media…) adres olamaz.
- **Kökteki bilinmeyen tek parçalı adres (`/x/`) artık sayfa üretiminden 404 alıyor** (önce "blok sayfası var mı" bakılır). Büyük harfli adres (`/Kampanya/`) küçük harflisine 301 ile gider, kayıt yoksa orada 404 (kayıt sayfalarındaki gibi).
- **Taslak blok sayfası yalnızca düzenleyicinin önizlemesinde açılır.** Yayınla taslak sayfayı da yayına alır; içerik yayınlama yetkisi olmayan rolde bölümler yayınlanır, sayfa taslakta kalır (düzenleyici bunu söyler). Silme ve diller Blok sayfaları listesinde (Tüm İşlemler) ya da düzenleyicinin "Sayfa ayarları" düğmesinde.
- **Blok sayfasına bağlantı (`page:<kimlik>`) sayfa o dilde yayında değilse boş adres verir**; sayfa silinirse bağlantı da boşalır (bloğu güncelleyin). Kapalı ya da kurulu olmayan aracın sayfasına bağlantı da boştur (ör. Teklif hesaplayıcı paketi yokken `route:estimate`'e giden düğme görünmez).

## Rezervasyon profilleri (20 Ekim)

- **Turların verisi değişmedi** (aynı alan adları); yeni alanlar: paketler, program, dahil olmayanlar, öne çıkanlar, SSS, rehberlik dilleri. Tur sayfası artık bunları ve yeni rezervasyon kutusunu gösterir (telefonda altta fiyat çubuğu, dokununca alttan açılan sayfa).
- **Paket adları dil başına ayrı listede (`Paket adları`), fiyatlı paket listesiyle aynı sırada.** Paket silinir ya da yeri değişirse adlar listesini de aynı sıraya getirin; adı olmayan paket kısa adıyla görünür.
- **Gün biriminde (kiralama) tarih listesi yok**: ziyaretçi alış ve teslim günü seçer; teslim günü kapasiteden düşmez.
- **Projenin rezervasyonlu türü** (`kodmob:module … --bookable=person|day|fixed`) Mağaza ve Rezervasyon modülleri profilde açık değilse panelde düzenlenir ama sitede rezerve edilemez (fiyat adresi 404). Sayfa şablonu ve rota elle eklenir.
- **`commerce_bookings.tour_id`** artık rezerve edilen kaydın kimliği (tür ne olursa olsun); ad geriye uyum için kaldı. `persons` kapasiteden düşen miktar (kişi, adet, oda ya da 1 rezervasyon).

## Yerelde alt site (21 Ekim)

- **Yerelde alt site `anahtar.localhost` ile açılır** (Chrome, Edge, Firefox ek ayar istemez; hosts dosyası gerekmez). Panel bu bilgisayardayken yeni site formunda "Yerel deneme adresi" kutusu işaretli gelir. Safari ve bazı eski tarayıcılar `*.localhost`'u çözmeyebilir.
- Canlıya taşınacak sitenin gerçek alan adını da yazın; `.localhost` adresi canlıda zararsızdır ama işe yaramaz (panelden silinebilir).

## Tur ve otel sayfasının bölümleri bloklardan (21 Ekim)

- **Tur ve otel sayfasındaki bölümler (bilgiler, öne çıkanlar, olanaklar, program, dahil olanlar, SSS) artık Sayfa düzenleyicinin bölgesinde** (`tour.sections`, `hotel.sections`): sıralanır, gizlenir, başlıkları değişir, araya başka blok eklenir. Düzenleme **bütün turlara (otellere)** uygulanır; içerik yine her kaydın kendisinden.
- **"Kayıt sayfası" blokları yalnızca kayıt sayfası şablonunda eklenir**; başka sayfaya kopyalanırsa (Ctrl+C / V) orada kayıt olmadığından hiçbir şey göstermez.
- Projenin kendi rezervasyonlu türünün sayfası Rezervasyon paketinin yuvasını (`<!--km:slot booking.sections-->`) kullanabilir (5.0'dan önce `pages/shop/_booking-sections.njk`); bloklu hali için şablona `zone('<rota>.sections', …, [ilk bloklar])` yazılır.

## Oteller ve gece birimi (21 Ekim)

- **Oteller ayrı bir araç** (Araç Pazarı'nda "Oteller", Rezervasyon'a takılı): Keşfet › Projeye ekle Mağaza ve Rezervasyon'u da ekler; ya da profilin `modules`'ına `'hotels'` (başlangıç profilinde ekli; kodmob.com'da Mağaza kapalı).
- **Fiyat oda başı ve gecelik**: kişi sayısı fiyatı değiştirmez, yalnızca oda kapasitesine göre denetlenir (yetişkin + çocuk; bebek sorulmaz). Kişi başı fiyatlı konaklama (ör. kişi başı her şey dahil) için bugün kişi birimli tür (`--bookable=person`) ve paketler kullanılır.
- **Oda tipi başına adet (`Oda adedi`) ve toplam oda sayısı ayrı sınırlardır**; ikisinden dar olanı geçerli. Çıkış günü boş sayılır. Oda tipinin kısa adı değişirse eski rezervasyonlar o oda tipinin adedinden düşmez (kısa adı yayından sonra değiştirmeyin). Kısa adı boş oda tipi sırasıyla tutulur (`r1`, `r2`): satırların yeri değişirse sayım kayar; kısa adı her zaman yazın.
- **Oda adları dil başına ayrı listede (`Oda adları`), oda tipleri listesiyle aynı sırada** (paket adları gibi).
- **Sezon farkı giriş gününe göre** uygulanır (gece gece değil); sezona taşan konaklamada ilk gecenin sezonu bütün geceler için geçer.
- **Panelde satırlardaki para sütunu (paket ve oda fiyatı) önceden kuruş olarak görünüyordu**; artık "1500,00". Yeni sürümden önce panelden paket fiyatı düzenlenip kaydedildiyse fiyat 100 katına çıkmış olabilir: tur paketlerini kontrol edin.

## Jarvis Operatör (21 Ekim)

- **Jarvis artık panel verisini okuyor ve iş önerebiliyor, ama gerçek bir yapay zekâ anahtarıyla hiç denenmedi** (testler sahte sağlayıcıyla). Canlıda önce sohbette küçük bir öneriyle (bir yönlendirme) deneyin.
- **Okuma araçlarının sonucu yapay zekâ sağlayıcısına gider:** SEO özeti, 404 adresleri, içerik başlıkları, sistem ve çeviri sağlığı, yasal belge durumu. Talepler, siparişler, aboneler ve kullanıcılar araç değildir; 404 kaydındaki yönlendiren adresin yalnızca alan adı gider.
- **Yazma araçları yalnızca onayla çalışır** ve kullanıcının yetkisiyle sınırlıdır; onay bekleyen öneri varken sohbete yeni mesaj yazılamaz (önce onay / ret). Onaylanmamış öneriler kendiliğinden silinmez (sohbet açık kalır).
- **Araç listesi şimdilik iki yazma işi:** yönlendirme ekleme ve yazıyı çevirip taslak ekleme. Yayına alma, silme gibi işler bilinçli olarak yok.

## Yasal belgeler (21 Ekim)

- **Şablonlar hukuki görüş değildir.** Gizlilik, KVKK, çerez, kullanım koşulları ve satış belgeleri genel şablondur; yayından önce işletmenin gerçek veri işleme durumuna ve faaliyetine göre bir hukukçuya kontrol ettirin, gerekirse panelde Yasal belgeler'den özelleştirin.
- **Proje Ayarları › Yasal doldurulmadan metinlerde köşeli parantezli uyarı görünür** (unvan, adres, e-posta, yetkili mahkeme). Panelde Yasal belgeler sayfası eksikleri yazar.
- **Özelleştirilmiş metin sabittir:** sonradan açılan modülün bölümü (ör. Mağaza açılınca gizlilik politikasındaki alışveriş bölümü) ya da değişen firma bilgisi o metne eklenmez. Panel uyarır; "Şablona dön" ile güncel şablona bağlanır.
- **Çerez onay bandı yok:** çatı yalnızca zorunlu kayıtları kullanır (dil, tema, sepet, panel oturumu). Projeye analitik, reklam ya da gömülü içerik (YouTube, harita) eklenirse çerez politikasını özelleştirin ve onay bandı ekleyin.
- **Rezervasyon koşullarındaki iptal kuralı varsayılandır** (hizmet tarihinden 7 gün önceye kadar tam iade): işletmenizin kuralına göre özelleştirin; paket turlarda Paket Tur Sözleşmeleri Yönetmeliği'ni gözetin.
- **Mağaza'nın panelde Metinler'den değiştirilen satış sözleşmesi (`shop.terms.body`) taşınmadı:** kendi metninizi yazdıysanız Yasal belgeler › Mesafeli satış sözleşmesi'nde özelleştirin.
- **Paketin yasal paragrafı paketle gelir (6 Aralık, yerler ve parçalar):** Talepler, Bülten, Stripe ve PayTR'nin KVKK ve gizlilik metnindeki paragrafları, iletişim aydınlatma metni ve ticari ileti onayı paketin `legal/` klasöründe. Risk: yeni çatı eski paketle (Talepler, Bülten 1.2.0; Stripe, PayTR 1.1.0 öncesi) bu paragraflar olmadan çizilir, iki belge 404 döner, formun onay bağlantısı ana sayfaya gider; hata ya da uyarı yok. Ne yapmalı: çatıyla birlikte kurulu paketleri de güncelleyin; yükseltmeden sonra `/yasal/`'da iletişim aydınlatma metnini ve KVKK'nın veri tablosunu gözle denetleyin.
- **Profilin değiştirdiği genel belgede paketin parçası için yer olmalı:** profil `src/profiles/<ad>/legal/kvkk/` ile KVKK'yı kendi şablonuyla değiştirdiyse ve şablonda `{{{parts.data}}}` gibi yerler yoksa, sonradan kurulan paketin paragrafı o belgeye gelmez (hata yok). Yerlerin listesi: docs/gelistirici/09-yasal-belgeler.md.
- **Paketin belgesi derlenmiş yasal kabuğa çizilir:** başlık ve giriş sunucudan; profil `pages/legal/index.njk`'yi değiştirdiyse `<!--km:legal-title-->` ve `<!--km:legal-lead-->` işaretlerini tutmalı (yoksa paketin belgesinde başlık boş kalır).
- **İYS, VERBİS ve çevrim içi veri sahibi başvuru formu yok;** başvurular e-posta, KEP ya da dilekçeyle (KVKK metninde yazar).

## Bülten (21 Ekim)

- **Bülten gönderimi cron ister.** Gönderim her dakika zamanlanmış görevle parça parça sürer; cron yoksa yalnızca panelde Bülten sayfası açıkken ilerler (sayfa uyarır). Hosting › Cron Jobs: her dakika `schedule:run`.
- **Saatlik sınır proje başına** (Proje Ayarları › Bülten, varsayılan 100). E-posta hesabı bütün projelerde ortak olduğundan, birden çok projeden aynı anda bülten gidiyorsa sınırların toplamı barındırma firmasının sınırını aşmasın. Onay e-postaları sayılmaz.
- **Teslim edilebilirlik alan adının ayarına bağlı:** Gmail ve Yahoo toplu gönderende SPF, DKIM ve DMARC ister; bunlar alan adının DNS'inde (Hostinger › E-posta) yapılır. Bülten e-postaları List-Unsubscribe ve tek tık çıkma başlığını taşır.
- **Türkiye'de ticari elektronik ileti:** onay kutusu ve çift onay ispatı tutulur (onay tarihi, IP özeti), ama İYS'ye (İleti Yönetim Sistemi) kayıt ya da aktarım yapılmaz. Yükümlülüğünüz varsa onayları İYS'ye siz aktarırsınız. Onay metni bloğun "Onay metni" alanından değişir.
- **Aboneler ve bültenler yedekte kişisel kayıt** (talepler ve siparişler gibi; geri yüklemede ayrıca seçilir). Abone içe aktarma yok (onay ispatı olmayan liste yasal risk); panelden eklenen kişiye de onay e-postası gider.
- **Onay ve çıkma bağlantısı sitenin Bülten sayfasına gider** (`/bulten/`, `/en/newsletter/`). Bülten bir paket
  (`kodmob-core/extensions/newsletter`): sayfası paketten gelir, profilin `toolPages: false`'u onu etkilemez. Adresi
  değiştirmek isteyen tema aynı adlı (`newsletter`) rotayı kendisi yazar (o zaman sayfanın şablonu da temanındır).
- **Modül sayfasının adresi değişirse eski adres 301 almaz:** adres geçmişi (`url-history.json`) yalnızca derlemenin
  rotalarını izler. Paketlerin adresleri bu yüzden sürümler arasında değiştirilmez; değişmesi gerekirse modülün
  `boot()`'unda eski adres yönlendirmesi yazılır.
- **Modül sayfaları panel açılırken bir kez okunur:** Araç Pazarı'nda modül eklenince, kapatılınca ya da paket
  kurulunca panel olduğu adreste kendiliğinden yeniden açılır (bildirim ardından görünür). Başka sekmede açık kalan
  panel, yeniden yüklenene kadar eski menüyü gösterir.
- **E-posta sunucusu art arda 5 kez hata verirse bülten durur** (bildirim gelir, Sistem Sağlığı uyarır); ayar düzeltilip "Devam et" denince o aboneler yeniden denenir. Tek tük başarısız adresler atlanır ve "başarısız" sayılır; yeniden denenmez.
- **Onaylanmayan abonelik 7 gün sonra silinir.** Aynı adrese onay e-postası 10 dakikada bir gider; zaten abone olan adres formda aynı yanıtı alır (listede kim olduğu dışarıdan anlaşılmasın).

## Web uygulaması ve anlık bildirim (25 Ekim)

- **Anlık bildirim yalnızca https'te çalışır** (yerelde 127.0.0.1 / localhost da olur). Kişi her cihazda Bildirimler sayfasından "Bu cihazda aç" der; tarayıcı izin ister.
- **iPhone ve iPad'de yalnızca siteyi "Ana Ekrana Ekle" ile uygulama olarak ekleyince** (iOS 16.4+) bildirim gelir; Safari sekmesinde kart "desteklenmiyor" der.
- **Gönderim arka planda, tek deneme.** Cron yoksa aynı istekte, yanıttan sonra gider. Geç kalan bildirim yeniden denenmez; zildeki kayıt kalır.
- **Anahtar çifti proje başına ve bir kez üretilir** (Options'ta, özel anahtar mühürlü; yedeğe girmez). Veritabanı sıfırlanır ya da başka sunucuya yedekten taşınırsa anahtar yeniden üretilir: cihazlarda bildirim yeniden açılmalı.
- **Site üyelerine anlık bildirim altyapısı hazır** (`SendPush::to('member', …)`), ama üyelik gelene kadar bağlayan bir şey yok.
- **Proje ikonu PNG / JPG olmalı** (SVG işlenemez; derlemedeki favicon.svg kalır). Ortadan kare kırpılır. Tarayıcılar sekme simgesini günlerce saklayabilir; değişiklik yeni ziyaretlerde hemen görünür.
- **Service worker sayfaları saklamaz** (her açılış sunucudan; sunucunun sayfa önbelleği aynen çalışır), yalnızca adında sürüm izi olan dosyaları ve çevrim dışı sayfasını saklar. Çevrim dışı sayfası Türkçe ve İngilizce, sitenin stillerine bağlı değil (`public/offline.html`).

## Genel bakış kartları ve çok dilli panel (25 Ekim)

- **Kart düzeni kişiye özel ve projeye göre** (kullanıcının tercihi; alt projede ayrı). Yeni kart (yeni modül ya da araç) kaydedilmiş düzenin sonuna eklenir. Rol için varsayılan düzen yok: kişi düzenlemediyse yetkisi olan bütün kartlar katalog sırasıyla.
- **Panel dili metnin kendisiyle eşleşir.** Türkçe metin değişirse (yeni sürümde düzeltilen bir cümle) eski çevirisi tutmaz: "Eksikleri indir" ile tamamlanır. İçinde sayı ya da ad geçen metinler (`3 bildirim silindi`) ve rehberler (Kullanım Kılavuzu) Türkçe kalır.
- **Çeviri ekranda yapılır**: sayfa önce Türkçe çizilir, sözlük inince çevrilir (ilk açılışta bir an Türkçe görünebilir). Kişinin girdiği içerik (kayıt başlıkları, form değerleri) çevrilmez; aynı metin hem arayüzde hem bir kaydın başlığında geçiyorsa başlık da çevrilebilir.
- **Site ziyaretçisinin dili ayrıdır** (Sayfalar ve Diller); panel dili yalnızca yönetim panelidir. Diller bütün projelerde ortaktır.

## Güvenlik ve site üyeliği (25 Ekim)

- **Sızmış şifre denetimi dış servise gider** (api.pwnedpasswords.com; şifre değil, SHA-1 özetinin ilk 5 hanesi). Sunucu dışarıya çıkamıyorsa ya da servis yavaşsa (4 sn) denetim atlanır ve şifre kabul edilir. İstemezseniz Güvenlik › Ayarlar'dan kapatın.
- **Yeni cihaz uyarısı tarayıcı ailesi ve ağla tanır**: aynı tarayıcı başka şehirde (farklı ağ) yeni sayılır, uyarı gider; tarayıcının sürüm güncellemesi sayılmaz. İlk giriş ve projeler arası geçiş uyarı göndermez.
- **Zorunlu iki adımlı doğrulamayı açan yönetici de kapsamdaysa** kendi doğrulamasını açana kadar ayarlara dönemez (yalnızca Profilim açık). Önce kendi hesabınızda açın.
- **Üyelik e-postaları üyenin diline göre Türkçe ya da İngilizce**; başka dildeki üye İngilizce alır. Metinler kodda (`Modules/Members/Members.php`), panelden değişmez.
- **Siparişlerim e-postayla eşleşir** (doğrulanmış e-posta); misafir olarak aynı adresle verilmiş eski siparişler de görünür. Hesap silinince siparişler kalır (yasal saklama), üyelikle bağı kopar. Sipariş ayrıntısı bağlantısı yok (sipariş numarası ve durumu).
- **Hesabım bağlantısı sitenin menüsünde kendiliğinden yok**: profil üst bara ya da alt bilgiye `url('account')` ile ekler (araç kapalıyken adres yoktur).
- **Google ile giriş için** Google Cloud Console'da OAuth istemcisi (Web) ve yetkili yönlendirme adresi `<site>/api/v1/members/google/callback`. Doğrulanmış Google e-postası aynı adresli üyeye bağlanır.
- **Doğrulanmamış ve hiç giriş yapılmamış kayıt 30 gün sonra silinir** (başkasının adresiyle açılmış olabilir).

## Ölçek: içerik dil indeksi (26 Ekim)

- **Adresle kayıt, kimlikle kayıt ve sınırlı liste artık kayıt sayısından bağımsız (20 bin kayıtta 343 → 1,2 ms), ama sınırsız liste hâlâ türün bütün yayındaki kayıtlarını sayfaya gömer.** Rotanın `needs`'inde sınır yazılmayan tür (`needs: ['projects']`) ve profilin her sayfada gelen türleri (`profile.needs`) eskisi gibi hepsi. Kayıt sayfasında türün listesi en çok 24 kayıt (`PageData::RELATED`).
  → Kalabalık türde rotaya sınır yazın (`'posts:3'`); liste sayfasına `list` (sayfalı adresler; docs/gelistirici/03-modul.md). Panel listesi, site haritası ve yedek de bütün kayıtları okur (Faz 2).
- **Dil indeksi (`content_locales`) `contents.data`'dan türetiliyor, ama yalnızca çatının yazma yolları (ContentRepository) onu eşitliyor.** Veritabanına elle ya da `DB::table('contents')` ile yazılan veri indekse girmez; tür bir dilde hiç indekslenmemişse ilk okuma kurar, kısmen eskiyse kurmaz.
  → `contents`'e doğrudan yazan kod ve migration `ContentIndex::rebuild()` çağırsın; şüphede `php artisan kodmob:reindex` (alt site: `KODMOB_SITE=<anahtar>`).
- **Yükseltmede mevcut kayıtlar kurulum adresinde (migration) indeksleniyor, ama çok büyük sitede bu süre uzar** (yerel ölçüm: 20 bin kayıt ~5 sn).
- **İçerik değişince sayfa önbelleği artık seçici siliniyor (yalnızca o listeyi ya da kaydı gösteren sayfalar + site haritası, RSS, llms.txt, 404'ler), ama kayıt sayfalarının "benzerler" listesi bilerek etiketsiz.** Yeni ya da değişen proje, başka projelerin sayfasındaki "benzer projeler"de en geç 1 gün sonra (önbelleğin süresi) görünür. Ayar, dil, bölge, yasal metin, sipariş gibi değişiklikler eskisi gibi bütün önbelleği siler.
  → Sayfanın bir listesi hemen tazelenmeli ise rotanın `needs`'ine yazın (o zaman etiketlenir). `contents`'e doğrudan yazan kod `PageCache::content('<tür adı>', '<kayıt adı>.<kimlik>')` çağırsın.
- **Site haritası 5000 kaydı aşınca parçalara bölünüyor (`/sitemap.xml` dizin, `sitemap-<parça>.xml`), ama parçalar `.htaccess`'teki yeni kuralla render.php'ye gidiyor.** Güncellemede yeni `.htaccess` yüklenmezse parça adresleri de son kuraldan (dosyası olmayan adres) yine render.php'ye düşer; eski bir `sitemap-*.xml` dosyası sunucuda kalmışsa o gösterilir.
- **Yanıtlar `Server-Timing` başlığı taşıyor (sunucuda geçen süre: `cache`, `boot`, `render`, `app`), ama bu süre herkese görünür.** İçerik değil yalnızca süre; zamanlama zaten dışarıdan ölçülebilir. Canlı sunucunun hızını ölçmek için (tarayıcı › Ağ › Zamanlama).
- **Var olan türün alanına sonradan `filter: true` yazılınca yeni ve kaydedilen kayıtlar indekslenir, ama eskiler kendiliğinden indekslenmez** (indeks yalnızca hiç satırı olmayan türü kendisi kurar). Süzmede eski kayıtlar görünmez.
  → Alanı ekleyince `php artisan kodmob:reindex` (SSH yoksa kurulum adresi gelecek bir migration'la; alt site: `KODMOB_SITE=<anahtar>`). Yalnızca ortak alan (`shared()`) süzülür; dil alanı süzülmez.
- **Kategori (`terms` alanı), filtre alanları (`filter: true`) ve arama (`?q=`) sitede adreste ve süzme arayüzünde çalışıyor (`ui/list-filter`), ama arayüzün alan etiketleri tek dilde.** Etiket ve seçenekler alan tanımından (`label`, `options`; panelin Türkçesi); çok dilli sitede öteki dillerde de Türkçe görünür. `kodmob:module` niyet dosyası `terms` alanını henüz tanımıyor; alan tür sınıfına elle yazılır. Panelde seçenekler düz liste (üst / alt kategori girintisiz). Kategori sayımı hiyerarşide bütün kategori ağacını okur (yüzlerce kategori için uygun; binlercesinde önbellek gerekir).
  → Çok dilli sitede süzme arayüzünü projenin şablonunda kendi metinleriyle yazın (veri `$store.km.list`).
- **Sayfa ve kategori adresleri önbellekte, ama süzmeli adres (`?city=konya`) her istekte Laravel'i açıyor.** Sonsuz bileşim önbelleği şişirmesin diye bilerek; sayfa noindex ve süzmesiz canonical taşır, izleme ekleri (utm_…, gclid, fbclid) süzme sayılmaz. Süzmeli adreslere hız sınırı yok: bir bot binlercesini isterse paylaşımlı sunucu yorulur.
  → Süzme bağlantılarına `rel="nofollow"` yazın; canlıda yük görülürse süzmeli istek için hız sınırı (render.php) eklenir.
- **Kategori sayfasında ve 2. sayfadan sonra hreflang kaldırılıyor, ama dil seçici yine çalışıyor.** Kategorinin başka dildeki adresi sunucuda bilinmediği için bu sayfalar dil karşılığı bildirmez; dil seçici listenin o dildeki ana adresine gider.
- **Kategori adresi kayıt adresiyle aynı yerde olabilir (`/ilanlar/:slug/`), ama aynı adı taşıyan kategori ile kayıttan kategori kazanır.** Kayıt sayfası o adreste açılmaz.
  → Kategori ve kayıt adreslerini ayrı tutmak için liste rotası ile kayıt rotasına farklı yol verin (ör. `/ilanlar/` ve `/ilan/:slug/`).
- **Sayfalı adresler (`/x/sayfa/2/`) yerel sitede (`deploy:local`) ve canlıda çalışıyor, ama Vite geliştirme sunucusunda (`npm run dev`) yok.** Geliştirmede liste ilk sayfayı gösterir.
- **Sayfalı liste çatıda hazır, ama hazır profillerde hiçbir rota onu kullanmıyor** (blog bugünkü gibi bütün yazılarla). Blog için `list: { type: 'posts', perPage: 9 }` + şablonda `ui/pager/pager.njk`.
- **Sunucu araması (V9) içerik türlerinde çalışıyor, ama MySQL'deki tam metin yolu bu bilgisayarda sınanmadı** (SQLite ve PostgreSQL testlerde geçti; MySQL testleri MAMP kapalıyken koşmuyor). MySQL'de 3 harften kısa sözcük LIKE ile aranır (InnoDB'nin en kısa sözcüğü); InnoDB'nin durdurma sözcükleri (İngilizce "the", "and"…) aranmaz. Blog yazıları sunucuda aranmaz (tarayıcı dizininde en çok 500 yazı).
  → İlk MySQL kurulumunda `npm run test:db` ile doğrulayın. Türün aranan metnini değiştiren alan eklenince `php artisan kodmob:reindex`.

## Üyenin içerik girmesi (28 Ekim)

- **Üye kendi kaydını ekliyor, düzenliyor, siliyor (memberEntry türleri), ama yayındaki kaydı düzenlemek onayı yeniler:** onaylı türde kayıt yayından kalkar, panel onaylayınca döner. Bilerek (onaydan sonra içeriği değiştirip kötüye kullanmasın); ilan sahibi için fiyat düzeltmesi de onay ister.
  → Onaysız çalışacak tür `memberEntry()`'de `'review' => false` ya da Üyelik › "Üye kayıtları onaydan geçsin" kapalı.
- **Süresi dolan kayıt yayından kalkıyor, ama zamanlanmış görevle (15 dakikada bir).** Sunucuda cron çalışmıyorsa kayıtlar süresi dolsa da yayında kalır.
  → Canlıda cron'un kurulu olduğunu Sistem Sağlığı'nda (cron nabzı) denetleyin.
- **Üye kaydı sitenin o anki dilinde yazılıyor, ama öteki dillere kendiliğinden çevrilmiyor.** Kayıt yalnızca o dilde görünür; çeviriyi panel yapar.
- **Üyenin formu türün alanlarından, ama yalnızca basit alan türleri:** metin, sayı, para, tarih, seçim, kategori, görsel, galeri, liste. `post`, `slug`, `rows`, `icon` alanları ve `member: false` olanlar üyeye kapalı; `html` alanı düz metin kutusudur (sunucu temizler).
- **Panelde onay düzenleyicide ve Genel bakış kartında, ama listenin üye ve bitiş sütunu ile onay sekmeleri yalnızca profilin `panel.js`'inde türe `members: true` yazılınca görünür.**
- **Panel onaylayınca ya da reddedince üyeye anlık bildirim gidiyor (bildirimi açtıysa), ama e-posta gitmiyor.** Panelde onay bekleyenler zilde ve Genel bakış'ta; panele de e-posta gitmiyor.
- **Hesabı silinen üyenin kayıtları çöpe gidiyor ve kullanılmayan görselleri hemen siliniyor, ama çöpteki kayıtlarının görselleri çöp boşalana kadar kalıyor.** Çöp boşalınca (Silinenler) kayıtlar kalıcı silinir; görselleri günlük görevle (üyelerin iki günden eski, hiçbir yerde kullanılmayan yüklemeleri) gider. KVKK silme talebinde Silinenler'i boşaltın.
- **Yedekte kaydın sahibi e-postasının özetiyle taşınıyor, ama geri yüklemede yalnızca aynı e-postalı üye varsa bağlanıyor.** Üyeler (kişisel veri) geri yüklenmediyse ya da üye e-postasını değiştirdiyse kayıt sahipsiz kalır (panelin kaydı gibi; üye "Kayıtlarım"da görmez).
- **Üyenin işlemleri İşlem Geçmişi'ne girmiyor (K9), panelin onayı / reddi giriyor.**

## İlişkiler, Medya ve görüntülenme sayaçları (29 Ekim)

- **Görsel nerede kullanılıyor biliniyor (İçerik › Medya), ama yalnızca kaydedilmiş yerler:** içerik türlerinin görsel alanları ve metindeki görseller (`content_links`), blog kapağı ve yazı metni, SEO görselleri ve ayarları, `format: 'image'` ayarlar, sayfa düzenleyicinin yayındaki ve taslak blokları. Sayfa düzenleyicinin **geçmiş sürümleri** ve şablonlara elle yazılmış görsel adresleri sayılmaz: eski sürüme dönülürse silinen görsel boş kalır.
- **Kullanılan görsel de silinebiliyor (Medya, onayla), ama kayıttaki başvuru kalıyor:** sitede o yerde "resim yok" görseli (`/assets/img/resim-yok.svg`) görünür, logo ve paylaşım görseli gibi ayarlar varsayılanına, üye fotoğrafı baş harflere döner. Metne gömülü görselin dosyası olmayan adresi de bu görsele düşer (`.htaccess`). Paylaşım görseli (og:image), site haritası ve galeri silineni atlar. Kayıt panelde açılıp kaydedilince boş görsel alanı temizlenir; başka bir yolla toplu temizlenmez.
- **"Ara boyutları WebP üret" ayarı SEO › Ayarlar › Görseller'e taşındı** (anahtar `media.webp` aynı, değer korunur); Proje Ayarları'nda artık yok.
  → Görselini başka yerde tutan yeni modül `MediaUsage::register()` ile bildirir (boot()).
- **Kullanılmayan görseller toplu silinebiliyor, ama yalnızca bir günden eskiler** (yeni yüklenip henüz kaydedilmemiş görsel silinmesin). Çöpteki kaydın görseli kullanılıyor sayılır. Silme geri alınamaz; yedek görsel dosyalarını taşımaz.
- **Modülü kapalı türün kayıtlarının bağları korunuyor, ama ilk kurulumda (migration) o türlerin bağları yazılmıyor.** Kapalı modülün kayıtları varken yükseltilen sitede o kayıtların görselleri "kullanılmıyor" görünebilir.
  → Modülü açtıktan sonra `php artisan kodmob:reindex`; toplu silmeden önce Kullanılmayanlar listesine göz atın.
- **Görüntülenme sayacı kendi sayfası olan kayıtlarda çalışıyor (önbellekten sunulan sayfada da), ama yaklaşık ve gecikmeli.** Botlar tarayıcı adıyla (User-Agent) ayıklanır, önceden yükleme (speculation rules) ve önizleme sayılmaz; aynı kişinin yenilemesi sayılır. Görev 5 dakikada bir toplar: cron yoksa sayılmaz (dosya 20 MB'da durur). Blog yazıları sayılmaz (ayrı tablo).
  → Sayı panelde kaydın düzenleyicisinde (son 30 gün); sitede "en çok görüntülenenler" için `ContentStats::popular()`.

## Kenar önbelleği, sürücüler ve arka plan (29 Ekim)

- **Kenar önbelleği (CDN) açılabiliyor (Sistem Ayarları › Kenar önbelleği), ama yalnızca Cloudflare ve yalnızca bütün önbellek temizlenerek.** Her içerik ya da ayar değişikliği Cloudflare'in bütün önbelleğini temizler (istek başına bir kez; adres adres temizlik kurumsal paket ister). Çok sık değişen sitede (dakikada birkaç üye kaydı) kenar önbelleği çoğu zaman boştur; sayfa yine sunucunun önbelleğinden gelir.
  → Cloudflare'de bir Önbellek Kuralı gerekir: site adresleri (`/api/*` ve `/panel/*` hariç) "Eligible for cache", süre "kaynağın başlığına uy". Kural yoksa ayar zararsızdır, bir şey kazandırmaz. API anahtarı yalnızca "Zone › Cache Purge" izinli olsun.
- **Ayarın açık olduğu `render.php`'ye dosyayla geçiyor (`storage/framework/edge.json`), ama ancak ayar kaydedilince yazılıyor.** Yükseltmeden sonra ayar açıksa bir kez kaydedin.
- **Önbellek ve kuyruk sürücüsü yalnızca .env ile değişiyor (Redis, APCu; VPS), ama ayrı kuyruk işçisi `KODMOB_QUEUE_WORKER=true` ister.** Alt sitenin önbellek öneki ve Redis kuyruğu ayrı (`default-<anahtar>`); işçi her site için ayrı çalışır (`KODMOB_SITE=<anahtar> php artisan queue:work`). Sayfa önbelleği (`storage/framework/pages`) dosyada kalır: birden çok sunucuda paylaşılan disk gerekir.
- **Görselin ara boyutları arka planda üretiliyor (yükleyen beklemez), ama gelene kadar görsel aslıyla (en çok 2560 piksel) gösteriliyor.** Cron varsa en geç bir dakika, yoksa yanıttan hemen sonra. Boyutlar gelince görseli gösteren kayıt sayfaları önbellekten düşer; blok, blog ya da ayardaki görselde bütün sayfa önbelleği.
- **Başlıkta üye bağlantısı hazır (`ui/member-link`), ama hiçbir profilin başlığına konmadı.** Üyelik açık projede başlığa `{% include "ui/member-link/member-link.njk" %}`. Ad, yalnızca girişte konan `km_member_hint` çerezi varsa ayrı istekle sorulur; sayfa herkese aynı kalır.

## Üye profili (30 Ekim)

- **Herkese açık profil sayfası var (`/uye/<kullanıcı-adı>/`), ama yalnızca üyelik açık projede ve hiçbir yerden bağlantı verilmiyor.** Kaydın sayfasında "ilan sahibi" bağlantısı `listing` aracıyla (Faz 3.2) gelecek; şimdilik Hesabım › "Profilimi gör" ve paneldeki Üyeler listesi.
- **Telefon SMS koduyla doğrulanıyor (Hesabım), ama yalnızca SMS aracı açık ve sağlayıcı ayarlıysa.** SMS yoksa telefon üyenin beyanıdır (doğrulanamaz); telefonla giriş ve SMS ile şifre yenileme de yalnızca doğrulanmış numarayla. Her kod bir SMS kredisi: üye ve numara başına saatte 3 kod, kod başına 5 deneme.
  → Telefon zorunlu (Üyelik › "Telefon zorunlu") doğrulanmışlığı zorunlu kılmaz; yalnızca numara yazılmasını.
- **Kullanıcı adı değişince eski adres yenisine yönleniyor, ama eski adlar süresiz saklanıyor ve başkası alamıyor.** Hesap silinince eski adlar da silinir (adlar yeniden alınabilir).
- **Bölümü olmayan profil arama motoruna kapalı (noindex), ama profiller site haritasına hiç girmiyor.** Kayıtları (ilanları) zaten haritada.
- **Profilin bölümleri yönetici ayarıyla açılıp kapanıyor (Üyelik › "Profilde üyenin kayıtları"; araçların bölümleri kendi ayarlarında), ama üye kendi bölümlerini gizleyemiyor.** Üyenin yayındaki kaydı zaten herkese açık; profil yalnızca onları bir araya getirir.
- **Projenin profil alanları (`member_fields`) yalnızca basit türler:** text, textarea, url, int, select, multiselect, bool, date; görsel ve kategori alanı yok. Alanlar tek dilde (etiketler panelin dilinde).
- **Profil fotoğrafı üyenin görsel kotasından düşüyor ve Medya'da "Üye avatarı" olarak kullanılıyor sayılıyor;** yedekte üyeler (kişisel veri) seçilince fotoğraf da taşınır.

## Üye bildirimleri, Apple ile giriş, bağlı hesaplar (30 Ekim)

- **Üyenin bildirimleri Hesabım'da ve başlıktaki üye bağlantısında (okunmadı sayısı), ama e-postayla gitmiyor.** Kayıt onayı / reddi / süre dolumu ve sipariş durumu zile düşer, anlık bildirimi açık cihazlara da gider. Okunanlar 90 günde, üye başına 500'ün ötesi hemen silinir.
- **Apple ile giriş hazır (Üyelik › Apple Services ID, Team ID, Key ID, .p8), ama yalnızca https'te.** Apple dönüşü siteler arası POST ile yapar; durum çerezi `SameSite=None; Secure` olduğundan http'de (yerel deneme) çalışmaz. Ad yalnızca ilk girişte gelir; e-posta Apple'ın gizli aktarma adresi olabilir (üyeye gelen e-postalar oraya gider).
- **Bağlı hesaplar (Google, Apple) Hesabım'dan bağlanıp kaldırılabiliyor, ama son giriş yöntemi kaldırılamıyor.** Şifresi olmayan ve tek bağlı hesabı olan üye önce şifre belirlemeli; şifre belirleme şimdilik "Şifremi unuttum" yoluyla.
- **Google ve Apple'ın kimlik jetonunun imzası denetlenmiyor** (jeton sağlayıcının belirteç ucundan, istemci sırrıyla, TLS üzerinden doğrudan alınıyor; OpenID Connect buna izin verir). Kitle, veren ve süre denetlenir.

## Derlemesiz paket kurulumu (31 Ekim)

- **Topluluk paketleri panelden kuruluyor (Keşfet › Kur ya da Zip'ten yükle), ama yalnızca ana projeden:** katalogdan inen zip'in özeti katalogla tutmazsa kurulmaz. Zip'ten yükleme WordPress'teki gibi açık (K14): yüklenen paket sunucuda çatıyla aynı yetkiyle çalışır, panel uyarır; istemeyen kurulum `.env`'de `KODMOB_PACKAGE_UPLOAD=false` yazar. Kurulan paket bütün projelerde açık gelir, her proje Kurulu sekmesinden kapatır.
- **Paketin tabloları kurulunca her projede kurulur;** bir alt projede hata olursa uyarı çıkar, o proje Projeler › Tabloları güncelle ile tamamlanır. Kaldırılan paketin tabloları ve verisi kalır.
- **Paketin panel sayfası derlemesiz çalışıyor (tanımın `panel`'i), ama bloğu ya da site sayfası olan paket bugün hâlâ derleme istiyor;** sıradaki adım. Derlemesiz panel sayfası yalnızca panelin bileşen sınıflarını ve çatıda geçen Tailwind sınıflarını kullanabilir; gerisi paketin `style` dosyasıyla gelir.
- **Panel açılırken paket sayfaları sunucudan okunuyor** (`GET /api/v1/extensions`, en çok 4 sn beklenir); okunamazsa panel paket sayfası olmadan açılır, yeniden yüklemede gelir.

## Mesajlar, engelleme ve şikâyet (31 Ekim)

- **Mesajlar gerçek zamanlı değil, seyrek yoklamayla geliyor:** açık konuşma 15 sn, liste 60 sn; sekme gizliyken sorulmaz. Paylaşımlı hostingde WebSocket yok; anlık bildirim (Web Push) açık cihazlara yeni konuşmanın ilk mesajında gider, sonrakiler okunana dek sessiz.
- **Hesabı silinen üyenin mesajları karşı tarafta kalıyor ("silinmiş üye")** (K9): gönderen boşalır, yazışma salt okunur olur. Mesajlar yedeğe girmez (özel yazışma); yedekten dönülen kurulumda konuşmalar yoktur.
- **Moderatör yazışmanın tamamını görmüyor, yalnızca şikâyet edilen metnin şikâyet anındaki kopyasını görüyor.** "İçeriği kaldır" mesajı "kaldırıldı" yapar (sıra bozulmaz); "Üyeyi kapat" girişini ve oturumlarını kapatır, verisini silmez. Şikâyetler yetkisi (`km_moderate_members`) yalnızca Yönetici'de; Editör'e Roller ve İzinler'den verilir.
- **Yazmak için e-posta doğrulanmış olmalı;** üye başına saatte 30 mesaj, günde 10 yeni konuşma, günde 20 şikâyet. Engellenen nedenini görmez ("yazamıyorsunuz").

## Sosyal: Akış, beğeni, yorum (31 Ekim)

- **Takip yok (K8): herkes aynı akışı görür** (`/akis/`, en / de `/feed/`; yeniden eskiye, 20'şer). Akış sayfa önbelleğine girmez (kişiye göre "beğendim"); veri uçtan gelir, sayfa arama motoru ve site haritası dışı. Gönderinin kendi adresi yok: profildeki "Gönderileri" bağlantısı üyenin akışını açar.
- **Gönderi onayı yok:** paylaşım hemen yayında; uygunsuzu panelde İçerik › Gönderiler'den ya da şikâyetten kaldırılır (geri alınabilir). Yetkisi (`km_moderate_social`) yalnızca Yönetici'de.
- **Hesabı silinen üyenin gönderileri, yorumları ve beğenileri silinir;** gönderideki görselleri hemen silinmez, kullanılmayan görsel olarak Medya'nın toplu temizliğinde gider.
- **Sınırlar:** doğrulanmış e-posta, saatte 10 gönderi ve 60 yorum, gönderi başına en çok 4 görsel (üyenin görsel kotasından). Beğeni bildirimi gönderi başına saatte bir.

## Site performansı (18 Kasım)

- **Bloklar ve sayfalar PageSpeed'e göre yazılır, ama mobil TBT'nin kalanı çatının ortak yükü.** Yerelde canlıya
  benzer koşulda (üretim derlemesi, Brotli) ana sayfa mobilde 99, masaüstünde 100; kalan engelleme ilk yerleşim ve
  Alpine'ın açılışı (her sayfada). Ölçüm bilgisayarın yüküyle ±5 oynar; karar canlıda PageSpeed Insights'la.
- **`content-visibility: auto` kullanılmaz:** Chrome atlanacak bölümü ilk yerleşimden sonra belirler; ilk yerleşimde
  kazanç olmaz, sonra ikinci bir tam yerleşim gelir (ölçüldü).
- **İkinci yazı ailesi ilk yerleşimi uzatır:** sistemin eşit aralıklı yazısını (`ui-monospace…`) aramak ~40 ms
  ekledi; teknik etiket görünümü sitenin yazı tipiyle (büyük harf, aralık, `tabular-nums`).
- **Alpine kullanmayan büyük blok kökünde `x-ignore`:** Alpine açılışta bütün DOM'u dolaşır.

## Görev konumu ve harita (17 Kasım)

- **Görevin konumu haritadan seçiliyor (`task_fields` `type: location`), ama tarayıcının kendi konumu (GPS) kapalı.**
  Sunucu başlığı `Permissions-Policy: geolocation=()` (render.php, `.htaccess`); arazide "bulunduğum yer" düğmesi için
  panelde `geolocation=(self)` açılmalı (karar bekliyor). Konum "enlem,boylam" (WGS84) olarak saklanır.
- **Haritada ölçülen alan / çizgi göreve GeoJSON eki olarak ekleniyor, ama değer elipsoit üzerinde yaklaşık.** Kesin
  alan ölçüm dosyasının projeksiyonlu koordinatlarından (Harita araçları › Dosya).
- **Modüllerin ve profillerin panel şablonlarındaki sınıflar artık üretiliyor (`@source …/panel/**`), ama önceki
  sürümlerde üretilmiyordu.** `modules/*/panel` deseni klasörle değil dosyayla eşleşiyordu; o şablonlarda yalnızca
  çatının başka yerinde de geçen sınıflar çalışıyordu. Test (`styles-source.test.mjs`) desenin `/**` ile bitmesini
  ister.

## Üye paneli, kurumlar, telefon bildirimi (22 Kasım)

- **Telefon uygulamasına bildirim (FCM) gerçek Firebase projesiyle hiç denenmedi.** İstek biçimi Google'ın HTTP v1 belgesine göre (servis hesabının RS256 jetonu → erişim jetonu → `messages:send`) ve testlerde sahte yanıtla sınandı.
  → Canlıda: Sistem Ayarları › Anlık bildirim'e servis hesabı JSON'u, Sistem Sağlığı'nda "Telefon uygulaması: Ayarlı"; uygulamada Hesabım › Güvenlik › "Bu cihazda bildirimleri aç", sonra panelden bir bildirim.
- **Uygulama tarafı ayrıca hazırlanmalı.** Site SDK'sı FCM'e yalnızca sayfa Capacitor köprüsünü görüyorsa kaydolur (`Capacitor.isNativePlatform()` ve `@capacitor/push-notifications` eklentisi); uygulamanın açtığı uzak adres köprüye izinli olmalı, `google-services.json` uygulamada olmalı. Köprü yoksa düğme tarayıcı aboneliğini dener ve WebView'da çalışmaz.
- **Kurum rolleri sabit üç düzey (sahip, yönetici, üye).** Modül ince yetki isterse rolün üstüne kendi tablosunu kurar. Kurumun kendi alan adı gerekiyorsa kurum yerine Kodmob alt sitesi açılır (her alt sitenin üyeleri ayrıdır).
- **Seçili kurum tarayıcıda hatırlanır (`localStorage`), ama karar her istekte sunucuda.** Üye o kurumda değilse ilk kurumu açılır; kurumun sayfası ve uçları rolü yetmeyene 404 / 403 döner.
- **Paketin Tailwind sınıfları sitenin stiline yalnızca proje derlenince girer** (site ve panel stili `kodmob-core/extensions/*/{site,blocks,panel}`'i tarar). Derlemeden (Araç Pazarı'ndan) kurulan paketin yeni sınıfları bir sonraki derlemeye kadar yoktur: paket ya sitede zaten olan sınıfları kullanır ya da kendi `site/<page>.css`'ini verir.
- **Eski Hesabım yuvası (`account.sections`) yaşıyor, ama yalnızca Genel bakış'ta görünür.** Hesabım'a bölüm ekleyen eski paket çalışır; kendi sayfası için tanıma `account` yazılmalı.

## Yeni içerik türü (iskelet)

- **`php artisan kodmob:module courses --label=Kurslar --singular=Kurs` yeni türü panelde hemen çalıştırıyor, ama sitede göstermiyor.** Tür sınıfı (`app/Project/<Ad>/`), `config/project.php` `content_types` kaydı, profilin tür listesi (`kodmob-frontend/src/profiles/<ad>/site.config.js`), panel menüsü ve adresi (`kodmob-frontend/src/panel/types.js`), test manifestindeki adres ve bir test dosyası yazılır. Liste, form, dil sekmeleri, sıralama, Silinenler, işlem kaydı, canlı şerit, yetki (Editör'e de gelir) ve yedek tür kaydından (`App\Core\Content\Types`) türer; başka dosyaya dokunulmaz. `--dry-run` yazmadan gösterir.
  → Sonra: kodmob-frontend'de build; sitede sayfa isteniyorsa profilin `routes.config.js`'i + şablon ve `PageData` ihtiyacı elle eklenir. Panelden değiştirilmiş özel roller yeni yetkiyi kendiliğinden almaz.
- **Türler arası bağ (`type: post` alanı, `postType: km_project`) yedekte yeni kimliklere eşleniyor, ama yalnızca bağlanılan tür listede daha önce geliyorsa.** `content_types` sırası önemlidir.

## Site ve SEO

- **Siteye özgü olan her şey derlemede, ama sunucu onu yalnızca manifestten bilir.** `kodmob-frontend/src/profiles/<ad>/site.config.js` (canlı adres, kurum bilgisi, sözlük eşlemesi, arama sayfaları) ve profilin `i18n/<dil>.json`'u (proje/blog kategorileri, brif hizmetleri, brif yanıt e-postası, içindekiler başlığı) build ile `km-manifest.json`'a girer; kodmob-core bunları `SiteManifest`'ten okur, kodda Kodmob'a özgü liste yok. Yeni kategori: sözlüğe ekle, build al. Sözlüğü taşımayan eski bir derlemeyle çalışılırsa seçim alanları değeri korur (silmez) ama panelde seçenek çıkmaz.
  → Yeni projede ilk düzenlenecekler profil klasöründe (`kodmob-frontend/src/profiles/<ad>/`): `site.config.js`, sözlükler, `locales.js`, `routes.config.js`.
- **Türkçe adresler öneksiz (`/`, `/projeler/x/`), ama adres yapısı build'e ait.** Önek ve varsayılan dil profilin `locales.js`'i, bölüm adları `routes.config.js`; değiştirmek için build gerekir. Panel bunları değiştiremez; dil kaydı kurulumda (ya da `php artisan kodmob:i18n`) build ile eşitlenir.
- **Eski adresler 301 ile yönleniyor, ama yalnızca `kodmob-frontend/src/profiles/<ad>/i18n/url-history.json` sayesinde.** Bu dosyayı build yazar; silinmemeli, elle düzenlenmemeli, git'e girmeli. Silinirse önceki adreslerin yönlendirmesi kaybolur.
- **Sayfa kabukları `public_html/_pages/` altında, ama canlıdaki eski `tr/`, `en/`, `de/` klasörleri kendiliğinden silinmez.** Yeni `.htaccess` onları sunmaz (zararsız); güncellemeden sonra elle silinebilir.
- **Yeni bir dil API'den eklenebiliyor, ama pasif gelir ve sitenin derlemesinde yoksa yayına alınamaz.** Bu bilinçli bir kilit: sayfası olmayan dil yayına çıkmasın.
- **Özelleştirilmiş roller yeni yetkiyi kendiliğinden almaz.** `km_manage_languages` varsayılan Editör ve Yönetici'de var; yetkileri panelden değiştirilmiş bir rolde elle verilmeli.
- **Çoklu Dil sayfası (/panel/diller) dilleri, metinleri ve sağlığı yönetiyor, ama önek ve varsayılan dil yine derlemeye ait.** Yeni dil panelden pasif eklenir; yayına almak için dil derlemeye eklenmeli (build). "Sayfa metinleri" artık Çoklu Dil > Metinler.
- **Tek dilli mod var (Çoklu Dil > Genel bakış), ama açıkken bütün diğer dillerin adresleri 302 ile varsayılan dile gider.** Çeviriler silinmez; anahtar geri açılınca diller kaldığı yerden yayına döner. Yerelde denendikten sonra açık bırakıldı.
- **Paket almadan önce bağlantılar denetleniyor (`php artisan kodmob:links`; Sistem Sağlığı raporu `kodmob:health`), ama yalnızca içerikli pakette ve yerel veritabanı açıksa.** Hata (kırık bağlantı gibi) varsa paket durur; `--ignore-links` ile geçilir.
- **Bir dil pasife alınınca sayfaları 302 ile varsayılan dile gider, ama dilin içeriği silinmez.** Site haritası, hreflang, dil seçici ve öneri bandı pasif dili göstermez.
- **Blog yazılarının çevirileri ayrı kayıtlar, ama artık yönetilen bir çeviri grubuyla bağlı** (düzenleyicide "Diller" kutusu: oluştur, bağla, gruptan ayır). Eski "Çeviri anahtarı" göçle gruba çevrildi; aynı grupta bir dilde tek yazı olabilir.
- **Blog düzenleyicisi tabloları koruyor ve hücre metni düzenleniyor, ama tablo ekleme, satır ya da sütun ekleme yok.** 2.2.1 öncesi düzenleyici tabloyu tek paragrafa düzleştiriyordu; o sürümle kaydedilmiş bir yazı varsa tablosu bozulmuş olabilir (yerelde yoktu).
- **Proje, hizmet ve referansta dil kaldırılabiliyor, ama metni silinmiyor.** Kaldırılan dil sitede görünmez; metni veritabanında ve yedekte durur, dil yeniden eklenince geri gelir. Yeni eklenen dil **taslak** gelir; sağdaki "Diller" anahtarından yayına alınmalı.
- **Çoklu dil tabloları ana göçlerde kurulu (ayrı göç yok), ama bu yalnızca canlıda henüz Laravel verisi olmadığı için doğru.** `posts.translation_group`, `source_hash`, `slug_history` ve 404 sütunları ilk kurulumda gelir. Canlıya çıktıktan sonraki her şema değişikliği yeni bir göçle yapılmalı. Dil durumu olmayan eski kayıt (eski yedekten) okunurken dolu dilleri "yayında" sayılır.
- **Adresi değişen proje ya da yazı 301 ile yeni adresine gidiyor, ama yalnızca adres geçmişi (`slug_history` tablosu) sayesinde.** Bu yönlendirmeler SEO > Yönlendirmeler listesinde görünmez. Eski adres başka bir kayda verilirse yönlendirme kalkar ve adres yeni kayda ait olur. Geçmiş yedeğe girer ve geri yüklemede yeni kayıtlara bağlanır; denetimden (16 Ekim) önce alınmış yedeklerde yoktur.
- **Silinen proje ya da yazının adresi 410 veriyor, ama yalnızca kayıt Silinenler'deyken.** Geri alınınca sayfa açılır; kayıt kalıcı silinirse adres 404'e döner.
- **"Güncellenmeli" rozeti var, ama yalnızca metne bakıyor.** Kaynak dil (varsayılan dil; eklenmemişse ilk eklenen) metni değişince diğer diller işaretlenir; görsel, kategori ya da adres değişikliği işaretlemez. "Güncel say" rozeti çeviriye dokunmadan kaldırır.
- **Jarvis ile çeviri hazır, ama Claude API anahtarı girilmeden düğmeler görünmüyor** (Jarvis > Ayarlar). Çeviri kaydetmez; forma dolar, gözden geçirip Kaydet'e basmak gerekir. Gönderilen yalnızca içerik metni; talep bilgileri gönderilmez. Yerelde gerçek çeviri denenmedi (testler sahte motorla).
- **404 sayfası artık yol gösteriyor, ama önerileri tarayıcı istiyor** (`/api/v1/suggest`, dakikada 30 istek). Önbellekteki 404 HTML'i böylece herkese aynı kalır. Kayıt başka dilde varsa "şu dillerde mevcut" kutusu sunucudan gelir. "Sık ziyaret edilenler" şimdilik derlemedeki ana bölümler; panelden seçimi Faz 8'de.
- **Yazım farkı (büyük harf, çift `/`) ve yanlış dildeki bölüm adı (`/en/projeler/x/`) 301 ile düzeltiliyor, ama yalnızca hedef gerçekten bir sayfaysa.** Küçük harflisi de yoksa adres 404 kalır.
- **Kırık bağlantı denetleyicisi her gece çalışıyor, ama yalnızca yayındaki yazı ve kayıt metinlerine bakıyor** (SEO > 404 üstündeki kart). Menüler ve sayfa metinleri denetlenmiyor. "Yönleniyor" satırları çalışan ama eski adrese giden bağlantılardır; "Yönlenenleri güncelle" onları içerikte düzeltir. Kırık bağlantıyı kendiliğinden düzeltmez (hedefi belirsiz); bildirim yalnızca kırık ya da silinmiş içerik için gider.
- **404 kaydında "iç bağlantı" işareti var, ama yönlendiren adres sitenin alan adına göre belirleniyor** (`APP_URL` ve manifest `siteUrl`, www'li ve www'siz). Alan adı değişirse eski kayıtlar "dış" görünür.
- **Kayıt sayfaları ve listeler (projeler, blog, ana sayfa kartları) sunucuda HTML'e yazılıyor, ama yalnızca basit alanlar.** JS çalıştırmayan botlar başlığı, özeti ve bağlantıları görür; görseller ve etiketler Alpine'la gelir. Alpine açılırken sunucu kopyaları kaldırılır (çift içerik yok). Şablon işaretleri silinmemeli: kayıtta `data-km-ssr` ve `<!--km:e:…-->` (`EntrySsr.php`), listede `x-for` şablonundaki `data-km-ssr-list` (`ListSsr.php`).
- **`.htaccess` artık sıkıştırma (Brotli/gzip) ve panel için noindex veriyor, ama Hostinger'da (LiteSpeed) denenmedi.** Yerel sunucu .htaccess okumaz. Yüklemeden sonra bir sayfanın yanıt başlıklarında `content-encoding` olduğuna ve sitede değil yalnızca `/panel/`'de `x-robots-tag: noindex` olduğuna bakın.
- **Görsel alt metni yalnızca varsayılan dilde zorunlu, alanlar dil kaydından geliyor.** Yeni dil eklenince medya penceresinde alanı kendiliğinden çıkar; boş bırakılırsa varsayılan dildeki alt metin kullanılır.
- **SEO modülü tamamen kapatılabiliyor ve kapatınca veriler silinmiyor.** Ama kapalıyken yönlendirmeler ve 404 kaydı da durur.
- **IndexNow modülü hazır, ama varsayılan olarak kapalı.** Site indekslenebilir değilken açılsa da gönderim yapmıyor.
- **Yönlendirmeler ve 404 kaydı Laravel açılmadan çalışıyor (render.php), ama sayaçlar önce dosyaya yazılıyor** (`storage/framework/seo/hits.log`, `404.log`). Panele günlük zamanlanmış görevle geliyor; cron yoksa gecikir.
- **Sayfalar arası yumuşak geçiş (View Transitions, `effects.css`) tanımlı, ama Chrome 155'te çoğu gezinmede yarıda kalıyor** (20 Ekim'de bulundu; önceden de vardı). Sayfa normal açılır, yalnızca geçiş animasyonu oynamaz ve konsola "Transition was aborted because of invalid state. ViewTransition opt-in disabled" düşer. Görünmez (headless) Chrome'da hep, görünür Chrome'da ara sıra. Aynı kuralla iki sade sayfada geçiş çalışıyor; sitede iki ayrı tetikleyici var: prerender (speculation rules) ve sayfa içeriği (tek bir öğe değil; betikler, dış ikon dosyası, `html` öznitelikleri, yanıt başlıkları denendi, neden değil). Uçtan uca testler bu iletiyi saymıyor (`e2e/helpers.js`).
  → Ayrı bir işte incelenmeli (Chrome sürümü, `pagereveal` ile geçişin durumu); kalıcı çözüm bulunamazsa geçiş kaldırılabilir.
- **robots.txt artık panelden yönetiliyor, ama sunucuda eski bir `robots.txt` dosyası kalabilir.** Geçerli olan yine render.php'nin yanıtı; kafa karışmasın diye silinebilir.

## Yerel geliştirme


- **`.local/` canlının birebir kopyası, ama `api/index.php` ve `api/render.php` oraya kopyalanıyor, bağlanmıyor.**
  → `kodmob-core/public/` altında değişiklik yaptıktan sonra `npm run deploy:local` çalıştırın. `kodmob-core` ise bağlantı (junction), orada değişiklik anında geçer.
- **`.local/` silinip yeniden kurulabilir, ama `public_html/media/` silinirse yerelde yüklenen görseller gider.**
- **Yerel sunucu (`serve:local`) artık önde Node vekil, arkada 4 `php -S` süreciyle çalışıyor, ama Windows'ta kapatılınca PHP süreçleri kalabiliyor.** PHP'nin yerleşik sunucusu tek iş parçacıklı ve Chrome'un boş bağlantılarında 15–20 sn takılıyordu (panelde "Sunucu yanıt vermedi"); vekil istekleri tam okuyup boştaki sürece veriyor (`kodmob-frontend/scripts/php-pool.mjs`, `KM_WORKERS=1` eskisi gibi). Terminalde Ctrl+C süreçleri kapatır; pencere sertçe kapatılırsa 8090 dolu kalabilir.
  → "Port 8090 kullanımda" derse: `netstat -ano | findstr :8090` ile PID'i bulup `taskkill /PID <pid> /F`.
- **Uçtan uca senaryoların bir kısmı başlangıç profilinde atlanıyor** (portföy türü, SMS, Jarvis ya da çok site isteyenler; raporda "bu derlemede yok: …"). Senaryolar profilin verdiğini sınar; bütün modüller açık bir derlemede hepsi koşar.
- **Backend SQLite, MySQL ve PostgreSQL'de test ediliyor (`cd kodmob-frontend && npm run test:db`), ama Hostinger paylaşımlı hostingde PostgreSQL yok.** Orada MySQL ya da SQLite; PostgreSQL VPS içindir. `test:db` MySQL için MAMP'ın açık olmasını ister (ayrı `kodmob_test` veritabanını kendi açar, geliştirme veritabanına dokunmaz); PostgreSQL'i kendisi başlatıp durdurur (`<proje>/.pg`, port 54329). MAMP'ın `php.ini`'sinde `pdo_pgsql` kapalı; betik eklentiyi komut satırında açar. Elle PostgreSQL'e bağlanan bir artisan komutu da `php -d extension=pdo_pgsql artisan …` ister.
- **`kodmob:db-move` siteyi başka veritabanına taşıyor, ama yazma sırasında site açıksa son birkaç kayıt kaçabilir.** Kaynak yalnız okunur; hedef dolularsa `--force` olmadan yazmaz. Taşıma sonrası `.env`'deki `DB_*` satırları elle yeni veritabanına çevrilir.
  → Canlıda taşımadan önce bakım modu (`php artisan down`) ve yedek.
  → Depo GitHub'a itilince CI kendiliğinden çalışır (kökte `.github/workflows/ci.yml`; tek depo olduğu için ek ayar gerekmez). Yeni ekran ya da akış eklenince `e2e/specs/`'e senaryo eklenmeli.
