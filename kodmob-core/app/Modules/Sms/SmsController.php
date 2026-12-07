<?php

namespace App\Modules\Sms;

use App\Core\Http\Controller;
use App\Core\Sms\Sms;
use App\Core\Sms\SmsLog;
use App\Core\Sms\SmsSettings;
use App\Core\Support\SiteManifest;
use Illuminate\Http\Request;

/**
 * Ayarlar > SMS: sağlayıcı ayarları, bağlantı denemesi (onaylı başlıklar), deneme SMS'i ve son
 * gönderimler. Yetki: km_manage_sms (SmsModule).
 *
 *   GET  /system/sms            ayarlar + son gönderimler
 *   PUT  /system/sms            kaydet
 *   POST /system/sms/senders    kayıtlı ayarlarla bağlan, onaylı gönderici başlıklarını getir (kredi harcamaz)
 *   POST /system/sms/test       { to, message? } deneme SMS'i (hemen; sağlayıcının hatası döner)
 */
final class SmsController extends Controller
{
    public function show(): array
    {
        return SmsSettings::view() + ['log' => SmsLog::recent()];
    }

    public function save(Request $request): array
    {
        return SmsSettings::save($this->input($request)) + ['log' => SmsLog::recent()];
    }

    /** Bağlantıyı dener: onaylı başlıklar (NetGSM) ya da hesaptaki telefonlar (httpSMS). `provider` yoksa birincil. */
    public function senders(Request $request): array
    {
        $provider = trim((string) ($this->input($request)['provider'] ?? ''));

        return ['senders' => SmsSettings::gateway($provider !== '' ? $provider : null)->senders()];
    }

    /** Deneme SMS'i: `provider` verilirse yalnızca o sağlayıcıyla, yoksa zincirle (yedeğe geçiş dahil). */
    public function test(Request $request): array
    {
        $input = $this->input($request);
        $message = trim((string) ($input['message'] ?? '')) ?: SiteManifest::siteName().' panelinden deneme SMS\'i. Size ulaştıysa SMS ayarları çalışıyor.';
        $provider = trim((string) ($input['provider'] ?? ''));
        $result = Sms::send([['to' => (string) ($input['to'] ?? ''), 'name' => 'Deneme']], $message, 'test', via: $provider !== '' ? $provider : null);

        return $result + ['log' => SmsLog::recent()];
    }
}
