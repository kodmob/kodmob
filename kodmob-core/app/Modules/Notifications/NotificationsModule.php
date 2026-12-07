<?php

namespace App\Modules\Notifications;

use App\Core\Health\Health;
use App\Core\Hooks\ProvidesHealth;
use App\Core\Hooks\ProvidesSettings;
use App\Core\Hooks\ProvidesWidgets;
use App\Core\Hooks\Schedules;
use App\Core\Module;
use App\Core\Push\Fcm;
use App\Core\Push\PushSubscriptions;
use App\Core\Push\VapidKeys;
use App\Core\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

/**
 * Panel bildirimleri (üst bardaki zil): tablo, uçlar ve olay dinleyicileri.
 * Modüller `NotificationService::notifyCapable()` ile bildirimi yetkisi olanlara bırakır (ör. Talepler: yeni talep).
 * Uçlar: NotificationController.
 */
final class NotificationsModule extends Module implements ProvidesHealth, ProvidesSettings, ProvidesWidgets, Schedules
{
    /** Genel bakış: kişinin okunmamış bildirimleri. */
    public function widgets(): array
    {
        return [
            ['key' => 'notifications', 'label' => 'Bildirimler', 'icon' => 'bell', 'type' => 'list', 'size' => 'sm', 'order' => 15,
                'link' => ['route' => 'notifications', 'label' => 'Tümü'],
                'data' => static function (array $ctx) {
                    $page = (new NotificationService)->page((int) $ctx['user'], 1, 5, 'unread');

                    return ['empty' => 'Okunmamış bildiriminiz yok.', 'note' => $page['unread'] ? $page['unread'].' okunmamış bildirim.' : '', 'items' => array_map(static fn ($n) => [
                        'title' => $n['title'], 'meta' => $n['message'], 'time' => $n['created_at'], 'url' => $n['url'] ?: null,
                    ], $page['items'])];
                }],
        ];
    }

    /** Sistem Ayarları › Anlık bildirim: telefon uygulamasının Firebase servis hesabı (her projenin kendisi). */
    public function settings(): array
    {
        return [
            new SettingDefinition(Fcm::CREDENTIALS, 'string', '', 'Firebase servis hesabı (JSON)', 'Anlık bildirim',
                'Telefon uygulamasına bildirim için (Firebase Cloud Messaging). Firebase konsolu › Proje ayarları › Hizmet hesapları › Yeni özel anahtar oluştur; indirilen JSON dosyasının tamamını yapıştırın. Mühürlü saklanır, bir daha gösterilmez. Boşsa bildirimler yalnızca tarayıcıya gider.',
                format: 'secret', scope: 'system'),
        ];
    }

    /** Sistem Sağlığı: anlık bildirim (tarayıcı anahtarı, telefon uygulaması, kaç cihaz). */
    public function health(): array
    {
        $flags = [];
        $ready = VapidKeys::publicKey() !== null;
        if (! $ready) {
            $flags[] = Health::flag('warn', "Anlık bildirim anahtarı üretilemedi: sunucunun openssl'i P-256 eğrisini desteklemiyor.", 'Hosting firmasından PHP openssl eklentisinin güncel olmasını isteyin; zildeki bildirimler çalışmaya devam eder.');
        }
        $https = str_starts_with((string) config('app.url'), 'https://');
        if ($ready && ! $https) {
            $flags[] = Health::flag('info', 'Anlık bildirim yalnızca https adresinde çalışır.', '.env APP_URL https:// ile başlamalı (yerel 127.0.0.1 hariç).');
        }
        if (($problem = Fcm::problem()) !== null) {
            $flags[] = Health::flag('warn', $problem, 'Sistem Ayarları › Anlık bildirim › Firebase servis hesabı.');
        }

        return [Health::section('push', 'Anlık bildirim', 'bell', [
            ['Durum', $ready ? 'Hazır' : 'Kullanılamıyor'],
            ['Telefon uygulaması (FCM)', Fcm::configured() ? 'Ayarlı' : 'Ayarlı değil'],
            ['Açık cihaz (panel)', (string) PushSubscriptions::count('user')],
            ['Açık cihaz (üyeler, uygulama)', PushSubscriptions::count('member').' ('.PushSubscriptions::count('member', 'fcm').')'],
        ], $flags, ['link' => ['route' => 'notifications', 'label' => 'Bildirimler']])];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(static fn () => (new NotificationService)->prune())->name('notifications:prune')->dailyAt('03:20');
    }
}
