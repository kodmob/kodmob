# Dikkat Edilecekler

"Yapıldı, **ama**…" listesi. Her madde: durum → risk → ne yapmalı.
Çatının bilinen sınırları; projenin kendi "yapıldı, ama…" notları da buraya yazılır.

## Erişilebilirlik ölçümü (13 Aralık)

- **Dört sayfa ölçülüyor:** uçtan uca `a11y.spec` (axe-core, WCAG 2.1 A ve AA) sitenin ana sayfasını, girişi,
  yönetimin ve app'in Genel bakış'ını tarar; dördü de temiz. Diğer ekranlar (listeler, düzenleyici, ayarlar, paket
  sayfaları) ölçülmüyor; axe klavye akışını ve ekran okuyucu deneyimini de ölçmez. Yeni ekran eklenince listeye eklenir.
- **İkincil metnin rengi koyulaştı:** `--color-muted` #7A86A1 → #64708C (açık zeminlerde 4,5:1). Profilde bu rengi
  kendi zeminine (ör. renkli bant) yazan proje kontrastı yeniden denetlemeli.

## Paketlerin 6.0 sürümleri (11 Aralık, 6.0)

- **Bütün paketler `>=1.0 <2` (1.0.0, 13 Aralık; önce `>=6.x <7`):** 1.0 öncesi (iç numaralar 2.4–6.3) proje Keşfet'ten
  paket alamaz (katalog paket başına son sürümü tutar): önce 1.0.0'a yükseltir. Yeniden kurulumda eski zip'i elle verir.

## İki bildirim zili (9 Aralık, 6.0)

- **Kişiye gönderilen bildirim app'in zilinde** (K56): Görevler paketinin "Size görev atandı", "Göreve yorum",
  "Onaylandı / reddedildi" bildirimleri artık app'in zilinde; bağlantıları yönetimin sayfasını açar (sayfa yenilenerek).
  Yönetimde çalışan kişi bunları yönetimin zilinde görmez. → Paketlerin app'e taşınmasında (aşama 3g, 5) türe göre
  gözden geçirilecek.
- **App'in zili anında yenilenmez:** yönetimdeki nabız (sitenin bütün konuları) app'e açılmadı; app açık sekmede dakikada
  bir ve sekmeye dönünce bakar. Anında haber için anlık bildirim (bu cihazda aç).
- **Anlık bildirim cihazın, yüzeyin değil:** yönetimde ya da app'te "Bu cihazda aç" denince iki yüzeyin bildirimleri o
  cihaza gider; kapatmak da ikisini kapatır.

## Engelleme ve şikâyet paketi (10 Aralık, 6.0)

- **Eski engeller ve şikâyetler yalnızca paket kurulurken kopyalanır** (Site üyeliğinin Üye şikâyetleri sayfası 3g5c'de
  kalktı).
- **Kopyalanan mesaj, gönderi ve yorum şikâyetleri kayıtların kimliğiyle:** 3g4'te Mesajlar ve Sosyal kişiye geçerken
  kayıtlarının kimliği korunmalı; korunmazsa "İçeriği kaldır" başka kaydı kaldırır. Profil şikâyeti kişinin profiline
  (`user`) çevrilir; taşınmamış üyenin profil şikâyeti kopyalanmaz.
- **"Kişiyi kapat" Kullanıcılar'daki pasife almadır** (oturumlar kapanır, veri kalır); yönetime girebilen kişi buradan
  kapatılmaz (Kullanıcılar'dan). Yeni yetki `km_moderate_reports`: hazır rollerde yalnızca Yönetici ve Sistem
  Yöneticisi; projede `km_moderate_members` verilmiş roller kurulumda yeni yetkiyi de alır.
- **Profilde "Engelle" engel durumunu açılışta sormaz** (ziyaretçiye istek gitmesin): zaten engellenmiş kişinin
  profilinde düğme "Engelle" görünür, basınca engel aynı kalır ve düğme "Engeli kaldır"a döner. Kendi profilinde
  düğmeler görünür, sunucu reddeder (hata iletisi).
- **Paketin metinleri Türkçe** (yönetim sayfası, nedenler, sunucunun mesajları); app sayfası iki dilli.

## Site üyeliği kalktı (10 Aralık, 6.0)

- **Paket `members` 6.0'da yüklenmez.** Kurulu kopyası klasörde durursa Paketler'de "çatıya katıldı" nedeniyle görünür
  (silinebilir); yeniden kurulamaz. Üyeleri ve kayıtları yükseltmede kişilere taşındı; eski tabloları 6.0 boyunca salt
  okunur durur (K43), 6.1'de silinir.
- **Üye kendi görselinin kullanıldığı yerleri görüyor (4c):** app'in Medya'sında görselin yerleri listelenir; görseli
  herkesin içeriği yetkisi olan biri başka bir kayda eklediyse o kaydın başlığı da üyeye görünür. Üye kullanılan
  görselini silemez (önce kaydından kaldırır); başkasının kaydındaysa yöneticiden ister.
- **App'te iş sayfalarının menü sayısı yok (4d1; 4e1'den beri yönetimde de yok):** yeni talep, sipariş ya da
  onay bekleyen görev sayısı menüde görünmez. Değişiklik nabzı app'te yalnızca yönetime girebilene çalışır (4e1, K86):
  listelerin canlı şeridi ve Birlikte çalışma onlarda var; Üye'nin ve yönetime giremeyen personelin (4e3, K88) listesi
  kendiliğinden tazelenmez, Birlikte çalışma onlarda yok. Yönetime giremeyen personel çöp kutusundan geri alamaz ve
  gizlenenleri göremez (o uçlar yönetimde). Hesabını kendisi silebilir (K58'in kuralı: yönetime giremeyen kişi).
- Duyurular (4g1–4g2, K93–K94): açılır pencere kendi yoklamasıyla (dakikada bir, açık sekmede); app'in tek nabzı
  (§10.2) henüz yok, zil ile duyuru ayrı istek. Zamanlanan duyurunun anlık bildirimi cron'a bağlı (beş dakikada bir);
  pencere ise yoklamayla zamanında çıkar. Kitle herkes (giriş yapmış her kişi); kuruma ya da etikete duyuru (eski dalın `OrgAudienceProvider`'ı) Kurumlar paketiyle 5. aşamada. Firebase
  servis hesabı artık Duyurular › Ayarlar'da (yalnızca Sistem Yöneticisi görür); Sistem Ayarları'nda yok.
- Jarvis app'te (4f3, K92) yönetimin araçlarını kullanmaz: yönetimde önerilmiş, yönetimin ucuna giden bir yazma
  önerisi (ör. yönlendirme) app'te onaylanamaz (403), yönetimde onaylanır. App'in üst çubuğunda Jarvis düğmesi yok
  (menüde bölümü var). Paket becerisinin ucu yönetim grubundaysa app'te görünmez.
- Talepler rehberi app'in Kılavuz'unda (4f2b, K91): eski `/yonetim/kilavuz/talepler` bağlantısı yönetimin rehber
  listesini açar, app'e yönlenmez. Paketin rehberi çatının rehber anahtarını alırsa gösterilmez.
- App'in İşlemlerim'inde (4f1, K89) "Kayda git" yok: işlemin kayıt bağlantısı yönetimin adresi (SubjectLinks). Sitede
  yapılan işlem (başlıksız istek) yönetimin İşlemlerim'inde görünür.
- **Paketlerin bağlantıları app'te (5a):** Talepler, Görevler ve Siparişler'in bildirimi, e-postası ve yönetimin
  aramasındaki sonuçlar app'in adresini verir. Eski e-postalardaki yönetim adresi yönetimi açıp app'e geçer. Yalnızca içerik yetkisi olan
  personelin yönetimde menüsü yok; yönetimi açınca app'e gider. Birlikte çalışma app'te yalnızca yönetime girebilene.
- **Siparişlerim e-postayla eşleşiyor (4d3):** sipariş kişiye bağlı değil (misafir de sipariş verir); kişi doğrulanmış
  e-postasıyla verilmiş siparişleri görür (en yeni 50). E-postasını değiştiren eski siparişlerini görmez; siparişte
  başka e-posta yazan da o siparişi göremez. Siparişin ayrıntısı app'te yok (numara, tarih, durum, tutar). Uçtan uca
  senaryosu yok (mağaza ortamında üye ve sipariş birlikte kurulmuyor); sunucu testi `CommerceTest`.
- **Kalkanlar:** Gelenler › Üyeler ve Üye şikâyetleri sayfaları (eski engel ve şikâyetler Engelleme ve şikâyet paketi
  kurulurken kopyalandı), `kodmob:users-to-members`, `km_member` oturumu ve `km_member_hint` çerezi, portalın kayıt
  defteri. `ProvidesPortal*` kancaları ve tanımın `account` / `portal` alanları etkisiz (2.0'da kalkar).
- **Site üyeliğini kullanan projede** (`site.config.js` modüllerinde `members`, Hesabım'a bağlantılar, paket sayfası)
  yükseltmede: modül listesinden çıkarılır; Hesabım bağlantıları `/hesap/` yönlenmesiyle app'e gider, kalıcısı app'in
  adresleri. Aşağıdaki Site üyeliği bölümleri (Ekim–Aralık, 4.x–5.x) yalnızca eski kurulumlar için.
- **6.1'de eski üye köprüsü kalktı:** `member_moves` ve Site üyeliğinin eski tabloları silinir (geri dönüşü yok),
  eski kullanıcı adıyla gelen profil adresi artık yönlenmez (404). Üyesi olan 5.x sitesi 6.1'e doğrudan geçemez
  (migration durur: paketlerin eski üye kimliği başka kişininkiyle çakışmasın): önce 6.0.x. Mesajlar, Sosyal ve
  Kurumlar 6.1'deyken ilk kez kurulursa 2.x'in verisi kopyalanmaz.

## Sitenin kullanıcı menüsü ve /hesap/ (10 Aralık, 6.0)

- **Menü artık Site üyeliğine bağlı değil.** Profilde `userMenu` / `bottomNav` varsa her sitede çizilir; Site üyeliği
  kapalı projede ayar verilmişse menü 6.0'la ilk kez görünür. Bağlantılar app'e.
- **Menünün tarayıcıdaki davranışı uçtan uca sınanmıyor.** Başlangıç profilinde `userMenu` yok; adres çözümü, hızlı
  kutular ve paket sayfaları birim testinde (`site-nav.test.mjs`). Menüsü olan bir üründe elle bakılmalı (giriş, menüde
  ad ve fotoğraf, paket sayfaları, çıkış).
- **Menüdeki paket sayfalarının koşulu (`can`) tarayıcıda süzülür** (app'teki gibi); asıl koruma paketin uçlarında.
- **Mesajlar rozeti paketin ucundan:** alt menüde `badge: 'messages'` verilmiş ama Mesajlar paketi kapalıysa istek 404
  alır (tarayıcı konsolunda görünür), rozet çıkmaz.
- **`/hesap/` app'in köküne 301:** sorgudaki `sayfa` app'te sayfaya çevrilir, öbür sorgu korunur. Site üyeliğinin
  `?kip=kayit` ve eski doğrulama / şifre yenileme bağlantıları çalışmaz (anahtarları üyelik tablolarındaydı): app'in kökü
  açılır, oturum yoksa giriş sayfası. Profilin aynı adreste kendi sayfası varsa yönlenmez.

## Herkese açık profil çekirdekte (10 Aralık, 6.0)

- **Profil kişinin hesabından** (`/uye/<kullanıcı-adı>/`, öbür dillerde `/member/…`; çatının rotası `profile`, sitenin
  yeniden derlenmesi gerekir). Site üyeliğinin henüz taşınmamış üyesinin profili bulunamaz (taşıma kurulumda bir kez,
  3b); paket emekli olurken (3g5) üyelik tümüyle kişiye geçer.
- **Yönetime girebilen kişinin profili kapalı başlar** (kullanıcı adı giriş adıdır); kişi Hesabım › Gizlilik'ten açar.
  Öbür kişilerin profili açık başlar (K59). → Güvenlik taramasında: açık profil kullanıcı adını (giriş adı) gösterir.
- **Kullanıcı adı değişince eski profil adresi yönlenmez.** Yalnızca Site üyeliğinden taşınırken adı değişen kişinin
  eski adresi (ve üyelikteki eski adları) yenisine 301 (eski üye tabloları 6.0 boyunca, K43). Kullanıcı adını yalnızca
  yönetim (Kullanıcılar) değiştirir.
- **Ayar taşındı:** "Profilde üyenin kayıtları" (`members.profile_content`) → Üyelik › "Profilde kişinin kayıtları"
  (`account.profile_content`); kurulumda değeri kopyalanır. Bölüm, kişinin sahibi olduğu (`user`) yayındaki kayıtlar;
  Site üyeliğinin Kayıtlarım'ından girilmiş, taşınmamış üye kayıtları görünmez.
- **Düğmeler yuvayla** (`profile.actions`): Mesaj gönder (Mesajlar), Engelle ve Şikâyet et (Engelleme ve şikâyet).
  Paket kapalıysa düğmesi yok. Bölümler kayıtla (`PublicProfile::section`; Sosyal: Gönderileri).
- **Profilin metinleri** dört dilde (sitenin sözlüğü `profile.*`); bölüm adları (Gönderileri, içerik türünün adı) ve
  ayarlar Türkçe (paket sözlüğü 5. aşamada).

## Sosyal kişiye (10 Aralık, 6.0)

- **Eski gönderiler bir kez kopyalanır:** Sosyal 3.0 kurulurken (`member_moves` ile); taşınmamış üyenin gönderisi,
  yorumu ve beğenisi kopyalanmaz. Eski tablolar (`social_posts`, `social_likes`, `social_comments`) 6.0 boyunca yerinde,
  salt okunur; 6.1'de (Sosyal 3.0.1) kopya ve tablolar kalktı.
- **Profildeki "Gönderileri" çekirdeğin profilinde** (3g5a; ayarı `social.profile`). Akış'taki yazar adı profile
  bağlanır, kişi profilini kapattıysa bağlantısız.
- **Görsel paketin ucuyla:** kişi başına saatte 30, toplam 200 (Medya'da kaynağı `social`). Gönderiye eklenmeden
  bırakılan yükleme, hesap silinince sahipsiz kalır; Medya'nın kullanılmayan görselleriyle temizlenir.
- **Akış sitenin sayfası:** sitede giriş yapan kişinin oturumu Akış'ta da geçerli (SDK'nın istemcisi jetonu ekler);
  ziyaretçiye "Giriş yapın" sitenin giriş sayfasına, girişten sonra Akış'a döner.
- **Paketin metinleri:** sitenin sayfası dört dilde (sözlük), yönetim sayfası, sunucunun mesajları ve bildirimlerin
  başlığı Türkçe (paket sözlüğü 5. aşamada).

## Mesajlar kişiye (10 Aralık, 6.0)

- **Eski yazışmalar bir kez kopyalanır:** Mesajlar 3.0 kurulurken (`member_moves` ile); eski tablolar (`conversations`,
  `conversation_members`, `messages`) 6.0 boyunca yerinde, salt okunur; 6.1'de (Mesajlar 3.0.1) kopya ve tablolar
  kalktı. Karşı tarafı
  taşınmamış konuşmada karşı taraf "Silinmiş hesap"; iki tarafı da taşınmamış konuşma kopyalanmaz.
- **Okunmamış sayısı app'in menüsünde yok:** yeni mesaj app'in zilinde bildirim olarak gelir (okunana dek tek); Mesajlar
  sayfası listede okunmamışları gösterir. Sitenin başlığındaki Mesajlar rozeti (Site üyeliğinin menüsü,
  `ui/site/member.js` eski uca sorar, hata sessiz) 3g5'te kullanıcı menüsüyle gider.
- **"Mesaj gönder" çekirdeğin profilinde** (3g5a; yuva `profile.actions`, app'te `/app/mesajlar?yaz=<kullanıcı adı>`).
  Paketin yuva adı değişti (`member.actions` → `profile.actions`); eski yuvayı dolduran topluluk paketi profilde
  görünmez.
- **Engel ve şikâyet Engelleme ve şikâyet paketi kuruluysa:** kurulu değilse Mesajlar'da engel yoktur, şikâyet
  düğmesi görünmez.
- **Paketin metinleri:** app sayfası iki dilli; sunucunun mesajları ve bildirimin başlığı Türkçe (paket sözlüğü
  5. aşamada).

## Kurumlar paketi ve paketlerin app sayfaları (10 Aralık, 6.0)

- **Eski kurumlar yalnızca paket kurulurken kopyalanır** (Site üyeliğinin tablolarından, `member_orgs…`); paket
  kurulduktan sonra eski tablolar değişmez (Site üyeliği 3g5c'de kalktı).
- **Kopyada kurumların kimliği değişir, kısa adı (slug) aynı kalır:** veritabanına özgü SQL yalnızca çekirdekte
  olabildiği için kimlik korunmadı. Kuruma kendi tablosunda bağlanan araç taşınırken kimliği kısa adla eşlemeli
  (ör. Nöbet 1.0.0'ın migration'ı).
  Taşınmamış üyelerin (`member_moves`'ta olmayan) kurum üyeliği kopyalanmaz. 6.1'de (Kurumlar 1.0.1) kopya kalktı.
- **Davet bağlantısı değişti:** yeni davetler `/app/kurumlarim?davet=…`. Eski e-postalardaki `/hesap/?sayfa=orgs&davet=…`
  bağlantıları eski tabloya gider; anahtarın özeti kopyalandığı için 3g5'teki `/hesap/` yönlendirmesi `davet`'i
  `/app/kurumlarim`'e taşırsa eski davetler de yeni pakette çalışır.
- **Paketin metinleri Türkçe** (yönetim sayfası, sunucunun `km_org_*` mesajları, e-posta ve SMS); app sayfasının
  şablonu ve bildirimleri iki dilli. Sunucu mesajlarının İngilizcesi paket sözlüğüyle 5. aşamada.
- **Paketlerin app sayfası sözleşmesi yeni (K63):** manifestin `app` listesi ve app'teki SDK (`surface: 'app'`). Kod
  yazan paket SDK'nın yalnızca belgelenen işlevlerini kullanmalı; app'e özgü yardımcılar (ör. kişinin oturumu
  `$store.session.me`) sözleşmede değil, Alpine deposundan okunur.

## Giriş yöntemi paketleri (10 Aralık, 6.0)

- **Google, Apple ve telefonla giriş artık ayrı paketler** (`google-login`, `apple-login`, `sms-login`): Site üyeliği
  paketi kurulu projede yükseltmede bu paketler de kurulmalı (Keşfet'te 5. aşamada). Ayarlar paketlere kopyalanır,
  bağlı hesaplar üyelerin taşınmasıyla (`user_identities`) gelir. Google Cloud Console'daki yetkili yönlendirme adresi
  ve Apple'ın dönüş adresi değişti: `<site>/api/v1/auth/google/callback`, `<site>/api/v1/auth/apple/callback`
  (eski `…/members/…` adresleri paketle birlikte kalkar) → yükseltmede sağlayıcının panelinde güncellenmeli.
- **Dış hesapla gelen e-posta, aynı e-postalı doğrulanmamış hesapla birleşmez** (G4): kişiye "şifremi unuttum ile o
  hesabı alın, sonra bağlayın" denir. Hesabı başkası açmışsa e-posta sahibi şifre yenileme bağlantısıyla hesabı alır.
- **Telefonla girişte numaranın hesabı yoksa kodu doğrulayan kişi hesap açabilir** (kayıt açıksa): numarayı ele
  geçiren biri o numarayla yeni hesap açabilir; var olan hesaba giremez (doğrulanmış telefon gerekir). SMS masrafına karşı
  numara başına saatte 3, ağ başına saatte 30 kod. → Güvenlik taramasında değerlendirilecek.
- **Paketlerin metinleri Türkçe** ("Google ile devam et", "Telefonla gir", hata iletileri): İngilizceleri paket
  sözlüğüyle 5. aşamada.

## Hesabım: telefon, hesabı silme, gizlilik, iletişim (10 Aralık, 6.0)

- **Telefon SMS'siz sitede doğrulanmadan kaydedilir** (K57): girişte kullanılmaz. SMS sağlayıcısı sonradan ayarlanırsa
  kişi Profil'de "Doğrula" ile kodu ister. Telefon değişikliği de şifre sormuyor (e-posta gibi) → güvenlik taraması.
- **Hesabı yalnızca yönetime giremeyen kişi siler** (K58): yönetici, editör, yazar hesabı app'ten silinemez; yönetici
  Kullanıcılar'dan pasife alır (çatıda kullanıcıyı kalıcı silen bir yönetim işlemi yok).
- **Silinen hesabın içerik kayıtları kalıcı silinmez, Silinenler'e gider ve sahipsiz kalır** (çatıda kalıcı silme yok):
  sitede görünmez; yönetici geri yüklerse "herkesin içeriği" yetkisiyle görünür. Başka yerde kullanılan yüklemeleri
  kişiden ayrılır, kullanılmaz olunca Medya'nın temizliğiyle gider. İşlem Geçmişi'ndeki satırları kalır (yönetimin kaydı).
  → KVKK açısından tam silme gereken projede Silinenler'den kalıcı silme ayrı iş.
- **Paketlerin verisi hesap silinince kancayla gider** (`ErasesPersonalData`; Mesajlar, Sosyal, Kurumlar, Engelleme ve
  şikâyet uygular). Taşınmış bir üye hesabını silerse Site üyeliğinin salt okunur
  eski tablolarındaki kayıtları 6.1'e dek kalır.
- **İletişim izni varsayılan açık** (K60): yalnızca Kullanıcılar › SMS / e-posta gönderimi soruyor; ticari ileti (İYS)
  gönderen proje için açık rıza gerekebilir → güvenlik / hukuk taramasında. İletilerin dili seçilmemişse kayıtta sayfanın
  dili (`users.locale`), o da yoksa panel dili.

## Hesabım app'te (9 Aralık, 6.0)

- **Yönetimin Profilim'i kalktı; hesap app'in Hesabım'ında (Profil, Giriş yöntemleri).** `/yonetim/profilim` ve
  yönetimdeki bağlantılar oraya gider (sayfa yenilenerek); panelin dili kullanıcı menüsünde. App'in arayüzü adresin
  dilinde (K52): yönetimde İngilizce seçen kişi Türkçe sitenin app'ini Türkçe görür (`/en/app/` İngilizce).
- **E-posta değişikliği şifre sormuyor** (kod yeni adrese gider, eski adrese değişince bilgi gider). Oturumu ele
  geçiren biri kendi adresine kod alıp hesabın e-postasını değiştirebilir, sonra şifreyi o adresle sıfırlayabilir.
  Eski adrese giden bilgi ve yeni cihaz uyarısı fark ettirir. → Güvenlik taramasında değerlendirilecek (şifre ya da
  eski adrese onay).
- **Fotoğraf Medya kütüphanesinde durur** (kökeni `avatar`, sahibi kişinin kendisi): Medya'da "Kişinin fotoğrafı"
  olarak kullanılıyor görünür, kitaplıktan silinirse kişi baş harflere döner. Kişi fotoğrafını değiştirince eskisi
  silinir. Gravatar kalktı: fotoğraf yüklemeyen herkes baş harfle görünür.
- **Üye'nin kendi hesabındaki işlemleri İşlem Geçmişi'ne yazılmaz** (ad, e-posta, şifre, iki adımlı doğrulama; girişi
  gibi). Yönetime girebilen kişinin aynı işlemleri yazılır.

## App ve portalın kalkması (9 Aralık, 6.0)

- **App'in sayfaları Genel bakış, Bildirimler, Hesabım ve paketlerinkiler** (tanımın `app`'i). Site üyeliğinin Hesabım'ı
  (`/hesap/`) 3g5'te kalktı, adres app'e yönlenir.
- **3. Arayüz Portalı'nın ön yüzü kalktı.** `/app/` artık app; `site.config.js` `portal` ve profilin `portal.js`'i yok
  sayılır. Portalda sayfası olan paketin (`kodmob-tool.json` `portal`) sayfaları açılmaz; sunucudaki portal uçları ve
  kayıt defteri Site üyeliğiyle kalktı (3g5c). Sayfası olan paket app'e taşınmalı (tanımın `app`'i). → Profil şablonunda `$store.member.portalUrl(…)` varsa
  `url('app')`'e çevirin.
- **App'in arayüzü Türkçe ya da İngilizce (adresin dili; K52).** Diğer dildeki sitede (`/de/app/`) İngilizce; yönetime
  içe aktarılan arayüz dili app'te kullanılmaz.

## Herkesin girişi, kayıt ve e-posta doğrulama (9 Aralık, 6.0)

- **Herkes sitenin giriş sayfasından girer; yönetimin kendi giriş ekranı kalktı.** Oturumsuz yönetim (mobil ve
  masaüstü uygulamaları da) `/giris/?next=…`'e gider, girişten sonra aynı sayfaya döner. Oturumu açık Üye yönetimi
  açarsa giriş sayfası "bu hesapla yönetime girilemez" der; Üye'nin oturumu kapanmaz, orada yönetici hesabıyla
  girilebilir. Üye girişten sonra kendi alanına, app'e (`/app/`) gider (3f).
  Projeler arası geçiş anahtarı (`?gecis=`) eskisi gibi çalışır; geçersizse kısa bir uyarıdan sonra giriş sayfası.
- **Sitenin üst menüsündeki üye düğmesi 3g'ye dek site üyeliği paketinin oturumunu gösterir.** `/giris/`'ten giren
  kişi (çatının hesabı) orada girmiş görünmez; paket emekli olunca menü çatının oturumundan okur (K48).
- **Zorunlu iki adımlı doğrulamada "Herkes için" artık üyeleri de kapsar.** Kayıtlı "Herkes için" yükseltmede
  "Yönetime girenler için" olur (bugünkü davranış). Üyelerden de istenecekse Güvenlik › Ayarlar'da yeniden seçin.
- **Kayıt sayfası `/kayit-ol/`, ayarı kapalı gelir.** `account.registration` varsayılanı kapalı (sayfa o zaman
  "kayıt kapalı" der). Site üyeliği paketinde üyesi olan
  sitede yükseltme kaydı **açık** yapar (paketin kaydı hep açıktı). Paket 3g5c'de kalktı: tek kayıt yolu çatınınki. Kayıttaki bot denetimi (tuzak alan,
  doldurma süresi) yalnızca formdan gelen basit botları durdurur; adrese doğrudan yazan bota karşı sınır IP başına
  dakikada 5 kayıttır. Güvenlik taramasında ele alınacak (CAPTCHA ya da benzeri).
- **Yönetimin ve komut satırının açtığı hesabın e-postası doğrulanmamış sayılır.** Yönetime girebilen kişi doğrulama
  adımını beklemez, girişten sonra doğrudan yönetime gider (6.0 öncesi gibi); dilerse `/e-posta-dogrula/`'da doğrular.
  Üye'ye girişte doğrulama sayfası açılır: kodu girer ya da "Şimdilik geç" der (her girişte yeniden sorulur). Doğrulanmamış
  e-posta Google / Apple ile birleşmeye sayılmaz (3g); toplu doğrulama aracı yok.
- **Şifre yenileme e-postası artık sitenin `/sifre-yenile/` sayfasına gider** (kişinin dilinde). Eski e-postalardaki
  panel bağlantısı (`?sifirla=`) süresi dolana dek (30 dk) çalışır.

## Kapsam politikası: kendi kayıtları (9 Aralık, 6.0)

- **Yazar ve bu yetkisi olmayan roller yalnızca kendi kayıtlarını görür, ama 6.0 öncesinin kayıtları sahipsizdir.**
  Panelde eklenen kayıt artık ekleyenin; "Herkesin içeriği" (`km_all_content`) olmayan kişi listede, aramada ve görsel
  kitaplığında yalnızca kendininkini görür. 6.0 öncesinde eklenen projeler, hizmetler, referanslar (sahipsiz) yalnızca
  bu yetkiyle görünür; blog yazısının sahibi yazarıdır, o yüzden yazarlar eski yazılarını görür. Yükseltme yetkisi
  değiştirilmiş ya da projede eklenmiş içerik rollerine bu yetkiyi verir, **Yazar'a vermez** → yetkileri genişletilmiş
  (ör. projeleri de düzenleyen) Yazar eski projeleri göremez; gerekiyorsa Roller'de Yazar'a "Herkesin içeriği"
  verin ya da kişiyi Editör yapın. Kayıtta başkasının görselini kullanmak serbesttir (kitaplıkta görünmese de
  kayıttaki görsel kalır).

## Arayüz sözlüğü (8–9 Aralık, 6.0)

- **Çatının ekranları İngilizce ve içe aktarılan dilde, ama paketlerin panel sayfaları Türkçe.** Çatının bütün
  ekranları anahtarlı sözlükte (K24). İçe aktarılan dil (Sistem Ayarları › Panel dili) çevirilerini çatının
  sözlüğünün üstüne yazar; çevrilmeyen anahtar İngilizce kalır. Paketlerin kendi sayfaları (Talepler, mağaza…) Türkçe
  yazılı ve çevrilmez: 6.0 öncesinde ekranda çeviren katman çatının kataloğundaki metinleri onlarda da çevirirdi, o
  katman kalktı. Paketin kendi sözlüğü 5. aşamada. İçe aktarılan dilin yeni çevirisi bir tarayıcıya ilk açılışta iner;
  menü adları ancak sonraki açılışta değişir.
  → 6.0 öncesinde içe aktarılmış diller (Türkçe metinle eşleşen) okunurken bir kez anahtarlara dönüştürülür; eski
  dosya da içe aktarılabilir. Sözlükte karşılığı olmayan metnin çevirisi düşer.
- **Sunucunun metinleri kişinin dilinde, ama şimdilik yalnızca hata mesajları, ayarlar, yetkiler, roller, işlem
  geçmişi, sağlık kartları, denetimler (Güvenlik, kurulum, Çoklu Dil sağlığı), içerik türlerinin adları, Genel
  Bakış, sayfa düzenleyicinin blok kitaplığı, sayfaların ve yasal belgelerin adı; çatının e-postaları alıcının
  panel dilinde; bildirimler okuyanın dilinde; modüllerin adı ve açıklaması.** Paketlerin e-postaları, bildirimleri
  ve adları (Talepler; düz metin
  verdikleri sürece) henüz Türkçe; sağlık
  raporunun alıcısı bir kullanıcının adresi değilse yönetimin dilinde; sayfanın adı panelin dili sitede yoksa sitenin
  varsayılan dilinde; projenin
  türlerinin, bloklarının ve bölgelerinin adı projenin İngilizce
  dosyasına (`app/Project/messages.en.json`) yazılmadıkça Türkçe; hata mesajının içindeki dış kaynağın metni
  (Claude'un, veritabanının, SMS sağlayıcısının yanıtı) geldiği gibi; komut satırının mesajları Türkçe. Paketlerin
  ayarları ve
  işlem başlıkları kataloğa girer (içe aktarılan dil çevirebilir) ama İngilizcesi yok: paketin kendi İngilizcesi 5.
  aşamada. Projenin içerik türünün yetki adı Türkçe ek için üzerine yazılmışsa ("Portföyü ekleme ve düzenleme")
  projenin İngilizce dosyasına yazılana dek Türkçe kalır; işlem geçmişinde kaydın kendi
  verisi (yazının başlığı, kişinin verdiği rol adı, projenin türünün adı) Türkçe ya da yazıldığı gibi kalır. Ön
  yüzün `services/http.js` dışından doğrudan `fetch` ile yaptığı istekte dil gitmez: mesaj yönetimin dilinde döner.
  → Sunucu adımının sonraki parçaları (K41).
- **İngilizce panelde hazır rolün adı değiştirilirken form İngilizce adla açılır.** Kaydedilirse rolün adı artık
  "Editor" olur ve Türkçe panelde de öyle görünür (kişinin verdiği ad çevrilmez).
  → Rol formu hazır rolde adı boş bırakınca tanımdakine dönmeli (rol ekranı app'e taşınırken).
- **Dil önce bu tarayıcıda hatırlanandan açılır, oturum farklı derse sayfa bir kez yenilenir.** Kişi dilini başka
  cihazda değiştirdiyse ya da yeni tarayıcıda giriş yaptıysa ilk açılış sitenin dilinde olur; oturum gelince sayfa
  kişinin diliyle yeniden açılır (menü adları yüklenirken kurulduğu için; `shell/i18n.js` `switchLanguage`).
- **Paketlerin ekran metinleri Türkçe (5b).** Paketlerin adları, menüsü, yetkileri, ayarları ve sunucu mesajları
  İngilizce arayüzde İngilizce (paketin `messages.en.json`'u); paket sayfalarının şablonlarındaki metinler Türkçe.
  Profilin içerik türleri ve sayfaları (`panel.js`) Türkçe yazıldıysa İngilizce arayüzde de Türkçe (`{ tr, en }` ileride).
  Lisans kilidinin İngilizcesi kendi deposunda yazılmalı.
- **Tarih ve süre yazıları, sunucunun mesajları İngilizce arayüzde de Türkçe.** "3 dk önce" gibi süreler
  (`domain/format.js`), sunucudan gelen hata ve başarı mesajları, rollerin ve yetkilerin adları, geçiş anahtarı
  desteklenmiyor uyarısı (`services/webauthn.js`; giriş sayfası da kullanır).
  → Sunucu mesajları ve süreler aşama 2'nin sonraki adımlarında; giriş sayfası aşama 3'te yeniden yazılır.
- **İçe aktarılan diller (ör. Almanca) henüz anahtarlı değil.** Onlarda kabuk İngilizce görünür, sayfalar içe aktarılan
  dosyayla çevrilir.

## Yönetim adresi: /yonetim/ ya da /manage/ (8 Aralık, 6.0)

- **Yönetimin kökü ve sayfa adları derlemede sitenin varsayılan dilinden gelir.** Türkçe sitede `/yonetim/…` Türkçe
  adlarla, diğerlerinde `/manage/…` İngilizce adlarla; kişinin arayüz dili adresi değiştirmez (5.x'te İngilizce panel
  dili adresi de İngilizceye çeviriyordu). Varsayılan dil değişirse yeniden derleme gerekir; eski dilin adresleri
  yönetimin içinde yenisine çevrilir.
- **Eski `/panel/…` adresleri 301 ile yenisine gider, ama yalnızca render.php üzerinden.** Kural `.htaccess`'in "dosyası
  olmayan adres render.php'ye" satırına dayanır; o satır silinirse eski bağlantılar 404 verir. Sayfa adı değişenler
  (`diger-islemler` → `tum-islemler`, `diller` → `coklu-dil`, `kilavuz?rehber=` → `kilavuz/<anahtar>`) önce eski adla
  açılır, yönetim adresi kendisi düzeltir.
- **Panel SDK'sı `/panel/sdk.js`'te kalır.** Paketler onu bu adresten içe aktarır (SDK sürüm 1 sözleşmesi); `panel/`
  klasöründe yalnızca bu dosya vardır. Taşınması paketlerin yeni ana sürümüyle (aşama 5).
- **5.x'ten kalan `public_html/panel/index.html` zararsızdır, ama sunucuda durur.** Yükleme eski dosyaları silmez;
  render.php eski adresi yönlendirdiği için açılmaz. Elle silinebilir (`panel/sdk.js` kalmalı).
- **Kurulu web uygulaması (PWA) yeni köke kendisi geçmeyebilir.** Manifestin kimliği (`id: /panel/`) aynı kaldı,
  başlangıç adresi ve kapsamı yeni kökte; tarayıcı manifesti güncelleyene kadar uygulama `/panel/`'den açılır ve 301'le
  yenisine gider.
- **Çatısı 5.x olan projeler `/panel/`'de kalır.** Kendi kodunda `/panel/…` adresi yazan proje yükseltmede onu
  `PanelUrl::to()` / `href()`'e çevirmeli; yazılmış adres 301'le çalışır ama sayfa adı değiştiyse bir yönlendirme daha
  olur.

## Metinler kalktı, İletişim ve Blog bloklarda (8 Aralık, 6.0)

- **`tx()` ile yazılmış sayfa panelde düzenlenmez:** profili başlangıçtan kopyalanmış projelerin İletişim / Blog
  sayfaları `tx()` kullanır. Çatı 6.0'a yükselince kayıtlı metinleri sitede görünmeye devam eder ama panelde
  değiştirilemez. Sayfa bölgeye çevrilir (08-bloklar › Sayfa metninden bloğa geçiş).
- **Düzenleyicide İletişim bloğunun formu görünmez:** tek bloğun önizlemesi (`POST /admin/layouts/render`) yuvayı
  doldurmaz; sayfanın önizlemesinde ve sitede form vardır.
- **Kayıtlı metinler ilk blokta, bölge yayınlanınca bloğa yazılır:** Metinler'de değiştirilmiş başlık İletişim / Blog
  bloğunun ilk halinde görünür (`ZoneDefaults`); bölge düzenleyicide yayınlanınca o anki metin bloğa geçer, kayıtlı
  metin artık o sayfayı etkilemez.

## Sayfalar › etkin / pasif (8 Aralık, 6.0)

- **Kapalı sayfa site içi aramada çıkmaya devam eder:** aramanın "sayfalar" kısmı derlemede yazılır (profilin
  `searchPages`'i, `vite/i18n-pages.js`). Ziyaretçi sonuca tıklarsa 404 görür. Yapılacak: arama dizininin sayfa kısmını
  çalışma anında `GET /admin/layouts` `off`'una göre süzmek (aşama 1'de manage taşınırken).
- **Bağlantı gizleme adres eşleşmesiyle:** `PageSwitch::hideLinks` yalnızca `href`'i sayfanın tam adresi olan
  `<a>`'yı gizler (`/iletisim/`; `/iletisim/#form` ya da mutlak adres değil). Menü kabuğunda bağlantı başka biçimde
  yazıldıysa görünür kalır; tıklanınca 404.
- **`<li>` boş kalır:** gizlenen bağlantının sarmalayıcısı (alt bilginin listesi) kalır; listesi `list-none` olmayan
  temada boş madde imi görünebilir.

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
- **Tam koşuda bir senaryo ara sıra `read ECONNRESET` ile düşebiliyor** (7 Aralık: `builder.spec`, yerel PHP sunucusu
  isteği kesti; tek başına geçti). CI'de düşerse önce yeniden koşun; tekrarlarsa iz dosyası (`.e2e/results/…/trace.zip`).
  (Ara sıra zaman aşımına düşen `phone-signup.spec` 6.0'da Site üyeliğinin Hesabım'ıyla kalktı; telefonla giriş
  `sms-login.spec`.)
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
- **Alt site varsayılan olarak ana sitenin derlemesini kullanıyor (ortak tema): adresleri kendisinin; site adı, logo (yazı ya da görsel), ana renk ve koyu bant rengi alt sitenin panelinde Ayarlar > Kimlik'ten verilmeli, verilmezse ana sitenin adı ve rengi görünür.** Sayfa metinleri (ana sayfa başlıkları vb.) alt sitenin panelinde Sayfa düzenleyiciden değişir (6.0; Metinler sayfası kalktı). Şablon ve yerleşim farkı için alt sitenin kendi derlemesi: `kodmob-frontend/sites/<anahtar>/` (bkz. `kodmob-frontend/sites/README.md`), sonra build + yükleme.
- **Renkler `theme.css` ile geliyor (`/api/v1/theme.css?v=…`), ama yalnızca belirteçlere bağlı yerlerde.** Ana renkten açık/koyu tonlar tarayıcıda türetilir (color-mix: 2023 sonrası tarayıcılar). WhatsApp düğmesi, cihaz çizimleri ve panelin kendi renkleri değişmez. Çok açık bir ana renk seçilirse düğmedeki beyaz yazı okunmaz; panel uyarmıyor.
- **Kimlik ayarı derlemedeki adı kabukta metin olarak arayıp değiştiriyor.** Sayfa metinlerinde markanın adı geçiyorsa (ör. "Kodmob Yazılım'ın …") o da değişir. Ad kısa ve yaygın bir kelimeyse (ör. "Site") beklenmedik yerler de değişebilir; derlemedeki ad markaya özgü olmalı.
- **Alt projeler e-posta, SMS ve yapay zekâ ayarını ana projeden alıyor, ama kendi ayrı ayarları olamıyor** (Sistem Ayarları'nda bu sekmeler yalnızca ana projede). Alt projenin veritabanında bu özellikten önce girilmiş değer varsa yok sayılır, silinmez. Gönderen adı ve adresi de ortak: alt projenin e-postaları ana projenin göndereniyle çıkar. `kodmob:site export` ile ayrı kuruluma taşınan proje bu ayarları götürmez; yeni kurulumda yeniden girilmeli. Arka plan ve Yedekleme proje başına.
- **Kayıtlı olmayan alan adı ana siteyi açar** (bugünkü davranış). Bir alt sitenin alan adı `sites.json`'da yanlış yazılırsa o adreste ana site görünür; veri karışmaz.
- **Rota ve ayar önbelleği site başına, damgası dosyaların değişme zamanından** (6.2, `Core\Sites\BootCache`). Damga çatının ayar ve rota dosyalarını, `.env`'i, site kaydını, bağımlılıkları, paketleri, sitenin açık modüllerini ve derleme tanımını izler; bunların dışında rotaları etkileyen bir şey (ör. canlıda elle değiştirilen modül sınıfı) değişirse önbellek bayat kalır: `php artisan kodmob:optimize`. Aynı saniyede aynı boyutla yeniden yazılan dosya damgayı değiştirmez. Canlıda önbellek yanıttan sonra kurulur (ilk istek önbelleksiz); kurulamazsa günlüğe yazar ve dosyalar değişene kadar yeniden denemez.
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
- **Statik analiz (Larastan seviye 5) CI'da; eski uyarı listesi (`phpstan-baseline.neon`) boş** ve boş kalır
  (`StaticAnalysisTest`). Analiz `app/`, `routes/` ve kurulu paketleri (`extensions/`) tarar.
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
  (`http://127.0.0.1:8090`) tarayıcı izin vermez, giriş sayfası nedenini ve localhost adresini yazar. Anahtar alan adına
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
- **`kodmob:admin` komutuyla şifre sıfırlanabiliyor, ama Windows konsolunda Türkçe harfli şifre bozuluyordu.** Komut artık bu durumda uyarıp duruyor. Türkçe harfli şifreyi app'in Hesabım › Giriş yöntemleri sayfasından belirleyin.
- **Hatalı girişler korumalı, ama kendi kendinizi de kilitleyebilirsiniz.** 5 hatalı denemede kullanıcı adı ve IP 15 dakika kilitleniyor.
  → Kilit Güvenlik sayfasından açılabilir.
- **Yönetim adresleri yol tabanlı (`/yonetim/sistem-ayarlari/yedekleme`), ama sunucu kuralına bağlı.** `public_html/.htaccess`'teki yönetim kuralı yüklenmezse derin bir adreste sayfa yenilemek 404 verir (paketle gelir; elle düzenlenirken silinmemeli). Rota tablosu `kodmob-frontend/src/panel/routes.js`; yeni sayfa eklenirken `kodmob-core/tests/fixtures/panel-urls.json`'a örnek eklenmeli (`npm test` denetler).
- **Eski `/panel/#/…` ve `/panel/…` bağlantılar çalışıyor, ama yalnızca uyumluluk katmanı sayesinde.** Gönderilmiş talep e-postaları ve eski Jarvis mesajları bunlara dayanıyor; `routes.js` `fromLegacyHash()` / `legacy()`, `PanelUrl::fromLegacyHash()` / `normalize()` ve render.php'nin `/panel/` yönlendirmesi silinmemeli.
- **Tablolarda canlı şerit var ("1 yeni kayıt · 1 güncelleme"), ama yalnızca nabız dosyası okunabiliyorsa ve olay defterinde kayıt varsa.** Değişiklikler İşlem Geçmişi kayıtlarından okunur; eski kayıtlar saklama süresiyle silinince uzun süre açık kalan tablo "Liste uzun süredir güncellenmedi" der ve tıklayınca yenilenir.
- **Projeler, Hizmetler ve Referanslar sürükle-bırakla sıralanıyor, ama yalnızca arama/süzgeç yokken, "Sıra"ya göre sıralıyken ve bütün kayıtlar tek sayfadayken.** Değilse tablonun üstünde ipucu ve "Sıraya göre göster" çıkar. Liste satırları artık bağlantı değil; kayıt "Düzenle" ile açılır (orta tıkla yeni sekme yok).
- **Tablo gruplaması (blogda dil grupları) sayfadaki satırları bir araya alıyor, ama sunucu kaynaklı tablolarda grup sayfa sınırında bölünebilir.** Bellek içi kaynakta (`localSource({ group })`) bölünmez.
- **Süzgeçler adreste duruyor, ama yalnızca tek tablolu sayfalarda** (içerik listeleri, Talepler, İşlem Geçmişi, Kullanıcılar). SEO ve Güvenlik sekmelerindeki tablolarda henüz yok.
- **Oturum jetonları kalıcı depoda değil, ama CSP'de Alpine için `'unsafe-eval'` hâlâ açık.** Yenileme jetonu HttpOnly `km_refresh` çerezinde (JavaScript okuyamaz), erişim jetonu (≤1 sa) sekmenin sessionStorage'ında; sekmeler arası yenileme kilitli, döndürmede 60 sn ödünç süresi var. `@alpinejs/csp` denendi: ifade ayrıştırıcısı ok fonksiyonlarını ve `?.`'yı desteklemiyor, panelde yüzlerce ifade yeniden yazılmadan geçilemez. Koruyanlar: betik yalnızca kendi alan adından, içerikteki `x-*`/`@` öznitelikleri HtmlSanitizer'da atılır.
  → Açık bir panel sekmesi güncellemeden sonra bir kez çıkış-giriş isteyebilir (eski sürümün depodaki jetonu bir kez kabul edilip silinir).
- **İki adımlı doğrulama var (Hesabım › Giriş yöntemleri), ama zorunlu değil.** Güvenlik denetimi kapalı olan yöneticileri uyarır. Telefonunu kaybeden kullanıcı yedek koduyla girer ya da yönetici Kullanıcılar'dan sıfırlar (oturumları da kapanır). Yedek kodla giriş Güvenlik kayıtlarına düşer.
  → Canlıda bütün yöneticilerde açın.
- **Kullanım Kılavuzu var (Diğer İşlemler ve hesap menüsü › Kullanım Kılavuzu; tur + rehberler), ama rehber metinleri elle yazıldı.** Tur kişinin menüsünden kendiliğinden kurulur; menüye yeni sayfa eklenince tur metni gerekir (`npm test` yakalar). Rehberler (`kodmob-frontend/src/panel/guides/<dil>/*.html`: başlangıç, site, talepler, yönetim, hız; Türkçe ve İngilizce) ekranlar değişince kendiliğinden güncellenmez; İngilizcesi Türkçesinden çevrildi, ikisi ayrı tutulur; içe aktarılan panel dilinde İngilizcesi açılır; rehberdeki bağlantıların geçerliliği test edilir, metnin doğruluğu edilmez. Tur sayfa her açıldığında başlar (paylaşılan `?rehber=` bağlantısıyla gelince başlamaz).
  → Ekranı değişen bir işten sonra ilgili rehberi iki dilde de güncelleyin.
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
  kurulumda kullanılmamalı; işlem geçmişinde "zayıf şifreye izinle" diye görünür. Kişinin kendi şifresini Hesabım'dan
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
- **Panel dili anahtarla eşleşir** (6.0): Türkçe metin düzeltilse de çevirisi tutar. Yeni sürümde eklenen anahtar çevrilene dek İngilizce görünür: "Eksikleri indir" ile tamamlanır. Kişinin girdiği içerik (kayıt başlıkları, form değerleri) çevrilmez.
- **Site ziyaretçisinin dili ayrıdır** (Sayfalar ve Diller); panel dili yalnızca yönetim panelidir. Diller bütün projelerde ortaktır.

## Güvenlik ve site üyeliği (25 Ekim)

- **Sızmış şifre denetimi dış servise gider** (api.pwnedpasswords.com; şifre değil, SHA-1 özetinin ilk 5 hanesi). Sunucu dışarıya çıkamıyorsa ya da servis yavaşsa (4 sn) denetim atlanır ve şifre kabul edilir. İstemezseniz Güvenlik › Ayarlar'dan kapatın.
- **Yeni cihaz uyarısı tarayıcı ailesi ve ağla tanır**: aynı tarayıcı başka şehirde (farklı ağ) yeni sayılır, uyarı gider; tarayıcının sürüm güncellemesi sayılmaz. İlk giriş ve projeler arası geçiş uyarı göndermez.
- **Zorunlu iki adımlı doğrulamayı açan yönetici de kapsamdaysa** kendi doğrulamasını açana kadar ayarlara dönemez (yalnızca app'in Hesabım › Giriş yöntemleri açık). Önce kendi hesabınızda açın.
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
  → Cloudflare'de bir Önbellek Kuralı gerekir: site adresleri (`/api/*`, `/yonetim/*` ya da `/manage/*` ve `/panel/*` hariç) "Eligible for cache", süre "kaynağın başlığına uy". Kural yoksa ayar zararsızdır, bir şey kazandırmaz. API anahtarı yalnızca "Zone › Cache Purge" izinli olsun.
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
- **Çoklu Dil sayfası (/yonetim/coklu-dil, İngilizce sitede /manage/polyglot) dilleri, metinleri ve sağlığı yönetiyor, ama önek ve varsayılan dil yine derlemeye ait.** Yeni dil panelden pasif eklenir; yayına almak için dil derlemeye eklenmeli (build). Sayfa metinleri 6.0'dan beri Sayfa düzenleyicide (bloklar); Metinler sayfası kalktı.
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
