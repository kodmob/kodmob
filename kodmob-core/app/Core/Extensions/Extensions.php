<?php

namespace App\Core\Extensions;

use App\Core\Exceptions\ValidationException;
use App\Core\Http\MessageCatalog;
use App\Core\Module;
use App\Core\ModuleDescriptor;
use App\Core\Modules;

/**
 * Modül yükleyici (tek modül sözleşmesi; docs/modul-sozlesmesi-raporu.md): `kodmob-core/extensions/<anahtar>/`'daki
 * paketler (`kodmob-tool.json`). Araç Pazarı ya da `kodmob:add` kurar (Keşfet kataloğu, zip, klasör), `kodmob:upgrade`
 * dokunmaz. Kodmob'un yayımladığı paketler (members, briefs, tasks…) de topluluk paketleriyle aynı kurallarla yüklenir;
 * yayımcıya göre ayrıcalık yok.
 *
 * Klasörde olan, tanımı geçerli, çatı sürümüyle uyumlu, anahtarı çatının modülleriyle ve hesap sayfaları başka
 * paketinkilerle çakışmayan paket
 * yüklenir: ad alanı `php/`'ye bağlanır (PSR-4), modülü isteğe bağlı bir araç olur (Core\Modules; Araç
 * Pazarı'nda proje başına açılıp kapanır), uçları `php/routes.php`'den `/v1` altında `module:<anahtar>` ile,
 * tabloları `database/migrations`'tan. Yüklenmeyenin nedeni Araç Pazarı'nda görünür (`problems()`).
 *
 * Paket listesi kurulumun tamamınındır (alt projeler aynı klasörü görür); proje başına kapatma ModuleState'te.
 */
final class Extensions
{
    /** @var array<string,array{loaded:array<string,ToolManifest>,problems:array<string,string>}> klasör → tarama */
    private static array $scanned = [];

    /** @var array<string,string> bağlanmış ad alanı → php klasörü */
    private static array $autoload = [];

    /** Tanım önbelleğinin dosyası; null: yok (testler, `cacheTo()` ile açılır). */
    private static ?string $cacheFile = null;

    private static bool $cacheSet = false;

    /** Paketlerin klasörü (KODMOB_EXTENSIONS ile değişir; testler). */
    public static function path(): string
    {
        return rtrim((string) (config('kodmob.extensions_path') ?: base_path('extensions')), '/\\');
    }

    /**
     * Yüklenen paketler (anahtar sırasıyla).
     *
     * @return array<string,ToolManifest>
     */
    public static function loaded(): array
    {
        return self::scan()['loaded'];
    }

    /** Yüklü modüllerin imzası (anahtar, sürüm, klasör): modül dosyalarından türeyen önbelleklerin anahtarı. */
    public static function signature(): string
    {
        return md5(implode('|', array_map(static fn (ToolManifest $t) => $t->key().'@'.$t->data['version'].'@'.$t->dir, self::loaded())));
    }

    /** Çatıya katılan paketler (anahtar → neden): eski kurulumdaki kopyası yüklenmez, yeniden kurulamaz. */
    public const RETIRED = [
        'members' => 'Site üyeliği 6.0\'da çatıya katıldı (hesap, herkese açık profil, app); paket yüklenmedi. Üyeler ve kayıtları 6.0\'da kişilere taşındı, eski tabloları 6.1\'de kaldırıldı.',
    ];

    /**
     * Anahtar çatının bir modülünündür (çekirdek ya da isteğe bağlı; Modules::framework) ya da çatıya katılmış paketin
     * (RETIRED): paket bu anahtarla kurulamaz.
     */
    public static function reserved(string $key): bool
    {
        return isset(Modules::framework()[$key]) || isset(self::RETIRED[$key]);
    }

    /**
     * Klasörde olup yüklenemeyen paketler ve nedenleri.
     *
     * @return array<string,string>
     */
    public static function problems(): array
    {
        return self::scan()['problems'];
    }

    /**
     * Core\Modules için yüklenen paketlerin kayıtları (çatının modülleriyle aynı biçim).
     *
     * @return array<string,ModuleDescriptor>
     */
    public static function modules(): array
    {
        return array_map(static fn (ToolManifest $tool) => ModuleDescriptor::of($tool), self::loaded());
    }

    /**
     * Uç dosyaları: anahtar → php/routes.php (routes/api.php `module:<anahtar>` ile yükler).
     *
     * @return array<string,string>
     */
    public static function routes(): array
    {
        return array_filter(array_map(static fn (ToolManifest $tool) => $tool->routes(), self::loaded()));
    }

    /**
     * E-posta ve sayfa şablonları: anahtar → views/ (`<anahtar>::mail.x`; AppServiceProvider bağlar).
     *
     * @return array<string,string>
     */
    public static function views(): array
    {
        return array_filter(array_map(static fn (ToolManifest $tool) => is_dir($tool->dir.'/views') ? $tool->dir.'/views' : '', self::loaded()));
    }

    /** @return list<string> */
    public static function migrations(): array
    {
        return array_values(array_filter(array_map(static fn (ToolManifest $tool) => $tool->migrations(), self::loaded())));
    }

    /** Testler ve kurulum komutu için: klasör yeniden taranır. */
    public static function forget(): void
    {
        self::$scanned = [];
        // Paketlerin İngilizcesi de (MessageCatalog; K96).
        MessageCatalog::forget();
    }

    /** @return array{loaded:array<string,ToolManifest>,problems:array<string,string>} */
    private static function scan(): array
    {
        $root = self::path();
        if (isset(self::$scanned[$root])) {
            return self::$scanned[$root];
        }
        $loaded = $problems = $accountKeys = [];
        $version = (string) config('kodmob.version');
        $dirs = is_dir($root) ? (glob($root.'/*', GLOB_ONLYDIR) ?: []) : [];
        sort($dirs);
        $manifests = self::manifests($root, array_values(array_filter($dirs, static fn (string $dir) => ! isset(self::RETIRED[basename($dir)]) && is_file($dir.'/'.ToolManifest::FILE))));
        foreach ($dirs as $dir) {
            $name = basename($dir);
            if (! is_file($dir.'/'.ToolManifest::FILE)) {
                continue;
            }
            // Çatıya katılan paket: tanımı okunmaz (eski sürümün tanımı bugünkü kurallara uymayabilir).
            if (isset(self::RETIRED[$name])) {
                $problems[$name] = self::RETIRED[$name];

                continue;
            }
            $tool = $manifests[$name] ?? null;
            if (! $tool instanceof ToolManifest) {
                $problems[$name] = (string) $tool;

                continue;
            }
            // Hesap sayfası anahtarı paketler arasında tektir: önce yüklenenin (ad sırası) kalır.
            $taken = array_values(array_filter(array_column($tool->accountPages, 'key'), static fn ($key) => isset($accountKeys[$key])));
            if (self::reserved($name)) {
                $problems[$name] = "Anahtar çatının \"{$name}\" modülüyle çakışıyor; paket yüklenmedi.";
            } elseif ($tool->data['shell']) {
                $problems[$name] = 'Ücretli paketin vitrin kopyası (kodu yok); satın alınca lisans anahtarıyla kurulur: kodmob:add '.$name.' --license=…';
            } elseif (! $tool->compatible($version)) {
                $problems[$name] = "Çatının {$version} sürümüyle uyumsuz (paket: {$tool->data['kodmob']}).";
            } elseif ($taken !== []) {
                $problems[$name] = 'Hesap sayfası anahtarı başka paketin ('.implode(', ', array_map(static fn ($key) => "{$key}: {$accountKeys[$key]}", $taken)).'); paket yüklenmedi.';
            } else {
                self::autoload($tool->data['namespace'], $dir.'/php');
                if (! is_subclass_of($tool->moduleClass(), Module::class)) {
                    $problems[$name] = "{$tool->moduleClass()} bir App\\Core\\Module olmalı.";

                    continue;
                }
                // 4.x modülü: kanca yöntemi var, arayüzü yok (Kodmob 5.0'da kanca arayüzle bildirilir; sessizce eksik çalışmasın).
                if ($missing = Module::missingHooks($tool->moduleClass())) {
                    $problems[$name] = 'Kodmob 5.0 öncesi modül: '.implode(', ', array_map(static fn (string $method, string $interface) => "{$method}() için ".class_basename($interface), array_keys($missing), $missing)).' arayüzü eksik; paket yüklenmedi.';

                    continue;
                }
                $loaded[$name] = $tool;
                foreach (array_column($tool->accountPages, 'key') as $key) {
                    $accountKeys[$key] = $name;
                }
            }
        }
        ksort($loaded);

        return self::$scanned[$root] = ['loaded' => self::ordered($loaded), 'problems' => $problems];
    }

    /**
     * Paketlerin tanımları (klasör adı → tanım ya da denetimin hata iletisi). Denetim dosya sistemini tarar (sayfa,
     * kılavuz, yasal belge dosyaları; 24 pakette ~90 ms), bu yüzden sonucu `bootstrap/cache/kodmob-extensions.php`'de
     * saklanır: paket yalnızca tanım dosyası ya da klasörü değişince (kurma, kaldırma, güncelleme) yeniden denetlenir.
     * Çatının sürümü ya da denetimin kodu değişince hepsi.
     *
     * @param  list<string>  $dirs
     * @return array<string,ToolManifest|string>
     */
    private static function manifests(string $root, array $dirs): array
    {
        $file = self::cacheFile();
        $key = config('kodmob.version').'@'.@filemtime(__DIR__.'/ToolManifest.php');
        $stored = null;
        if ($file !== null && is_file($file)) {
            try {
                $stored = include $file;
            } catch (\Throwable) {
                // Bozuk önbellek: baştan denetlenir, üzerine yazılır.
            }
        }
        $entries = is_array($stored) && ($stored['key'] ?? null) === $key ? (array) ($stored['roots'][$root] ?? []) : [];
        $fresh = [];
        $out = [];
        foreach ($dirs as $dir) {
            $name = basename($dir);
            $manifest = $dir.'/'.ToolManifest::FILE;
            $stamp = @filemtime($dir).':'.@filemtime($manifest).':'.@filesize($manifest);
            $entry = $entries[$name] ?? null;
            if (! is_array($entry) || $entry['stamp'] !== $stamp) {
                try {
                    $entry = ['stamp' => $stamp, 'tool' => get_object_vars(ToolManifest::read($dir, true))];
                } catch (ValidationException $e) {
                    $entry = ['stamp' => $stamp, 'error' => $e->getMessage()];
                }
            }
            $fresh[$name] = $entry;
            $out[$name] = isset($entry['tool']) ? new ToolManifest(...$entry['tool']) : (string) $entry['error'];
        }
        if ($file !== null && $fresh !== $entries) {
            $roots = is_array($stored) && ($stored['key'] ?? null) === $key ? (array) $stored['roots'] : [];
            $roots[$root] = $fresh;
            $tmp = $file.'.'.getmypid().'.tmp';
            if (@file_put_contents($tmp, '<?php return '.var_export(['key' => $key, 'roots' => $roots], true).';'.PHP_EOL) !== false && @rename($tmp, $file)) {
                if (function_exists('opcache_invalidate')) {
                    @opcache_invalidate($file, true);
                }
            } else {
                @unlink($tmp);
            }
        }

        return $out;
    }

    /** Tanım önbelleğinin dosyası: testlerde kapalı (`cacheTo()`), kurulumda `bootstrap/cache`. */
    private static function cacheFile(): ?string
    {
        if (self::$cacheSet) {
            return self::$cacheFile;
        }

        return app()->runningUnitTests() ? null : base_path('bootstrap/cache/kodmob-extensions.php');
    }

    /** Testler: tanım önbelleğini bu dosyaya yaz (null: kapat, varsayılana dönmek için `cacheTo(false)`). */
    public static function cacheTo(string|false|null $file): void
    {
        self::$cacheSet = $file !== false;
        self::$cacheFile = $file === false ? null : $file;
    }

    /**
     * Ad sırası, ama paket takıldığı paketlerden sonra: açılış (boot) ve kancalar önce onlarınki (Rezervasyon'un sepet
     * satırı Mağaza'nın açılışından sonra eklenir). Döngüde ad sırası kalır.
     *
     * @param  array<string,ToolManifest>  $tools
     * @return array<string,ToolManifest>
     */
    private static function ordered(array $tools): array
    {
        $out = $seen = [];
        $visit = static function (string $key) use (&$visit, &$out, &$seen, $tools): void {
            if (isset($seen[$key]) || ! isset($tools[$key])) {
                return;
            }
            $seen[$key] = true;
            foreach ($tools[$key]->requires as $needed) {
                $visit($needed);
            }
            $out[$key] = $tools[$key];
        };
        foreach (array_keys($tools) as $key) {
            $visit($key);
        }

        return $out;
    }

    /** Ad alanını paketin php/ klasörüne bağlar (Composer gerekmez: sunucuda komut çalıştırılamayabilir). */
    private static function autoload(string $namespace, string $dir): void
    {
        $prefix = $namespace.'\\';
        if (isset(self::$autoload[$prefix])) {
            self::$autoload[$prefix] = $dir;

            return;
        }
        self::$autoload[$prefix] = $dir;
        spl_autoload_register(static function (string $class) use ($prefix) {
            if (! str_starts_with($class, $prefix)) {
                return;
            }
            $file = self::$autoload[$prefix].'/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
            if (is_file($file)) {
                require_once $file;
            }
        });
    }
}
