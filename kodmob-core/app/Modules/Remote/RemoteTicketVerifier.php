<?php

namespace App\Modules\Remote;

use App\Core\Exceptions\DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Kodmob Remote Protocol (KRP v1) asimetrik bilet doğrulayıcısı (EdDSA / Ed25519 ve ES256 / P-256).
 *
 * Sıfır paylaşılan şifre (Zero Shared Secrets): proje yalnızca Hub'ın genel anahtarını (JWKS / PEM)
 * bilir. Her bilet kısa ömürlü, `aud == project_id` bağlı ve `jti` ile tek kullanımlıktır.
 *
 * - `EdDSA` (Ed25519): `ext-sodium` yüklüyse doğrudan doğrular.
 * - `ES256` (ECDSA P-256): yalnızca `ext-openssl` ile her paylaşımlı hostingde çalışır.
 */
final class RemoteTicketVerifier
{
    private const JWKS_CACHE_KEY = 'kodmob_remote_hub_jwks_v1';

    /**
     * İmzalı Handshake biletini doğrular ve `jti` değerini tek kullanımlık olarak tüketir.
     *
     * @return array<string,mixed> doğrulanmış JWT iddiaları
     */
    public function verifyAndConsume(string $ticket): array
    {
        $parts = explode('.', trim($ticket));
        if (count($parts) !== 3) {
            throw new DomainException('km_remote_ticket_invalid', 'Geçersiz bilet biçimi.', 401);
        }
        [$h, $p, $s] = $parts;

        $header = json_decode((string) self::unb64($h), true);
        $alg = is_array($header) ? (string) ($header['alg'] ?? '') : '';
        if (! in_array($alg, ['EdDSA', 'ES256'], true)) {
            throw new DomainException('km_remote_ticket_invalid', 'Yalnızca EdDSA (Ed25519) veya ES256 (P-256) imzalı biletler kabul edilir.', 401);
        }

        $signature = self::unb64($s);
        if ($signature === null || $signature === '') {
            throw new DomainException('km_remote_ticket_invalid', 'Geçersiz bilet imzası.', 401);
        }

        $kid = isset($header['kid']) && is_string($header['kid']) ? $header['kid'] : null;
        $keys = $this->resolveKeys($alg, $kid);
        if ($keys === []) {
            throw new DomainException('km_remote_jwks_missing', 'Remote Hub genel anahtarı (JWKS) yapılandırılmamış.', 503);
        }

        $signed = "{$h}.{$p}";
        if (! $this->verifySignature($alg, $signed, $signature, $keys)) {
            throw new DomainException('km_remote_ticket_invalid', 'Bilet imzası doğrulanamadı.', 401);
        }

        $claims = json_decode((string) self::unb64($p), true);
        if (! is_array($claims)) {
            throw new DomainException('km_remote_ticket_invalid', 'Bilet gövdesi okunamadı.', 401);
        }

        $now = time();
        $exp = (int) ($claims['exp'] ?? 0);
        $iat = (int) ($claims['iat'] ?? 0);
        if ($exp <= $now) {
            throw new DomainException('km_remote_ticket_expired', 'Biletin süresi dolmuş.', 401);
        }
        if ($iat > $now + 60) {
            throw new DomainException('km_remote_ticket_invalid', 'Bilet üretim zamanı geçersiz.', 401);
        }

        $expectedIss = trim((string) config('kodmob.remote.hub_issuer', ''));
        if ($expectedIss !== '' && (string) ($claims['iss'] ?? '') !== $expectedIss) {
            throw new DomainException('km_remote_ticket_invalid', 'Bilet sağlayıcısı (iss) eşleşmiyor.', 401);
        }

        $expectedAud = trim((string) config('kodmob.remote.project_id', ''));
        if ($expectedAud === '' || (string) ($claims['aud'] ?? '') !== $expectedAud) {
            throw new DomainException('km_remote_ticket_invalid', 'Bilet bu proje için üretilmemiş (aud uyuşmazlığı).', 401);
        }

        $minEpoch = (int) config('kodmob.remote.revocation_epoch', 0);
        $ticketEpoch = (int) ($claims['revocation_epoch'] ?? 0);
        if ($minEpoch > 0 && $ticketEpoch < $minEpoch) {
            throw new DomainException('km_remote_ticket_revoked', 'Bu bilet iptal edilmiş bir döneme ait (Kill Switch).', 401);
        }

        $jti = trim((string) ($claims['jti'] ?? ''));
        if ($jti === '' || mb_strlen($jti) > 120) {
            throw new DomainException('km_remote_ticket_invalid', 'Bilet tekillik kimliği (jti) eksik.', 401);
        }

        // Tek kullanımlık jti kilidi (replay koruması): `revoked_tokens.jti` birincil anahtar olarak atomik denetim sağlar.
        $jtiKey = hash('sha256', 'krp:'.$jti);
        $expiresAt = Carbon::createFromTimestamp(max($now + 60, $exp))
            ->setTimezone((string) config('app.timezone', 'UTC'))
            ->format('Y-m-d H:i:s');

        try {
            DB::table('revoked_tokens')->insert([
                'jti' => $jtiKey,
                'expires_at' => $expiresAt,
            ]);
        } catch (Throwable) {
            throw new DomainException('km_remote_ticket_replayed', 'Bu tek kullanımlık bilet daha önce kullanılmış.', 401);
        }

        return $claims;
    }

    /**
     * ES256 (ECDSA P-256) imzalı KRP v1 bileti üretir (RFC 7515 raw r||s 64 bayt biçimi).
     *
     * @param  array<string,mixed>  $claims
     */
    public static function signEs256(array $claims, \OpenSSLAsymmetricKey|string $privateKey, ?string $kid = null): string
    {
        $header = array_filter(['alg' => 'ES256', 'typ' => 'JWT', 'kid' => $kid], static fn ($v) => $v !== null);
        $h = self::b64(json_encode($header, JSON_THROW_ON_ERROR));
        $p = self::b64(json_encode($claims, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $der = '';
        if (! openssl_sign("{$h}.{$p}", $der, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('ES256 bilet imzalanamadı.');
        }

        return "{$h}.{$p}.".self::b64(self::derToRawEcdsa($der));
    }

    /**
     * EdDSA (Ed25519) imzalı KRP v1 bileti üretir (`ext-sodium` gerektirir).
     *
     * @param  array<string,mixed>  $claims
     */
    public static function signEd25519(array $claims, string $rawSecretKey, ?string $kid = null): string
    {
        if (! function_exists('sodium_crypto_sign_detached')) {
            throw new \RuntimeException('Ed25519 imzalama için ext-sodium gerekli.');
        }
        $header = array_filter(['alg' => 'EdDSA', 'typ' => 'JWT', 'kid' => $kid], static fn ($v) => $v !== null);
        $h = self::b64(json_encode($header, JSON_THROW_ON_ERROR));
        $p = self::b64(json_encode($claims, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $sig = sodium_crypto_sign_detached("{$h}.{$p}", $rawSecretKey);

        return "{$h}.{$p}.".self::b64($sig);
    }

    /** OpenSSL P-256 anahtarından JWK (`EC`/`P-256`) nesnesi üretir. @return array<string,string> */
    public static function ecPublicKeyToJwk(\OpenSSLAsymmetricKey $key, ?string $kid = null): array
    {
        $details = openssl_pkey_get_details($key);
        if (! is_array($details) || empty($details['ec']['x']) || empty($details['ec']['y'])) {
            throw new \RuntimeException('P-256 genel anahtar koordinatları okunamadı.');
        }
        $x = str_pad((string) $details['ec']['x'], 32, "\0", STR_PAD_LEFT);
        $y = str_pad((string) $details['ec']['y'], 32, "\0", STR_PAD_LEFT);

        return array_filter([
            'kty' => 'EC',
            'crv' => 'P-256',
            'kid' => $kid,
            'x' => self::b64($x),
            'y' => self::b64($y),
        ], static fn ($v) => $v !== null);
    }

    public static function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function unb64(string $data): ?string
    {
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }

    /** @param list<array{type:string,key:string}> $keys */
    private function verifySignature(string $alg, string $signed, string $signature, array $keys): bool
    {
        if ($alg === 'EdDSA') {
            if (! function_exists('sodium_crypto_sign_verify_detached')) {
                throw new DomainException('km_remote_crypto_unavailable', 'Sunucuda Ed25519 (sodium) desteği bulunamadı.', 500);
            }
            if (strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
                return false;
            }
            foreach ($keys as $item) {
                if ($item['type'] === 'ed25519' && strlen($item['key']) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
                    && sodium_crypto_sign_verify_detached($signature, $signed, $item['key'])) {
                    return true;
                }
            }

            return false;
        }

        // ES256: RFC 7515 64 bayt raw (r||s) imzayı OpenSSL için ASN.1 DER'e çevir.
        $der = strlen($signature) === 64 ? self::rawEcdsaToDer($signature) : $signature;
        foreach ($keys as $item) {
            if ($item['type'] !== 'pem') {
                continue;
            }
            $pub = openssl_pkey_get_public($item['key']);
            if ($pub !== false && openssl_verify($signed, $der, $pub, OPENSSL_ALGO_SHA256) === 1) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array{type:string,key:string}> */
    private function resolveKeys(string $alg, ?string $kid): array
    {
        $keys = $this->parseConfiguredKeys((string) config('kodmob.remote.hub_public_keys', ''), $alg, $kid);
        if ($keys !== []) {
            return $keys;
        }

        $url = trim((string) config('kodmob.remote.hub_jwks_url', ''));
        if ($url === '') {
            return [];
        }

        $jwks = Cache::remember(self::JWKS_CACHE_KEY.':'.hash('sha256', $url), 300, static function () use ($url) {
            try {
                $response = Http::timeout(5)->acceptJson()->get($url);

                return $response->successful() ? $response->json() : null;
            } catch (Throwable) {
                return null;
            }
        });

        return is_array($jwks) ? $this->extractFromJwks($jwks, $alg, $kid) : [];
    }

    /** @return list<array{type:string,key:string}> */
    private function parseConfiguredKeys(string $raw, string $alg, ?string $kid): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }

        if (str_contains($raw, 'BEGIN PUBLIC KEY')) {
            return $alg === 'ES256' ? [['type' => 'pem', 'key' => $raw]] : [];
        }

        if (str_starts_with($raw, '{')) {
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? $this->extractFromJwks($decoded, $alg, $kid) : [];
        }

        if ($alg !== 'EdDSA') {
            return [];
        }

        $out = [];
        foreach (explode(',', $raw) as $part) {
            $bin = self::unb64(trim($part));
            if ($bin !== null && strlen($bin) === 32) {
                $out[] = ['type' => 'ed25519', 'key' => $bin];
            }
        }

        return $out;
    }

    /**
     * @param  array<string,mixed>  $data
     * @return list<array{type:string,key:string}>
     */
    private function extractFromJwks(array $data, string $alg, ?string $kid): array
    {
        $list = isset($data['keys']) && is_array($data['keys']) ? $data['keys'] : [$data];
        $matched = [];
        $fallback = [];

        foreach ($list as $jwk) {
            if (! is_array($jwk)) {
                continue;
            }
            $entry = null;
            if ($alg === 'EdDSA' && ($jwk['kty'] ?? null) === 'OKP' && ($jwk['crv'] ?? null) === 'Ed25519' && ! empty($jwk['x'])) {
                $bin = self::unb64((string) $jwk['x']);
                if ($bin !== null && strlen($bin) === 32) {
                    $entry = ['type' => 'ed25519', 'key' => $bin];
                }
            } elseif ($alg === 'ES256' && ($jwk['kty'] ?? null) === 'EC' && ($jwk['crv'] ?? null) === 'P-256' && ! empty($jwk['x']) && ! empty($jwk['y'])) {
                $pem = self::ecJwkToPem((string) $jwk['x'], (string) $jwk['y']);
                if ($pem !== null) {
                    $entry = ['type' => 'pem', 'key' => $pem];
                }
            }

            if ($entry === null) {
                continue;
            }
            if ($kid !== null && isset($jwk['kid']) && (string) $jwk['kid'] === $kid) {
                $matched[] = $entry;
            } else {
                $fallback[] = $entry;
            }
        }

        return $matched !== [] ? $matched : $fallback;
    }

    /** P-256 JWK (x, y) -> SubjectPublicKeyInfo PEM. */
    private static function ecJwkToPem(string $xB64, string $yB64): ?string
    {
        $x = self::unb64($xB64);
        $y = self::unb64($yB64);
        if ($x === null || $y === null || strlen($x) > 32 || strlen($y) > 32) {
            return null;
        }
        $x = str_pad($x, 32, "\0", STR_PAD_LEFT);
        $y = str_pad($y, 32, "\0", STR_PAD_LEFT);

        // Sabit ASN.1 SPKI öneki: id-ecPublicKey (1.2.840.10045.2.1) + prime256v1 (1.2.840.10045.3.1.7)
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d03010703420004').$x.$y;

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    /** RFC 7515 raw r||s (64 bayt) -> ASN.1 DER SEQUENCE { INTEGER r, INTEGER s }. */
    private static function rawEcdsaToDer(string $raw): string
    {
        $r = self::asn1Integer(substr($raw, 0, 32));
        $s = self::asn1Integer(substr($raw, 32, 32));
        $body = $r.$s;

        return "\x30".chr(strlen($body)).$body;
    }

    /** ASN.1 DER -> RFC 7515 raw r||s (64 bayt). */
    private static function derToRawEcdsa(string $der): string
    {
        $offset = 2;
        if (ord($der[1]) & 0x80) {
            $offset += ord($der[1]) & 0x7F;
        }
        $rLen = ord($der[$offset + 1]);
        $r = ltrim(substr($der, $offset + 2, $rLen), "\x00");
        $offset += 2 + $rLen;
        $sLen = ord($der[$offset + 1]);
        $s = ltrim(substr($der, $offset + 2, $sLen), "\x00");

        return str_pad($r, 32, "\0", STR_PAD_LEFT).str_pad($s, 32, "\0", STR_PAD_LEFT);
    }

    private static function asn1Integer(string $bytes): string
    {
        $bytes = ltrim($bytes, "\x00");
        if ($bytes === '') {
            $bytes = "\x00";
        }
        if ((ord($bytes[0]) & 0x80) !== 0) {
            $bytes = "\x00".$bytes;
        }

        return "\x02".chr(strlen($bytes)).$bytes;
    }
}
