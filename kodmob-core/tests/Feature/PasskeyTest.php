<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\TwoFactor;
use App\Modules\Auth\Services\WebAuthn;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Geçiş anahtarı (Auth\Services\Passkeys, WebAuthn; docs/done-giris-kurtarma-raporu.md). Doğrulayıcı testte taklit edilir:
 * P-256 anahtarı (tests/fixtures/apple/test-key.p8) ile istemci verisi ve doğrulayıcı verisi kurulup imzalanır.
 * Alan adı sunucunun kayıt seçeneklerinden, köken isteğin adresinden (tarayıcının yazacağı gibi).
 */
class PasskeyTest extends TestCase
{
    private string $origin;

    private string $rpId;

    private \OpenSSLAsymmetricKey $key;

    private string $credentialId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->key = openssl_pkey_get_private((string) file_get_contents(base_path('tests/fixtures/apple/test-key.p8')));
        $this->credentialId = random_bytes(20);
        $this->rpId = '';
        $this->origin = '';
    }

    private function spki(): string
    {
        $pem = (string) openssl_pkey_get_details($this->key)['key'];

        return base64_decode(preg_replace('/-----[^-]+-----|\s/', '', $pem));
    }

    private function client(string $type, string $challenge, ?string $origin = null): string
    {
        $origin ??= $this->origin;

        return (string) json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $origin, 'crossOrigin' => false]);
    }

    private function authData(int $flags, int $count, bool $attested = false): string
    {
        $data = hash('sha256', $this->rpId, true).chr($flags).pack('N', $count);
        if ($attested) {
            // AAGUID, kimlik uzunluğu, kimlik, COSE anahtarı (sunucu çözmez; SPKI ayrıca gelir)
            $data .= str_repeat("\0", 16).pack('n', strlen($this->credentialId)).$this->credentialId."\xa5";
        }

        return $data;
    }

    /** Profilim'den kayıt; döner: anahtarın kimliği (base64url). */
    private function register(array $h, ?array $override = null): TestResponse
    {
        $response = $this->postJson('/v1/me/passkeys/options', [], $h)->assertOk();
        $options = $response->json();
        $this->rpId = (string) $options['rp']['id'];
        // köken: isteğin şeması, alan adı ve bağlantı noktası (tarayıcının clientDataJSON'a yazdığı)
        $this->origin = $response->baseRequest->getSchemeAndHttpHost();
        $this->assertNotSame('', $this->rpId);
        $this->assertSame('required', $options['authenticatorSelection']['userVerification']);
        $body = [
            'id' => WebAuthn::b64u($this->credentialId),
            'clientDataJSON' => WebAuthn::b64u($this->client('webauthn.create', $options['challenge'])),
            'authenticatorData' => WebAuthn::b64u($this->authData(0x45, 0, true)),
            'publicKey' => WebAuthn::b64u($this->spki()),
            'alg' => -7,
            'transports' => ['internal', 'hybrid', '<script>'],
            'name' => 'Dizüstü',
        ];

        return $this->postJson('/v1/me/passkeys', array_merge($body, $override ?? []), $h);
    }

    /** Geçiş anahtarıyla giriş isteği. */
    private function login(int $count, array $tamper = []): TestResponse
    {
        $challenge = $this->postJson('/v1/auth/passkey/options')->assertOk()->json('challenge');
        $client = $tamper['client'] ?? $this->client('webauthn.get', $challenge, $tamper['origin'] ?? null);
        $auth = $this->authData($tamper['flags'] ?? 0x05, $count);
        openssl_sign($auth.hash('sha256', $client, true), $signature, $this->key, OPENSSL_ALGO_SHA256);
        if (isset($tamper['signature'])) {
            $signature[10] = chr(ord($signature[10]) ^ 1);
        }

        return $this->postJson('/v1/auth/passkey', [
            'id' => WebAuthn::b64u($this->credentialId),
            'clientDataJSON' => WebAuthn::b64u($client),
            'authenticatorData' => WebAuthn::b64u($auth),
            'signature' => WebAuthn::b64u($signature),
        ]);
    }

    public function test_passkey_is_registered_listed_and_used_to_sign_in(): void
    {
        $h = $this->admin();
        $this->register($h)->assertCreated()->assertJsonPath('name', 'Dizüstü');
        $row = DB::table('user_passkeys')->first();
        $this->assertSame(-7, (int) $row->alg);
        $this->assertStringStartsWith('-----BEGIN PUBLIC KEY-----', $row->public_key);
        $this->assertSame('internal,hybrid', $row->transports, 'geçersiz taşıma adları atılır');
        $this->getJson('/v1/me/passkeys', $h)->assertOk()->assertJsonCount(1, 'items');
        $this->assertDatabaseHas('events', ['event_type' => 'profile.passkey_added']);

        $this->login(1)->assertOk()->assertJsonStructure(['token', 'expires_in'])->assertCookie('km_refresh');
        $this->assertDatabaseHas('security_events', ['type' => 'passkey_login', 'username' => 'yonetici']);
        $this->assertSame(1, (int) DB::table('user_passkeys')->value('sign_count'));
        $this->assertNotNull(DB::table('user_passkeys')->value('last_used_at'));
    }

    public function test_bad_assertions_are_refused(): void
    {
        $this->register($this->admin())->assertCreated();
        $this->login(1, ['origin' => 'https://kotu.example'])->assertStatus(422)->assertJsonPath('code', 'km_passkey_invalid');
        $this->login(1, ['signature' => true])->assertStatus(422)->assertJsonPath('code', 'km_passkey_invalid');
        $this->login(1, ['flags' => 0x01])->assertStatus(422)->assertJsonPath('code', 'km_passkey_unverified');
        // sorgu tek kullanımlık ve sunucunun verdiği olmalı
        $fake = $this->client('webauthn.get', WebAuthn::b64u(random_bytes(32)));
        $this->login(1, ['client' => $fake])->assertStatus(422)->assertJsonPath('code', 'km_passkey_expired');
        // doğru giriş, sonra sayaç geri giderse (kopya anahtar) ret
        $this->login(5)->assertOk();
        $this->login(5)->assertStatus(403)->assertJsonPath('code', 'km_passkey_cloned');
        // bilinmeyen anahtar
        DB::table('user_passkeys')->delete();
        $this->login(9)->assertStatus(403)->assertJsonPath('code', 'km_passkey_unknown');
    }

    public function test_registration_checks_challenge_owner_credential_and_key_type(): void
    {
        $h = $this->admin();
        $this->register($h, ['id' => WebAuthn::b64u('baska-kimlik')])->assertStatus(422)->assertJsonPath('code', 'km_passkey_invalid');
        $this->register($h, ['alg' => -257])->assertStatus(422)->assertJsonPath('code', 'km_passkey_algorithm');
        // başka kişinin sorgusuyla kayıt olmaz
        $options = $this->postJson('/v1/me/passkeys/options', [], $this->as('editor'))->json();
        $this->postJson('/v1/me/passkeys', [
            'id' => WebAuthn::b64u($this->credentialId),
            'clientDataJSON' => WebAuthn::b64u($this->client('webauthn.create', $options['challenge'])),
            'authenticatorData' => WebAuthn::b64u($this->authData(0x45, 0, true)),
            'publicKey' => WebAuthn::b64u($this->spki()),
            'alg' => -7,
        ], $h)->assertStatus(422)->assertJsonPath('code', 'km_passkey_expired');
        $this->postJson('/v1/me/passkeys/options')->assertStatus(401);
    }

    public function test_passkey_sign_in_replaces_two_factor_and_deleted_key_stops_working(): void
    {
        $h = $this->admin();
        $user = User::query()->where('username', 'yonetici')->firstOrFail();
        $user->two_factor_secret = TwoFactor::newSecret();
        $user->two_factor_confirmed_at = now();
        $user->save();
        $id = $this->register($h)->assertCreated()->json('id');
        $this->login(1)->assertOk()->assertJsonStructure(['token'])->assertJsonMissingPath('code');

        $this->deleteJson("/v1/me/passkeys/{$id}", [], $h)->assertOk()->assertJsonPath('name', 'Dizüstü');
        $this->assertDatabaseHas('events', ['event_type' => 'profile.passkey_removed']);
        $this->login(2)->assertStatus(403);
        // başkasının anahtarı silinemez
        $this->register($h)->assertCreated();
        $other = (int) DB::table('user_passkeys')->value('id');
        $this->deleteJson("/v1/me/passkeys/{$other}", [], $this->as('editor'))->assertNotFound();
    }
}
