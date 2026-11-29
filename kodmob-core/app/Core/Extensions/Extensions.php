<?php

namespace App\Core\Extensions;

use App\Core\Exceptions\ValidationException;
use App\Core\Module;
use App\Core\Modules;

/**
 * Modül yükleyici (tek modül sözleşmesi; docs/modul-sozlesmesi-raporu.md). İki kök, aynı sözleşme (`kodmob-tool.json`):
 *
 * - `kodmob-core/modules/<anahtar>/`: resmî modüller (`source: official`); çatıyla gelir, `kodmob:upgrade` günceller,
 *   panelden kaldırılamaz (kapatılır).
 * - `kodmob-core/extensions/<anahtar>/`: kurulan topluluk paketleri (`source: extension`); Araç Pazarı ya da
 *   `kodmob:add` kurar, `kodmob:upgrade` dokunmaz. Resmî modülle aynı anahtarı alamaz.
 *
 * Klasörde olan, tanımı geçerli, çatı sürümüyle uyumlu ve anahtarı çatının modülleriyle çakışmayan paket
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

    /** Topluluk paketlerinin klasörü (KODMOB_EXTENSIONS ile değişir; testler). */
    public static function path(): string
    {
        return rtrim((string) (config('kodmob.extensions_path') ?: base_path('extensions')), '/\\');
    }

    /** Resmî modüllerin klasörü (KODMOB_MODULES_PATH ile değişir; testler). */
    public static function officialPath(): string
    {
        return rtrim((string) (config('kodmob.modules_path') ?: base_path('modules')), '/\\');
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

    /** Anahtar çatınındır (eski kayıt ya da `modules/`'teki resmî modül): topluluk paketi bu anahtarla kurulamaz. */
    public static function reserved(string $key): bool
    {
        return isset(Modules::OPTIONAL[$key]) || is_file(self::officialPath().'/'.$key.'/'.ToolManifest::FILE);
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
     * Core\Modules için isteğe bağlı araç kayıtları.
     *
     * @return array<string,array{class:class-string<Module>,label:string,description:string,kind:string,requires:list<string>,source:string,version:string,author:string,license:string,homepage:string}>
     */
    public static function modules(): array
    {
        $out = [];
        foreach (self::loaded() as $key => $tool) {
            /** @var class-string<Module> $class */
            $class = $tool->moduleClass();
            $out[$key] = [
                'class' => $class, 'label' => $tool->data['label'], 'description' => $tool->data['description'], 'kind' => $tool->data['kind'] ?: 'tool', 'requires' => $tool->requires,
                'source' => $tool->source, 'version' => $tool->data['version'], 'author' => $tool->data['author'],
                'license' => $tool->data['license'], 'homepage' => $tool->data['homepage'],
            ];
        }

        return $out;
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
    }

    /** @return array{loaded:array<string,ToolManifest>,problems:array<string,string>} */
    private static function scan(): array
    {
        $roots = [self::officialPath() => ToolManifest::OFFICIAL, self::path() => ToolManifest::COMMUNITY];
        $id = implode('|', array_keys($roots));
        if (isset(self::$scanned[$id])) {
            return self::$scanned[$id];
        }
        $loaded = $problems = [];
        $version = (string) config('kodmob.version');
        foreach ($roots as $root => $source) {
            $dirs = is_dir($root) ? (glob($root.'/*', GLOB_ONLYDIR) ?: []) : [];
            sort($dirs);
            foreach ($dirs as $dir) {
                $name = basename($dir);
                if (! is_file($dir.'/'.ToolManifest::FILE)) {
                    continue;
                }
                try {
                    $tool = ToolManifest::read($dir, true, $source);
                } catch (ValidationException $e) {
                    $problems[$name] = $e->getMessage();

                    continue;
                }
                if (isset(Modules::OPTIONAL[$name]) || isset($loaded[$name])) {
                    $problems[$name] = "Anahtar çatının \"{$name}\" modülüyle çakışıyor; paket yüklenmedi.";
                } elseif (! $tool->compatible($version)) {
                    $problems[$name] = "Çatının {$version} sürümüyle uyumsuz (paket: {$tool->data['kodmob']}).";
                } else {
                    self::autoload($tool->data['namespace'], $dir.'/php');
                    if (! is_subclass_of($tool->moduleClass(), Module::class)) {
                        $problems[$name] = "{$tool->moduleClass()} bir App\\Core\\Module olmalı.";

                        continue;
                    }
                    $loaded[$name] = $tool;
                }
            }
        }
        ksort($loaded);

        return self::$scanned[$id] = ['loaded' => $loaded, 'problems' => $problems];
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
