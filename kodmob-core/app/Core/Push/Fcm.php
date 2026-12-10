<?php

namespace App\Core\Push;

use App\Core\Http\MessageCatalog;
use App\Core\Settings\SettingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Telefon uygulamasına anlık bildirim: Firebase Cloud Messaging HTTP v1, ek kütüphanesiz (yalnızca PHP'nin openssl'i).
 *
 * - Kimlik: Firebase projesinin servis hesabı (Firebase konsolu › Proje ayarları › Hizmet hesapları › Yeni özel anahtar
 *   oluştur; indirilen JSON). Duyurular › Ayarlar'da (`push.fcm_credentials`, mühürlü; panele dönmez).
 * - Erişim jetonu: servis hesabının RS256 imzalı kısa ömürlü jetonu Google'dan erişim jetonuna çevrilir (OAuth 2.0
 *   JWT bearer); bir saatliktir, uygulama önbelleğinde süresinden bir dakika önceye kadar tutulur.
 * - Cihazın jetonu uygulamadan gelir (site SDK'sı `push.subscribe`, Capacitor içinde; abonelik türü `fcm`).
 *
 *   Fcm::send($token, ['title' => 'Yeni talep', 'body' => '…', 'url' => '/hesap/', 'tag' => 'brief'], Fcm::credentials())
 *
 * Android'de bildirime dokunma `click_action` = {@see self::CLICK_ACTION} ile doğrudan uygulamanın ana ekranını açar
 * (Kodmob'un mobil kabuğu, mobile/scripts/configure.js, bu eylemi MainActivity'ye yazar): tanıtım ekranları açıkken
 * başlatıcı ekran atlanır, bildirimin verisi (`url`) kaybolmaz. Firebase eylemi uygulamanın kendi paketine sınırlar.
 *
 * Yanıt kodu döner: 200 gönderildi; 410 jeton artık geçersiz (abonelik silinmeli); 401 / 403 kimlik sorunu (aboneliğe
 * dokunulmaz, ayar düzeltilmeli); diğerleri geçici hata.
 */
final class Fcm
{
    public const CREDENTIALS = 'push.fcm_credentials';

    /** Bildirime dokununca açılacak Android etkinliğinin eylemi (mobil kabuğun MainActivity'sinde). */
    public const CLICK_ACTION = 'kodmob.BILDIRIM_AC';

    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const TOKEN_URI = 'https://oauth2.googleapis.com/token';

    /**
     * Ayardaki servis hesabı (boşsa ya da bozuksa null).
     *
     * @return array{project_id:string,client_email:string,private_key:string,token_uri:string}|null
     */
    public static function credentials(): ?array
    {
        return self::parse(SettingsService::instance()->string(self::CREDENTIALS));
    }

    public static function configured(): bool
    {
        return self::credentials() !== null;
    }

    /** Ayarın sorunu (Sistem Sağlığı): boşsa null; doğruysa null; bozuksa Türkçe neden. */
    public static function problem(): ?string
    {
        $raw = SettingsService::instance()->string(self::CREDENTIALS);
        if ($raw === '' || self::parse($raw) !== null) {
            return null;
        }

        return MessageCatalog::text('Firebase servis hesabı okunamadı: indirilen JSON dosyasının tamamını yapıştırın (type "service_account", project_id, client_email, private_key).');
    }

    /** @return array{project_id:string,client_email:string,private_key:string,token_uri:string}|null */
    public static function parse(string $json): ?array
    {
        $data = json_decode(trim($json), true);
        if (! is_array($data) || ($data['type'] ?? '') !== 'service_account') {
            return null;
        }
        foreach (['project_id', 'client_email', 'private_key'] as $field) {
            if (! is_string($data[$field] ?? null) || trim($data[$field]) === '') {
                return null;
            }
        }
        if (! preg_match('/^[a-z0-9-]{4,40}$/', $data['project_id']) || openssl_pkey_get_private($data['private_key']) === false) {
            return null;
        }
        $uri = is_string($data['token_uri'] ?? null) && str_starts_with($data['token_uri'], 'https://') ? $data['token_uri'] : self::TOKEN_URI;

        return ['project_id' => $data['project_id'], 'client_email' => $data['client_email'], 'private_key' => $data['private_key'], 'token_uri' => $uri];
    }

    /**
     * Cihaza bildirim. `data` alanları metin olmalı (FCM): `url` dokununca açılacak adres, `tag` aynı konudaki bildirimin
     * yerine geçer.
     *
     * @param  array{title:string,body?:string,url?:string,tag?:string}  $payload
     * @param  array{project_id:string,client_email:string,private_key:string,token_uri:string}  $credentials
     */
    public static function send(string $token, array $payload, array $credentials): int
    {
        $tag = (string) ($payload['tag'] ?? '');
        $message = [
            'token' => $token,
            'notification' => array_filter(['title' => (string) $payload['title'], 'body' => (string) ($payload['body'] ?? '')], static fn ($v) => $v !== ''),
            'data' => array_filter(['url' => (string) ($payload['url'] ?? ''), 'tag' => $tag], static fn ($v) => $v !== ''),
            'android' => ['priority' => 'high', 'notification' => ['click_action' => self::CLICK_ACTION] + ($tag !== '' ? ['tag' => $tag] : [])],
            'apns' => ['payload' => ['aps' => $tag !== '' ? ['thread-id' => $tag] : ['sound' => 'default']]],
        ];
        if ($message['data'] === []) {
            unset($message['data']);
        }
        $response = Http::timeout(10)->withToken(self::accessToken($credentials))
            ->post('https://fcm.googleapis.com/v1/projects/'.$credentials['project_id'].'/messages:send', ['message' => $message]);
        $status = $response->status();
        if ($status >= 200 && $status < 300) {
            return 200;
        }
        // Jeton bitti (uygulama kaldırıldı, jeton yenilendi) ya da bu projenin değil: abonelik silinir.
        // INVALID_ARGUMENT iletinin kendisi için de dönebilir: yalnızca jetonu anıyorsa silinir.
        $code = (string) collect((array) $response->json('error.details'))->pluck('errorCode')->filter()->first();
        $tokenProblem = $code === 'INVALID_ARGUMENT' && str_contains(strtolower((string) $response->json('error.message', '')), 'registration token');
        if ($status === 404 || in_array($code, ['UNREGISTERED', 'SENDER_ID_MISMATCH'], true) || $tokenProblem) {
            return 410;
        }
        if ($status === 401) {
            Cache::forget(self::cacheKey($credentials));
        }

        return $status;
    }

    /** Erişim jetonu (önbellekte; yoksa servis hesabının imzalı jetonuyla Google'dan). */
    public static function accessToken(array $credentials): string
    {
        $key = self::cacheKey($credentials);
        $cached = Cache::get($key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        $response = Http::asForm()->timeout(10)->post($credentials['token_uri'], [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => self::assertion($credentials, time()),
        ]);
        $token = (string) $response->json('access_token', '');
        if (! $response->successful() || $token === '') {
            throw new RuntimeException('Firebase erişim jetonu alınamadı ('.$response->status().'): '.mb_substr((string) $response->json('error_description', $response->json('error', '')), 0, 200));
        }
        Cache::put($key, $token, max(60, (int) $response->json('expires_in', 3600) - 60));

        return $token;
    }

    /** Servis hesabının imzalı jetonu (RS256; bir saat). */
    public static function assertion(array $credentials, int $now): string
    {
        $segments = [
            WebPush::encode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
            WebPush::encode((string) json_encode([
                'iss' => $credentials['client_email'], 'scope' => self::SCOPE, 'aud' => $credentials['token_uri'], 'iat' => $now, 'exp' => $now + 3600,
            ], JSON_UNESCAPED_SLASHES)),
        ];
        $key = openssl_pkey_get_private($credentials['private_key']);
        if ($key === false || ! openssl_sign(implode('.', $segments), $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Firebase servis hesabının anahtarı okunamadı.');
        }
        $segments[] = WebPush::encode($signature);

        return implode('.', $segments);
    }

    private static function cacheKey(array $credentials): string
    {
        return 'kodmob:fcm:'.sha1($credentials['client_email'].'|'.$credentials['project_id']);
    }
}
