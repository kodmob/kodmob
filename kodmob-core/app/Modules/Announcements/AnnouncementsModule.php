<?php

namespace App\Modules\Announcements;

use App\Core\Hooks\ErasesPersonalData;
use App\Core\Hooks\ProvidesEvents;
use App\Core\Hooks\ProvidesPersonalData;
use App\Core\Hooks\ProvidesSettings;
use App\Core\Hooks\Schedules;
use App\Core\Module;
use App\Core\Push\Fcm;
use App\Core\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;

/**
 * Duyurular (6.0, K39; çatının özelliği): yönetimde Duyurular sayfası, app'te açılır pencere ve liste (Announcements,
 * AnnouncementsController). Telefon uygulamasının Firebase servis hesabı Duyurular'ın ayarlarında durur; anahtar
 * (`push.fcm_credentials`, çekirdeğin Push'u) bütün anlık bildirimlerin ortak anahtarıdır, yalnızca ekrandaki yeri burası.
 */
final class AnnouncementsModule extends Module implements ErasesPersonalData, ProvidesEvents, ProvidesPersonalData, ProvidesSettings, Schedules
{
    public const GROUP = 'Duyurular';

    public function events(): array
    {
        return [
            'announcements.created' => ['Duyuru eklendi', 'success'],
            'announcements.updated' => ['Duyuru güncellendi', 'primary'],
            'announcements.deleted' => ['Duyuru silindi', 'danger'],
        ];
    }

    /** Duyurular › Ayarlar: telefon uygulamasının Firebase servis hesabı (her projenin kendisi; yalnızca Sistem Yöneticisi). */
    public function settings(): array
    {
        return [
            new SettingDefinition(Fcm::CREDENTIALS, 'string', '', 'Firebase servis hesabı (JSON)', self::GROUP,
                'Telefon uygulamasına anlık bildirim için (Firebase Cloud Messaging): duyurular, mesajlar ve öbür bildirimler bu anahtarla gider. Firebase konsolu › Proje ayarları › Hizmet hesapları › Yeni özel anahtar oluştur; indirilen JSON dosyasının tamamını yapıştırın. Mühürlü saklanır, bir daha gösterilmez. Boşsa bildirimler yalnızca tarayıcıya gider.',
                format: 'secret', scope: 'system'),
        ];
    }

    /** Zamanlanmış duyuru yayına girince anlık bildirimi (kaydederken yayındaysa hemen gider). */
    public function schedule(Schedule $schedule): void
    {
        $schedule->call(static fn () => Announcements::announceDue())->name('announcements:announce')->everyFiveMinutes();
    }

    /** Kişinin okuduğu duyurular (KVKK, K58). */
    public function personalData(int $userId): array
    {
        return ['announcement_reads' => DB::table('announcement_reads as r')->join('announcements as a', 'a.id', '=', 'r.announcement_id')
            ->where('r.user_id', $userId)->orderBy('r.read_at')->get(['a.title', 'r.read_at'])
            ->map(static fn ($row) => (array) $row)->all()];
    }

    public function erasePersonalData(int $userId): void
    {
        DB::table('announcement_reads')->where('user_id', $userId)->delete();
    }
}
