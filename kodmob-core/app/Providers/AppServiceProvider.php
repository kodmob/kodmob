<?php

namespace App\Providers;

use App\Core\Activity\ActivityCatalog;
use App\Core\Activity\EventGroups;
use App\Core\AiNative\CapabilityRegistry;
use App\Core\AiNative\OracleRegistry;
use App\Core\Content\Owners;
use App\Core\Events\EventCatalog;
use App\Core\Extensions\Extensions;
use App\Core\Hooks\Boots;
use App\Core\Hooks\ProvidesAiCapabilities;
use App\Core\Hooks\ProvidesCapabilities;
use App\Core\Hooks\ProvidesEvents;
use App\Core\Hooks\ProvidesOracles;
use App\Core\Hooks\ProvidesSearch;
use App\Core\Hooks\ProvidesSettings;
use App\Core\Http\RequestGates;
use App\Core\Http\TrustedProxies;
use App\Core\Jobs\Scheduler;
use App\Core\Modules;
use App\Core\Records\RecordKinds;
use App\Core\Search\SearchRegistry;
use App\Core\Security\Capability;
use App\Core\Security\Csp;
use App\Core\Settings\SettingsRegistry;
use App\Core\Settings\SettingsService;
use App\Core\Sites\BootCache;
use App\Core\Sites\SiteContext;
use App\Core\Sites\Sites;
use App\Core\Sites\SiteScheduler;
use App\Core\Storage\Attachments;
use App\Core\Support\Options;
use App\Core\Support\Paths;
use App\Modules\Account\PublicProfile;
use App\Modules\Auth\Services\Jwt;
use App\Modules\Content\PageData;
use App\Modules\Media\MediaUsage;
use App\Modules\Site\Render\Router;
use App\Modules\Site\SiteProfile;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/**
 * Kodmob modüllerini açar: ayar tanımları, olay adları, dinleyiciler ve
 * zamanlanmış görevler (modülün uyguladığı Core\Hooks arayüzleri). Rotalar routes/api.php'dedir.
 */
class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Çok site: alt sitenin veritabanı, site kökü, medyası ve modülleri (ana sitede değişiklik yok).
        Sites::configure();
        // Rota önbelleği: rota dosyaları, paketler ya da sitenin modülleri değiştiyse silinir; canlıda eksikse yanıttan
        // sonra kurulur (Core\Sites\BootCache).
        if (! $this->app->runningUnitTests()) {
            $site = SiteContext::current() ?? SiteContext::boot(base_path());
            BootCache::check(base_path(), $site, Paths::manifest());
            if ($this->app->environment('production') && ! $this->app->runningInConsole() && BootCache::missing(base_path(), $site, Paths::manifest())) {
                $this->app->terminating(static fn () => BootCache::warm(base_path(), $site, Paths::manifest()));
            }
        }
        // Uçtan uca testlerin başvuru kurulumu (kodmob-frontend/e2e/run.mjs: projede çatının senaryoları): projenin
        // yapılandırması (modüller, içerik türleri, roller, portal) ve uçları yok; kurulum açık depodaki gibi.
        if (self::e2eReference()) {
            config(['project' => []]);
        }
        // Çatının uçtan uca senaryolarının içerik türleri (deneme türleri; run.mjs KODMOB_E2E_TYPES).
        if (config('app.env') === 'e2e' && config('kodmob.e2e_types')) {
            config(['project.content_types' => config('kodmob.e2e_types')]);
        }
        $this->app->singleton(SettingsService::class);
        $this->app->singleton(Jwt::class, fn () => Jwt::fromConfig());
    }

    /** `KODMOB_E2E_REFERENCE=1`, yalnızca uçtan uca test ortamında (APP_ENV=e2e) geçerli. */
    public static function e2eReference(): bool
    {
        return config('app.env') === 'e2e' && (bool) config('kodmob.e2e_reference');
    }

    public function boot(): void
    {
        // Çekirdek + config/kodmob.php 'modules' listesinde açık olanlar (Core\Modules).
        $modules = Modules::instances();
        Modules::booting();
        SettingsRegistry::reset();
        SearchRegistry::reset();
        Capability::reset();
        RecordKinds::reset();
        EventGroups::reset();
        Csp::reset();
        Attachments::reset();
        CapabilityRegistry::reset();
        OracleRegistry::reset();
        MediaUsage::reset();
        PageData::reset();
        PublicProfile::reset();
        Owners::reset();
        RequestGates::reset();
        Options::resetShared();
        // Paketlerin ayar dosyaları (önbellek varken Laravel atlar: değerler önbellekte).
        foreach (Extensions::configs() as $name => $file) {
            $this->mergeConfigFrom($file, $name);
        }
        // Panel işlemlerinin okunur adları (çekirdeğin); modüllerin `events()`'i ardından (aynı türü modül değiştirir).
        ActivityCatalog::register();
        foreach ($modules as $module) {
            if ($module instanceof ProvidesSettings) {
                SettingsRegistry::define(...$module->settings());
            }
            if ($module instanceof ProvidesSearch) {
                SearchRegistry::add(...$module->search());
            }
            if ($module instanceof ProvidesCapabilities) {
                Capability::define($module->capabilities(), $module::class);
            }
            if ($module instanceof ProvidesEvents) {
                foreach ($module->events() as $type => $definition) {
                    EventCatalog::define($type, $definition[0], $definition[1] ?? 'primary', $definition[2] ?? null);
                }
            }
            if ($module instanceof ProvidesOracles) {
                OracleRegistry::register(...$module->oracles());
            }
            if ($module instanceof ProvidesAiCapabilities) {
                CapabilityRegistry::register(...$module->aiCapabilities());
            }
            if ($module instanceof Boots) {
                $module->boot();
            }
        }
        // Politika dosyası yoksa ya da açık modüller değiştiyse (araç eklendi / kaldırıldı) yeniden yazılır.
        Csp::ensure();

        // Modüllerin tabloları (<anahtar>/database/migrations; migrate ve kurulum adresi) ve şablonları (views/).
        $this->loadMigrationsFrom(Extensions::migrations());
        foreach (Extensions::views() as $key => $dir) {
            $this->loadViewsFrom($dir, $key);
        }

        $this->app->afterResolving(Schedule::class, static function (Schedule $schedule) use ($modules) {
            // Çekirdek (nabız, kuyruk, eski kayıtlar, otomatik yedek) ve açık modüllerin görevleri.
            Scheduler::define($schedule, $modules);
            // Çok site: tek cron; alt sitelerin görevleri her birinin bağlamında (Core\Sites\SiteScheduler).
            if (Sites::isMain()) {
                SiteScheduler::schedule($schedule);
            }
        });

        // Site kimliği (panelde site adı, logo) derlemenin metinlerinin yerine: manifest okunurken.
        Router::useProfile(static fn (array $manifest) => SiteProfile::apply($manifest));

        // Vekil sunucu (Cloudflare vb.) arkasında gerçek ziyaretçi IP'si.
        TrustedProxies::apply(config('kodmob.trusted_proxies'));
    }
}
