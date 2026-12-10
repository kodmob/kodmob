<?php

namespace App\Modules\Content;

use App\Core\Content\ContentRepository;
use App\Core\Content\ContentReviewed;
use App\Core\Content\Types;
use App\Core\Health\Health;
use App\Core\Hooks\Boots;
use App\Core\Hooks\ErasesPersonalData;
use App\Core\Hooks\ProvidesHealth;
use App\Core\Hooks\ProvidesPersonalData;
use App\Core\Hooks\ProvidesSteps;
use App\Core\Hooks\Schedules;
use App\Core\Http\MessageCatalog;
use App\Core\Module;
use App\Core\Security\Capability;
use App\Core\Support\Clock;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * İçerik ve yedek (çekirdek): içerik türlerinin ortak uçları, ziyaretçinin sayfa verisi (PageData), sayfa metinleri,
 * tam yedek ve geri yükleme (Backup), otomatik yedek (AutoBackup), aktarım (Transfer). Türlerin kendisi
 * Core\Content'te; modüller tür ve yedek parçası kancalarıyla katılır.
 */
final class ContentModule extends Module implements Boots, ErasesPersonalData, ProvidesHealth, ProvidesPersonalData, ProvidesSteps, Schedules
{
    public function steps(): array
    {
        return [
            ['key' => 'backup', 'order' => 60, 'label' => 'Otomatik yedeği açın', 'hint' => 'Her gün yedek; mümkünse uzak depoya da (şifreli).',
                'done' => (bool) AutoBackup::settings()['enabled'], 'route' => 'settings', 'tab' => 'backup', 'can' => Capability::MANAGE_BACKUPS],
        ];
    }

    /** Otomatik yedek (Ayarlar › Yedekleme): saatte bir bakılır, sırası geldiyse alınır. */
    public function boot(): void
    {
        // Üye kaydının onayı ya da reddi sahibine (app'in zilinde; 4b2).
        Event::listen(ContentReviewed::class, static fn (ContentReviewed $event) => MemberEntry::notifyOwner($event));
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(static fn () => AutoBackup::runIfDue())->name('backup:auto')->hourly()->withoutOverlapping(60);
        // Kısa formdan yüklenip hiçbir kayda bağlanmamış görseller (K69; kotayı tutmasın).
        $schedule->call(static fn () => MemberEntry::orphans())->name('content:member-orphans')->daily()->withoutOverlapping(30);
    }

    public function health(): array
    {
        $s = AutoBackup::settings();
        $items = AutoBackup::list();
        $flags = [];
        if (! $s['enabled']) {
            $flags[] = Health::flag('warn', MessageCatalog::text('Otomatik yedek kapalı.'), MessageCatalog::text('Ayarlar › Yedekleme\'den günlük yedeği açın; mümkünse uzak depoya da gönderin.'));
        } elseif ($s['last_status'] === 'failed') {
            $flags[] = Health::flag('critical', MessageCatalog::format('Son otomatik yedek alınamadı: {error}', ['error' => mb_substr((string) $s['last_error'], 0, 200)]));
        } elseif ($s['last_at'] && Clock::carbon((string) $s['last_at'])->diffInHours(Clock::carbon(Clock::now()), true) > ($s['frequency'] === 'weekly' ? 336 : 48)) {
            $flags[] = Health::flag('warn', MessageCatalog::format('Son otomatik yedek {time} tarihli: zamanında alınmıyor.', ['time' => Clock::local((string) $s['last_at'])]), MessageCatalog::text('Cron\'un çalıştığını kontrol edin (Arka plan kartı).'));
        }
        if ($s['remote'] && $s['passphrase'] === '') {
            $flags[] = Health::flag('critical', MessageCatalog::text('Uzak depo açık ama yedek şifresi yok: yedek uzak depoya gönderilmiyor.'), MessageCatalog::text('Ayarlar › Yedekleme\'de yedek şifresi girin (uzak depoya giden yedek şifrelenir).'));
        }
        if ($s['enabled'] && ! $s['remote']) {
            $flags[] = Health::flag('info', MessageCatalog::text('Yedekler yalnızca bu sunucuda: sunucuyla birlikte kaybolabilir.'), MessageCatalog::text('Uzak depoyu (S3 uyumlu) açın.'));
        }

        return [Health::section('backup', MessageCatalog::text('Yedekleme'), 'download', [
            [MessageCatalog::text('Otomatik yedek'), $s['enabled'] ? ($s['frequency'] === 'weekly' ? MessageCatalog::text('Haftada bir') : MessageCatalog::text('Her gün')).' · '.MessageCatalog::format('son {count} saklanır', ['count' => $s['keep']]) : MessageCatalog::text('Kapalı')],
            [MessageCatalog::text('Son yedek'), $s['last_at'] ? Clock::local((string) $s['last_at']).' · '.($s['last_status'] === 'failed' ? MessageCatalog::text('hata') : MessageCatalog::text('tamam')) : MessageCatalog::text('Yok')],
            [MessageCatalog::text('Uzak depo'), $s['remote'] ? ($s['passphrase'] !== '' ? MessageCatalog::text('Açık · şifreli') : MessageCatalog::text('Açık · şifre yok')) : MessageCatalog::text('Kapalı')],
            [MessageCatalog::text('Saklanan'), MessageCatalog::format('{count} yedek', ['count' => count($items)]).' · '.Health::mb(array_sum(array_column($items, 'size')))],
        ], $flags, ['link' => ['route' => 'settings', 'tab' => 'backup', 'label' => MessageCatalog::text('Yedekleme')], 'order' => 70])];
    }

    /** Kişinin içerik kayıtları (sahibi olduğu; çöptekiler yok): tür, başlık, durum, tarih (KVKK, K58). */
    public function personalData(int $userId): array
    {
        $out = [];
        foreach (Types::all() as $type) {
            $rows = DB::table('contents')->where('owner_type', 'user')->where('owner_id', $userId)->where('type', $type->postType())->whereNull('deleted_at')
                ->orderBy('id')->get(['title', 'status', 'created_at', 'updated_at']);
            foreach ($rows as $row) {
                $out[] = ['type' => $type->labels()[1], 'title' => (string) $row->title, 'status' => (string) $row->status, 'created_at' => $row->created_at, 'updated_at' => $row->updated_at];
            }
        }

        return ['content' => $out];
    }

    /**
     * Kişinin kayıtları Silinenler'e gider (sitede görünmez) ve kişiden ayrılır: çöpteki kayıt sahipsiz kalır, geri
     * yüklenirse yalnızca "herkesin içeriği" yetkisiyle görünür.
     */
    public function erasePersonalData(int $userId): void
    {
        foreach (Types::all() as $type) {
            foreach (ContentRepository::owned($type->postType(), 'user', $userId, PHP_INT_MAX) as $record) {
                $type->delete($record->id);
            }
        }
        DB::table('contents')->where('owner_type', 'user')->where('owner_id', $userId)->update(['owner_type' => null, 'owner_id' => null]);
        ContentRepository::forget();
    }
}
