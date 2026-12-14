<?php

namespace App\Core;

use App\Core\Content\ContentType;
use App\Core\Content\Locales;
use App\Core\Extensions\Extensions;
use App\Core\Extensions\ToolManifest;
use App\Core\Hooks\ProvidesContentTypes;
use App\Core\Support\SiteManifest;

/**
 * Modül kaydı: hangi modüller her zaman açık (çekirdek), hangileri projeye göre açılıp kapanır. Her modülün kaydı
 * (ModuleDescriptor) tanım dosyasından: çatınınki `app/Modules/<Klasör>/kodmob-tool.json`, paketinki
 * `kodmob-core/extensions/<anahtar>/kodmob-tool.json` (aynı dosya; farkı ToolManifest::framework()). Bu sınıf modül
 * sınıfı bilmez.
 *
 * - Çekirdek (`kind: core`): her projede açık, kapatılamaz (Sistem, Site, Kullanıcılar…).
 * - İsteğe bağlı (çatınınkiler `base` / `tool`; sitenin profili `kodmob-frontend/src/profiles/<ad>/site.config.js` →
 *   `profile.modules`; ortamda KODMOB_MODULES=blog,sms üstündedir): listede olmayan modülün sınıfı yüklenmez (ayarları,
 *   olayları, zamanlanmış görevleri, arama sağlayıcısı yok), yetkileri tanımlanmaz (panel menüsü, Diğer İşlemler,
 *   arama, rol düzenleyici, yönetici dahil kimse göremez) ve rotaları 404 döner (`module:` ara katmanı).
 * - Paketler (Core\Extensions\Extensions; docs/arac-paketi.md): `kodmob-core/extensions/<anahtar>/` klasöründe olup
 *   yüklenebiliyorsa kuruludur (Keşfet'ten, zip'ten ya da klasörden `kodmob:add`); Kodmob'un yayımladıkları da aynı
 *   yoldan. Proje başına kapanır (ModuleState).
 * - Projenin modülleri (`config/project.php` → `modules`, kodu app/Project'te) her zaman açıktır; rotaları
 *   routes/project.php'de. İçerik türleri `config/project.php` → `content_types`'tadır.
 */
final class Modules
{
    /** Modüllerin kaçıncı açılışı (AppServiceProvider::boot; testlerde her test yeni uygulama). */
    private static int $boot = 0;

    /** @var array<string,ModuleDescriptor>|null çatının modülleri (kod klasörlerinden; siteye bağlı değil) */
    private static ?array $framework = null;

    /** Yeni açılış: modüllerin boot()'u yeniden çalışacak. */
    public static function booting(): void
    {
        self::$boot++;
    }

    /**
     * Açılışın numarası: modülün boot()'unda doldurulan statik kanca listesi (ör. Organizations::onDelete) eski
     * açılıştan kalanı çalıştırmasın (kapanan modülün kancası; testlerde önceki testin paketi).
     */
    public static function bootId(): int
    {
        return self::$boot;
    }

    /** Yeni projenin profili için önerilen sade başlangıç (profilin site.config.js'i, `profile.modules`). */
    public const STARTER = ['blog', 'briefs', 'tasks'];

    /** Profili olmayan eski derlemede açık modüller (2.5 öncesi bütün çatı modülleri). */
    private const LEGACY = ['blog', 'jarvis', 'sms', 'sites'];

    /**
     * Çatının modülleri (çekirdek ve isteğe bağlı): `app/Modules/<Klasör>/`'ün tanımları, klasör sırasıyla. Açılış
     * (boot) bu sırayla; çekirdek önce.
     *
     * @return array<string,ModuleDescriptor>
     */
    public static function framework(): array
    {
        if (self::$framework === null) {
            $out = [];
            foreach (self::moduleDirs(dirname(__DIR__).'/Modules') as $dir) {
                $module = ModuleDescriptor::of(ToolManifest::framework($dir));
                $out[$module->key] = $module;
            }
            self::$framework = $out;
        }

        return self::$framework;
    }

    /**
     * Modül klasörleri, adıyla sıralı. İçinde hiç dosya olmayan klasör (eski bir sürümden boş kalmış, ör.
     * `app/Modules/Briefs/`; git boş klasörü izlemez) modül sayılmaz; dosyası olup tanımı olmayan klasör ise
     * ToolManifest::framework'te hata verir.
     *
     * @return list<string>
     */
    public static function moduleDirs(string $base): array
    {
        $dirs = array_values(array_filter(glob($base.'/*', GLOB_ONLYDIR) ?: [], static function (string $dir): bool {
            // Tanımı olan klasör modüldür; iç tarama (her istekte, ~0,4 ms/klasör) yalnızca tanımsız klasörde.
            if (is_file($dir.'/'.ToolManifest::FILE)) {
                return true;
            }
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                return true;
            }

            return false;
        }));
        sort($dirs);

        return $dirs;
    }

    /** @return array<string,ModuleDescriptor> çekirdek modüller (her projede açık) */
    public static function core(): array
    {
        return array_filter(self::framework(), static fn (ModuleDescriptor $m) => ! $m->kind->optional());
    }

    /** @return array<string,ModuleDescriptor> çatıyla gelen isteğe bağlı modüller (profilden açılır; paket değil) */
    public static function bundled(): array
    {
        return array_filter(self::framework(), static fn (ModuleDescriptor $m) => $m->kind->optional());
    }

    /**
     * Bütün isteğe bağlı modüller: çatınınkiler ve kurulu paketler.
     *
     * @return array<string,ModuleDescriptor>
     */
    public static function optional(): array
    {
        return self::bundled() + Extensions::modules();
    }

    /** @return list<string> modülün takıldığı modüller */
    public static function requires(string $key): array
    {
        return self::optional()[$key]->requires ?? [];
    }

    /**
     * Bu modüle takılan modüller (doğrudan).
     *
     * @return list<string>
     */
    public static function dependents(string $key): array
    {
        return array_keys(array_filter(self::optional(), static fn (ModuleDescriptor $m) => in_array($key, $m->requires, true)));
    }

    /**
     * Açık isteğe bağlı modüller: kurulu olanlar (installed()) eksi bu projede kapatılanlar (Araç Pazarı,
     * ModuleState). Kurulu olanların sırası: `.env` KODMOB_MODULES (ya da alt sitenin kaydı) → sitenin profili
     * (profilin site.config.js'i `profile.modules`, km-manifest.json) → profil yoksa LEGACY. Takıldığı modül
     * (`requires`) açık olmayan modül de kapalıdır (zincir boyunca).
     *
     * @return list<string>
     */
    public static function keys(): array
    {
        $off = ModuleState::disabled();
        $all = self::optional();
        $on = array_values(array_filter(self::installed(), static fn ($key) => ! in_array($key, $off, true)));
        do {
            $count = count($on);
            $on = array_values(array_filter($on, static fn ($key) => ! array_diff($all[$key]->requires ?? [], $on)));
        } while (count($on) !== $count);

        return $on;
    }

    /**
     * Projede kurulu isteğe bağlı modüller (derleme ya da kayıt, ve Araç Pazarı'ndan eklenen çatı araçları;
     * kapatılanlar dahil) ve araç paketleri.
     *
     * @return list<string>
     */
    public static function installed(): array
    {
        $wanted = [...array_map('strval', (array) (config('kodmob.modules') ?? SiteManifest::profile()['modules'] ?? self::LEGACY)), ...ModuleState::added()];
        $bundled = self::bundled();

        // Çatının modülleri profildeki (ya da listedeki) sırayla açılır (boot, kancalar); paketler ardından, ad sırasıyla.
        return [
            ...array_values(array_unique(array_filter($wanted, static fn ($key) => isset($bundled[$key])))),
            ...array_keys(Extensions::modules()),
        ];
    }

    /**
     * Araç Pazarı: her isteğe bağlı modül, kurulu mu, bu projede açık mı.
     *
     * Paketlerde kaynak (`extension`), sürüm, yazar, lisans da. `requires` / `dependents`: takıldığı ve ona
     * takılan modüller; `waiting`: bu projede kapatılmamış ama takıldığı modül kapalı olduğu için çalışmıyor.
     * `added`: panelden eklendi (profilde yok; panelden çıkarılabilir). `pages`: derlemede sitede sayfası (rota adları;
     * araç kapalıyken 404). `panel`: paketin menüdeki ilk panel sayfasının anahtarı, `site`: sitedeki ilk sayfasının
     * varsayılan dildeki adresi (Araç Pazarı › Yönetimde aç / Sitede gör; yoksa boş).
     *
     * @return list<array<string,mixed>>
     */
    public static function catalog(): array
    {
        $installed = self::installed();
        $on = self::keys();
        $off = ModuleState::disabled();
        $added = ModuleState::added();
        $tools = Extensions::loaded();
        $locale = Locales::default();
        $pages = $site = [];
        foreach ((array) (SiteManifest::data()['routes'] ?? []) as $route) {
            if (! empty($route['module'])) {
                $pages[(string) $route['module']][(string) $route['name']] = true;
                if (($route['locale'] ?? '') === $locale && is_string($route['path'] ?? null)) {
                    $site[(string) $route['module']] ??= $route['path'];
                }
            }
        }
        $panel = static fn (?ToolManifest $tool) => (string) (array_values(array_filter($tool->panelPages ?? [], static fn ($p) => ($p['menu'] ?? true) !== false))[0]['key'] ?? '');
        $sitePath = static function (?ToolManifest $tool) use ($locale): string {
            foreach ($tool->sitePages ?? [] as $route) {
                $path = $route['paths'][$locale] ?? null;
                if (is_string($path) && ! str_contains($path, ':') && empty($route['dynamic'])) {
                    return rtrim(SiteManifest::home($locale), '/').'/'.ltrim($path, '/');
                }
            }

            return '';
        };

        return array_values(array_map(static fn (ModuleDescriptor $m) => [
            'key' => $m->key, 'label' => $m->label, 'description' => $m->description, 'kind' => $m->kind->value,
            'source' => $m->source, 'installed' => in_array($m->key, $installed, true), 'enabled' => in_array($m->key, $on, true),
            'requires' => $m->requires, 'dependents' => self::dependents($m->key),
            'waiting' => in_array($m->key, $installed, true) && ! in_array($m->key, $off, true) && ! in_array($m->key, $on, true),
            'added' => in_array($m->key, $added, true) && $m->framework(),
            'pages' => array_keys($pages[$m->key] ?? []),
            'panel' => $panel($tools[$m->key] ?? null),
            'site' => $site[$m->key] ?? $sitePath($tools[$m->key] ?? null),
        ] + ($m->framework() ? [] : ['version' => $m->version, 'author' => $m->author, 'license' => $m->license, 'homepage' => $m->homepage]), self::optional()));
    }

    /**
     * Açık modüllerin içerik türleri (ProvidesContentTypes; Content\Types birleştirir).
     *
     * @return list<class-string<ContentType>>
     */
    public static function contentTypes(): array
    {
        return array_merge(...array_map(static fn (ProvidesContentTypes $module) => $module->contentTypes(), self::with(ProvidesContentTypes::class)));
    }

    /**
     * Modül bu projede açık mı. İsteğe bağlı modül ve kurulu paket listedeyse açık; çekirdek modüller ve modülsüz kayıt
     * (`''`) hep açık. Başka anahtar kurulu olmayan pakettir: kapalı (ör. paket kurulmadan bülten belgesi, talepler
     * bloğu, `module:maps` ucu görünmez).
     */
    public static function enabled(string $key): bool
    {
        if (isset(self::optional()[$key])) {
            return in_array($key, self::keys(), true);
        }

        return $key === '' || isset(self::core()[$key]);
    }

    /** @return list<class-string<Module>> yüklenecek modül sınıfları: çekirdek + açık olanlar + projeninkiler */
    public static function classes(): array
    {
        $all = self::optional();

        return [
            ...array_values(array_map(static fn (ModuleDescriptor $m) => $m->class, self::core())),
            ...array_map(static fn (string $key) => $all[$key]->class, self::keys()),
            ...array_values((array) config('project.modules', [])),
        ];
    }

    /** @return list<Module> açık modüllerin örnekleri, açılış sırasıyla (kancayı uygulayanlar: with()) */
    public static function instances(): array
    {
        return array_map(static fn (string $class) => new $class, self::classes());
    }

    /**
     * Kancayı (App\Core\Hooks arayüzü) uygulayan açık modüller, açılış sırasıyla.
     *
     * @template T of object
     *
     * @param  class-string<T>  $hook
     * @return list<T>
     */
    public static function with(string $hook): array
    {
        /** @var list<T> */
        return array_values(array_filter(self::instances(), static fn (object $module) => $module instanceof $hook));
    }

    /** Panel ve tanılama: her isteğe bağlı modül ve durumu. */
    public static function view(): array
    {
        $on = self::keys();

        return array_values(array_map(static fn (ModuleDescriptor $m) => ['key' => $m->key, 'label' => $m->label, 'description' => $m->description, 'enabled' => in_array($m->key, $on, true)], self::optional()));
    }
}
