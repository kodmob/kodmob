<?php

namespace App\Core;

/**
 * Bir alanın (talepler, Jarvis, site…) uygulamaya katkısı: modülün sınıfı. Taban sınıf boştur; modül katkısını küçük
 * arayüzlerle (App\Core\Hooks) bildirir: uyguladığı arayüzün yöntemi çağrılır, uygulamadığı kanca yoktur.
 *
 *     final class RaporlarModule extends Module implements ProvidesCapabilities, ProvidesSettings, Boots
 *
 * Kancalar (yöntem → arayüz): `HOOKS`. Rotalar routes/api.php'de (paketin `php/routes.php`'sinde) açıkça yazılır.
 * Modül listesi: App\Core\Modules (çekirdek + açık isteğe bağlılar ve paketler + config/project.php 'modules');
 * kancayı uygulayan açık modüller `Modules::with(Arayüz::class)`.
 */
abstract class Module
{
    /** @var array<string,class-string> yöntem → arayüz */
    public const HOOKS = [
        'capabilities' => Hooks\ProvidesCapabilities::class,
        'contentTypes' => Hooks\ProvidesContentTypes::class,
        'settings' => Hooks\ProvidesSettings::class,
        'events' => Hooks\ProvidesEvents::class,
        'search' => Hooks\ProvidesSearch::class,
        'health' => Hooks\ProvidesHealth::class,
        'legal' => Hooks\ProvidesLegal::class,
        'backup' => Hooks\ProvidesBackup::class,
        'steps' => Hooks\ProvidesSteps::class,
        'widgets' => Hooks\ProvidesWidgets::class,
        'schemas' => Hooks\ProvidesSchemas::class,
        'overview' => Hooks\ProvidesOverview::class,
        'aiOverview' => Hooks\ProvidesAiOverview::class,
        'badges' => Hooks\ProvidesBadges::class,
        'csp' => Hooks\ProvidesCsp::class,
        'aiCapabilities' => Hooks\ProvidesAiCapabilities::class,
        'oracles' => Hooks\ProvidesOracles::class,
        'portalRoles' => Hooks\ProvidesPortalRoles::class,
        'portalGroups' => Hooks\ProvidesPortalGroups::class,
        'portalPages' => Hooks\ProvidesPortalPages::class,
        'panelNotices' => Hooks\ProvidesPanelNotices::class,
        'loginMethods' => Hooks\ProvidesLoginMethods::class,
        'personalData' => Hooks\ProvidesPersonalData::class,
        'erasePersonalData' => Hooks\ErasesPersonalData::class,
        'boot' => Hooks\Boots::class,
        'schedule' => Hooks\Schedules::class,
        'plannedActions' => Hooks\ProvidesPlannedActions::class,
    ];

    /**
     * Kanca adlı ama arayüzü bildirilmemiş açık yöntemler: 4.x'te yazılmış modül (yöntem var, arayüz yok; kanca sessizce
     * çağrılmazdı). Paket yükleyici böyle paketi yüklemez, nedenini yazar; çatının ve projenin modüllerini
     * ArchitectureTest denetler.
     *
     * @param  class-string  $class
     * @return array<string,class-string> yöntem → eksik arayüz
     */
    public static function missingHooks(string $class): array
    {
        $out = [];
        foreach (self::HOOKS as $method => $interface) {
            if (method_exists($class, $method) && (new \ReflectionMethod($class, $method))->isPublic() && ! is_subclass_of($class, $interface)) {
                $out[$method] = $interface;
            }
        }

        return $out;
    }
}
