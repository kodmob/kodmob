<?php

use App\Core\Activity\LogActivity;
use App\Core\AiNative\Http\PropagateCausalContext;
use App\Core\Http\ErrorRenderer;
use App\Core\Http\Middleware\ApiResponse;
use App\Core\Http\Middleware\Bounded;
use App\Core\Http\Middleware\Cursor;
use App\Core\Http\Middleware\Deprecated;
use App\Core\Http\Middleware\ListContract;
use App\Core\Http\Middleware\Paged;
use App\Core\Http\Middleware\RequireModule;
use App\Core\Http\Middleware\RunRequestGates;
use App\Core\Http\Middleware\ThrottleRequests;
use App\Core\Sites\BootCache;
use App\Core\Sites\SiteContext;
use App\Modules\Auth\Http\Middleware\AuthenticateJwt;
use App\Modules\Auth\Http\Middleware\RequireCapability;
use App\Modules\Security\Http\GuardRequest;
use App\Modules\Security\RequireTwoFactor;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;

/*
 * API öneki boştur: canlıda Laravel `public_html/api/` altında çalışır ve
 * `/api` kısmını Apache (SCRIPT_NAME) zaten düşer; rota `/v1/...` olarak
 * görülür. Ön yüz `/api/v1/...` adresini kullanır (kodmob-frontend/.env*: VITE_BASE_URL=/api).
 *
 * Çok site: site, Laravel açılmadan alan adından ya da KODMOB_SITE'tan seçilir (giriş dosyaları
 * bunu daha önce yapmış olabilir; komut satırı ve testler burada).
 */
$site = SiteContext::boot(dirname(__DIR__));
// Rota ve ayar önbelleği sitenin depolamasında; damgası bayatsa silinir (Core\Sites\BootCache).
BootCache::prepare(dirname(__DIR__), $site);

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: '',
        commands: __DIR__.'/../routes/console.php',
    )
    // Çatının komutları (kodmob:*): birer sınıf.
    ->withCommands([__DIR__.'/../app/Modules/System/Console'])
    ->withMiddleware(function (Middleware $middleware): void {
        // Girdi olduğu gibi gelir (WordPress'teki gibi): boş metin "sözlükteki hale dön"
        // demektir (sayfa metinleri), şifre kırpılmaz. Temizlik alanlarda yapılır (Content\Fields, Text).
        $middleware->remove([ConvertEmptyStringsToNull::class, TrimStrings::class]);
        // Her API isteği: JSON yanıt biçimi, nedensellik iz kimliği, sonra IP engeli + saldırı kalıbı süzgeci + güvenlik başlıkları.
        $middleware->api(prepend: [ApiResponse::class, PropagateCausalContext::class, GuardRequest::class]);
        // Paketlerin istek kapıları (Core\Http\RequestGates; ör. lisans kilidi paketi: lisanssız panel salt okunur).
        $middleware->api(append: [RunRequestGates::class]);
        // Liste sözleşmesi (testlerde): `items` döndüren GET ucu `paged`, `bounded` ya da `cursor` olmalı (Core\Http\Middleware\ListContract).
        $middleware->api(prepend: [ListContract::class]);
        $middleware->alias([
            'auth.jwt' => AuthenticateJwt::class,
            'cap' => RequireCapability::class,
            'module' => RequireModule::class,
            // Zorunlu iki adımlı doğrulama (Güvenlik › Ayarlar): açılana kadar yalnızca Profilim.
            'two_factor' => RequireTwoFactor::class,
            'activity' => LogActivity::class,
            // İstek sınırı yol başına (Laravel'inki kullanıcı başına tek sayaç).
            'throttle' => ThrottleRequests::class,
            // Liste uçları: sayfalı (`paged`, `paged:50`), sınırlı küme (`bounded`) ya da kronolojik akış (`cursor`).
            'paged' => Paged::class,
            'bounded' => Bounded::class,
            'cursor' => Cursor::class,
            // Kullanımdan kalkan uç (`deprecated:<anahtar>`): Sistem Sağlığı › Eski kullanım (Core\Support\Deprecations).
            'deprecated' => Deprecated::class,
        ]);
        // Vekil sunucu ayarı (TRUSTED_PROXIES) AppServiceProvider'da config'ten okunur.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        ErrorRenderer::register($exceptions);
    })->create();

// Canlıda komut satırı (artisan, cron): paketin kodmob-core'unda public/ yok. Web girişi (public/index.php) gibi
// public_html/api bulunur: public_html'in yanında ya da çekirdek public_html/api/_core içindeyse bir üstü. Yoksa
// site kökü kodmob-core sanılır (km-manifest, görseller, yedeğin medyası bulunamaz).
if (! is_dir($app->publicPath())) {
    foreach ([dirname(__DIR__, 2).'/public_html/api', dirname(__DIR__, 2)] as $candidate) {
        if (is_file($candidate.'/index.php') && is_file($candidate.'/render.php')) {
            $app->usePublicPath($candidate);
            break;
        }
    }
}

// Windows: önbellek yolları (APP_*_CACHE; masaüstü kurulumda veri klasörü) "C:\…" biçiminde mutlak olabilir. Laravel
// yalnızca "/" ve "\" ile başlayanı mutlak sayar; sürücü harfli yol kurulum klasörüne eklenmesin.
if (PHP_OS_FAMILY === 'Windows') {
    foreach (range('A', 'Z') as $drive) {
        $app->addAbsoluteCachePathPrefix($drive.':\\');
        $app->addAbsoluteCachePathPrefix($drive.':/');
    }
}

return $app;
