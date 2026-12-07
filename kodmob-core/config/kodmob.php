<?php

/*
 * Kodmob'a özel ayarlar. Yollar boşsa canlıdaki yerleşimden çıkarılır:
 *
 *   public_html/              site kökü (ön yüz: tr/, en/, de/, panel/, km-manifest.json)
 *   public_html/api/          Laravel giriş noktası (index.php, render.php) = public_path()
 *   public_html/media/        yüklenen görseller
 *   kodmob-core/              bu uygulama (web kökünün dışında)
 */
return [
    // Uygulama sürümü (kodmob-frontend/package.json ile aynı olmalı; paketleme betiği denetler).
    // 1.x: WordPress (tv-core + eklentiler) · 2.0: Laravel, çok kullanıcılı panel, SEO.
    'version' => '5.0.0',

    // Araç Pazarı › Keşfet'in topluluk kataloğu (github.com/kodmob/kodmob-explore; Core\Extensions\Marketplace). Birkaç
    // saatte bir okunur, okunamazsa son kopya ya da çatıyla gelen resources/marketplace/catalog.json. Boş: dışarı istek yok.
    'marketplace_url' => env('KODMOB_MARKETPLACE_URL', 'https://raw.githubusercontent.com/kodmob/kodmob-explore/main/catalog.json'),

    // Çok site: bu isteğin sitesi (`main` ya da storage/sites.json'daki alt site anahtarı). Elle
    // yazılmaz; alan adından ya da KODMOB_SITE'tan seçilir (App\Core\Sites).
    'site' => 'main',

    // Ön yüz derlemesinin bulunduğu klasör (km-manifest.json burada). Boşsa public_path()'in bir üstü.
    'site_root' => env('SITE_ROOT'),

    // Sistem Sağlığı › Bildir'in varsayılan alıcısı (panelde Ayarlar › Sistem sağlığı'ndan değişir).
    // Geliştirici müşteri kurulumunda kendi teknik servis adresini buradan verebilir.
    'health_report_to' => env('HEALTH_REPORT_TO', ''),

    // Görsellerin yazıldığı klasör ve tarayıcıdaki adresi. Boşsa <site kökü>/media.
    'media_root' => env('MEDIA_ROOT'),
    'media_url' => env('MEDIA_URL', '/media'),

    // İsteğe bağlı modüller (App\Core\Modules) ve kurulu paketler: blog, jarvis, sms, sites (çok site), briefs
    // (talepler, paket), estimate (teklif hesaplayıcı, paket)… Listede olmayan modül panelde, aramada,
    // yetkilerde ve rotalarda yoktur; çekirdek modüller her zaman açıktır. Liste normalde sitenin
    // profilindedir (kodmob-frontend/src/profiles/<ad>/site.config.js `profile.modules`); burada ya da ortamda
    // (KODMOB_MODULES=blog,briefs) verilirse onun yerine geçer. İkisi de yoksa (eski derleme) 2.5 öncesinin modülleri açık (Mağaza değil).
    // Projenin kendi modülleri ve içerik türleri config/project.php'de.
    'modules' => env('KODMOB_MODULES') !== null
        ? array_values(array_filter(array_map('trim', explode(',', (string) env('KODMOB_MODULES')))))
        : null,

    // Araç paketlerinin klasörü (Core\Extensions\Extensions; boşsa kodmob-core/extensions). Klasördeki paket
    // kuruludur; Araç Pazarı'nda proje başına kapanır.
    'extensions_path' => env('KODMOB_EXTENSIONS'),
    // Araç Pazarı › Zip'ten yükle (WordPress'teki gibi; K14). false: panelden yalnızca katalogdaki paket kurulur.
    'package_upload' => (bool) env('KODMOB_PACKAGE_UPLOAD', true),

    // Lisans sunucusunun gördüğü cihaz (ücretli paketin indirilmesi; boş: kurulumun APP_KEY'inden türer). Masaüstü
    // programı kendi cihaz kimliğini verir.
    'device_id' => env('KODMOB_DEVICE_ID', ''),

    // Uçtan uca testlerin başvuru kurulumu (yalnızca APP_ENV=e2e): projenin yapılandırması ve uçları yüklenmez
    // (kodmob-frontend/e2e/run.mjs projede çatının senaryolarını böyle koşar; AppServiceProvider::e2eReference).
    'e2e_reference' => (bool) env('KODMOB_E2E_REFERENCE', false),

    // Uçtan uca testlerin içerik türleri (yalnızca APP_ENV=e2e; virgülle sınıf adları): çatının senaryoları deneme
    // türleriyle (tests/Support/Portfolio) ve deneme profiliyle koşar, projenin türlerine bağlı kalmaz (run.mjs).
    'e2e_types' => array_values(array_filter(array_map('trim', explode(',', (string) env('KODMOB_E2E_TYPES', ''))))),

    // SSH'sız kurulum ucu (/api/v1/setup) için anahtar; kurulumdan sonra boşaltın.
    'setup_token' => env('SETUP_TOKEN', ''),

    // Ziyaretçi sayfası önbelleğinin en uzun ömrü (saniye).
    'page_cache_max_age' => (int) env('PAGE_CACHE_MAX_AGE', 86400),

    // Vekil sunucu (Cloudflare vb.) arkasında gerçek IP için: "*" ya da virgüllü IP listesi.
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    // Kuyruğu ayrı bir işçi süreci boşaltıyor (VPS: supervisor ile `php artisan queue:work`): işler her zaman kuyruğa
    // girer, zamanlanmış görev kuyruğu boşaltmaz (Core\Jobs\Background). Paylaşımlı hostingde kapalı.
    'queue_worker' => (bool) env('KODMOB_QUEUE_WORKER', false),

    // AI-Native çekirdek katmanı (App\Core\AiNative): yetenek sözleşmesi, dry-run/rollback motoru,
    // nedensellik günlüğü, doğrulama orakılları ve dereceli otonomi sigortaları.
    'ai_native' => [
        'enabled' => (bool) env('KODMOB_AI_NATIVE_ENABLED', true),
        // AI Kill Switch: 0 = yalnızca gözlem (Safe Mode), 1 = otonom güvenli, 2 = onaya sun, 3 = insan kilidi.
        'autonomy_max_tier' => (int) env('AI_AUTONOMY_MAX_TIER', 2),
        // Saatlik en fazla otonom Tier 1 aksiyon sayısı.
        'hourly_autonomous_limit' => (int) env('AI_HOURLY_AUTONOMOUS_LIMIT', 5),
        // Ardışık kaç oracle hatası / auto-rollback sonrasında otomatik Safe Mode (Tier 0) devreye girsin.
        'circuit_breaker_threshold' => (int) env('AI_CIRCUIT_BREAKER_THRESHOLD', 2),
        // Dry-run planı (simulation_id) geçerlilik süresi (sn).
        'simulation_ttl_seconds' => (int) env('AI_SIMULATION_TTL_SECONDS', 600),
        // Onay kartı (approval_id) geçerlilik süresi (sn).
        'approval_ttl_seconds' => (int) env('AI_APPROVAL_TTL_SECONDS', 1800),
        // Canlı (production) ortamında otonom Tier 1 çalıştırmaya izinli yetenek beyaz listesi.
        'production_tier1_allowlist' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('AI_PRODUCTION_TIER1_ALLOWLIST', 'system.cache.clear'))
        ))),
    ],

    // Kodmob Remote Protocol (KRP v1): opt-in uzaktan yönetim sözleşmesi (App\Modules\Remote).
    'remote' => [
        'enabled' => (bool) env('KODMOB_REMOTE_ENABLED', false),
        'project_id' => (string) env('KODMOB_REMOTE_PROJECT_ID', ''),
        'project_name' => (string) env('KODMOB_REMOTE_PROJECT_NAME', ''),
        'hub_url' => rtrim((string) env('KODMOB_REMOTE_HUB_URL', ''), '/'),
        'hub_issuer' => (string) env('KODMOB_REMOTE_HUB_ISSUER', 'https://hub.kodmob.remote'),
        'hub_jwks_url' => (string) env('KODMOB_REMOTE_HUB_JWKS_URL', ''),
        // Test ve çevrimdışı doğrulama için statik Ed25519 public key (base64url raw 32 bayt ya da JWKS JSON).
        'hub_public_keys' => (string) env('KODMOB_REMOTE_HUB_PUBLIC_KEYS', ''),
        'default_access_mode' => (string) env('KODMOB_REMOTE_DEFAULT_ACCESS_MODE', 'read_only'),
        'revocation_epoch' => (int) env('KODMOB_REMOTE_REVOCATION_EPOCH', 0),
        'webhook_secret' => (string) env('KODMOB_REMOTE_WEBHOOK_SECRET', ''),
    ],
];
