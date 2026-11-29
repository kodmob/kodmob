# resources/

Ikon, splash ve onboarding gorselleri. Native projelere dogrudan kopyalanmaz;
`npm run icons` ve `npm run configure` buradan uretir.

```
resources/
├── common/                 # iki platformda ortak
│   ├── marka/
│   │   ├── logo.png        # kaynak: simge logo (seffaf, kare)
│   │   └── logo-yazi.png   # kaynak: uygulamanin adi, yazi logosu (seffaf)
│   ├── icon-only.png       # 1024, alfasiz      -> iOS ikonu + Android eski ikon     (uretilir)
│   ├── splash.png          # 2732, acik zemin   -> iOS LaunchScreen, Android <12     (uretilir)
│   ├── splash-dark.png     # 2732, koyu zemin   -> karanlik tema                     (uretilir)
│   └── onboarding/         # slider-N.png (app.config.json > onboarding.slides[].image)
├── android/                # yalniz Android
│   ├── icon-foreground.png # 1024, seffaf, adaptive ikon on plani                    (uretilir)
│   ├── icon-background.png # 1024, adaptive ikon zemini                              (uretilir)
│   ├── splash-icon.png     # 1152, Android 12+ acilis ikonu (daire maske)            (uretilir)
│   ├── bildirim-ikonu.png  #   96, beyaz logo silueti, push bildirim ikonu           (uretilir)
│   └── google-services.json# Firebase (push); configure android/app/'e kopyalar      (elle)
└── ios/                    # yalniz iOS; common'daki ayni adli dosyayi ezer
    └── GoogleService-Info.plist # Firebase (push); configure Xcode projesine ekler    (elle)
```

Firebase dosyalari gizli anahtar degildir (uygulama paketinde zaten bulunur) ama
projeye ozeldir; kurulum: [docs/README.md](../docs/README.md#push-bildirimleri-firebase-cloud-messaging).

## Logo degisince

```bash
# 1. common/marka/logo.png ve logo-yazi.png'yi yenisiyle degistir
npm run brand        # common/ ve android/ altindaki PNG'leri yeniden uretir
npm run icons        # android/ ve ios/ native ikon + splash (ya da icons:android / icons:ios)
npm run configure    # onboarding gorselleri + Android 12 acilis ikonu stili
```

Elle hazirlanmis bir gorsel kullanmak istersen (or. iOS'a ozel ikon) dosyayi
ilgili klasore ayni adla koy ve `npm run brand` calistirma (uzerine yazar);
yalniz `npm run icons` yeterli.

Kurallar:
- iOS ikonu alfa kanali iceremez (`icon-only.png` beyaz zemine duzlestirilir).
- Splash 2732x2732 karenin yalniz ortasi gorunur (telefonda ~1260 px genislik);
  logo + yazi bu alanda kalmali.
- Adaptive ikonda 1024'luk tuvalin ortadaki ~626 px'i guvenli alandir.
