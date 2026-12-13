# Güvenlik

## Açık bildirmek

Bir güvenlik açığı bulduysanız **herkese açık bir konu (issue) açmayın.** GitHub'da deponun **Security › Report a
vulnerability** düğmesiyle özel olarak bildirin. Bildirimde şunlar olsun:

- etkilenen sürüm (`kodmob.json` `version`) ve dosya / uç,
- açığı yeniden üretmenin adımları (mümkünse küçük bir örnek),
- etkisi (ör. yetkisiz okuma, oturum ele geçirme, kod çalıştırma).

Düzeltme yayımlanana kadar ayrıntıları paylaşmamanızı rica ederiz; düzeltme sürümünün notlarında (CHANGELOG)
isteğinize göre adınızla teşekkür ederiz.

## Yanıt süreleri

| Adım | Süre |
|---|---|
| İlk yanıt (bildirimin alındığı, değerlendirmeye başlandığı) | 7 gün içinde |
| Değerlendirme (açık mı, ne kadar ciddi) | ilk yanıttan sonra 7 gün içinde |
| Düzeltme: kritik ve yüksek | 14 gün içinde yama sürümü (ör. 6.3.1); haftalık sürümü beklemez |
| Düzeltme: orta ve düşük | sonraki ara sürüm |

Düzeltme çıkınca CHANGELOG'da ve GitHub'da güvenlik bildirimi (security advisory) yayımlanır; projeye almak için
`php artisan kodmob:upgrade` ([docs/gelistirici/07-guncelleme.md](docs/gelistirici/07-guncelleme.md)).

## Desteklenen sürümler

| Sürüm | Destek |
|---|---|
| 1.x | Güvenlik ve hata düzeltmeleri (son ara sürümde) |
| 1.0 öncesi (iç numaralar 2.4–6.3) | 1.0'a giden geliştirme sürümleri: düzeltmeler 1.x'te gelir, o numaralardaki proje 1.0'a yükseltilir (6.x'ten kırıcı değil; [Güncelle](docs/rehber/guncelleme.md)) |

Kural: son ana sürümün son ara sürümü bütün düzeltmeleri alır; bir önceki ana sürüm, yenisi çıktıktan sonra 3 ay
yalnızca kritik güvenlik düzeltmesi alır. Sürüm numarasının anlamı ve korunan yüzey:
[docs/gelistirici/11-kararlilik.md](docs/gelistirici/11-kararlilik.md).

## Kapsam

Kapsamda: bu depodaki kod (`kodmob-core/`, `kodmob-frontend/`), kurulum ve güncelleme komutları, varsayılan
yapılandırma ve Kodmob'un Keşfet'teki paketleri (yazarı Kodmob olanlar). Kapsam dışı: barındırmanın kendi ayarları,
projenin kendi kodu (`app/Project`, profiller), üçüncü taraf araç paketleri (kendi sahiplerine bildirin), sosyal
mühendislik ve hizmet engelleme denemeleri.

---

**English:** please do not open public issues for security problems. Report privately via **Security › Report a
vulnerability** on GitHub with the affected version, steps to reproduce and impact.

| Step | Time |
|---|---|
| First response | within 7 days |
| Assessment | within 7 days of the first response |
| Fix: critical and high | a patch release within 14 days |
| Fix: medium and low | the next minor release |

Supported versions: 1.x receives security and bug fixes. 1.0.0 is the first stable release; the earlier numbers
(2.4–6.3) were development releases on the way to 1.0: fixes ship in 1.x, and a project on those numbers upgrades to
1.0 (not breaking from 6.x). Scope includes Kodmob's own packages in
Discover; third-party packages should be reported to their authors. See also [docs/en/stability.md](docs/en/stability.md).
