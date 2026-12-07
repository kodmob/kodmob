<?php

namespace App\Modules\Content;

use App\Core\Health\Health;
use App\Core\Hooks\ProvidesHealth;
use App\Core\Hooks\ProvidesSteps;
use App\Core\Hooks\Schedules;
use App\Core\Module;
use App\Core\Security\Capability;
use App\Core\Support\Clock;
use Illuminate\Console\Scheduling\Schedule;

/**
 * İçerik ve yedek (çekirdek): içerik türlerinin ortak uçları, ziyaretçinin sayfa verisi (PageData), sayfa metinleri,
 * tam yedek ve geri yükleme (Backup), otomatik yedek (AutoBackup), aktarım (Transfer). Türlerin kendisi
 * Core\Content'te; modüller tür ve yedek parçası kancalarıyla katılır.
 */
final class ContentModule extends Module implements ProvidesHealth, ProvidesSteps, Schedules
{
    public function steps(): array
    {
        return [
            ['key' => 'backup', 'order' => 60, 'label' => 'Otomatik yedeği açın', 'hint' => 'Her gün yedek; mümkünse uzak depoya da (şifreli).',
                'done' => (bool) AutoBackup::settings()['enabled'], 'route' => 'settings', 'tab' => 'backup', 'can' => Capability::MANAGE_BACKUPS],
        ];
    }

    /** Otomatik yedek (Ayarlar › Yedekleme): saatte bir bakılır, sırası geldiyse alınır. */
    public function schedule(Schedule $schedule): void
    {
        $schedule->call(static fn () => AutoBackup::runIfDue())->name('backup:auto')->hourly()->withoutOverlapping(60);
    }

    public function health(): array
    {
        $s = AutoBackup::settings();
        $items = AutoBackup::list();
        $flags = [];
        if (! $s['enabled']) {
            $flags[] = Health::flag('warn', 'Otomatik yedek kapalı.', 'Ayarlar › Yedekleme\'den günlük yedeği açın; mümkünse uzak depoya da gönderin.');
        } elseif ($s['last_status'] === 'failed') {
            $flags[] = Health::flag('critical', 'Son otomatik yedek alınamadı: '.mb_substr((string) $s['last_error'], 0, 200));
        } elseif ($s['last_at'] && Clock::carbon((string) $s['last_at'])->diffInHours(Clock::carbon(Clock::now()), true) > ($s['frequency'] === 'weekly' ? 336 : 48)) {
            $flags[] = Health::flag('warn', 'Son otomatik yedek '.Clock::local((string) $s['last_at']).' tarihli: zamanında alınmıyor.', 'Cron\'un çalıştığını kontrol edin (Arka plan kartı).');
        }
        if ($s['remote'] && $s['passphrase'] === '') {
            $flags[] = Health::flag('critical', 'Uzak depo açık ama yedek şifresi yok: yedek uzak depoya gönderilmiyor.', 'Ayarlar › Yedekleme\'de yedek şifresi girin (uzak depoya giden yedek şifrelenir).');
        }
        if ($s['enabled'] && ! $s['remote']) {
            $flags[] = Health::flag('info', 'Yedekler yalnızca bu sunucuda: sunucuyla birlikte kaybolabilir.', 'Uzak depoyu (S3 uyumlu) açın.');
        }

        return [Health::section('backup', 'Yedekleme', 'download', [
            ['Otomatik yedek', $s['enabled'] ? ($s['frequency'] === 'weekly' ? 'Haftada bir' : 'Her gün').' · son '.$s['keep'].' saklanır' : 'Kapalı'],
            ['Son yedek', $s['last_at'] ? Clock::local((string) $s['last_at']).' · '.($s['last_status'] === 'failed' ? 'hata' : 'tamam') : 'Yok'],
            ['Uzak depo', $s['remote'] ? ($s['passphrase'] !== '' ? 'Açık · şifreli' : 'Açık · şifre yok') : 'Kapalı'],
            ['Saklanan', count($items).' yedek · '.Health::mb(array_sum(array_column($items, 'size')))],
        ], $flags, ['link' => ['route' => 'settings', 'tab' => 'backup', 'label' => 'Yedekleme'], 'order' => 70])];
    }
}
