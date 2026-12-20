# Bilinen sınırlar

"Çalışıyor, **ama**…" listesi: Kodmob 1.0'ın bilinen sınırları, konuya göre. Her madde: durum → risk → ne yapmalı.
Sürümlerin değişiklikleri [Sürüm geçmişi](degisiklikler.md)'nde; 1.0 öncesi projeyi taşıyorsanız geçiş rehberleri
([4.x → 5.0](rehber/gecis-5.md), [5.x → 6.0](rehber/gecis-6.md)). Projenin kendi "çalışıyor, ama…" notları da
projenin kopyasında bu dosyaya yazılır.

## Gerçek hesapla denenmemiş dış servisler

İstek biçimleri sağlayıcıların resmî belgelerine göre yazıldı ve testlerde sahte yanıtla sınandı. Canlıya almadan önce
her birini panelin "Bağlantıyı dene" / "Deneme gönder" düğmesiyle bir kez deneyin.

| Servis | Nerede | Denemek için |
|---|---|---|
| Yapay zekâ (Claude, OpenAI, Gemini) | Sistem Ayarları › Yapay zekâ | "Modelleri getir", sonra Jarvis'te küçük bir öneri (bir yönlendirme) |
| SMS: NetGSM, httpSMS | Sistem Ayarları › SMS | "Bağlantıyı dene" (kredi harcamaz) → "Deneme gönder"; NetGSM'de IP kısıtı varsa sunucunun IP'si izinli olmalı |
| Ödeme: Stripe, PayTR (paket) | Proje Ayarları › Mağaza | Sağlayıcının deneme kipiyle baştan sona bir sipariş; bildirim adresleri sağlayıcının panelinde elle tanımlanır |
| Telefon uygulamasına bildirim (FCM) | Duyurular › Ayarlar (servis hesabı) | Sistem Sağlığı'nda "Telefon uygulaması: Ayarlı", uygulamada "Bu cihazda bildirimleri aç" |
| Uzak yedek (S3 uyumlu, ör. Cloudflare R2) | Sistem Ayarları › Yedekleme | "Bağlantıyı dene", sonra bir yedek |
| E-posta (sendmail) | Sistem Ayarları › E-posta | "Deneme gönder"; gelmezse SMTP |
| Kenar önbelleği (Cloudflare) | Sistem Ayarları › Kenar önbelleği | Önbellek kuralı gerekir (aşağıda) |

## Canlıya çıkış ve sunucu

- **Yeni sürümle gelen tablolar sunucuda kendiliğinden kurulmaz.** → SSH varsa `php artisan kodmob:deploy`, yoksa
  kurulum adresini (`/api/v1/setup?token=…`) bir kez açın; alt projelerin tabloları da güncellenir.
- **Güncellemede zip üzerine açılır; üç yer korunmalı:** `kodmob-core/.env`, `kodmob-core/storage/`,
  `public_html/media/`. Silinirlerse veri gider.
- **Cron kurulmazsa işler eksik çalışır:** e-postalar yanıttan sonra aynı istekte gider (başarısızsa yeniden denenmez),
  otomatik yedek, bülten gönderimi, eski kayıtların silinmesi, 404 ve görüntülenme sayaçları, süresi dolan kayıtlar
  ve zamanlanmış duyurunun anlık bildirimi durur. → Her dakika `schedule:run`; Sistem Sağlığı cron nabzını gösterir.
- **Arama motorlarına açıklık tek anahtar:** `kodmob-frontend/.env.production` `SITE_INDEXABLE`. Deneme alanına
  yüklenecekse `false` yapıp yeniden derleyin. Yönetim ve app her zaman noindex.
- **`.htaccess` paketle gelir ve güncellenmeli:** yönetimin derin adresleri, düzenleyicinin önizlemesi, site haritası
  parçaları, sıkıştırma ve `/panel/` yönlendirmesi ona dayanır. Sıkıştırma (Brotli / gzip) Hostinger'da (LiteSpeed)
  denenmedi: yüklemeden sonra bir sayfanın başlığında `content-encoding` olduğuna bakın.
- **Sunucuda eski dosyalar kalabilir** (eski `robots.txt`, eski dil klasörleri, eski `sitemap-*.xml`, eski
  `public_html/panel/index.html`): yükleme silmez. Zararsızdır, elle silinebilir; `panel/sdk.js` kalmalı.
- **`APP_KEY` değişirse mühürlü değerler açılmaz:** gizli ayarlar (ödeme anahtarları, uzak yedek anahtarı), alt
  sitelerin MySQL / PostgreSQL şifreleri, anlık bildirim anahtarı. Yeniden girilmeleri gerekir.
- **`kodmob:login` şifresiz giriş bağlantısı üretir; `APP_ENV=production`'da kapalı.** Yerel `.env`'i canlıya taşınmış
  kurulumda açık kalır. → Sistem Sağlığı'ndan `APP_ENV`'i denetleyin.

## Giriş, hesap ve güvenlik

- **Herkes sitenin giriş sayfasından girer** (`/giris/`); yönetim, app, mobil ve masaüstü oturumsuzken oraya gider ve
  girişten sonra aynı sayfaya döner. Kayıt (`/kayit-ol/`, `account.registration`) kapalı gelir.
- **Kayıttaki bot denetimi basit:** tuzak alan ve doldurma süresi formdan gelen botları durdurur; adrese doğrudan yazan
  bota karşı yalnızca IP başına dakikada 5 kayıt sınırı var (CAPTCHA yok).
- **E-posta ve telefon değişikliği şifre sormaz:** kod yeni adrese gider, eski adrese bilgi gider. Oturumu ele geçiren
  biri e-postayı değiştirip şifreyi sıfırlayabilir; eski adrese giden bilgi ve yeni cihaz uyarısı bunu fark ettirir.
- **Yönetimin ve komut satırının açtığı hesabın e-postası doğrulanmamış sayılır;** yönetime girebilen kişi doğrulamayı
  beklemez. Doğrulanmamış e-posta Google / Apple hesabıyla birleşmez; kişiye "şifremi unuttum ile alın, sonra bağlayın"
  denir.
- **Telefonla girişte numaranın hesabı yoksa kodu doğrulayan hesap açabilir** (kayıt açıksa). Var olan hesaba yalnızca
  doğrulanmış telefonla girilir. SMS masrafına karşı numara başına saatte 3, ağ başına saatte 30 kod; tamamen önlemez
  → sağlayıcıda harcama sınırı koyun. SMS'siz sitede telefon doğrulanmadan kaydedilir ve girişte kullanılmaz.
- **Hesabını yalnızca yönetime giremeyen kişi siler;** yönetimdeki hesap Kullanıcılar'dan pasife alınır (kalıcı silen
  yönetim işlemi yok). Silinen hesabın içerik kayıtları Silinenler'e gider ve sahipsiz kalır; İşlem Geçmişi satırları
  kalır. Paketlerin kişisel verisi `ErasesPersonalData` kancasıyla gider (uygulamayan paketin verisi kalır).
  → KVKK'da tam silme gereken projede Silinenler'i boşaltın.
- **İletişim izni varsayılan açık:** ticari ileti (İYS) gönderen projede açık rıza gerekebilir; hukukçuya danışın.
- **Herkese açık profil** (`/uye/<kullanıcı-adı>/`): yönetime girebilen kişinin profili kapalı, diğerlerinin açık
  başlar; açık profil kullanıcı adını (giriş adı) gösterir. Kullanıcı adı değişince eski adres yönlenmez. Profiller
  site haritasına girmez; bölümü olmayan profil noindex.
- **Geçiş anahtarı yalnızca alan adında ve güvenli bağlantıda** (HTTPS ya da `http://localhost`); anahtar alan adına
  bağlıdır, taşınınca yeniden eklenir. Apple ile giriş de yalnızca https'te çalışır.
- **İki adımlı doğrulama zorunlu değil** (Güvenlik › Ayarlar'da zorunlu kılınabilir; kapsamdaki yönetici önce kendisi
  açar). Telefonunu kaybeden yedek kodla girer ya da yönetici sıfırlar.
- **Son yönetici pasife alınamaz, Yönetici rolü kilitli.** 5 hatalı denemede kullanıcı adı ve IP 15 dakika kilitlenir
  (Güvenlik'ten açılır). → Canlıda en az iki yönetici.
- **`kodmob:admin` Windows konsolunda Türkçe harfli şifreyi reddeder:** böyle şifreyi app'te Hesabım › Giriş
  yöntemleri'nden verin. "Zayıf şifreye izin ver" yalnızca çevrim dışı kurulum içindir.
- **Sızmış şifre denetimi dış servise gider** (pwnedpasswords; SHA-1 özetinin ilk 5 hanesi); ulaşılamazsa atlanır.
- **Yeni cihaz uyarısı tarayıcı ailesi ve ağla tanır:** başka ağdaki aynı tarayıcı yeni sayılır.
- **Google ve Apple'ın kimlik jetonunun imzası denetlenmez** (jeton belirteç ucundan, istemci sırrıyla, TLS üzerinden
  alınır; OpenID Connect buna izin verir); kitle, veren ve süre denetlenir.
- **CSP'de Alpine için `'unsafe-eval'` açık.** Koruyanlar: betik yalnızca kendi alan adından, içerikteki `x-*` / `@`
  öznitelikleri temizlenir, yenileme jetonu HttpOnly çerezde.

## Yönetim ve app

- **İki zil:** kişiye gönderilen bildirim (görev atandı, yorum…) app'in zilinde, sistem bildirimi yönetiminkinde. App'in
  zili dakikada bir ve sekmeye dönünce bakar; anında haber için anlık bildirim. "Bu cihazda aç" iki yüzeyi birlikte açar.
- **Menülerde iş sayısı yok** (yeni talep, sipariş, onay bekleyen görev). Listelerin canlı şeridi ve Birlikte çalışma
  yalnızca yönetime girebilene; ötekilerin listesi kendiliğinden tazelenmez.
- **Yönetime giremeyen personel** çöp kutusundan geri alamaz ve gizlenenleri göremez (o uçlar yönetimde).
- **Jarvis app'te yönetimin araçlarını kullanmaz:** yönetimin ucuna giden öneri app'te onaylanamaz (403).
- **İşlemlerim'de "Kayda git" yalnızca yönetimde;** sitede yapılan işlem yönetimin İşlemlerim'inde görünür.
- **Duyuru penceresi kendi yoklamasıyla** (dakikada bir); kitle giriş yapmış herkes.
- **Panel SDK'sı `/panel/sdk.js`'te kalır** (SDK sürüm 1 sözleşmesi); eski `/panel/…` adresleri 301'le yönetime gider,
  ama yalnızca render.php üzerinden (`.htaccess` kuralı silinmemeli). Kurulu web uygulaması (PWA) manifest
  güncellenene dek eski kökten açılıp yönlenebilir.
- **Panelden kaydedilmiş rol menüleri yeni varsayılanı görmez** (bilinçli). → Roller › Yan menü › "Varsayılana dön".
  Panelden değiştirilmiş roller yeni yetkileri kendiliğinden almaz.
- **Çakışma koruması yalnızca içerik düzenleyicisinde;** görev, kullanıcı ve projenin kendi formlarında son kaydeden
  geçerli. "Yine de kaydet" ötekinin değişikliğini siler (alan alan birleştirme yok).
- **Birlikte çalışma bir tür izlemedir:** kim hangi ekranda, hangi alanda. Kayıt tutulmaz, ama açmadan önce personel
  bilgilendirilmeli (KVKK). Yalnızca güvenilen ekipte açın.
- **Sık görünüm** sayfa düzenleyici, medya, ayarlar ve Jarvis'te gözle denetlenmedi; dokunmatik ekranda "rahat" seçin.
- **Sürükle-bırak sıralama** yalnızca arama / süzgeç yokken, "Sıra"ya göre ve bütün kayıtlar tek sayfadayken.
  Süzgeçler adreste yalnızca tek tablolu sayfalarda.
- **Kullanım Kılavuzu'nun rehberleri elle yazılır:** ekran değişince kendiliğinden güncellenmez; bağlantıları test
  edilir, metni edilmez. → Ekranı değişen işten sonra rehberi iki dilde güncelleyin.
- **Sistem Sağlığı anlık okur:** geçmiş tutmaz, aylık rapor alıcısı yazılmadıkça uyarmaz. "Disk" sunucunun diskidir,
  hesabın kotası değil.
- **Arayüz dili:** çatının ekranları, sunucu mesajları, ayarlar, yetkiler ve paketlerin adları anahtarlı sözlükte
  (Türkçe, İngilizce, içe aktarılan dil). Yeni sürümde eklenen anahtar içe aktarılan dilde çevrilene dek İngilizce
  ("Eksikleri indir"). Paket sayfalarının şablonlarındaki metinler, komut satırı ve dış kaynağın hata metni yazıldığı
  dilde; projenin tür ve blok adları `app/Project/messages.en.json`'a yazılmadıkça Türkçe. Hazır rolün adı İngilizce
  panelde değiştirilirse çevrilmez. Dil önce tarayıcıda hatırlanandan açılır, oturum farklı derse sayfa bir kez yenilenir.

## Site, sayfalar ve bloklar

- **`tx()` ile yazılmış sayfa panelde düzenlenmez.** Sayfanın değişecek metni bölgeye (`zone()`) ve bloğa çevrilir
  ([08 Bloklar](gelistirici/08-bloklar.md)).
- **Kapalı sayfa site içi aramada çıkmaya devam eder** (arama dizininin sayfa kısmı derlemede yazılır; tıklayan 404
  görür). Bağlantı gizleme yalnızca `href`'i sayfanın tam adresi olan `<a>`'yı gizler; sarmalayan `<li>` kalır.
- **Blok sayfaları kökte, sitenin sayfalarından sonra eşlenir:** derlemeye sonradan aynı adla rota eklenirse blok
  sayfası açılmaz. Blok sayfasına bağlantı (`page:<kimlik>`) sayfa o dilde yayında değilse ya da kapalı aracın
  sayfasına gidiyorsa boştur.
- **Düzenleyicide İletişim bloğunun formu görünmez** (tek bloğun önizlemesi yuvayı doldurmaz); sayfanın önizlemesinde
  ve sitede vardır. Önizleme anahtarı 2 saat geçerli. Kayıt sayfası şablonu, o dilde yayında kayıt varken düzenlenir.
- **Araçların site adresleri ayrılmış** (`/magaza/`, `/sepet/`, `/turlar/`…): araç kapalıyken 404, blok sayfası o adresi
  alamaz. Modülün sayfa adresi değişirse eski adres 301 almaz (adres geçmişi yalnızca derlemenin rotalarını izler).
- **Sitenin kullanıcı menüsü (`userMenu`, `bottomNav`) tarayıcıda uçtan uca sınanmıyor** (birim testinde). Menüdeki
  paket sayfalarının koşulu tarayıcıda süzülür; asıl koruma paketin uçlarında.
- **Renkler `theme.css`'ten, ama yalnızca belirteçlere bağlı yerlerde;** çok açık ana renkte düğme yazısı okunmaz
  (panel uyarmaz). Kimlik ayarı derlemedeki adı kabukta metin olarak değiştirir: derlemedeki ad markaya özgü olmalı.
- **Sayfalar arası yumuşak geçiş (View Transitions) Chrome'da çoğu gezinmede yarıda kalır;** sayfa normal açılır,
  konsola uyarı düşer.

## SEO, adresler ve çoklu dil

- **Adres yapısı derlemeye ait:** önekler `locales.js`, bölüm adları `routes.config.js`; panel değiştiremez. Eski
  adreslerin 301'i profilin `i18n/url-history.json`'unda (derleme yazar; git'e girmeli, elle düzenlenmez). Yeni dil
  panelden pasif eklenir, derlemeye eklenmeden yayına alınamaz.
- **Süzmeli adres (`?city=…`) her istekte Laravel'i açar** (önbelleğe girmez; noindex, süzmesiz canonical); hız sınırı
  yok. → Süzme bağlantılarına `rel="nofollow"`. Süzme arayüzünün etiketleri tek dilde (alan tanımından).
- **Sınırsız liste türün bütün yayındaki kayıtlarını sayfaya gömer.** → Kalabalık türde rotaya sınır (`'posts:3'`) ya da
  sayfalı liste (`list`). Sayfalı adresler Vite geliştirme sunucusunda yok (yerel sitede ve canlıda var).
- **Dil indeksi (`content_locales`) yalnızca çatının yazma yollarıyla eşitlenir:** `contents`'e doğrudan yazan kod
  `ContentIndex::rebuild()` çağırsın; şüphede `php artisan kodmob:reindex`. Sonradan `filter: true` yazılan alanda eski
  kayıtlar da yeniden indekslenmeli.
- **Sayfa önbelleği seçici silinir, ama "benzerler" listesi bilerek etiketsiz** (en geç 1 gün). Ayar, dil, bölge, yasal
  metin değişikliği bütün önbelleği siler.
- **MySQL'in tam metin araması bu ortamda sınanmadı** (SQLite ve PostgreSQL testlerde geçer); 3 harften kısa sözcük
  LIKE ile aranır. → İlk MySQL kurulumunda `npm run test:db`.
- **Kategori sayfası ve 2. sayfadan sonrası hreflang taşımaz;** aynı adı taşıyan kategori ile kayıttan kategori kazanır
  (liste ve kayıt rotasına ayrı yol verin).
- **Yönlendirmeler ve 404 kaydı Laravel açılmadan çalışır, sayaçları önce dosyaya yazılır** ve cron'la panele gelir.
  SEO modülü kapatılınca yönlendirmeler ve 404 kaydı da durur. IndexNow kapalı gelir.
- **"Güncellenmeli" rozeti yalnızca metne bakar** (görsel, kategori, adres değişikliği işaretlemez). Silinen kaydın
  adresi yalnızca Silinenler'deyken 410, kalıcı silinince 404.
- **Kırık bağlantı denetleyicisi yalnızca yayındaki kayıt metinlerine bakar** (menüler, bloklar değil).
- **Yapay zekâ botlarının ziyareti kimlik bilgisine (User-Agent) göre sayılır** (IP doğrulaması yok); Gemini ve Google'ın
  yapay zekâ özetleri Googlebot'la gelir, ayrı görünmez. İçerik hazırlık puanı kural tabanlıdır.
- **Yanıtlar `Server-Timing` başlığı taşır** (sunucudaki süre; içerik değil).

## İçerik, medya ve yedek

- **Hazır adres verisinin (il, ilçe, mahalle) kaynağı ve lisansı belgelenmedi** (1.7, `Modules\Addresses`); mahalle
  listesi güncel olmayabilir (birleşen / yeni mahalleler). Eksik mahalle Adresler sayfasından ya da CSV ile eklenir;
  cadde / sokak verisi gelmez, yalnızca her mahallede varsayılan "Merkez Caddesi". Mahalle ve sokak adla tutulur: hazır
  veride adı değişen mahalle eski kayıtta eski adıyla kalır.
- **"Herkesin içeriği" (`km_all_content`) olmayan kişi yalnızca kendi kayıtlarını görür.** Sahipsiz (ör. komutla
  eklenmiş) kayıtlar yalnızca bu yetkiyle görünür.
- **Görselin kullanıldığı yerler yalnızca kaydedilmiş yerlerden** (içerik alanları, metin, blog, SEO, ayarlar, blokların
  yayındaki ve taslak hali); düzenleyicinin geçmiş sürümleri ve şablona elle yazılmış adresler sayılmaz. Kullanılan
  görsel silinirse yerinde "resim yok" görseli görünür. Toplu silme yalnızca bir günden eski, kullanılmayan görseller.
- **Görselin ara boyutları arka planda üretilir;** gelene kadar aslı (en çok 2560 px) gösterilir.
- **Görüntülenme sayacı yaklaşık ve gecikmeli** (botlar tarayıcı adıyla ayıklanır, cron'la toplanır; blog sayılmaz).
- **Kişinin kaydı onaylı türde düzenlenince onay yenilenir** (kayıt yayından kalkar). Onay / ret kişiye anlık bildirimle
  gider, e-postayla gitmez. Kişinin kaydı yazıldığı dilde kalır, çevrilmez.
- **Otomatik yedek kapalı gelir ve cron ister;** sunucudaki zip sunucuyla birlikte kaybolur. → "Uzak depoya da
  gönder". Uzak yedek yedek şifresiyle şifreli: şifre kaybolursa açılamaz (parola yöneticisinde saklayın).
- **Yedekte kişisel kayıtlar** (siparişler, talepler, aboneler) otomatik yedekte hep, elle indirilende yalnızca
  işaretlenirse; geri yüklemede işaretlenirse sitedekilerin yerine geçer. Mesajlar (özel yazışma), talep ekleri ve
  kullanıcıların geçiş anahtarları yedeğe girmez. Elle indirilen JSON yedek görselleri taşımaz (adreslerini taşır).
- **Kişinin kaydı yedekte e-posta özetiyle sahibine bağlanır;** aynı e-postalı kişi yoksa sahipsiz kalır.
- **`kodmob:module` yeni türü panelde hemen açar, sitede sayfası elle eklenir** (rota, şablon). Türler arası bağ yedekte
  yalnızca bağlanılan tür `content_types`'ta önce geliyorsa eşlenir.

## Paketler ve Araç Pazarı

- **Paket sunucuda çatıyla aynı yetkiyle çalışır** (veritabanı, dosyalar): yalnızca güvendiğiniz paketi kurun.
  "Doğrulanmış" rozeti yalnızca incelenen sürüm içindir. Zip'ten yükleme açık; istemeyen kurulum `.env`'de
  `KODMOB_PACKAGE_UPLOAD=false`. Ayar yetkili özel rol paket kuramaz, yalnızca açıp kapatır.
- **Paket ana projeden kurulur, bütün projelerde açık gelir** (her proje Araç Pazarı'ndan kapatır); tabloları her
  projede kurulur. Kaldırılan paketin tabloları ve verisi kalır.
- **Uyum aralığı (`"kodmob": ">=1.0 <2"`) tutmayan paket yüklenmez;** Araç Pazarı nedenini yazar. 1.0 öncesi proje
  Keşfet'ten paket alamaz: önce 1.0'a yükseltir.
- **Paketin Tailwind sınıfları sitenin stiline yalnızca proje derlenince girer;** panelden kurulan paketin yeni
  sınıfları bir sonraki derlemeye dek yoktur (paket kendi `site/<sayfa>.css`'ini verir). Panel sayfası panelin bileşen
  sınıflarını kullanır.
- **Paketin yasal paragrafı paketle gelir** (`legal/`): profil genel belgeyi kendi şablonuyla değiştirdiyse paketin
  yeri (`{{{parts.data}}}` gibi) şablonda olmalı; yoksa paragraf sessizce gelmez.
- **Panel açılırken paket sayfaları sunucudan okunur** (en çok 4 sn); okunamazsa panel paket sayfası olmadan açılır.
  Başka sekmede açık panel, yeniden yüklenene dek eski menüyü gösterir.
- **Kişisel veri tutan her paket `ProvidesPersonalData` / `ErasesPersonalData` uygulamaz:** uygulamayanın verisi "verimi
  indir"e girmez, hesap silinince kalır. Paketlerin durumu [Keşfet](https://kodmob.github.io/kodmob-explore/)'te
  paketin README'sinde.

## Mağaza, Rezervasyon, Bülten (paketler)

- **Mağaza:** SQLite'ta stok kilidi yok (yoğun eşzamanlı siparişte stok eksiye düşebilir); kargo tek ücret; fatura PDF'i,
  e-fatura, pazaryeri yok. Para birimi satış başladıktan sonra değiştirilmemeli. Ödeme bildirimi tutar denetimli
  (azsa ödendi sayılmaz). Siparişlerim kişinin doğrulanmış e-postasıyla eşleşir (en yeni 50; ayrıntı sayfası yok).
- **Rezervasyon:** gün biriminde teslim günü kapasiteden düşmez; otel fiyatı oda başı ve gecelik, sezon farkı giriş
  gününe göre. Oda tipinin kısa adı yayından sonra değiştirilmemeli (eski rezervasyonlar adetten düşmez). Paket ve oda
  adları dil başına ayrı listede, fiyat listesiyle aynı sırada tutulmalı.
- **Bülten:** gönderim cron ister; saatlik sınır proje başına, e-posta hesabı ortak olduğundan toplamı barındırmanın
  sınırını aşmasın. SPF, DKIM, DMARC alan adının DNS'inde. İYS'ye aktarım yok; abone içe aktarma yok. Sunucu art arda 5
  hata verirse gönderim durur.
- **Yasal şablonlar hukuki görüş değildir:** yayından önce hukukçuya kontrol ettirin. Özelleştirilmiş metin sabittir
  (sonradan açılan modülün bölümü eklenmez; "Şablona dön"). Çerez onay bandı yok (çatı yalnızca zorunlu kayıt
  kullanır); analitik ya da gömülü içerik eklenirse bant ekleyin.

## Mesajlar, Sosyal, Kurumlar (paketler)

- **Mesajlar gerçek zamanlı değil:** açık konuşma 15 sn, liste 60 sn yoklar (paylaşımlı hostingde WebSocket yok).
  Yazmak için doğrulanmış e-posta; saatte 30 mesaj, günde 10 yeni konuşma. Engel ve şikâyet, Engelleme ve şikâyet
  paketi kuruluysa.
- **Sosyal'de takip yok:** herkes aynı akışı görür; gönderi onaysız yayında, uygunsuzu yönetimden kaldırılır.
- **Kurum rolleri sabit üç düzey** (sahip, yönetici, üye). Telefonla davet SMS aracı kapalıysa gitmez (davet durur).
- **Telefon uygulamasında bildirim için Capacitor köprüsü ve `google-services.json` gerekir;** köprü yoksa düğme
  tarayıcı aboneliğini dener ve WebView'da çalışmaz.

## Çok proje (alt siteler)

- **Alan adı yönlendirmesi elle:** alt sitenin alan adı sunucuda ana siteyle aynı klasöre bakmalı. Kayıtlı olmayan alan
  adı ana siteyi açar. Yerelde alt site `anahtar.localhost` ile açılır (Safari çözmeyebilir).
- **E-posta, SMS ve yapay zekâ ayarı ana projeden;** arka plan ve yedek proje başına. Ayrı kuruluma taşınan proje
  (`kodmob:site export`) bu ayarları götürmez; `MEDIA_URL=/media/<anahtar>` yazılmazsa görseller kırılır.
- **"Kayıttan çıkar" veriyi silmez** (veritabanı ve görseller yerinde kalır).
- **Tek cron bütün siteleri sırayla dolaşır;** çok sayıda alt sitede bir tur bir dakikayı geçebilir.
- **Rota ve ayar önbelleği site başına, dosyaların değişme zamanından.** İzlenmeyen bir şey (ör. canlıda elle
  değiştirilen modül sınıfı) değişirse `php artisan kodmob:optimize`.
- **Site Sihirbazı gerçek yapay zekâyla denenmedi;** kurulumdan sonra metinleri (özellikle rakamları) gözden geçirin.
- **Kenar önbelleği (Cloudflare) her değişiklikte bütün önbelleği temizler;** önbellek kuralı gerekir (`/api/*`,
  `/yonetim/*`, `/manage/*`, `/panel/*` hariç, "Eligible for cache"). Ayar `storage/framework/edge.json`'a kaydedince
  yazılır. Redis / APCu sürücüleri yalnızca `.env` ile; sayfa önbelleği dosyada kalır.

## Bildirim ve web uygulaması

- **Anlık bildirim yalnızca https'te** (yerelde localhost da olur); iPhone / iPad'de yalnızca "Ana Ekrana Ekle" ile
  (iOS 16.4+). Gönderim tek deneme. Anahtar çifti proje başına; veritabanı sıfırlanırsa cihazlarda yeniden açılır.
- **Proje ikonu PNG / JPG olmalı;** service worker sayfaları saklamaz, yalnızca sürüm izli dosyaları ve çevrim dışı
  sayfasını.

## Geliştirme, test ve derleme

- **Mimari kurallar izin listeleriyle denetlenir** (`ArchitectureTest`, ön yüzde `framework-layers.test.mjs`); listeler
  büyümemeli. Larastan seviye 6 CI'da; çatının `phpstan-baseline.neon`'u boş kalır, projenin eski uyarıları
  `phpstan-project.neon`'a. `--generate-baseline`'ı dosya adı vermeden çalıştırmayın.
- **Uçtan uca testler yalnızca kurulu paketleri sınar;** açık depoda Kodmob'un paketleri yok (Keşfet'ten kurulur), o
  senaryolar atlanır. Başlangıç profilinde profilin vermediği senaryolar atlanır.
- **Ara sıra kararsız senaryolar:** `collab.spec` (nabız aralığı) ve tam koşuda `read ECONNRESET`; önce yeniden koşun.
- **Erişilebilirlik dört ekranda ölçülür** (`a11y.spec`, axe-core, WCAG 2.1 A ve AA: site ana sayfası, giriş, yönetimin
  ve app'in Genel bakış'ı); klavye akışı ve ekran okuyucu ölçülmez. `--color-muted` üstüne kendi zemininde yazan
  profil kontrastı denetlemeli.
- **Sürüm üç yerde** (`kodmob-frontend/package.json`, `kodmob-core/config/kodmob.php`, `kodmob.json`): `--bump` üçünü
  birlikte, testlerden önce yükseltir (testler düşerse sürüm yükselmiş kalır).
- **İçerikli paket yerel veritabanını okur;** veritabanı kapalıysa uyarıp içeriksiz paket üretir (`ilk içerik: …`
  satırına bakın). Bağlantı denetimi (`kodmob:links`) hata bulursa paket durur (`--ignore-links`).
- **Yeni panel görünümü `src/panel/views.js`'e eklenmezse açılmaz;** JS'te ikon başvurusu `iconHref()` ile yazılır.
- **`.local/` canlının kopyası:** `api/index.php` ve `render.php` kopyalanır (değişince `npm run deploy:local`).
  `serve:local` Windows'ta sertçe kapatılırsa PHP süreçleri kalabilir (8090 dolu).
- **`test:db` MySQL için yerel MySQL'i açık ister, PostgreSQL'i kendisi başlatır.** Paylaşımlı hostingde PostgreSQL
  yoktur (VPS içindir).
- **`kodmob:db-move` site açıkken son kayıtları kaçırabilir.** → Önce `php artisan down` ve yedek.
- **Yapay zekâ araçlarının kuralları kökte `CLAUDE.md`'de** (`AGENTS.md` üzerinden): mimari değişince güncellenmeli.
