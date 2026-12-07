<?php

namespace App\Modules\Sites;

use App\Core\Health\Health;
use App\Core\Hooks\ProvidesCapabilities;
use App\Core\Hooks\ProvidesHealth;
use App\Core\Module;
use App\Core\Security\Capability;
use App\Core\Sites\SiteRegistry;
use App\Core\Sites\Sites;

/**
 * Çok proje (isteğe bağlı araç): aynı kurulumdan alt siteler ve Site Sihirbazı (SitesController); yalnızca ana
 * projede yönetilir (yetkisi alt sitede yok). Site bağlamı, alt sitenin veritabanı ve zamanlanmış görevleri
 * çekirdekte (Core\Sites; her istekte). Sistem Sağlığı'nda alt sitelerin kartı.
 */
final class SitesModule extends Module implements ProvidesCapabilities, ProvidesHealth
{
    public function capabilities(): array
    {
        return [Capability::MANAGE_SITES => ['label' => 'Alt siteler: oluşturma, alan adları, güncelleme', 'group' => 'Yönetim', 'main' => true]];
    }

    public function health(): array
    {
        $sites = Sites::isMain() ? SiteRegistry::list() : [];
        if ($sites === []) {
            return [];
        }
        $flags = [];
        foreach ($sites as $site) {
            $st = $site['status'];
            if ($st['error'] !== '') {
                $flags[] = Health::flag('critical', $site['name'].': '.$st['error']);
            } elseif ($st['pending'] > 0) {
                $flags[] = Health::flag('warn', $site['name'].': '.$st['pending'].' tablo güncellemesi bekliyor.', 'Siteler › Tabloları güncelle.');
            } elseif ($st['admins'] === 0) {
                $flags[] = Health::flag('warn', $site['name'].': aktif yöneticisi yok.');
            }
        }

        return [Health::section('sites', 'Alt siteler', 'layers', [
            ['Alt site', (string) count($sites)],
            ['Hazır', (string) count(array_filter($sites, static fn ($s) => $s['status']['ok']))],
        ], $flags, ['link' => ['route' => 'sites', 'tab' => null, 'label' => 'Siteler'], 'order' => 80])];
    }
}
