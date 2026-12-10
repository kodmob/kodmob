<?php

namespace App\Core\Sms;

use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\MessageCatalog;

/**
 * SMS gönderimi: metni denetler, numaraları düzeltir (tekrarları atar), sağlayıcıyla tek istekte gönderir ve her
 * alıcıyı gönderim kaydına (SmsLog) yazar. Hemen gönderir (kuyruksuz): sağlayıcının hatası (kredi bitti, başlık
 * tanımsız…) paneldeki kişiye o anda gösterilir.
 *
 *   Sms::send([['to' => '0532 123 45 67', 'name' => 'Ayşe']], 'Toplantı 15:00\'te.', 'user.message');
 *
 * Sağlayıcı zinciri (SmsSettings::chain(): birincil, yedek): birincil gönderemezse aynı istekte yedek dener; ikisi de
 * gönderemezse ikisinin hatası birlikte. `fallbackFirst`: yedekten başlar (ör. kod yeniden istendi: birincil isteği
 * kabul edip telefon kapalı olduğu için göndermemiş olabilir). `via`: yalnızca o sağlayıcı (panelde deneme).
 * Her deneme sağlayıcısıyla kayda geçer. Mesaj metni hiçbir yerde saklanmaz.
 */
final class Sms
{
    /**
     * @param  list<array{to:string,name?:string}>  $recipients
     * @return array{sent:int,job:string,provider:string,parts:int,encoding:string,invalid:list<array{name:string,to:string}>}
     */
    public static function send(array $recipients, string $text, string $kind, bool $fallbackFirst = false, ?string $via = null): array
    {
        $info = self::check($text);
        $chain = $via !== null ? [$via] : SmsSettings::chain();
        if ($chain === []) {
            SmsSettings::gateway();
        }
        $chain = $fallbackFirst ? array_reverse($chain) : $chain;
        // Sağlayıcı kapalı ya da eksikse (via) numaralardan önce söylenir.
        $gateways = [$chain[0] => SmsSettings::gateway($chain[0])];

        $valid = [];
        $invalid = [];
        foreach ($recipients as $recipient) {
            $number = SmsText::number((string) ($recipient['to'] ?? ''));
            if ($number === null) {
                $invalid[] = ['name' => (string) ($recipient['name'] ?? ''), 'to' => (string) ($recipient['to'] ?? '')];

                continue;
            }
            $valid[$number] ??= (string) ($recipient['name'] ?? '');
        }
        if (! $valid) {
            throw ValidationException::field('to', count($recipients) === 1 ? 'Geçerli bir cep telefonu numarası yazın (ör. 0532 123 45 67).' : 'Alıcıların hiçbirinin geçerli cep telefonu numarası yok.');
        }

        $failed = [];
        foreach ($chain as $key) {
            try {
                $gateway = $gateways[$key] ?? SmsSettings::gateway($key);
                $job = $gateway->send(array_map('strval', array_keys($valid)), $info['text'], $info['encoding']);
            } catch (DomainException $e) {
                foreach ($valid as $number => $name) {
                    SmsLog::record((string) $number, $name, $kind, false, $info['parts'], null, $e->getMessage(), $key);
                }
                $failed[$key] = $e;

                continue;
            }
            foreach ($valid as $number => $name) {
                SmsLog::record((string) $number, $name, $kind, true, $info['parts'], $job, null, $key);
            }

            return ['sent' => count($valid), 'job' => $job, 'provider' => $key, 'parts' => $info['parts'], 'encoding' => $info['encoding'], 'invalid' => $invalid];
        }
        if (count($failed) === 1) {
            throw reset($failed);
        }
        $reasons = array_map(static fn (string $key, DomainException $e) => MessageCatalog::text(SmsSettings::label($key)).' → '.$e->getMessage(), array_keys($failed), $failed);

        throw new DomainException('km_sms_failed', MessageCatalog::format('SMS gönderilemedi. {reasons}', ['reasons' => implode(' · ', $reasons)]), 502);
    }

    /**
     * Metni gönderilebilir mi diye denetler.
     *
     * @return array{text:string,encoding:string,length:int,parts:int,per_part:int,unsupported:list<string>}
     */
    public static function check(string $text): array
    {
        $info = SmsText::analyze($text);
        if ($info['text'] === '') {
            throw ValidationException::field('message', 'Mesajı yazın.');
        }
        if ($info['unsupported']) {
            throw ValidationException::field('message', MessageCatalog::format('Şu karakterler SMS ile gönderilemez: {chars}. Silin ya da harfle yazın.', ['chars' => implode(' ', $info['unsupported'])]));
        }
        if ($info['parts'] > SmsText::MAX_PARTS) {
            throw ValidationException::field('message', MessageCatalog::format('Mesaj en fazla {count} SMS boyunda olabilir; kısaltın.', ['count' => SmsText::MAX_PARTS]));
        }

        return $info;
    }
}
