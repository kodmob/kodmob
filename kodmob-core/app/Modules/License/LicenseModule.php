<?php

namespace App\Modules\License;

use App\Core\Health\Health;
use App\Core\License\Licenses;
use App\Core\Module;
use Illuminate\Console\Scheduling\Schedule;

/**
 * Lisans kilidi (çekirdek modül; docs/lisans-kilidi-raporu.md): yetki, işlem geçmişi başlıkları, Sistem Sağlığı
 * kartı ve günlük kira yenilemesi. Mantık Core\License'ta (Licenses, LicenseGate, LicenseAudit, LicenseServer).
 */
final class LicenseModule extends Module
{
    public const MANAGE = 'km_manage_license';

    public function capabilities(): array
    {
        return [self::MANAGE => ['label' => 'Lisans: anahtar girme, yenileme, kira dosyası', 'group' => 'Yönetim']];
    }

    public function events(): array
    {
        $product = static fn (array $p) => trim(($p['product'] ?? '').' '.($p['key'] ?? ''));

        return [
            'license.key_saved' => ['Lisans anahtarı girildi', 'success', $product],
            'license.key_removed' => ['Lisans anahtarı kaldırıldı', 'warning', $product],
            'license.refreshed' => ['Lisans yenilendi', 'neutral', static fn (array $p) => (int) ($p['count'] ?? 0).' ürün'.(($p['errors'] ?? 0) ? ' · '.$p['errors'].' hata' : '')],
            'license.lease_imported' => ['Lisans kira dosyası yüklendi', 'neutral', $product],
        ];
    }

    public function health(): array
    {
        if (! Licenses::enforced()) {
            return [];
        }
        $items = Licenses::summary()['items'];
        if ($items === []) {
            return [];
        }
        $flags = [];
        $rows = [];
        foreach ($items as $item) {
            $rows[] = [$item['label'], $item['message'].($item['expires_at'] ? ' · bitiş '.$item['expires_at'] : '')];
            if ($item['effect'] !== 'allow') {
                $flags[] = Health::flag($item['effect'] === 'blocked' ? 'critical' : 'warn', $item['label'].': '.$item['message'], 'Lisans ekranından anahtarı girin ya da yenileyin.');
            } elseif ($item['warn']) {
                $flags[] = Health::flag('info', $item['label'].': '.$item['warn']);
            }
        }

        return [Health::section('license', 'Lisans', 'key', $rows, $flags, ['order' => 15, 'link' => ['route' => 'license', 'label' => 'Lisans']])];
    }

    /** Kilit açıkken günde bir kira yenilemesi (internet yoksa sessizce geçer; kira süresi + hoşgörü boyunca açık). */
    public function schedule(Schedule $schedule): void
    {
        $schedule->call(static function (): void {
            if (Licenses::enforced()) {
                Licenses::refresh();
            }
        })->name('license:refresh')->dailyAt('04:10');
    }
}
