<?php

namespace App\Core\Health;

use App\Core\Database\DatabaseStats;
use App\Core\Extensions\Extensions;
use App\Core\Hooks\ProvidesHealth;
use App\Core\Http\MessageCatalog;
use App\Core\Jobs\Background;
use App\Core\Mail\MailLog;
use App\Core\Modules;
use App\Core\Setup\DeployCheck;
use App\Core\Sites\Sites;
use App\Core\Support\Clock;
use App\Core\Support\Deprecations;
use App\Core\Support\Paths;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sistem Sağlığı: kurulumun tek bakışta özeti, salt okuma. Çekirdek
 * kartları burada (sunucu, hız, veritabanı, depolama, arka plan); modüller kendi kartını `health()`
 * kancasıyla ekler (Güvenlik, Yedekleme, Siteler…). Yeni modül paneli değiştirmeden kart ekler:
 *
 *     public function health(): array
 *     {
 *         return [Health::section('orders', 'Siparişler', 'cart', [['Bekleyen', '12']], [Health::flag('warn', '3 sipariş 2 gündür bekliyor.')])];
 *     }
 *
 * Kart: başlık, ikon, satırlar (etiket, değer), isteğe bağlı liste, bulgular (warn / critical / info)
 * ve ilgili panel sayfası. Kartın düzeyi bulgularının en kötüsüdür; genel düzey kartların en kötüsü.
 *
 * Metinler isteğin dilinde (6.0, K41): sabit olan `MessageCatalog::text(…)`, sayı ya da ad geçen
 * `MessageCatalog::format(…)` ile yazılır (katalog ikisini de toplar).
 */
final class Health
{
    public const LEVELS = ['ok' => 0, 'info' => 0, 'warn' => 1, 'critical' => 2];

    /** @return array{generated_at:string,level:string,sections:list<array<string,mixed>>} */
    public static function report(): array
    {
        // Her kart ayrı: biri okunamazsa (ör. veritabanı yok) yerine hata kartı çıkar, rapor düşmez.
        $sources = ['server' => fn () => [self::server()], 'speed' => fn () => [self::speed()], 'database' => fn () => [self::database()],
            'storage' => fn () => [self::storage()], 'background' => fn () => [self::background()], 'deploy' => fn () => [self::deploy()],
            'deprecations' => fn () => self::deprecations()];
        foreach (Modules::with(ProvidesHealth::class) as $module) {
            $sources[class_basename($module)] = fn () => $module->health();
        }
        $sections = [];
        foreach ($sources as $key => $source) {
            try {
                array_push($sections, ...$source());
            } catch (Throwable $e) {
                $sections[] = self::section($key, $key, 'alert', [], [self::flag('critical', MessageCatalog::format('Bu kart okunamadı: {error}', ['error' => mb_substr($e->getMessage(), 0, 200)]))], ['order' => 90]);
            }
        }
        usort($sections, static fn ($a, $b) => $a['order'] <=> $b['order']);

        return ['generated_at' => Clock::atom(Clock::now()) ?? '', 'level' => self::worst(array_column($sections, 'level')), 'sections' => $sections];
    }

    /**
     * @param  list<array{0:string,1:string}>  $rows  [etiket, değer]
     * @param  list<array{level:string,text:string,fix:string}>  $flags
     * @param  array{list?:array{title:string,items:list<array{0:string,1:string,2?:string}>},link?:array{route?:string,url?:string,tab?:?string,label:string},note?:string,order?:int}  $extra
     * @return array<string,mixed>
     */
    public static function section(string $key, string $title, string $icon, array $rows, array $flags = [], array $extra = []): array
    {
        return [
            'key' => $key,
            'title' => $title,
            'icon' => $icon,
            'level' => self::worst(array_column($flags, 'level')),
            'rows' => array_map(static fn ($r) => ['label' => $r[0], 'value' => $r[1]], $rows),
            'list' => isset($extra['list']) ? ['title' => $extra['list']['title'], 'items' => array_map(static fn ($i) => ['label' => $i[0], 'value' => $i[1], 'hint' => $i[2] ?? ''], $extra['list']['items'])] : null,
            'flags' => $flags,
            'link' => $extra['link'] ?? null,
            'note' => $extra['note'] ?? null,
            'order' => $extra['order'] ?? 100,
        ];
    }

    /** Bulgu: `warn` dikkat, `critical` kritik, `info` yalnızca bilgi (genel düzeyi etkilemez). */
    public static function flag(string $level, string $text, string $fix = ''): array
    {
        return ['level' => $level, 'text' => $text, 'fix' => $fix];
    }

    /** @param  list<string>  $levels */
    public static function worst(array $levels): string
    {
        $worst = 'ok';
        foreach ($levels as $level) {
            if ((self::LEVELS[$level] ?? 0) > self::LEVELS[$worst]) {
                $worst = $level;
            }
        }

        return $worst;
    }

    public static function mb(int|float $bytes): string
    {
        return number_format($bytes / 1048576, $bytes >= 104857600 ? 0 : 1, ',', '.').' MB';
    }

    // ------------------------------------------------------------------ sunucu

    private static function server(): array
    {
        $url = (string) config('app.url');
        $optional = array_map(static fn ($label) => MessageCatalog::text((string) $label), array_column(array_filter(Modules::view(), static fn ($m) => $m['enabled']), 'label'));

        return self::section('server', MessageCatalog::text('Sunucu'), 'monitor', [
            [MessageCatalog::text('Adres'), (string) (parse_url($url, PHP_URL_HOST) ?: $url).(str_starts_with($url, 'https://') ? ' · HTTPS' : ' · HTTP')],
            [MessageCatalog::text('Ortam'), app()->environment('production') ? MessageCatalog::text('Canlı (production)') : (string) app()->environment()],
            [MessageCatalog::text('Sürüm'), 'Kodmob '.config('kodmob.version').' · Laravel '.app()->version().' · PHP '.PHP_VERSION],
            [MessageCatalog::text('Sunucu'), mb_substr((string) ($_SERVER['SERVER_SOFTWARE'] ?? PHP_SAPI), 0, 80)],
            [MessageCatalog::text('Saat dilimi'), (string) config('app.timezone')],
            [MessageCatalog::text('Site'), Sites::isMain() ? MessageCatalog::text('Ana site') : MessageCatalog::text('Alt site').' · '.Sites::key()],
            [MessageCatalog::text('İsteğe bağlı modüller'), $optional ? implode(', ', $optional) : MessageCatalog::text('Hiçbiri')],
        ], [], ['order' => 10]);
    }

    // --------------------------------------------------------------------- hız

    private static function speed(): array
    {
        $flags = [];
        $opcache = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
        $on = is_array($opcache) && ! empty($opcache['opcache_enabled']);
        $hit = $on ? round((float) ($opcache['opcache_statistics']['opcache_hit_rate'] ?? 0), 1) : null;
        if (! $on) {
            $flags[] = self::flag('warn', MessageCatalog::text('OPcache kapalı: PHP her istekte yeniden derleniyor.'), MessageCatalog::text('Hosting panelinin PHP ayarlarından OPcache\'i açın.'));
        }
        $memory = (string) ini_get('memory_limit');
        if ($memory !== '-1' && self::bytes($memory) < 128 * 1048576) {
            $flags[] = self::flag('warn', MessageCatalog::format('PHP bellek sınırı düşük ({limit}).', ['limit' => $memory]), MessageCatalog::text('Hosting panelinden memory_limit\'i en az 256M yapın.'));
        }
        $upload = min(self::bytes((string) ini_get('upload_max_filesize')), self::bytes((string) ini_get('post_max_size')));
        if ($upload < 8 * 1048576) {
            $flags[] = self::flag('warn', MessageCatalog::format('En büyük yükleme {size}: büyük görseller yüklenemez.', ['size' => self::mb($upload)]), MessageCatalog::text('upload_max_filesize ve post_max_size en az 16M olmalı.'));
        }
        [$pages, $pageBytes] = self::dir(Paths::pageCache(), 20000);

        return self::section('speed', MessageCatalog::text('Hız'), 'zap', [
            ['OPcache', $on ? MessageCatalog::format('Açık · %{rate} isabet', ['rate' => $hit]) : MessageCatalog::text('Kapalı')],
            [MessageCatalog::text('Önbellek'), (string) config('cache.default')],
            [MessageCatalog::text('Sayfa önbelleği'), MessageCatalog::format('{count} sayfa', ['count' => number_format($pages, 0, ',', '.')]).' · '.self::mb($pageBytes)],
            [MessageCatalog::text('Bellek sınırı'), $memory],
            [MessageCatalog::text('En büyük yükleme'), self::mb($upload)],
        ], $flags, ['order' => 30]);
    }

    // -------------------------------------------------------------- veritabanı

    private static function database(): array
    {
        try {
            $s = DatabaseStats::summary();
        } catch (Throwable $e) {
            return self::section('database', MessageCatalog::text('Veritabanı'), 'database', [], [self::flag('critical', MessageCatalog::format('Veritabanı okunamadı: {error}', ['error' => mb_substr($e->getMessage(), 0, 200)]))], ['order' => 40]);
        }
        $flags = [];
        $pending = self::pendingMigrations();
        if ($pending) {
            $flags[] = self::flag('critical', MessageCatalog::format('{count} tablo güncellemesi bekliyor: yeni sürümün özellikleri hata verebilir.', ['count' => count($pending)]), MessageCatalog::text('Kurulum adresini (/api/v1/setup) açın ya da Siteler › Tabloları güncelle.'));
        }
        if ($s['free_bytes'] >= 200 * 1048576) {
            $flags[] = self::flag('warn', MessageCatalog::format('Tablolarda {size} boş alan var.', ['size' => self::mb($s['free_bytes'])]), MessageCatalog::text('phpMyAdmin\'de tabloları seçip "Optimize" ile geri kazanın.'));
        }
        $names = ['mysql' => 'MySQL', 'mariadb' => 'MariaDB', 'pgsql' => 'PostgreSQL', 'sqlite' => 'SQLite'];
        $rows = [
            [MessageCatalog::text('Sürücü'), trim(($names[$s['driver']] ?? $s['driver']).' '.$s['version'])],
            [MessageCatalog::text('Boyut'), ($s['bytes'] ? self::mb($s['bytes']).' · ' : '').MessageCatalog::format('{count} tablo', ['count' => $s['tables']])],
            [MessageCatalog::text('Tablo güncellemeleri'), $pending ? MessageCatalog::format('{count} bekliyor', ['count' => count($pending)]) : MessageCatalog::text('Güncel')],
        ];
        if ($s['free_bytes'] > 0) {
            $rows[] = [MessageCatalog::text('Boş alan'), self::mb($s['free_bytes'])];
        }
        $items = array_map(static fn ($t) => [$t['table'], $t['bytes'] ? self::mb($t['bytes']) : '', MessageCatalog::format('{count} satır', ['count' => number_format($t['rows'], 0, ',', '.')])], $s['largest']);

        return self::section('database', MessageCatalog::text('Veritabanı'), 'database', $rows, $flags, ['list' => ['title' => MessageCatalog::text('En büyük tablolar'), 'items' => $items], 'order' => 40]);
    }

    /**
     * Çalışmamış migration'lar: çatınınkiler ve kurulu paketlerinkiler (panelin üst uyarısı da kullanır:
     * ProfileController::me; DeployCheck).
     *
     * @return list<string>
     */
    public static function pendingMigrations(): array
    {
        $files = [];
        foreach ([database_path('migrations'), ...Extensions::migrations()] as $dir) {
            foreach (glob($dir.'/*.php') ?: [] as $file) {
                $files[] = basename($file, '.php');
            }
        }
        try {
            $ran = DB::table('migrations')->pluck('migration')->all();
        } catch (Throwable) {
            return $files;
        }

        return array_values(array_diff($files, $ran));
    }

    // ---------------------------------------------------------------- depolama

    private static function storage(): array
    {
        $flags = [];
        [$files, $bytes, $types] = self::media();
        [$backups, $backupBytes] = self::dir(Paths::backups(), 2000);
        [, $logBytes] = self::dir(storage_path('logs'), 500);
        if ($logBytes > 50 * 1048576) {
            $flags[] = self::flag('warn', MessageCatalog::format('Sunucu günlükleri {size}.', ['size' => self::mb($logBytes)]), MessageCatalog::text('storage/logs altındaki eski laravel.log dosyalarını silin; hata ayrıntısı için önce Hata kodları\'na bakın.'));
        }
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());
        $rows = [
            [MessageCatalog::text('Görseller ve dosyalar'), MessageCatalog::format('{count} dosya', ['count' => number_format($files, 0, ',', '.')]).' · '.self::mb($bytes)],
            [MessageCatalog::text('Türler'), implode(' · ', [
                MessageCatalog::format('{count} görsel', ['count' => $types['image']]),
                MessageCatalog::format('{count} PDF', ['count' => $types['pdf']]),
                MessageCatalog::format('{count} diğer', ['count' => $types['other']]),
            ])],
            [MessageCatalog::text('Yedekler'), MessageCatalog::format('{count} dosya', ['count' => number_format($backups, 0, ',', '.')]).' · '.self::mb($backupBytes)],
            [MessageCatalog::text('Günlükler'), self::mb($logBytes)],
        ];
        if (is_numeric($free) && is_numeric($total) && $total > 0) {
            $rows[] = [MessageCatalog::text('Disk boş / toplam'), self::mb($free).' / '.self::mb($total)];
            $ratio = $free / $total;
            if ($ratio < 0.1) {
                $flags[] = self::flag('critical', MessageCatalog::text('Disk boş alanı %10\'un altında.'), MessageCatalog::text('Eski yedekleri indirip silin ya da hosting paketini büyütün.'));
            } elseif ($ratio < 0.2) {
                $flags[] = self::flag('warn', MessageCatalog::text('Disk boş alanı %20\'nin altında.'));
            }
        }

        return self::section('storage', MessageCatalog::text('Depolama'), 'layers', $rows, $flags, ['note' => MessageCatalog::format('Görseller sitenin medya klasöründe ({path}); yedekler ve günlükler sitenin depolamasında, web\'e kapalı.', ['path' => Paths::mediaUrl()]), 'order' => 50]);
    }

    /** @return array{0:int,1:int,2:array{image:int,pdf:int,other:int}} */
    private static function media(): array
    {
        $types = ['image' => 0, 'pdf' => 0, 'other' => 0];
        $count = 0;
        $bytes = 0;
        foreach (self::files(Paths::mediaRoot(), 20000) as $file) {
            $count++;
            $bytes += $file->getSize();
            $ext = strtolower($file->getExtension());
            $types[in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'avif', 'gif', 'svg'], true) ? 'image' : ($ext === 'pdf' ? 'pdf' : 'other')]++;
        }

        return [$count, $bytes, $types];
    }

    // ------------------------------------------------------------- arka plan

    private static function background(): array
    {
        $flags = [];
        $status = Background::status();
        if (! $status['cron']['alive']) {
            $flags[] = self::flag(app()->environment('production') ? 'warn' : 'info', MessageCatalog::text('Cron çalışmıyor: zamanlanmış işler (otomatik yedek, temizlik) yalnızca panel kullanıldıkça çalışır, başarısız e-postalar yeniden denenmez.'), MessageCatalog::text('Hosting › Cron Jobs: her dakika php …/kodmob-core/artisan schedule:run'));
        }
        if ($status['failed'] > 0) {
            $flags[] = self::flag('warn', MessageCatalog::format('{count} başarısız arka plan işi var.', ['count' => $status['failed']]), MessageCatalog::text('Ayarlar › Arka plan\'dan yeniden deneyin ya da silin.'));
        }
        $since = Clock::moment()->subDay();
        $failedMail = array_filter(MailLog::recent(50), static fn ($m) => $m['status'] !== 'sent' && Clock::carbon((string) $m['created_at'])->greaterThan($since));
        if ($failedMail) {
            $flags[] = self::flag('warn', MessageCatalog::format('Son 24 saatte {count} e-posta gönderilemedi: {error}', ['count' => count($failedMail), 'error' => mb_substr((string) (reset($failedMail)['error'] ?? ''), 0, 160)]), MessageCatalog::text('Ayarlar › E-posta\'dan ayarları kontrol edip deneme gönderin.'));
        }
        $last = $status['cron']['last'];

        return self::section('background', MessageCatalog::text('Arka plan'), 'activity', [
            ['Cron', $status['cron']['alive'] ? MessageCatalog::text('Çalışıyor') : ($last ? MessageCatalog::format('Durmuş · son {time}', ['time' => Clock::local($last)]) : MessageCatalog::text('Hiç çalışmadı'))],
            [MessageCatalog::text('Kuyruk'), $status['connection'].' · '.MessageCatalog::format('{count} bekleyen', ['count' => $status['pending']])],
            [MessageCatalog::text('Başarısız iş'), (string) $status['failed']],
            [MessageCatalog::text('Gönderilemeyen e-posta (24 sa)'), (string) count($failedMail)],
        ], $flags, ['link' => ['route' => 'settings', 'tab' => 'jobs', 'label' => MessageCatalog::text('Arka plan')], 'order' => 60]);
    }

    // ---------------------------------------------------------------- kurulum

    /** Kurulumun canlıya hazırlığı (DeployCheck; komut satırında `php artisan kodmob:deploy --check`). */
    private static function deploy(): array
    {
        // Hata ayrıntıları, HTTPS, oturum imzası ve kurulum jetonu Güvenlik kartında (SecurityModule::health): burada yok.
        $elsewhere = ['app_debug', 'app_url', 'jwt', 'setup_token'];
        $checks = array_values(array_filter(DeployCheck::forHealth(), static fn ($c) => ! in_array($c['key'], $elsewhere, true)));
        $levels = ['error' => 'critical', 'warn' => 'warn', 'info' => 'info'];
        $flags = [];
        foreach ($checks as $check) {
            if (isset($levels[$check['level']]) && ! ($check['level'] === 'info' && $check['group'] === 'build')) {
                $flags[] = self::flag($levels[$check['level']], "{$check['label']}: {$check['detail']}", $check['fix']);
            }
        }
        $by = array_column($checks, null, 'key');
        $rows = [[MessageCatalog::text('Paket'), (string) ($by['build']['detail'] ?? '')], [MessageCatalog::text('Ortam'), (string) ($by['app_env']['detail'] ?? '')]];

        return self::section('deploy', MessageCatalog::text('Kurulum'), 'package', $rows, $flags, ['note' => MessageCatalog::text('Yüklemeden sonra: php artisan kodmob:deploy (SSH yoksa kurulum adresi).'), 'order' => 15]);
    }

    // ----------------------------------------------------------- eski kullanım

    /**
     * Kullanımdan kalkan yüzeyin kurulumdaki kullanımı (Core\Support\Deprecations); yoksa kart çıkmaz.
     *
     * @return list<array<string,mixed>>
     */
    private static function deprecations(): array
    {
        $flags = array_map(static fn (array $d) => self::flag('warn', MessageCatalog::format('{text}: {removal} sürümünde kalkar. Kullanan: {where}', [
            'text' => $d['text'], 'removal' => $d['removal'], 'where' => implode(', ', $d['where']),
        ]), $d['instead']), Deprecations::found());

        return $flags === [] ? [] : [self::section('deprecations', MessageCatalog::text('Eski kullanım'), 'history', [], $flags, [
            'note' => MessageCatalog::text('Kalkacak şey bir sonraki ana sürüme dek çalışır; kullanan kod o sürümden önce değişmeli (docs/gelistirici/11-kararlilik.md).'),
            'order' => 16,
        ])];
    }

    // ------------------------------------------------------------------ ortak

    /** @return array{0:int,1:int} dosya sayısı, bayt (en çok $limit dosya gezilir) */
    private static function dir(string $dir, int $limit): array
    {
        $count = 0;
        $bytes = 0;
        foreach (self::files($dir, $limit) as $file) {
            $count++;
            $bytes += $file->getSize();
        }

        return [$count, $bytes];
    }

    /** @return iterable<\SplFileInfo> */
    private static function files(string $dir, int $limit): iterable
    {
        if ($dir === '' || ! is_dir($dir)) {
            return;
        }
        $n = 0;
        try {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile() && ! str_starts_with($file->getFilename(), '.')) {
                    yield $file;
                    if (++$n >= $limit) {
                        return;
                    }
                }
            }
        } catch (Throwable) {
            // Okunamayan klasör: eldeki toplamla dönülür.
        }
    }

    /** "128M" → bayt. */
    private static function bytes(string $value): int
    {
        $value = trim($value);
        $n = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $n * 1073741824,
            'm' => $n * 1048576,
            'k' => $n * 1024,
            default => $n,
        };
    }
}
