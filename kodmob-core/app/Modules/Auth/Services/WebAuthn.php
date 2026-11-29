<?php

namespace App\Modules\Auth\Services;

use App\Core\Exceptions\DomainException;
use App\Core\Security\OneTimeCode;
use App\Core\Support\Clock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * WebAuthn (geçiş anahtarı) doğrulaması, kütüphanesiz (docs/done-giris-kurtarma-raporu.md K3). Tarayıcı genel anahtarı
 * `getPublicKey()` ile SPKI (DER) verir, doğrulayıcı verisini `getAuthenticatorData()` ile; CBOR çözülmez. Kayıt oturum
 * açıkken yapıldığı için onay (attestation) istenmez (`none`). Denetlenenler:
 *
 *   istemci verisi   tür (webauthn.create | webauthn.get), sorgu (sunucunun verdiği, tek kullanımlık, 5 dk), köken
 *   doğrulayıcı      alan adı özeti (rpId = sitenin alan adı; IP adresi WebAuthn'de geçmez: yerelde localhost),
 *                    kullanıcı var (UP) ve doğrulandı (UV: PIN / biyometri) bayrakları, imza sayacı
 *   imza             ES256 (-7, P-256) ve RS256 (-257): authenticatorData || sha256(clientDataJSON), openssl
 */
final class WebAuthn
{
    public const ES256 = -7;

    public const RS256 = -257;

    public const CHALLENGE_SECONDS = 300;

    private const UP = 0x01;

    private const UV = 0x04;

    private const AT = 0x40;

    public static function b64u(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function unb64u(string $text): string
    {
        $bin = base64_decode(strtr($text, '-_', '+/').str_repeat('=', (4 - strlen($text) % 4) % 4), true);
        if ($bin === false) {
            throw self::invalid();
        }

        return $bin;
    }

    /** Alan adı (rpId): isteğin alan adı, bağlantı noktasız. */
    public static function rpId(Request $request): string
    {
        return mb_strtolower($request->getHost());
    }

    /** Beklenen köken: isteğin şeması, alan adı ve bağlantı noktası (ör. http://localhost:8090). */
    public static function origin(Request $request): string
    {
        return $request->getSchemeAndHttpHost();
    }

    /** Yeni sorgu (tek kullanımlık, 5 dk); `$userId` kayıtta kişi, girişte null. */
    public static function challenge(?int $userId): string
    {
        $challenge = random_bytes(32);
        DB::table('user_tokens')->where('expires_at', '<', Clock::now())->delete();
        DB::table('user_tokens')->insert([
            'user_id' => $userId, 'purpose' => 'passkey', 'token_hash' => OneTimeCode::hash($challenge), 'attempts' => 0,
            'created_at' => Clock::now(), 'expires_at' => Clock::later('+'.self::CHALLENGE_SECONDS.' seconds'),
        ]);

        return self::b64u($challenge);
    }

    /**
     * İstemci verisi: tür, köken ve sorgu (harcanır). Sorgu kayıtta kişiye, girişte kimseye bağlıdır.
     *
     * @return array{json:string} ham JSON (imza özeti için)
     */
    public static function clientData(string $b64u, string $type, Request $request, ?int $userId): array
    {
        $json = self::unb64u($b64u);
        $data = json_decode($json, true);
        if (! is_array($data) || ($data['type'] ?? '') !== $type || ($data['origin'] ?? '') !== self::origin($request)) {
            throw self::invalid();
        }
        $hash = OneTimeCode::hash(self::unb64u((string) ($data['challenge'] ?? '')));
        $query = DB::table('user_tokens')->where('purpose', 'passkey')->where('token_hash', $hash)->where('expires_at', '>', Clock::now());
        $userId === null ? $query->whereNull('user_id') : $query->where('user_id', $userId);
        if ($query->delete() !== 1) {
            throw new DomainException('km_passkey_expired', 'Geçiş anahtarı isteğinin süresi doldu. Yeniden deneyin.', 422);
        }

        return ['json' => $json];
    }

    /**
     * Doğrulayıcı verisi: alan adı özeti, UP ve UV bayrakları; kayıtta (AT) içindeki kimlik.
     *
     * @return array{flags:int,count:int,credentialId:?string}
     */
    public static function authData(string $bin, Request $request, bool $attested): array
    {
        if (strlen($bin) < 37 || ! hash_equals(hash('sha256', self::rpId($request), true), substr($bin, 0, 32))) {
            throw self::invalid();
        }
        $flags = ord($bin[32]);
        if (($flags & self::UP) === 0 || ($flags & self::UV) === 0) {
            throw new DomainException('km_passkey_unverified', 'Cihazınız kimliğinizi doğrulamadı (PIN, parmak izi ya da yüz). Yeniden deneyin.', 422);
        }
        $count = unpack('N', substr($bin, 33, 4))[1];
        $credentialId = null;
        if ($attested) {
            if (($flags & self::AT) === 0 || strlen($bin) < 55) {
                throw self::invalid();
            }
            $length = unpack('n', substr($bin, 53, 2))[1];
            $credentialId = substr($bin, 55, $length);
            if (strlen($credentialId) !== $length) {
                throw self::invalid();
            }
        }

        return ['flags' => $flags, 'count' => (int) $count, 'credentialId' => $credentialId];
    }

    /** SPKI (DER) → PEM; anahtar türü algoritmayla uyuşmalı (ES256: EC P-256, RS256: RSA ≥ 2048). */
    public static function publicKey(string $der, int $alg): string
    {
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
        $key = openssl_pkey_get_public($pem);
        $details = $key ? openssl_pkey_get_details($key) : false;
        $ok = is_array($details) && match ($alg) {
            self::ES256 => $details['type'] === OPENSSL_KEYTYPE_EC && ($details['ec']['curve_name'] ?? '') === 'prime256v1',
            self::RS256 => $details['type'] === OPENSSL_KEYTYPE_RSA && $details['bits'] >= 2048,
            default => false,
        };
        if (! $ok) {
            throw new DomainException('km_passkey_algorithm', 'Bu geçiş anahtarının türü desteklenmiyor.', 422);
        }

        return $pem;
    }

    /** İmza: authenticatorData || sha256(clientDataJSON); ES256 imzası WebAuthn'de zaten DER. */
    public static function verify(string $pem, int $alg, string $authData, string $clientJson, string $signature): bool
    {
        if (! in_array($alg, [self::ES256, self::RS256], true)) {
            return false;
        }

        return openssl_verify($authData.hash('sha256', $clientJson, true), $signature, $pem, OPENSSL_ALGO_SHA256) === 1;
    }

    public static function invalid(): DomainException
    {
        return new DomainException('km_passkey_invalid', 'Geçiş anahtarı doğrulanamadı.', 422);
    }
}
