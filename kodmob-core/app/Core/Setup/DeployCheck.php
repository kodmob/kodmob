<?php

namespace App\Core\Setup;

use App\Core\Extensions\Extensions;
use App\Core\Health\Health;
use App\Core\Http\MessageCatalog;
use App\Core\Jobs\Background;
use App\Core\Sites\SiteRegistry;
use App\Core\Sites\Sites;
use App\Core\Support\PanelUrl;
use App\Core\Support\Paths;
use App\Modules\Auth\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Kurulumun canlıya hazır olup olmadığı (`php artisan kodmob:deploy --check`, kurulum adresi, Sistem Sağlığı'nın
 * Kurulum kartı; docs/gelistirici/06-yayin.md). Salt okur. Her denetim:
 *
 *   key, group (server | env | build | database | files | cron), label, level (ok | info | warn | error), detail, fix,
 *   required (kurulum adresi tabloları ancak gerekenler geçince kurar)
 *
 * `requirements()` tablolardan önce gerekenlerdir (kurulum adresi bunlarla başlar); `run()` hepsi.
 */
final class DeployCheck
{
    /** PHP'nin en düşük ve önerilen sürümü. */
    private const PHP_MIN = '8.2.0';

    private const PHP_RECOMMENDED = '8.4';

    /** @var list<array{key:string,group:string,label:string,level:string,detail:string,fix:string,required:bool}> */
    private array $checks = [];

    /** @return list<array{key:string,group:string,label:string,level:string,detail:string,fix:string,required:bool}> */
    public static function requirements(): array
    {
        $check = new self;
        $check->server();
        $check->writable();
        $check->panelAddress();
        $check->databaseConnection();

        return $check->checks;
    }

    /**
     * .htaccess yönetimin klasörünü (`yonetim` ya da `manage`) tek sayfa olarak açıyor mu: `RewriteRule ^(yonetim|…)/…`.
     * 6.0'dan önceki kopyada yalnızca `^panel/` vardır; yönetim 404 verir (paketleyici de aynı denetimi yapar).
     */
    public static function routesPanel(string $htaccess, string $folder): bool
    {
        $name = preg_quote($folder, '#');

        return (bool) preg_match('#^\s*RewriteRule\s+\^(?:\((?:[\w-]+\|)*'.$name.'(?:\|[\w-]+)*\)|'.$name.')/#m', $htaccess);
    }

    /** @return list<array{key:string,group:string,label:string,level:string,detail:string,fix:string,required:bool}> */
    public static function run(): array
    {
        $check = new self;
        $check->server();
        $check->environment();
        $check->build();
        $check->writable();
        $check->frontend();
        if ($check->databaseConnection()) {
            $check->tables();
        }
        $check->cron();

        return $check->checks;
    }

    /**
     * Sistem Sağlığı'nın Kurulum kartı: tablolar ve cron kendi kartlarında, alt projeler açılmaz (panel isteği).
     *
     * @return list<array{key:string,group:string,label:string,level:string,detail:string,fix:string,required:bool}>
     */
    public static function forHealth(): array
    {
        $check = new self;
        $check->server();
        $check->environment();
        $check->build();
        $check->writable();
        $check->frontend();

        return $check->checks;
    }

    /** Denetimlerin en kötü düzeyi: ok | info | warn | error. */
    public static function worst(array $checks): string
    {
        $rank = ['ok' => 0, 'info' => 0, 'warn' => 1, 'error' => 2];
        $worst = 'ok';
        foreach ($checks as $check) {
            if (($rank[$check['level']] ?? 0) > $rank[$worst]) {
                $worst = $check['level'];
            }
        }

        return $worst;
    }

    /** Paketten gelmiş (canlı) kurulum mu: derleme bilgisi var ya da ortam canlı. */
    public static function packaged(): bool
    {
        return Deploy::coreBuild() !== null || app()->environment('production');
    }

    private function add(string $key, string $group, string $label, bool $ok, string $detail, string $fix = '', bool $required = true, ?string $level = null): bool
    {
        $this->checks[] = [
            'key' => $key, 'group' => $group, 'label' => $label,
            'level' => $level ?? ($ok ? 'ok' : ($required ? 'error' : 'warn')),
            'detail' => $detail, 'fix' => $ok ? '' : $fix, 'required' => $required,
        ];

        return $ok;
    }

    // ------------------------------------------------------------------ sunucu

    private function server(): void
    {
        $recommended = version_compare(PHP_VERSION, self::PHP_RECOMMENDED, '>=');
        // Metinler isteğin dilinde (6.0, K41): Sistem Sağlığı; komut satırı ve kurulum ekranı Türkçe çağırır (UiLanguage::using).
        $this->add('php', 'server', MessageCatalog::text('PHP sürümü'), version_compare(PHP_VERSION, self::PHP_MIN, '>='), PHP_VERSION.' '.MessageCatalog::format('(en az {min}; {recommended} önerilir)', ['min' => '8.2', 'recommended' => self::PHP_RECOMMENDED]),
            MessageCatalog::format('Hosting panelinde PHP {version} seçin.', ['version' => self::PHP_RECOMMENDED]), true, version_compare(PHP_VERSION, self::PHP_MIN, '>=') && ! $recommended ? 'warn' : null);
        $driver = (string) config('database.connections.'.config('database.default').'.driver');
        $pdo = ['mysql' => 'pdo_mysql', 'mariadb' => 'pdo_mysql', 'pgsql' => 'pdo_pgsql', 'sqlite' => 'pdo_sqlite'][$driver] ?? 'pdo_mysql';
        $why = [
            $pdo => MessageCatalog::text('Veritabanı bağlantısı'), 'mbstring' => MessageCatalog::text('Türkçe metin'), 'openssl' => MessageCatalog::text('Şifreleme'),
            'fileinfo' => MessageCatalog::text('Dosya türü'), 'gd' => MessageCatalog::text('Görsel işleme'), 'curl' => MessageCatalog::text('Jarvis ve indirmeler'),
        ];
        foreach ($why as $ext => $for) {
            $this->add('ext.'.$ext, 'server', MessageCatalog::format('PHP eklentisi: {name}', ['name' => $ext]), extension_loaded($ext), $for, MessageCatalog::format('Hosting panelinde {name} eklentisini açın.', ['name' => $ext]));
        }
        $this->add('webp', 'server', MessageCatalog::text('WebP desteği'), function_exists('imagewebp'), MessageCatalog::text('Görsellerin küçük boyutları WebP üretilir (yoksa asıl biçimde).'), '', false);
    }

    // ------------------------------------------------------------------ ortam (.env)

    private function environment(): void
    {
        $live = app()->environment('production');
        $this->add('app_key', 'env', 'APP_KEY', strlen((string) config('app.key')) > 20, MessageCatalog::text('.env dosyasında dolu olmalı'), MessageCatalog::text('Paketle gelen ilk-kurulum/.env\'deki anahtarı kullanın; değişirse panelde girilen şifreler açılamaz.'));
        $this->add('jwt', 'env', 'JWT_SECRET', strlen((string) config('jwt.secret')) >= 32, MessageCatalog::text('Oturum imzası; en az 32 karakter'), MessageCatalog::text('ilk-kurulum/.env\'deki JWT_SECRET\'i kullanın.'));
        $this->add('app_env', 'env', 'APP_ENV', $live, (string) app()->environment(), MessageCatalog::text('Canlıda APP_ENV=production.'), false, $live ? null : (self::packaged() ? 'warn' : 'info'));
        $this->add('app_debug', 'env', 'APP_DEBUG', ! ($live && config('app.debug')), config('app.debug') ? MessageCatalog::text('açık') : MessageCatalog::text('kapalı'), MessageCatalog::text('Canlıda APP_DEBUG=false: hata ayrıntıları (yollar, sorgular) ziyaretçiye görünür.'));

        $url = (string) config('app.url');
        $host = (string) parse_url($url, PHP_URL_HOST);
        $https = str_starts_with($url, 'https://');
        $this->add('app_url', 'env', 'APP_URL', ! $live || $https, $url !== '' ? $url : MessageCatalog::text('(boş)'), MessageCatalog::text('Canlıda https:// ile: çerezler ve yönlendirmeler buna göre.'), false);
        $manifest = self::json(Paths::manifest());
        $siteHost = (string) parse_url((string) ($manifest['siteUrl'] ?? ''), PHP_URL_HOST);
        if ($siteHost !== '' && $host !== '') {
            $this->add('site_url', 'env', MessageCatalog::text('APP_URL ile sitenin adresi'), strcasecmp($siteHost, $host) === 0, MessageCatalog::format('çekirdek {core}, site {site}', ['core' => $host, 'site' => $siteHost]), MessageCatalog::text('Ön yüz başka adres için derlenmiş: kodmob-frontend/.env.production SITE_URL ile .env APP_URL aynı olmalı.'), false, strcasecmp($siteHost, $host) === 0 ? null : (self::packaged() ? 'warn' : 'info'));
        }

        $token = (string) config('kodmob.setup_token');
        if ($token !== '') {
            $installed = false;
            try {
                $installed = User::query()->whereIn('role', [User::ADMIN, User::DEVELOPER])->exists();
            } catch (Throwable) {
                // Tablo yoksa kurulum bitmemiştir: jeton gerekli.
            }
            $this->add('setup_token', 'env', 'SETUP_TOKEN', ! $installed, $installed ? MessageCatalog::text('Kurulum bitti ama jeton dolu') : MessageCatalog::text('Kurulum adresi açık (ilk kurulum)'), MessageCatalog::text('Kurulumdan sonra .env\'de SETUP_TOKEN= satırını boşaltın; güncellemede tabloları kodmob:deploy kurar.'), false);
        }
    }

    // ------------------------------------------------------------------ sürüm ve paket

    private function build(): void
    {
        $version = (string) config('kodmob.version');
        $core = Deploy::coreBuild();
        $site = Deploy::siteBuild();
        if ($core === null && $site === null) {
            $this->add('build', 'build', MessageCatalog::text('Paket'), true, MessageCatalog::format('Kodmob {version}; paket bilgisi yok (geliştirme kurulumu ya da 4.12\'den eski paket)', ['version' => $version]), '', false, 'info');
        } elseif ($core === null || $site === null) {
            $this->add('build', 'build', MessageCatalog::text('Paket'), false, MessageCatalog::format('{folder} paketten gelmemiş ya da eski paketten kalmış', ['folder' => $core === null ? 'kodmob-core' : 'public_html']),
                MessageCatalog::text('Zip\'in tamamını alan adının klasörüne açın: public_html/ ve kodmob-core/ aynı paketten olmalı.'), false);
        } else {
            $same = $core['id'] === ($site['id'] ?? null);
            $this->add('build', 'build', MessageCatalog::text('Paket'), $same, $same
                ? sprintf('%s %s · %s%s', $core['product'], $core['version'], substr((string) $core['commit'], 0, 12) ?: MessageCatalog::text('commit yok'), $core['built_at'] ? ' · '.$core['built_at'] : '')
                : MessageCatalog::format('public_html ve kodmob-core farklı paketlerden (site {site}, çekirdek {core})', ['site' => $site['version'] ?? '?', 'core' => $core['version']]),
                MessageCatalog::text('Zip\'in tamamını alan adının klasörüne açın, üzerine yazarak: bir yarısı açılmamış ya da yarıda kalmış.'));
            if (! empty($core['dirty'])) {
                $this->add('build.dirty', 'build', MessageCatalog::text('Paketin kaynağı'), true, MessageCatalog::text('Commit\'lenmemiş değişiklikle üretilmiş'), '', false, 'info');
            }
        }
        if ($core !== null) {
            $this->add('version', 'build', MessageCatalog::text('Çatının sürümü'), $core['version'] === $version, MessageCatalog::format('çalışan {running}, paket {package}', ['running' => $version, 'package' => $core['version']]),
                MessageCatalog::text('kodmob-core dosyaları karışık: zip\'in kodmob-core/ klasörünü üzerine yazarak yeniden açın.'));
        }
        foreach (Extensions::problems() as $key => $problem) {
            $this->add('package.'.$key, 'build', MessageCatalog::format('Paket: {name}', ['name' => $key]), false, $problem, MessageCatalog::text('Uyumlu sürümü kurun ya da kaldırın (Araç Pazarı, kodmob:add).'), false);
        }
    }

    // ------------------------------------------------------------------ dosyalar

    private function writable(): void
    {
        $dirs = ['storage/framework' => storage_path('framework'), 'storage/logs' => storage_path('logs'), 'storage/app' => storage_path('app'), 'bootstrap/cache' => base_path('bootstrap/cache')];
        foreach ($dirs as $label => $dir) {
            $this->add('writable.'.$label, 'files', MessageCatalog::format('Yazılabilir: {path}', ['path' => 'kodmob-core/'.$label]), is_dir($dir) && is_writable($dir), $dir, MessageCatalog::text('Klasörü oluşturun ve yazma izni verin (755).'));
        }
        $media = Paths::mediaRoot();
        if (! is_dir($media)) {
            @mkdir($media, 0755, true);
        }
        $this->add('writable.media', 'files', MessageCatalog::text('Yazılabilir: görsel klasörü'), is_dir($media) && is_writable($media), $media, MessageCatalog::text('public_html/media klasörüne yazma izni verin.'));
        $this->add('manifest', 'files', MessageCatalog::text('Ön yüz (km-manifest.json)'), is_file(Paths::manifest()), Paths::manifest(), MessageCatalog::text('Paketin public_html/ klasörünü yükleyin.'), false);
    }

    private function frontend(): void
    {
        $root = Paths::siteRoot();
        $this->add('htaccess', 'files', 'public_html/.htaccess', is_file($root.'/.htaccess'), $root.'/.htaccess', MessageCatalog::text('Paketin public_html/.htaccess dosyasını yükleyin (gizli dosya: FTP\'de görünür yapın). Panel adresleri ve API onunla çalışır.'), false);
        $this->add('api', 'files', 'public_html/api (index.php, render.php)', is_file(public_path('index.php')) && is_file(public_path('render.php')), public_path(), MessageCatalog::text('Paketin public_html/api/ klasörünü yükleyin.'), false);
        $this->panelAddress();
    }

    /** Yönetim adresi: .htaccess yönetimin klasörünü açıyor mu (eski .htaccess'le /yonetim/ 404 verir). */
    private function panelAddress(): void
    {
        $file = Paths::siteRoot().'/.htaccess';
        $folder = trim(PanelUrl::base(), '/');
        if (! is_file($file) || $folder === 'panel' || ! is_file(Paths::siteRoot().'/'.$folder.'/index.html')) {
            return;
        }
        $ok = self::routesPanel((string) file_get_contents($file), $folder);
        $this->add('htaccess.panel', 'files', MessageCatalog::text('Yönetim adresi'), $ok, $ok ? '/'.$folder.'/' : MessageCatalog::format('public_html/.htaccess eski sürümden kalmış: /{folder}/ açılmaz (404)', ['folder' => $folder]),
            MessageCatalog::text('Paketin public_html/.htaccess dosyasını üzerine yazarak yükleyin (gizli dosya: FTP\'de görünür yapın).'), false, $ok ? null : 'error');
    }

    // ------------------------------------------------------------------ veritabanı

    private function databaseConnection(): bool
    {
        try {
            DB::connection()->getPdo();

            return $this->add('database', 'database', MessageCatalog::text('Veritabanı bağlantısı'), true, (string) config('database.connections.'.config('database.default').'.database'));
        } catch (Throwable $e) {
            return $this->add('database', 'database', MessageCatalog::text('Veritabanı bağlantısı'), false, mb_substr($e->getMessage(), 0, 160), MessageCatalog::text('.env içindeki DB_* değerlerini kontrol edin.'));
        }
    }

    private function tables(): void
    {
        $pending = Health::pendingMigrations();
        $this->add('tables', 'database', MessageCatalog::text('Tablolar'), $pending === [], $pending === [] ? MessageCatalog::text('Güncel') : MessageCatalog::format('{count} tablo güncellemesi bekliyor', ['count' => count($pending)]),
            MessageCatalog::text('php artisan kodmob:deploy (SSH yoksa kurulum adresi: /api/v1/setup?token=…).'));
        if (! Sites::isMain()) {
            return;
        }
        $behind = [];
        $subs = array_filter(SiteRegistry::list(false), static fn ($site) => ($site['key'] ?? '') !== '' && empty($site['main']));
        foreach ($subs as $site) {
            $key = (string) $site['key'];
            try {
                $count = Sites::run($key, static fn () => count(Health::pendingMigrations()));
            } catch (Throwable) {
                $count = -1;
            }
            if ($count !== 0) {
                $behind[] = $count < 0 ? $key.' ('.MessageCatalog::text('okunamadı').')' : "{$key} ({$count})";
            }
        }
        if ($subs !== []) {
            $this->add('tables.sites', 'database', MessageCatalog::text('Alt projelerin tabloları'), $behind === [], $behind === [] ? MessageCatalog::text('Güncel') : MessageCatalog::format('Bekleyen: {sites}', ['sites' => implode(', ', $behind)]),
                MessageCatalog::text('php artisan kodmob:deploy (alt projeleri de günceller) ya da panelde Projeler › Tabloları güncelle.'));
        }
    }

    // ------------------------------------------------------------------ cron

    private function cron(): void
    {
        $alive = false;
        try {
            $alive = Background::status()['cron']['alive'];
        } catch (Throwable) {
            // Tablolar yoksa cron da bilinmez.
        }
        $this->add('cron', 'cron', MessageCatalog::text('Cron (zamanlanmış işler)'), $alive, $alive ? MessageCatalog::text('Çalışıyor') : MessageCatalog::text('Çalışmıyor: otomatik yedek, temizlik ve e-posta yeniden denemesi yalnızca panel kullanıldıkça'),
            MessageCatalog::text('Hosting › Cron Jobs, her dakika: php /home/<kullanıcı>/…/kodmob-core/artisan schedule:run'), false, $alive ? null : (self::packaged() ? 'warn' : 'info'));
    }

    /** @return array<string,mixed>|null */
    private static function json(string $file): ?array
    {
        if (! is_file($file)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($file), true);

        return is_array($data) ? $data : null;
    }
}
