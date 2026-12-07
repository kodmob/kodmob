<?php

namespace App\Modules\System;

use App\Core\Hooks\ProvidesSettings;
use App\Core\Hooks\ProvidesSteps;
use App\Core\Hooks\ProvidesWidgets;
use App\Core\Hooks\Schedules;
use App\Core\Module;
use App\Core\Security\Capability;
use App\Core\Settings\SettingDefinition;
use App\Core\Sites\Sites;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;

/**
 * Sistem (çekirdek): sistem uçları (SystemController: ayarlar, e-posta sunucusu, arka plan işleri), Araç Pazarı
 * (ToolsController), Sistem Sağlığı (HealthController; kartları modüllerin `health()`'i), panel dili, panel araması,
 * paketlerin panel dosyaları. İşlem geçmişinin okunur adları (Core\Activity\ActivityCatalog) açılışta modüllerden önce.
 */
final class SystemModule extends Module implements ProvidesSettings, ProvidesSteps, ProvidesWidgets, Schedules
{
    /** Genel bakış kartları (DashboardWidgets). */
    public function widgets(): array
    {
        return DashboardWidgets::widgets();
    }

    /** Sıradaki adımlar: e-posta denemesi (ayar ana projede). */
    public function steps(): array
    {
        if (! Sites::isMain()) {
            return [];
        }

        return [['key' => 'mail', 'order' => 50, 'label' => 'E-postayı deneyin', 'hint' => 'Talepler ve bildirimler e-postayla gider: Deneme gönder ile gelip gelmediğine bakın.',
            'done' => DB::table('mail_log')->where('status', 'sent')->exists(), 'route' => 'settings', 'tab' => 'mail', 'can' => Capability::MANAGE_SETTINGS]];
    }

    public function settings(): array
    {
        $g = 'Sistem sağlığı';

        return [
            new SettingDefinition(HealthReport::TO, 'string', (string) config('kodmob.health_report_to', ''), 'Rapor alıcısı', $g, 'Sistem Sağlığı › Bildir bu adrese gider (ör. sitenin teknik servisi). Boşsa gönderilmez.'),
            new SettingDefinition(HealthReport::MONTHLY, 'bool', false, 'Ayda bir kendiliğinden gönder', $g, 'Her ayın 1\'inde sağlık özeti rapor alıcısına gider. Yalnızca kartların özeti gider; içerik ya da kişisel veri gitmez.'),
        ];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(static fn () => HealthReport::monthly())->name('health:monthly')->monthlyOn(1, '09:00');
    }
}
