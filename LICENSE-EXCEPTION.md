# Kodmob lisansı ve ek izinler

Copyright (c) 2026 Hakkı Cengiz

Kodmob, [GNU Affero Genel Kamu Lisansı sürüm 3](LICENSE) (AGPL-3.0-only) ile lisanslıdır. Bu dosya, AGPL'nin 7.
maddesine göre telif sahibinin verdiği **ek izinleri** içerir. Ek izinler AGPL'yi daraltmaz; yalnızca
genişletir.

## Hangi klasör hangi lisansla?

| Bölüm | Lisans |
|---|---|
| Çatı: `kodmob-core/`, `kodmob-frontend/` (profiller hariç), `desktop/`, `docs/`, kök dosyalar | AGPL-3.0-only ve bu dosyadaki ek izinler |
| Mobil kabuk: `mobile/` | MIT ([mobile/LICENSE](mobile/LICENSE)): uygulama mağazaları ve platform SDK'larıyla uyum için |
| Sitenizin dosyaları: `kodmob-frontend/src/profiles/<ad>/`, içerik, tema, görseller | Sizin seçtiğiniz lisans (Ek izin 1) |
| Araç paketleri: `kodmob-core/extensions/<anahtar>/` ve `kodmob:add` ile kurulanlar | Paketin kendi lisansı (Ek izin 1) |
| Üçüncü taraf yazılımlar | Kendi lisansları ([THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md)) |
| "Kodmob" adı ve logosu | Lisansa dahil değil ([TRADEMARK.md](TRADEMARK.md)) |

## Kısaca ne anlama geliyor?

- Kodmob'u ücretsiz kullanabilir, müşterilerinize site, panel, masaüstü programı ve mobil uygulama yapıp
  satabilirsiniz.
- **Sitenizin kendi dosyaları sizindir.** Profil, tema, içerik ve araç paketleriniz için kaynak açmak zorunda
  değilsiniz; kapalı ve ücretli olabilirler.
- **Kodmob'un kendisini değiştirirseniz**, ör. `kodmob-core/app` ya da `kodmob-frontend/src` altındaki çatı dosyalarını,
  değiştirdiğiniz sürümü internet üzerinden kullananlara o sürümün kaynak kodunu sunmanız gerekir (AGPL md. 13). Bu,
  `kodmob.json`'un `project` listesine eklediğiniz çatı dosyaları için de geçerlidir.
- **Kaynağa ulaşım:** alt bilgideki "Bu proje Kodmob Core ile geliştirildi" rozeti Kodmob'un sitesini açar, kaynak
  koduna oradan ulaşılır. Kodmob'u değiştirmediyseniz ziyaretçilerinize resmî depodaki kaynağa bir bağlantı yeterlidir
  (Ek izin 2). Değiştirdiyseniz kendi sürümünüzün kaynağını sunmak sizin yükümlülüğünüzdür (AGPL md. 13).
- Kodmob'u AGPL koşulları dışında kullanmak isteyenler için ticari lisans: kodmob.com.

Bu özet bilgi içindir. Bağlayıcı olan, aşağıdaki İngilizce ek izin metni ile [LICENSE](LICENSE)'tır.

---

## Additional permissions under GNU AGPL version 3, section 7

The following additional permissions are granted by the copyright holder of Kodmob. They apply to the files of
Kodmob that are licensed under the GNU Affero General Public License version 3 ("AGPL").

**Definitions.**

- "**Kodmob**" means the files distributed in the Kodmob repository under the AGPL, and any modified version of
  them.
- An "**Extension**" is a tool package with its own `kodmob-tool.json` manifest, installed in
  `kodmob-core/extensions/<key>/` or with `kodmob:add`, that interacts with Kodmob only through Kodmob's documented
  extension interfaces (the tool manifest, module hooks and registries, panel extension points, events and the HTTP
  API) and that contains no copy of Kodmob, in whole or in part, and no modified version of it.
- "**Project Files**" are the files of a particular site or application built with Kodmob that are not part of
  Kodmob: its profile directory (`kodmob-frontend/src/profiles/<name>/`), including its configuration, theme,
  templates, styles, scripts, images and other media and its mobile and desktop app settings; its content; and the
  data stored in its database and storage.

**Additional permission 1: Extensions and Project Files.** You may combine Kodmob with Extensions and Project Files,
and convey the combination or make it available to users over a network, without the Extensions and Project Files
becoming subject to the AGPL. You may license Extensions and Project Files under terms of your choice, including
proprietary terms. The AGPL continues to apply to Kodmob itself and to every modification of it, including any file
of Kodmob that you change, whether or not it is listed under `project` in `kodmob.json`.

**Additional permission 2: Compiled site files sent to browsers.** When a website or panel built with Kodmob sends
compiled JavaScript and CSS to its visitors' browsers, the requirement to provide Corresponding Source for the
*unmodified* parts of Kodmob is satisfied by a link, available to visitors, to the source code of the same Kodmob
release in the official Kodmob repository. This permission does not apply to parts of Kodmob that you modified; for
those, the AGPL applies in full (in particular sections 6 and 13).

**Removal.** If you modify Kodmob, you may extend these additional permissions to your version of Kodmob, but you are
not obligated to do so. If you do not wish to do so, delete this statement from your version, as permitted by
section 7 of the AGPL.

**Trademarks.** The AGPL and these permissions do not grant any right to use the name "Kodmob" or the Kodmob logo;
see [TRADEMARK.md](TRADEMARK.md).

**Commercial license.** If you need to use Kodmob under terms other than the AGPL, a commercial license is available
from the copyright holder (kodmob.com).
