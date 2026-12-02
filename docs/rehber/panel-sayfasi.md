# Panel sayfası ekle

**Sonunda:** panelde projeye özel bir ekran (rapor, hesaplayıcı, harita): menüde, aramada, Tüm İşlemler'de ve
Kullanım Kılavuzu turunda kendiliğinden yer alır. Kodmob'un hiçbir dosyasına dokunmazsın.

## Gerekenler

- [ ] Kurulu bir Kodmob projesi ([İlk proje](ilk-proje.md))
- [ ] Sayfanın yetkisi: projenin modülü verir (`Module::capabilities()`); yoksa önce
  [İçerik türü](icerik-turu.md) ya da [Başvuru › Ayar, yetki](../gelistirici/05-ayar-yetki.md)

## Adımlar

**1. Sayfayı tanıt** — profilin `panel.js`'inde:

```js
export const PAGES = [{
    key: 'reports',                     // küçük harf ve tire; Kodmob'un sayfalarıyla çakışmaz
    path: 'raporlar/:tab?',
    label: 'Raporlar',
    section: 'content',                 // content (İçerik) · inbox (Gelenler) · growth (Görünürlük) · settings
    can: 'km_view_reports',
    guide: 'Satış ve talep raporları.',  // Kullanım Kılavuzu turundaki tanıtım
    load: () => import('./panel/reports.js'),
    template: 'panel/_reports.njk',
}];
```

**2. Şablon** — `src/profiles/<proje>/panel/_reports.njk`:

```html
<div x-data="kmReports">
  <h2>Raporlar</h2>
  <p x-text="toplam"></p>
</div>
```

**3. Betik** — `src/profiles/<proje>/panel/reports.js`:

```js
import { http } from '@/services/http.js';

export function kmReports() {
    return {
        toplam: '…',
        async init() {
            this.toplam = (await http.get('/raporlar')).toplam;   // → /api/v1/raporlar
        },
    };
}
```

Sunucu ucu `kodmob-core/routes/project.php`'de, `cap:km_view_reports` ara katmanıyla.

**4. Derle:** `cd kodmob-frontend && npm run start`

## Oldu mu?

- Menüde (sol üstteki noktalı düğme) İçerik bölümünde Raporlar var; yetkisi olmayan kullanıcıda görünmüyor.
- Ctrl K ile "Raporlar" aranınca çıkıyor.

## Sık sorunlar

| Belirti | Çözüm |
|---|---|
| Menüde yok | Kullanıcının `can` yetkisi yok ya da derlenmedi. |
| Sayfa boş, konsolda "kmReports is not defined" | `load`'daki dosya `export function kmReports` vermiyor (ad `x-data` ile aynı olmalı). |
| Tablo gerekiyor | `x-data="kmGrid(…)"` doğrudan kullanılır ([Başvuru › Sayfalar](../gelistirici/04-sayfalar.md)). |
| Menüyü sadeleştirmek | `panel.js`'te `MENU = { hide: ['sayfa-anahtari'] }` (sayfa Tüm İşlemler'de ve aramada kalır). |
| Bölümün sayfaları üstte sekme olsun | `panel.js`'te `MENU = { tabs: true }` (varsayılan kapalı). |

## Ayrıntı

[Başvuru › Sayfalar](../gelistirici/04-sayfalar.md) (site sayfası, panelin yoğunluğu, bölüm sekme şeridi), biçimin tamamı
`kodmob-frontend/src/panel/extension.js`.
