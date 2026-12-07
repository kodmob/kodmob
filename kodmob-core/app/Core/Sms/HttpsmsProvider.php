<?php

namespace App\Core\Sms;

/**
 * httpSMS (NdoleStudio/httpsms, açık kaynak): SMS'i kendi Android telefonunuz, hattınızın tarifesiyle gönderir. Telefona
 * httpSMS uygulaması kurulur, hesabın API anahtarı buraya yazılır. Sunucu adresi httpSMS'in bulutu ya da kendi
 * sunucunuz. Telefon kapalıysa ya da internete bağlı değilse istek kabul edilir ama SMS gitmez: yedek sağlayıcı
 * (SmsSettings `fallback`) seçilmesi önerilir; kod yeniden istenince yedekten gider (Sms::send `fallbackFirst`).
 */
final class HttpsmsProvider implements SmsProvider
{
    public function key(): string
    {
        return 'httpsms';
    }

    public function label(): string
    {
        return 'httpSMS';
    }

    public function help(): string
    {
        return 'SMS kendi Android telefonunuzdan, hattınızın tarifesiyle gider: telefona httpSMS uygulamasını kurun, httpsms.com\'da hesap açıp API anahtarını buraya yazın. Telefon kapalıysa ya da internete bağlı değilse SMS gitmez; yedek sağlayıcı seçin.';
    }

    public function fields(): array
    {
        return [
            ['key' => 'api_key', 'label' => 'API anahtarı', 'type' => 'secret', 'required' => true],
            ['key' => 'from', 'label' => 'Telefon numarası', 'type' => 'text', 'required' => true, 'max' => 30, 'placeholder' => '0532 123 45 67', 'sender' => true,
                'message' => 'httpSMS uygulamasının kurulu olduğu telefonun numarasını yazın.',
                'help' => 'httpSMS uygulamasının kurulu olduğu telefonun numarası. "Bağlantıyı dene" hesaptaki telefonları getirir.'],
            ['key' => 'url', 'label' => 'Sunucu adresi', 'type' => 'text', 'max' => 200, 'default' => HttpsmsGateway::URL, 'placeholder' => HttpsmsGateway::URL,
                'help' => 'Kendi httpSMS sunucunuz varsa onun adresi; yoksa değiştirmeyin.'],
        ];
    }

    public function gateway(array $values): SmsGateway
    {
        return new HttpsmsGateway($values['api_key'] ?? '', $values['from'] ?? '', $values['url'] ?? '');
    }
}
