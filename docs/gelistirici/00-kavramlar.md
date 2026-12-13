# 00 Kavram haritası

Kodmob birkaç kavramdan kurulur. Bu sayfa hepsini bir arada gösterir; her satır ayrıntının belgesine gider. İlk kez
okuyorsan önce [İlk proje](../rehber/ilk-proje.md)'nin turunu yap: her adımı bir kavramı gösterir.

## Bir bakışta

```
Kurulum: tek kod, tek sunucu (paylaşımlı hosting olur; sunucuda derleme yok)
│
├── Çatı (Kodmob)          kodmob:upgrade yeniler
│   ├── Core               kayıtlar, kancalar, güvenlik, veritabanı, site bağlamı
│   ├── Modüller           çekirdek ve temel her zaman açık; araçlar Araç Pazarı'ndan açılıp kapanır
│   └── Çatı blokları      sayfa düzenleyicinin hazır bölümleri
│
├── Proje (senin)          güncelleme dokunmaz
│   ├── Profil             kodmob-frontend/src/profiles/<ad>: site sayfaları, diller, panel sayfaları
│   └── app/Project        içerik türlerin ve kodun; testleri tests/Project
│
├── Paketler               Keşfet'ten ya da zip'ten kurulur: kendi modülü, sayfaları, blokları, tabloları
│
└── Siteler                tek kurulumda birden çok alan adı; her birinin veritabanı, medyası, oturumu ayrı

Üç yüzey, tek oturum:
  Site      ziyaretçinin gördüğü: profilin sayfaları; iskelet derlemede, bölgelerdeki bloklar panelden
  Yönetim   /yonetim/ (/manage/): sistemi yöneten; ayarlar, sayfalar, roller, araçlar, Sistem Sağlığı
  App       /app/: herkesin hesabı ve işleri; içerik türlerinin listesi ve kaydı
```

## Kavramlar

| Kavram | Ne | Nerede | Ayrıntı |
|---|---|---|---|
| Çatı | Kodmob'un kendisi; her projede aynı | `kodmob-core/app/Core`, `app/Modules`, `kodmob-frontend/src` | [02 Mimari](02-mimari.md), [07 Güncelleme](07-guncelleme.md) |
| Proje | Senin kodun; çatı ona bağlanmaz | `app/Project`, `config/project.php`, `routes/project.php` | [02 Mimari](02-mimari.md) |
| Profil | Sitenin ön yüzü: sayfalar, rotalar, metinler, projenin panel sayfaları | `kodmob-frontend/src/profiles/<ad>/` | [04 Sayfalar](04-sayfalar.md) |
| Modül | Bir özelliğin bütünü: uçları, yetkisi, ayarı, kancaları | `app/Modules/<Ad>/` + `kodmob-tool.json` | [03 Modül](03-modul.md) |
| Paket | Dışarıdan kurulan modül; çatı adını bilmez | `kodmob-core/extensions/<anahtar>/` | [Araç paketi](../arac-paketi.md) |
| Kanca ve kayıt | Modülün çatıya kendini eklediği yer; yeni şey çoğunlukla bir kayda bir satır | `Core\Hooks`, `Capability`, `SettingDefinition`… | [10 Kayıtlar](10-kayitlar.md) |
| İçerik türü | Panelden yönetilen liste (Kurslar, Ekip); form, çeviri, arama, yedek kendiliğinden | `app/Project/<Tür>/` (`kodmob:module` üretir) | [03 Modül](03-modul.md), [rehber](../rehber/icerik-turu.md) |
| Sayfa, bölge, blok | Sayfanın panelden değişen bölümleri; blok bir `block.json` ve bir şablon | şablonda `zone()`, `blocks/<ad>/` | [08 Bloklar](08-bloklar.md) |
| Yetki ve rol | Kim neyi yapar; her uç bir yetkiyle korunur | `Capability`, `Roles::DEFAULTS` | [05 Ayar, yetki, uç](05-ayar-yetki.md) |
| Ayar | Panelden değişen değer; panelde kendiliğinden çizilir | `SettingDefinition` | [05 Ayar, yetki, uç](05-ayar-yetki.md) |
| Uç ve sözleşme | `/api/v1/…`; koddan üretilen sözleşme ve OpenAPI | `routes/api.php`, `docs/contracts/` | [05 Ayar, yetki, uç](05-ayar-yetki.md) |
| Site (çok site) | Alan adına göre ayrı veri; komut satırında `KODMOB_SITE=<anahtar>` | `Core\Sites` | [02 Mimari](02-mimari.md) |
| Sistem Sağlığı | Kurulumun tek bakışta özeti; modül kendi kartını ekler | `Core\Health`, `kodmob:health` | [10 Kayıtlar](10-kayitlar.md) |
| Jarvis | Yapay zekâ asistanı; seviyeli otonomi, onay kartı, geri alma | `app/Modules/Jarvis`, `app/Core/AiNative` | [03 Modül](03-modul.md) |
| Sürüm sözü | Korunan yüzey; kalkacak şey ana sürüm boyunca çalışır | `Core\Support\Deprecations` | [11 Kararlılık](11-kararlilik.md) |

## Hangi soruda hangi kavram

| Soru | Kavram |
|---|---|
| Sitede yeni bir sayfa | Profil (rota + şablon); içeriği panelden değişecekse bölge ve blok |
| Panelden girilecek yeni bir liste | İçerik türü |
| Projeye özel bir ekran (rapor, hesaplayıcı) | Profilin panel sayfası ([rehber](../rehber/panel-sayfasi.md)) |
| Başka projelerde de kullanılacak özellik | Paket |
| Çatının bir davranışını değiştirmek | Önce kanca ya da kayıt; yoksa çatıya öneri |
| Bir kullanıcının neyi göreceği | Yetki ve rol |
