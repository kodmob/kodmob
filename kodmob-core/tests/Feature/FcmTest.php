<?php

namespace Tests\Feature;

use App\Core\Http\Translatable;
use App\Core\Http\UiLanguage;
use App\Core\Push\Fcm;
use App\Core\Push\WebPush;
use App\Core\Settings\SettingsService;
use App\Modules\Notifications\NotificationService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Telefon uygulamasına anlık bildirim (Core\Push\Fcm; docs/uye-paneli-raporu.md): servis hesabı Sistem Ayarları'nda
 * mühürlü, imzalı jeton RS256, cihaz jetonu türüyle saklanır, biten jeton silinir, kimlik hatası aboneliği silmez.
 */
class FcmTest extends TestCase
{
    private const TOKEN = 'cihaz-jetonu:APA91bH_ornek-jeton-0123456789';

    private string $pem = '';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        // Yalnızca teste ait, atılabilir RSA anahtarı (Windows'ta openssl_pkey_new yapılandırma dosyası ister).
        $this->pem = (string) file_get_contents(base_path('tests/fixtures/fcm/test-key.pem'));
    }

    private function credentials(): string
    {
        return (string) json_encode([
            'type' => 'service_account', 'project_id' => 'ornek-uygulama', 'private_key_id' => 'abc',
            'private_key' => $this->pem, 'client_email' => 'bildirim@ornek-uygulama.iam.gserviceaccount.com',
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]);
    }

    private function configure(): void
    {
        SettingsService::instance()->set(Fcm::CREDENTIALS, $this->credentials());
    }

    public function test_service_account_is_parsed_and_assertion_is_a_valid_rs256_jwt(): void
    {
        $this->assertNull(Fcm::parse('{}'));
        $this->assertNull(Fcm::parse('bozuk'));
        $this->assertNull(Fcm::parse((string) json_encode(['type' => 'service_account', 'project_id' => 'x y', 'client_email' => 'a', 'private_key' => $this->pem])));
        $this->assertFalse(Fcm::configured());
        $this->assertNull(Fcm::problem(), 'boş ayar sorun değil');

        SettingsService::instance()->set(Fcm::CREDENTIALS, '{"type":"service_account"}');
        $this->assertNotNull(Fcm::problem());

        $this->configure();
        $credentials = Fcm::credentials();
        $this->assertSame('ornek-uygulama', $credentials['project_id']);
        // Mühürlü: veritabanında düz anahtar yok.
        $this->assertStringNotContainsString('PRIVATE KEY', (string) DB::table('settings')->get()->toJson());

        $jwt = Fcm::assertion($credentials, 1_800_000_000);
        [$header, $claims, $signature] = explode('.', $jwt);
        $this->assertSame(['alg' => 'RS256', 'typ' => 'JWT'], json_decode(WebPush::decode($header), true));
        $body = json_decode(WebPush::decode($claims), true);
        $this->assertSame('https://www.googleapis.com/auth/firebase.messaging', $body['scope']);
        $this->assertSame(1_800_000_000 + 3600, $body['exp']);
        $public = openssl_pkey_get_details(openssl_pkey_get_private($this->pem))['key'];
        $this->assertSame(1, openssl_verify("{$header}.{$claims}", WebPush::decode($signature), $public, OPENSSL_ALGO_SHA256));
    }

    public function test_app_token_is_stored_and_notification_goes_to_fcm(): void
    {
        $admin = $this->admin();
        // Ayar yokken telefon jetonu alınmaz.
        $this->postJson('/v1/push/subscribe', ['kind' => 'fcm', 'token' => self::TOKEN], $admin)->assertStatus(409)->assertJsonPath('code', 'km_push_fcm_off');
        $this->getJson('/v1/push', $admin)->assertJsonPath('fcm', false);

        $this->configure();
        $this->getJson('/v1/push', $admin)->assertJsonPath('fcm', true);
        $this->postJson('/v1/push/subscribe', ['kind' => 'fcm', 'token' => 'kisa'], $admin)->assertStatus(422);
        $this->postJson('/v1/push/subscribe', ['kind' => 'fcm', 'token' => self::TOKEN], $admin)->assertOk()->assertJsonPath('devices', 1);
        $this->postJson('/v1/push/subscribe', ['kind' => 'fcm', 'token' => self::TOKEN], $admin)->assertOk()->assertJsonPath('devices', 1);
        $this->assertSame('fcm', DB::table('push_subscriptions')->value('kind'));

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'erisim-jetonu', 'expires_in' => 3599]),
            'fcm.googleapis.com/*' => Http::response(['name' => 'projects/ornek-uygulama/messages/1']),
        ]);
        (new NotificationService)->create($this->userId('yonetici'), 'brief.received', 'Yeni talep: Ayşe', 'Web sitesi', '/yonetim/talepler/5');
        (new NotificationService)->create($this->userId('yonetici'), 'brief.received', 'Yeni talep: Ali');

        // Erişim jetonu bir kez alınır (önbellek), iki bildirim gider.
        Http::assertSentCount(3);
        Http::assertSent(function (Request $request) {
            if (! str_contains($request->url(), 'fcm.googleapis.com')) {
                return $request->url() === 'https://oauth2.googleapis.com/token' && $request['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer';
            }
            $this->assertSame('https://fcm.googleapis.com/v1/projects/ornek-uygulama/messages:send', $request->url());
            $this->assertSame('Bearer erisim-jetonu', $request->header('Authorization')[0]);
            $this->assertSame(self::TOKEN, $request['message']['token']);
            $this->assertSame('high', $request['message']['android']['priority']);
            $this->assertSame('kodmob.BILDIRIM_AC', $request['message']['android']['notification']['click_action'], 'dokununca mobil kabuğun ana ekranı');

            return true;
        });
        Http::assertSent(fn (Request $r) => ($r['message']['data']['url'] ?? '') === '/yonetim/talepler/5' && $r['message']['notification']['title'] === 'Yeni talep: Ayşe');
        // Bağlantısız bildirim dokununca kendi yüzeyinin Bildirimler sayfasını açar (kişiye gönderilen: app'in; K56).
        Http::assertSent(fn (Request $r) => ($r['message']['data']['url'] ?? '') === '/app/bildirimler' && $r['message']['notification']['title'] === 'Yeni talep: Ali');
        $this->assertNotNull(DB::table('push_subscriptions')->value('last_used_at'));

        // Kalıbıyla gelen bildirim telefona alıcının panel dilinde gider (6.0, K41).
        DB::table('users')->where('id', $this->userId('yonetici'))->update(['preferences' => json_encode([UiLanguage::PREFERENCE => 'en'])]);
        (new NotificationService)->create($this->userId('yonetici'), 'seo.broken_link', Translatable::of('{count} kırık iç bağlantı', ['count' => 2]));
        Http::assertSent(fn (Request $r) => ($r['message']['notification']['title'] ?? '') === '2 broken internal links');

        $this->postJson('/v1/push/unsubscribe', ['endpoint' => self::TOKEN], $admin)->assertOk()->assertJsonPath('devices', 0);
    }

    public function test_unregistered_token_is_removed_but_credential_errors_keep_it(): void
    {
        $this->configure();
        $admin = $this->admin();
        $this->postJson('/v1/push/subscribe', ['kind' => 'fcm', 'token' => self::TOKEN], $admin)->assertOk();
        $me = $this->userId('yonetici');

        // Önce kimlik sorunu (6 kez), sonra uygulama kaldırıldı.
        $forbidden = Http::response(['error' => ['code' => 403, 'status' => 'PERMISSION_DENIED']], 403);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'erisim-jetonu', 'expires_in' => 3599]),
            'fcm.googleapis.com/*' => Http::sequence(array_fill(0, 6, $forbidden))
                ->push(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404),
        ]);
        // Kimlik sorunu: abonelik silinmez, sayılmaz.
        for ($i = 0; $i < 6; $i++) {
            (new NotificationService)->create($me, 'brief.received', 'Deneme');
        }
        $this->assertSame(1, DB::table('push_subscriptions')->count());
        $this->assertSame(0, (int) DB::table('push_subscriptions')->value('failures'));

        // Jeton bitti: abonelik silinir.
        (new NotificationService)->create($me, 'brief.received', 'Deneme');
        $this->assertSame(0, DB::table('push_subscriptions')->count());
    }
}
