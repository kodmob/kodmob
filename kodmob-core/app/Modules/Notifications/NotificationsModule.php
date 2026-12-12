<?php

namespace App\Modules\Notifications;

use App\Core\Health\Health;
use App\Core\Hooks\ErasesPersonalData;
use App\Core\Hooks\ProvidesHealth;
use App\Core\Hooks\ProvidesPersonalData;
use App\Core\Hooks\ProvidesWidgets;
use App\Core\Hooks\Schedules;
use App\Core\Http\CursorQuery;
use App\Core\Http\MessageCatalog;
use App\Core\Module;
use App\Core\Push\Fcm;
use App\Core\Push\PushSubscriptions;
use App\Core\Push\VapidKeys;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;

/**
 * Bildirimler (üst bardaki zil; yönetimde ve app'te ayrı, K56): tablo, uçlar, anlık bildirim.
 * Modüller `NotificationService::notifyCapable()` ile bildirimi yetkisi olanlara bırakır (yönetimin zili; ör. Talepler:
 * yeni talep), `create()` ile kişiye (app'in zili). Uçlar: NotificationController, PushController.
 */
final class NotificationsModule extends Module implements ErasesPersonalData, ProvidesHealth, ProvidesPersonalData, ProvidesWidgets, Schedules
{
    /** Yönetimin Genel bakışı: kişinin yönetimdeki okunmamış bildirimleri. */
    public function widgets(): array
    {
        return [
            ['key' => 'notifications', 'surface' => 'both', 'label' => 'Bildirimler', 'icon' => 'bell', 'type' => 'list', 'size' => 'sm', 'order' => 15,
                'link' => ['route' => 'notifications', 'label' => 'Tümü'],
                'data' => static function (array $ctx) {
                    $page = (new NotificationService)->feed((int) $ctx['user'], new CursorQuery(null, 5), 'unread', '', 'manage');

                    return ['empty' => MessageCatalog::text('Okunmamış bildiriminiz yok.'), 'note' => $page['unread'] ? MessageCatalog::format('{count} okunmamış bildirim.', ['count' => $page['unread']]) : '', 'items' => array_map(static fn ($n) => [
                        'title' => $n['title'], 'meta' => $n['message'], 'time' => $n['created_at'], 'url' => $n['url'] ?: null,
                    ], $page['items'])];
                }],
        ];
    }

    /** Sistem Sağlığı: anlık bildirim (tarayıcı anahtarı, telefon uygulaması, kaç cihaz). */
    public function health(): array
    {
        $flags = [];
        $ready = VapidKeys::publicKey() !== null;
        if (! $ready) {
            $flags[] = Health::flag('warn', MessageCatalog::text('Anlık bildirim anahtarı üretilemedi: sunucunun openssl\'i P-256 eğrisini desteklemiyor.'), MessageCatalog::text('Hosting firmasından PHP openssl eklentisinin güncel olmasını isteyin; zildeki bildirimler çalışmaya devam eder.'));
        }
        $https = str_starts_with((string) config('app.url'), 'https://');
        if ($ready && ! $https) {
            $flags[] = Health::flag('info', MessageCatalog::text('Anlık bildirim yalnızca https adresinde çalışır.'), MessageCatalog::text('.env APP_URL https:// ile başlamalı (yerel 127.0.0.1 hariç).'));
        }
        if (($problem = Fcm::problem()) !== null) {
            $flags[] = Health::flag('warn', $problem, MessageCatalog::text('Duyurular › Ayarlar › Firebase servis hesabı.'));
        }

        return [Health::section('push', MessageCatalog::text('Anlık bildirim'), 'bell', [
            [MessageCatalog::text('Durum'), $ready ? MessageCatalog::text('Hazır') : MessageCatalog::text('Kullanılamıyor')],
            [MessageCatalog::text('Telefon uygulaması (FCM)'), Fcm::configured() ? MessageCatalog::text('Ayarlı') : MessageCatalog::text('Ayarlı değil')],
            [MessageCatalog::text('Açık cihaz (panel)'), (string) PushSubscriptions::count('user')],
            [MessageCatalog::text('Açık cihaz (üyeler, uygulama)'), PushSubscriptions::count('member').' ('.PushSubscriptions::count('member', 'fcm').')'],
        ], $flags, ['link' => ['route' => 'notifications', 'label' => MessageCatalog::text('Bildirimler')]])];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(static fn () => (new NotificationService)->prune())->name('notifications:prune')->dailyAt('03:20');
    }

    /** Kişinin bildirimleri ve anlık bildirim cihazları (KVKK, K58). */
    public function personalData(int $userId): array
    {
        return [
            'notifications' => DB::table('notifications')->where('user_id', $userId)->orderBy('id')->get(['title', 'message', 'url', 'is_read', 'created_at'])
                ->map(static fn ($row) => (array) $row)->all(),
            'push_devices' => DB::table('push_subscriptions')->where('owner_type', 'user')->where('owner_id', $userId)->orderBy('id')->get(['kind', 'user_agent', 'created_at'])
                ->map(static fn ($row) => (array) $row)->all(),
        ];
    }

    public function erasePersonalData(int $userId): void
    {
        DB::table('notifications')->where('user_id', $userId)->delete();
        DB::table('push_subscriptions')->where('owner_type', 'user')->where('owner_id', $userId)->delete();
    }
}
